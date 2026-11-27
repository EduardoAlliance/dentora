<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Invoice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Invoice\ChangeInvoiceStatusRequest;
use App\Http\Requests\Api\Invoice\IndexInvoiceRequest;
use App\Http\Requests\Api\Invoice\StoreInvoiceRequest;
use App\Http\Requests\Api\Invoice\StorePaymentRequest;
use App\Http\Requests\Api\Invoice\UpdateInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Services\Clinic\InvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceService $invoices,
    ) {
    }

    public function index(IndexInvoiceRequest $request): AnonymousResourceCollection
    {
        return InvoiceResource::collection(
            $this->invoices->index($request->validated())->load('treatments.consumptions.item')
        );
    }

    public function store(StoreInvoiceRequest $request): InvoiceResource
    {
        $invoice = $this->invoices->store($request->validated());

        return new InvoiceResource(
            $invoice->load(['patient:id,first_name,last_name', 'branch:id,name', 'treatments.consumptions.item'])
        );
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        return new InvoiceResource(
            $invoice->load(['patient:id,first_name,last_name', 'branch:id,name', 'payments.receiver:id,name', 'treatments.consumptions.item'])
        );
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        $this->invoices->update($invoice, $request->validated());

        return new InvoiceResource(
            $invoice->fresh(['patient:id,first_name,last_name', 'branch:id,name', 'treatments.consumptions.item'])
        );
    }

    public function destroy(Invoice $invoice): JsonResponse
    {
        $this->invoices->destroy($invoice);

        return response()->json([
            'message' => 'Factura en borrador eliminada.',
        ]);
    }

    public function changeStatus(ChangeInvoiceStatusRequest $request, Invoice $invoice): InvoiceResource
    {
        $invoice = $this->invoices->changeStatus(
            $invoice,
            $request->validated('status'),
            $request->validated('cancellation_reason'),
        );

        return new InvoiceResource(
            $invoice->load(['patient:id,first_name,last_name', 'branch:id,name', 'treatments.consumptions.item'])
        );
    }

    public function addPayment(StorePaymentRequest $request, Invoice $invoice): PaymentResource
    {
        $payment = $this->invoices->registerPayment($invoice, $request->validated());

        return new PaymentResource($payment->load('receiver:id,name'));
    }

    public function valuation(): JsonResponse
    {
        $procedure = $this->invoices->valuationProcedure();

        return response()->json(['data' => [
            'name' => $procedure->name,
            'amount' => (float) $procedure->default_price_mxn,
        ]]);
    }

    public function payValuation(Request $request): InvoiceResource
    {
        $data = $request->validate([
            'operation_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'transfer'])],
            'reference' => ['nullable', 'string', 'max:191'],
        ]);

        return new InvoiceResource($this->invoices->payValuation($data)->load('payments'));
    }

    public function downloadPdf(Invoice $invoice): \Illuminate\Http\Response
    {
        $pdf = Pdf::loadHTML($this->invoices->pdfHtml($invoice));

        return $pdf->download("factura-{$invoice->serie}-{$invoice->invoice_number}.pdf");
    }
}
