<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\ClinicSetting;
use App\Models\NotificationTemplate;
use App\Models\Prescription;
use App\Services\Clinic\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrescriptionService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {
    }

    public function index(string $patientId): \Illuminate\Database\Eloquent\Collection
    {
        return Prescription::query()
            ->with(['patient:id,first_name,last_name', 'dentist:id,name,professional_license,specialty'])
            ->where('patient_id', $patientId)
            ->orderByDesc('issued_at')
            ->get();
    }

    public function store(array $data): Prescription
    {
        return DB::transaction(function () use ($data) {
            $prescription = Prescription::create($data + [
                'folio' => $this->nextFolio(),
                'issued_at' => now(),
            ]);

            $this->notifyPatient($prescription);

            return $prescription;
        });
    }

    public function show(Prescription $prescription): Prescription
    {
        return $prescription->load([
            'patient:id,first_name,last_name,curp,phone,email',
            'dentist:id,name,professional_license,specialty',
        ]);
    }

    public function destroy(Prescription $prescription): void
    {
        $prescription->delete();
    }

    public function pdfHtml(Prescription $prescription): string
    {
        $prescription->load([
            'patient:id,first_name,last_name,curp,phone,email',
            'dentist:id,name,professional_license,specialty',
        ]);

        $settings = ClinicSetting::current();

        $logoBase64 = null;
        if ($settings->logo_path) {
            try {
                $contents = Storage::disk('r2')->get($settings->logo_path);
                if ($contents !== null) {
                    $mime = Storage::disk('r2')->mimeType($settings->logo_path) ?: 'image/png';
                    $logoBase64 = 'data:'.$mime.';base64,'.base64_encode($contents);
                }
            } catch (\Throwable) {
                $logoBase64 = null;
            }
        }

        return view('prescriptions.pdf', [
            'prescription' => $prescription,
            'settings' => $settings,
            'logoBase64' => $logoBase64,
        ])->render();
    }

    public function nextFolio(): string
    {
        $last = (int) Prescription::withTrashed()
            ->where('folio', 'like', 'RX-%')
            ->orderByDesc(DB::raw('CAST(SUBSTRING(folio, 4) AS UNSIGNED)'))
            ->value('folio');

        return 'RX-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    private function notifyPatient(Prescription $prescription): void
    {
        $patient = $prescription->patient;
        if ($patient === null || empty($patient->email)) {
            return;
        }

        $template = NotificationTemplate::firstOrCreate(
            ['name' => 'prescription_ready', 'channel' => 'email'],
            [
                'subject' => 'Receta lista · {{clinic_name}}',
                'body' => "Estimado(a) {{patient_name}}:\n\nSu receta (folio {{folio}}) está disponible. "
                    ."Puede descargarla desde el portal del paciente.\n\n{{clinic_name}}",
            ],
        );

        try {
            $this->notifications->send([
                'channel' => 'email',
                'recipient_type' => 'patient',
                'recipient_id' => $patient->id,
                'template_id' => $template->id,
                'variables' => [
                    'patient_name' => $patient->full_name,
                    'folio' => $prescription->folio,
                    'clinic_name' => ClinicSetting::current()->clinic_name ?? 'Dental System',
                ],
            ]);
        } catch (\Throwable) {
            // No debe fallar la creación de la receta si el correo no se envía.
        }
    }
}
