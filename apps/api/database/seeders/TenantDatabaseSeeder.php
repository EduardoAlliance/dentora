<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\ClinicalNoteTemplate;
use App\Models\NotificationTemplate;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Seeds the database of a single tenant (run inside tenancy context).
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedDefaultBranch();
        $this->seedRoles();
        $this->call(RolePermissionSeeder::class);
        $this->seedAdminUsers();
        $this->seedProcedures();
        $this->seedClinicalNoteTemplates();
        $this->seedNotificationTemplates();
        $this->seedExamplePatients();
        $this->seedPatientPortalUser();
        $this->call(TenantAppointmentSeeder::class);
    }

    private function seedRoles(): void
    {
        $roles = [
            'clinic_admin',
            'dentist',
            'receptionist',
            'assistant',
            'accountant',
            'patient',
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function seedDefaultBranch(): void
    {
        $name = 'Sucursal Principal';

        if (Branch::where('name', $name)->exists()) {
            return;
        }

        Branch::create([
            'id' => Str::uuid()->toString(),
            'name' => $name,
            'slug' => 'principal',
            'is_active' => true,
        ]);
    }

    private function seedAdminUsers(): void
    {
        $branch = Branch::first();

        $admin = User::where('email', 'admin@clinic.test')->first();
        if ($admin === null) {
            $admin = User::create([
                'id' => Str::uuid()->toString(),
                'branch_id' => $branch?->id,
                'name' => 'Admin Clínica',
                'email' => 'admin@clinic.test',
                'password' => Hash::make('password'),
                'role' => 'clinic_admin',
                'is_active' => true,
            ]);
        }
        $admin->assignRole('clinic_admin');

        $dentist = User::where('email', 'dentista@clinic.test')->first();
        if ($dentist === null) {
            $dentist = User::create([
                'id' => Str::uuid()->toString(),
                'branch_id' => $branch?->id,
                'name' => 'Dr. Juan Pérez',
                'email' => 'dentista@clinic.test',
                'password' => Hash::make('password'),
                'role' => 'dentist',
                'is_active' => true,
            ]);
        }
        $dentist->assignRole('dentist');
    }

    private function seedProcedures(): void
    {
        $procedures = [
            ['code' => 'EXAM', 'name' => 'Examen dental general', 'category' => 'diagnostico', 'default_price_mxn' => 300.00],
            ['code' => 'PROF', 'name' => 'Profilaxis (limpieza dental)', 'category' => 'preventivo', 'default_price_mxn' => 800.00],
            ['code' => 'APL-F', 'name' => 'Aplicación de flúor', 'category' => 'preventivo', 'default_price_mxn' => 250.00],
            ['code' => 'SEL', 'name' => 'Sellador de fosetas y fisuras', 'category' => 'preventivo', 'default_price_mxn' => 350.00],
            ['code' => 'DET', 'name' => 'Detartraje (raspado supragingival)', 'category' => 'preventivo', 'default_price_mxn' => 600.00],
            ['code' => 'RES', 'name' => 'Resina (obturación) por pieza', 'category' => 'restaurador', 'default_price_mxn' => 1200.00, 'tooth_status_result' => 'filling'],
            ['code' => 'AMAL', 'name' => 'Amalgama por pieza', 'category' => 'restaurador', 'default_price_mxn' => 800.00, 'tooth_status_result' => 'filling'],
            ['code' => 'RES-PROV', 'name' => 'Restauración provisional', 'category' => 'restaurador', 'default_price_mxn' => 500.00, 'tooth_status_result' => 'filling'],
            ['code' => 'COMP', 'name' => 'Composite estético', 'category' => 'restaurador', 'default_price_mxn' => 1400.00, 'tooth_status_result' => 'filling'],
            ['code' => 'INCR', 'name' => 'Incrustación de porcelana', 'category' => 'restaurador', 'default_price_mxn' => 2600.00, 'tooth_status_result' => 'filling'],
            ['code' => 'CORONA-P', 'name' => 'Corona de porcelana', 'category' => 'protesis', 'default_price_mxn' => 4500.00, 'tooth_status_result' => 'crown'],
            ['code' => 'CORONA-Z', 'name' => 'Corona de zirconia', 'category' => 'protesis', 'default_price_mxn' => 5200.00, 'tooth_status_result' => 'crown'],
            ['code' => 'CORONA-MC', 'name' => 'Corona metal-cerámica', 'category' => 'protesis', 'default_price_mxn' => 4800.00, 'tooth_status_result' => 'crown'],
            ['code' => 'CORONA-T', 'name' => 'Corona temporal', 'category' => 'protesis', 'default_price_mxn' => 1200.00, 'tooth_status_result' => 'crown'],
            ['code' => 'PUENTE', 'name' => 'Puente fijo unitario', 'category' => 'protesis', 'default_price_mxn' => 9000.00, 'tooth_status_result' => 'crown'],
            ['code' => 'IMPL', 'name' => 'Implante dental', 'category' => 'implantologia', 'default_price_mxn' => 12000.00, 'tooth_status_result' => 'implant'],
            ['code' => 'IMPL-C', 'name' => 'Implante con corona', 'category' => 'implantologia', 'default_price_mxn' => 16000.00, 'tooth_status_result' => 'implant'],
            ['code' => 'ENDO', 'name' => 'Endodoncia (conducto) por pieza', 'category' => 'endodoncia', 'default_price_mxn' => 3200.00],
            ['code' => 'ENDO-RE', 'name' => 'Retratamiento endodóntico', 'category' => 'endodoncia', 'default_price_mxn' => 3800.00],
            ['code' => 'BLANQ', 'name' => 'Blanqueamiento dental', 'category' => 'estetica', 'default_price_mxn' => 2500.00],
            ['code' => 'CARPI', 'name' => 'Carillas de porcelana', 'category' => 'estetica', 'default_price_mxn' => 4500.00],
            ['code' => 'EXO', 'name' => 'Extracción simple', 'category' => 'cirugia', 'default_price_mxn' => 900.00, 'tooth_status_result' => 'absent'],
            ['code' => 'EXO-Q', 'name' => 'Exodoncia quirúrgica', 'category' => 'cirugia', 'default_price_mxn' => 1800.00, 'tooth_status_result' => 'absent'],
            ['code' => 'EXO-M', 'name' => 'Extracción múltiple', 'category' => 'cirugia', 'default_price_mxn' => 2200.00, 'tooth_status_result' => 'absent'],
            ['code' => 'RAIZ', 'name' => 'Retiro de raíz residual', 'category' => 'cirugia', 'default_price_mxn' => 1100.00, 'tooth_status_result' => 'root_fragment'],
            ['code' => 'REST-R', 'name' => 'Cirugía de restos radiculares', 'category' => 'cirugia', 'default_price_mxn' => 1300.00, 'tooth_status_result' => 'root_fragment'],
            ['code' => 'FREN', 'name' => 'Frenectomía', 'category' => 'cirugia', 'default_price_mxn' => 1500.00],
            ['code' => 'BIOPSIA', 'name' => 'Biopsia de tejido bucal', 'category' => 'cirugia', 'default_price_mxn' => 2000.00],
            ['code' => 'ORTO-C', 'name' => 'Consulta de ortodoncia', 'category' => 'ortodoncia', 'default_price_mxn' => 500.00],
            ['code' => 'ORTO-APA', 'name' => 'Colocación de aparato fijo', 'category' => 'ortodoncia', 'default_price_mxn' => 8000.00],
            ['code' => 'ORTO-REM', 'name' => 'Alineadores transparentes', 'category' => 'ortodoncia', 'default_price_mxn' => 15000.00],
            ['code' => 'PERIO', 'name' => 'Raspaje y alisado radicular', 'category' => 'periodoncia', 'default_price_mxn' => 1800.00],
            ['code' => 'PERIO-C', 'name' => 'Cirugía periodontal', 'category' => 'periodoncia', 'default_price_mxn' => 3500.00],
            ['code' => 'PERIO-M', 'name' => 'Mantenimiento periodontal', 'category' => 'periodoncia', 'default_price_mxn' => 900.00],
            ['code' => 'RX', 'name' => 'Radiografía periapical', 'category' => 'diagnostico', 'default_price_mxn' => 200.00],
            ['code' => 'RX-PANO', 'name' => 'Radiografía panorámica', 'category' => 'diagnostico', 'default_price_mxn' => 900.00],
            ['code' => 'RX-CEF', 'name' => 'Radiografía cefalométrica', 'category' => 'diagnostico', 'default_price_mxn' => 700.00],
            ['code' => 'TAC', 'name' => 'Tomografía (CBCT)', 'category' => 'diagnostico', 'default_price_mxn' => 2500.00],
            ['code' => 'CONS', 'name' => 'Consulta de valoración', 'category' => 'diagnostico', 'default_price_mxn' => 400.00],
            ['code' => 'URG', 'name' => 'Urgencia dental', 'category' => 'urgencias', 'default_price_mxn' => 700.00],
            ['code' => 'ANEST', 'name' => 'Anestesia local', 'category' => 'cirugia', 'default_price_mxn' => 150.00],
            ['code' => 'GUM', 'name' => 'Encilado (curetaje)', 'category' => 'periodoncia', 'default_price_mxn' => 600.00],
        ];

        foreach ($procedures as $procedure) {
            Procedure::firstOrCreate(
                ['name' => $procedure['name']],
                [
                    'id' => Str::uuid()->toString(),
                    'code' => $procedure['code'],
                    'category' => $procedure['category'],
                    'default_price_mxn' => $procedure['default_price_mxn'],
                    'tooth_status_result' => $procedure['tooth_status_result'] ?? null,
                    'is_active' => true,
                ]
            );
        }
    }

    private function seedClinicalNoteTemplates(): void
    {
        $templates = [
            [
                'name' => 'Examen general',
                'specialty' => 'General',
                'content' => [
                    'subject' => 'Motivo de consulta: {{motivo}}',
                    'objective' => 'Inspección clínica y evaluación general.',
                    'assessment' => 'Diagnóstico: {{diagnostico}}',
                    'plan' => 'Plan de tratamiento: {{plan}}',
                ],
            ],
            [
                'name' => 'Endodoncia',
                'specialty' => 'Endodoncia',
                'content' => [
                    'subject' => 'Diente {{diente}} con molestia.',
                    'objective' => 'Evaluación radiográfica y pruebas de vitalidad.',
                    'assessment' => '{{diagnostico}}',
                    'plan' => 'Tratamiento de conducto en {{diente}}.',
                ],
            ],
            [
                'name' => 'Ortodoncia',
                'specialty' => 'Ortodoncia',
                'content' => [
                    'subject' => 'Consulta de ortodoncia.',
                    'objective' => 'Análisis facial y oclusal.',
                    'assessment' => '{{diagnostico}}',
                    'plan' => 'Plan ortodóntico: {{plan}}',
                ],
            ],
            [
                'name' => 'Cirugía',
                'specialty' => 'Cirugía oral',
                'content' => [
                    'subject' => 'Paciente programado para cirugía.',
                    'objective' => 'Evaluación preoperatoria.',
                    'assessment' => '{{diagnostico}}',
                    'plan' => 'Procedimiento: {{procedimiento}}',
                ],
            ],
        ];

        foreach ($templates as $template) {
            ClinicalNoteTemplate::firstOrCreate(
                ['name' => $template['name']],
                [
                    'id' => Str::uuid()->toString(),
                    'specialty' => $template['specialty'],
                    'content' => $template['content'],
                    'is_default' => true,
                    'is_active' => true,
                ]
            );
        }
    }

    private function seedNotificationTemplates(): void
    {
        NotificationTemplate::firstOrCreate(
            ['name' => 'prescription_ready', 'channel' => 'email'],
            [
                'id' => Str::uuid()->toString(),
                'subject' => 'Receta lista · {{clinic_name}}',
                'body' => "Estimado(a) {{patient_name}}:\n\nSu receta (folio {{folio}}) está disponible. "
                    ."Puede descargarla desde el portal del paciente.\n\n{{clinic_name}}",
                'is_active' => true,
            ]
        );
    }

    private function seedExamplePatients(): void
    {
        $branch = Branch::first();

        $patients = [
            [
                'first_name' => 'María',
                'last_name' => 'García López',
                'email' => 'maria.garcia@example.com',
                'phone' => '5551234567',
                'curp' => 'GALM850101MDFRPL09',
                'birth_date' => '1985-01-01',
                'gender' => 'F',
            ],
            [
                'first_name' => 'José',
                'last_name' => 'Martínez Ruiz',
                'email' => 'jose.martinez@example.com',
                'phone' => '5552345678',
                'curp' => 'MARJ780512HDFRZS04',
                'birth_date' => '1978-05-12',
                'gender' => 'M',
            ],
            [
                'first_name' => 'Ana',
                'last_name' => 'Hernández Torres',
                'email' => 'ana.hernandez@example.com',
                'phone' => '5553456789',
                'curp' => 'HETA920830MDFRRN06',
                'birth_date' => '1992-08-30',
                'gender' => 'F',
            ],
            [
                'first_name' => 'Carlos',
                'last_name' => 'Sánchez Mendoza',
                'email' => 'carlos.sanchez@example.com',
                'phone' => '5554567890',
                'curp' => 'SAMC650710HDFNRL03',
                'birth_date' => '1965-07-10',
                'gender' => 'M',
            ],
            [
                'first_name' => 'Patricia',
                'last_name' => 'Ramírez Núñez',
                'email' => 'patricia.ramirez@example.com',
                'phone' => '5555678901',
                'curp' => 'RANP030120MDFMRT02',
                'birth_date' => '2003-01-20',
                'gender' => 'F',
            ],
        ];

        foreach ($patients as $patient) {
            Patient::firstOrCreate(
                ['curp' => $patient['curp']],
                [
                    'id' => Str::uuid()->toString(),
                    'branch_id' => $branch?->id,
                    'first_name' => $patient['first_name'],
                    'last_name' => $patient['last_name'],
                    'email' => $patient['email'],
                    'phone' => $patient['phone'],
                    'birth_date' => $patient['birth_date'],
                    'gender' => $patient['gender'],
                    'medical_conditions' => [],
                    'allergies' => [],
                    'medications' => [],
                    'tags' => [],
                    'status' => 'active',
                ]
            );
        }
    }

    private function seedPatientPortalUser(): void
    {
        $patient = Patient::where('email', 'maria.garcia@example.com')->first();

        if ($patient === null) {
            return;
        }

        $portalUser = User::where('email', 'paciente@clinic.test')->first();

        if ($portalUser === null) {
            $portalUser = User::create([
                'id' => Str::uuid()->toString(),
                'branch_id' => $patient->branch_id,
                'name' => "{$patient->first_name} {$patient->last_name}",
                'email' => 'paciente@clinic.test',
                'password' => Hash::make('password'),
                'role' => 'patient',
                'patient_id' => $patient->id,
                'is_active' => true,
            ]);
        }

        $portalUser->assignRole('patient');
    }
}
