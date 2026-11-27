<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class PatientAccountService
{
    public function __construct(private readonly TreatmentPlanService $plans)
    {
    }

    public function account(Patient $patient): array
    {
        $summary = $this->plans->accountSummary($patient->id);

        $invoices = Invoice::query()
            ->where('patient_id', $patient->id)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->orderByDesc('issued_at')
            ->get()
            ->map(function (Invoice $invoice) {
                $paid = (float) $invoice->payments()->sum('amount');
                $total = (float) $invoice->total;

                return [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'issued_at' => $invoice->issued_at?->toISOString(),
                    'status' => $invoice->status,
                    'total' => round($total, 2),
                    'paid' => round($paid, 2),
                    'balance' => round($total - $paid, 2),
                ];
            })
            ->all();

        $invoiceIds = array_column($invoices, 'id');

        $payments = Payment::query()
            ->with([
                'invoice:id,invoice_number',
                'receiver:id,name',
            ])
            ->whereIn('invoice_id', $invoiceIds)
            ->orderBy('paid_at')
            ->get()
            ->map(function (Payment $payment) {
                return [
                    'id' => $payment->id,
                    'paid_at' => $payment->paid_at?->toISOString(),
                    'amount' => round((float) $payment->amount, 2),
                    'method' => $payment->payment_method,
                    'reference' => $payment->reference,
                    'invoice_number' => $payment->invoice?->invoice_number,
                    'received_by_name' => $payment->receiver?->name,
                ];
            })
            ->all();

        return [
            'patient' => [
                'id' => $patient->id,
                'name' => trim(($patient->first_name ?? '').' '.($patient->last_name ?? '')),
                'curp' => $patient->curp,
                'email' => $patient->email,
                'phone' => $patient->phone,
            ],
            'summary' => $summary,
            'invoices' => $invoices,
            'payments' => $payments,
        ];
    }

    public function pdfHtml(Patient $patient, array $data): string
    {
        $settings = \App\Models\ClinicSetting::current();

        $logoBase64 = null;
        if ($settings->logo_path) {
            try {
                $contents = \Illuminate\Support\Facades\Storage::disk('r2')->get($settings->logo_path);
                if ($contents !== null) {
                    $mime = \Illuminate\Support\Facades\Storage::disk('r2')->mimeType($settings->logo_path) ?: 'image/png';
                    $logoBase64 = 'data:'.$mime.';base64,'.base64_encode($contents);
                }
            } catch (\Throwable) {
                $logoBase64 = null;
            }
        }

        return view('patients.account-statement', [
            'settings' => $settings,
            'logoBase64' => $logoBase64,
            'data' => $data,
        ])->render();
    }
}
