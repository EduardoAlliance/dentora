<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ProcessIncomingMessageJob;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicalNote;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\Treatment;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Services\Saas\MercadoPagoService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\UsesDisposableTenantDatabases;
use Tests\TestCase;

final class TenantIsolationTest extends TestCase
{
    use UsesDisposableTenantDatabases;

    private const PASSWORD = 'dental-integration-test';

    public function test_central_and_clinics_use_their_own_databases_across_http_requests(): void
    {
        $this->setUpDisposableTenantDatabases();
        $clinicA = $this->clinicFixture('clinic-a');
        $clinicB = $this->clinicFixture('clinic-b');
        config([
            'tenancy.internal_api_host' => 'api.dental-suite.test',
            'tenancy.internal_api_secret' => 'test-service-secret',
            'tenancy.domain_suffix' => 'dental-suite.test',
        ]);

        $admin = SuperAdmin::create([
            'name' => 'Central test admin',
            'email' => 'admin@example.test',
            'password' => self::PASSWORD,
            'is_active' => true,
        ]);
        $central = 'https://central.dental-suite.test';
        $credentials = ['email' => $admin->email, 'password' => self::PASSWORD];

        $this->post($central.'/login', $credentials)->assertRedirect('/dashboard');
        $this->post($central.'/logout')->assertRedirect('/login');

        $tokenA = $this->loginToClinic($clinicA['url']);
        $this->getFromClinic($clinicA['url'], '/api/patients', $tokenA)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $clinicA['patient_id']);
        $this->getFromClinic($clinicA['url'], '/api/inventory-items', $tokenA)->assertOk();

        $internal = 'https://api.dental-suite.test/api/tenant/info';
        $this->getJson($internal, ['X-Tenant' => 'clinic-a'])->assertForbidden();
        $serviceHeaders = ['X-Tenant-Service-Token' => 'test-service-secret'];
        $this->getJson($internal, $serviceHeaders + ['X-Tenant' => 'clinic-a'])
            ->assertOk()->assertJsonPath('data.id', 'clinic-a');
        $this->getJson($internal, $serviceHeaders + ['X-Tenant' => 'www'])->assertNotFound();
        $this->getJson($internal.'?tenant=clinic-a', $serviceHeaders)->assertNotFound();
        $this->getJson($clinicA['url'].'/api/tenant/info', ['X-Tenant' => 'clinic-b'])
            ->assertOk()->assertJsonPath('data.id', 'clinic-a');
        $this->getJson($central.'/api/tenant/info', $serviceHeaders + ['X-Tenant' => 'clinic-a'])
            ->assertNotFound();

        $this->getFromClinic('https://unknown.dental-suite.test', '/api/tenant/info', $tokenA)
            ->assertNotFound();

        $this->getFromClinic($clinicB['url'], '/api/auth/me', $tokenA)->assertUnauthorized();

        $tokenB = $this->loginToClinic($clinicB['url']);
        $this->getFromClinic($clinicB['url'], '/api/inventory-items', $tokenB)->assertForbidden();
        $this->getFromClinic($clinicB['url'], '/api/patients/'.$clinicA['patient_id'], $tokenB)
            ->assertNotFound();
        $this->assertFalse(tenancy()->initialized);
        $this->assertSame('central', DB::getDefaultConnection());

        $this->getFromClinic($clinicB['url'], '/api/patients', $tokenB)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $clinicB['patient_id']);

        [$portalToken, $receptionToken, $adminToken, $adminId, $noteId] = Tenant::findOrFail('clinic-a')->run(function () use ($clinicA): array {
            $patient = User::create([
                'name' => 'Portal test user',
                'email' => 'patient@example.test',
                'password' => self::PASSWORD,
                'role' => 'patient',
                'patient_id' => $clinicA['patient_id'],
            ]);
            $reception = User::where('role', 'receptionist')->firstOrFail();
            $admin = User::create([
                'name' => 'Clinic admin',
                'email' => 'clinic-admin@example.test',
                'password' => self::PASSWORD,
                'role' => 'clinic_admin',
            ]);
            $note = ClinicalNote::create([
                'patient_id' => $clinicA['patient_id'],
                'dentist_id' => User::where('role', 'dentist')->firstOrFail()->id,
                'subject' => 'Test author',
            ]);

            return [
                $patient->createToken('test')->plainTextToken,
                $reception->createToken('test')->plainTextToken,
                $admin->createToken('test')->plainTextToken,
                $admin->id,
                $note->id,
            ];
        });

        $this->getFromClinic($clinicA['url'], '/api/patient/profile', $portalToken)
            ->assertOk()->assertJsonPath('data.id', $clinicA['patient_id']);
        $this->getFromClinic($clinicA['url'], '/api/users', $receptionToken)->assertForbidden();
        $this->getFromClinic($clinicA['url'], '/api/users/dentists', $receptionToken)->assertOk();
        $this->getFromClinic($clinicA['url'], '/api/patient/dentists', $portalToken)
            ->assertOk()->assertJsonMissingPath('data.0.email');
        $this->getFromClinic($clinicA['url'], '/api/clinical-notes/'.$noteId, $portalToken)->assertForbidden();
        $this->getFromClinic($clinicA['url'], '/api/patient/profile', $tokenA)->assertForbidden();
        $this->getFromClinic($clinicA['url'], '/api/clinical-notes/'.$noteId, $receptionToken)->assertForbidden();
        $this->getFromClinic($clinicA['url'], '/api/clinical-notes/'.$noteId, $tokenA)->assertOk();
        $this->assertValuationPayment($clinicA, $clinicB, $receptionToken, $portalToken, $noteId);
        $this->resetRequestAuthentication();
        $this->postJson($clinicA['url'].'/api/clinical-notes/'.$noteId.'/sign', [], ['Authorization' => 'Bearer '.$adminToken])
            ->assertForbidden();
        $this->resetRequestAuthentication();
        $this->patchJson($clinicA['url'].'/api/users/'.$adminId, ['is_active' => false], ['Authorization' => 'Bearer '.$adminToken])
            ->assertUnprocessable();

        [$previousVisit, $newVisit, $consultationVisit, $procedureVisit, $dentistId] = Tenant::findOrFail('clinic-a')->run(function () use ($noteId): array {
            $previous = Appointment::firstOrFail();
            ClinicalNote::findOrFail($noteId)->update(['appointment_id' => $previous->id]);
            $upcoming = $previous->replicate();
            $upcoming->start_at = $previous->start_at->copy()->addDay();
            $upcoming->end_at = $previous->end_at->copy()->addDay();
            $upcoming->save();

            $consultation = $upcoming->replicate();
            $consultation->start_at = $upcoming->start_at->copy()->addDay();
            $consultation->end_at = $upcoming->end_at->copy()->addDay();
            $consultation->save();

            $procedure = $consultation->replicate();
            $procedure->start_at = $consultation->start_at->copy()->addDay();
            $procedure->end_at = $consultation->end_at->copy()->addDay();
            $procedure->save();

            return [$previous->id, $upcoming->id, $consultation->id, $procedure->id, $previous->dentist_id];
        });
        $visit = ['patient_id' => $clinicA['patient_id'], 'dentist_id' => $dentistId, 'appointment_id' => $newVisit];
        $draftsPath = $clinicA['url'].'/api/treatments/drafts';
        $recordPath = $clinicA['url'].'/api/treatments';
        $dentistHeaders = ['Authorization' => 'Bearer '.$tokenA];
        $notesPath = $clinicA['url'].'/api/clinical-notes';
        $assessment = ['patient_id' => $clinicA['patient_id'], 'subject' => 'Valoración', 'assessment' => 'Seguimiento clínico.'];
        $assessmentWithVisit = $assessment + ['appointment_id' => $consultationVisit, 'dentist_id' => $dentistId];
        $this->resetRequestAuthentication();
        $this->postJson($notesPath, array_replace($assessmentWithVisit, ['dentist_id' => $adminId]), ['Authorization' => 'Bearer '.$adminToken])
            ->assertUnprocessable()->assertJsonValidationErrors('appointment_id');
        $this->resetRequestAuthentication();
        $assessmentId = $this->postJson($notesPath, $assessmentWithVisit, $dentistHeaders)->assertCreated()
            ->assertJsonPath('data.appointment.id', $consultationVisit)->assertJsonCount(0, 'data.treatments')->json('data.id');
        $this->resetRequestAuthentication();
        $this->postJson($notesPath, $assessmentWithVisit, $dentistHeaders)->assertUnprocessable()->assertJsonValidationErrors('appointment_id');
        $appointmentStatusPath = $clinicA['url'].'/api/appointments/'.$consultationVisit.'/status';
        $finishVisit = ['status' => 'completed', 'finish_visit' => true];
        $this->resetRequestAuthentication();
        $this->postJson($appointmentStatusPath, $finishVisit, $dentistHeaders)->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->resetRequestAuthentication();
        $this->postJson($notesPath.'/'.$assessmentId.'/sign', [], $dentistHeaders)->assertOk()->assertJsonPath('data.is_locked', true);
        $appointmentsPath = '/api/appointments?'.http_build_query(['from' => now()->subDay()->toISOString(), 'to' => now()->addDays(7)->toISOString()]);
        $this->getFromClinic($clinicA['url'], $appointmentsPath, $tokenA)->assertOk()->assertJsonFragment(['visit_note' => ['id' => $assessmentId, 'is_locked' => true]]);
        $this->getFromClinic($clinicA['url'], $appointmentsPath, $receptionToken)->assertOk()->assertJsonMissingPath('data.0.visit_note');
        $this->resetRequestAuthentication();
        $this->postJson($appointmentStatusPath, $finishVisit, $dentistHeaders)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->getFromClinic($clinicA['url'], '/api/clinical-notes?'.http_build_query(['appointment_id' => $consultationVisit]), $tokenA)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $assessmentId);
        $this->resetRequestAuthentication();
        $walkInId = $this->postJson($notesPath, $assessment, $dentistHeaders)->assertCreated()
            ->assertJsonPath('data.appointment', null)->assertJsonPath('data.dentist.id', $dentistId)
            ->assertJsonCount(0, 'data.treatments')->json('data.id');
        $this->resetRequestAuthentication();
        $this->postJson($notesPath.'/'.$walkInId.'/sign', [], $dentistHeaders)->assertOk()->assertJsonPath('data.is_locked', true);
        $this->getFromClinic($clinicA['url'], '/api/treatments/drafts?'.http_build_query($visit), $tokenA)
            ->assertOk()->assertJsonCount(0, 'data');
        $this->resetRequestAuthentication();
        $draftId = $this->postJson($draftsPath, $visit, $dentistHeaders)->assertOk()->json('data.id');
        $this->assertNotSame($noteId, $draftId);
        $this->resetRequestAuthentication();
        $this->postJson($draftsPath, $visit, $dentistHeaders)->assertOk()->assertJsonPath('data.id', $draftId);
        $clinic = Tenant::findOrFail('clinic-a');
        $materialId = $clinic->run(fn () => InventoryItem::firstOrFail()->id);
        $procedureVisitPayload = array_replace($visit, ['appointment_id' => $procedureVisit, 'name' => 'Procedimiento automático']);
        $this->resetRequestAuthentication();
        $failedRegistration = $this->postJson($recordPath, $procedureVisitPayload + ['consumptions' => [['inventory_item_id' => $materialId, 'quantity' => 99]]], $dentistHeaders);
        $failedRegistration->assertUnprocessable()->assertJsonValidationErrors('inventory_shortage');
        $this->assertFalse($clinic->run(fn () => ClinicalNote::where('appointment_id', $procedureVisit)->exists()));
        $this->resetRequestAuthentication();
        $resolvedNoteId = $this->postJson($recordPath, $procedureVisitPayload, $dentistHeaders)->assertCreated()
            ->assertJsonPath('data.appointment_id', $procedureVisit)->json('data.clinical_note_id');
        $this->resetRequestAuthentication();
        $this->postJson($recordPath, array_replace($procedureVisitPayload, ['name' => 'Segundo procedimiento']), $dentistHeaders)
            ->assertCreated()->assertJsonPath('data.clinical_note_id', $resolvedNoteId);
        $this->assertNotSame($draftId, $resolvedNoteId);
        $payload = $visit + [
            'name' => 'Procedimiento de prueba',
            'clinical_note_id' => $draftId,
            'consumptions' => [['inventory_item_id' => $materialId, 'quantity' => 2]],
        ];
        $this->resetRequestAuthentication();
        $this->postJson($recordPath, array_replace($payload, ['appointment_id' => $previousVisit]), $dentistHeaders)->assertUnprocessable();
        $this->resetRequestAuthentication();
        $recorded = $this->postJson($recordPath, $payload, $dentistHeaders)->assertCreated()
            ->assertJsonPath('data.clinical_note_id', $draftId)->assertJsonPath('data.appointment_id', $newVisit);
        $treatmentId = $recorded->json('data.id');
        $materialSnapshot = fn () => $clinic->run(function () use ($materialId): array {
            $material = InventoryItem::findOrFail($materialId);

            return [$material->stock_quantity, $material->movements()->orderBy('id')->pluck('id')->all()];
        });
        $inventoryBefore = $materialSnapshot();
        $this->assertSame(8, $inventoryBefore[0]);
        $this->assertCount(1, $inventoryBefore[1]);

        $notePath = $clinicA['url'].'/api/clinical-notes/'.$draftId;
        $updatedText = ['subject' => 'Valoración actualizada', 'notes' => 'Indicaciones de seguimiento.'];
        $this->resetRequestAuthentication();
        $this->patchJson($notePath, $updatedText, $dentistHeaders)->assertOk()
            ->assertJsonPath('data.subject', $updatedText['subject'])
            ->assertJsonPath('data.notes', $updatedText['notes'])
            ->assertJsonCount(1, 'data.treatments')
            ->assertJsonPath('data.treatments.0.id', $treatmentId)
            ->assertJsonPath('data.treatments.0.consumptions.0.inventory_item_id', $materialId)
            ->assertJsonPath('data.treatments.0.consumptions.0.quantity', 2);
        $this->assertSame($inventoryBefore, $materialSnapshot());
        $this->resetRequestAuthentication();
        $this->postJson($clinicB['url'].'/api/treatments', [
            'patient_id' => $clinicB['patient_id'], 'clinical_note_id' => $draftId, 'name' => 'Otro tenant',
        ], ['Authorization' => 'Bearer '.$tokenB])->assertNotFound();
        $clinic->run(function () use ($noteId, $draftId): void {
            $this->assertSame(0, ClinicalNote::findOrFail($noteId)->treatments()->count());
            $draft = ClinicalNote::findOrFail($draftId);
            $this->assertSame(1, $draft->treatments()->count());
        });
        $this->resetRequestAuthentication();
        $this->postJson($notePath.'/sign', [], $dentistHeaders)->assertOk()->assertJsonPath('data.is_locked', true);
        $this->resetRequestAuthentication();
        $this->patchJson($notePath, ['subject' => 'Cambio después de firmar'], $dentistHeaders)
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->getFromClinic($clinicA['url'], '/api/clinical-notes/'.$draftId, $tokenA)->assertOk()
            ->assertJsonPath('data.subject', $updatedText['subject'])->assertJsonPath('data.treatments.0.id', $treatmentId);
        $this->assertSame($inventoryBefore, $materialSnapshot());
        $this->resetRequestAuthentication();
        $this->postJson($recordPath, $payload, $dentistHeaders)->assertConflict();

        $walkIn = ['patient_id' => $clinicA['patient_id'], 'dentist_id' => $dentistId];
        $this->resetRequestAuthentication();
        $walkInDraft = $this->postJson($draftsPath, $walkIn, $dentistHeaders)
            ->assertOk()->assertJsonPath('data.subject', 'Consulta sin cita')->json('data.id');
        $this->resetRequestAuthentication();
        $this->postJson($recordPath, $walkIn + ['name' => 'Consulta espontánea'], $dentistHeaders)
            ->assertCreated()->assertJsonPath('data.appointment_id', null)->assertJsonPath('data.clinical_note_id', $walkInDraft);

        Tenant::findOrFail('clinic-a')->run(function () use ($noteId): void {
            ClinicalNote::findOrFail($noteId)->replicate()->save();
        });
        $previous = array_replace($visit, ['appointment_id' => $previousVisit]);
        $this->getFromClinic($clinicA['url'], '/api/treatments/drafts?'.http_build_query($previous), $tokenA)
            ->assertOk()->assertJsonCount(2, 'data');
        $this->resetRequestAuthentication();
        $this->postJson($draftsPath, $previous, $dentistHeaders)->assertConflict();
        $this->resetRequestAuthentication();
        $this->postJson($recordPath, $previous + ['name' => 'Procedimiento en borrador elegido'], $dentistHeaders)
            ->assertConflict()->assertJsonCount(2, 'drafts');
        $this->resetRequestAuthentication();
        $this->postJson($recordPath, $previous + ['name' => 'Procedimiento en borrador elegido', 'clinical_note_id' => $noteId], $dentistHeaders)
            ->assertCreated()->assertJsonPath('data.clinical_note_id', $noteId);

        [$acceptedPlanId, $occlusalId, $distalId, $draftItemId, $foreignItemId] = $clinic->run(function () use ($clinicA, $dentistId): array {
            $plan = TreatmentPlan::create([
                'title' => 'Presupuesto de prueba', 'patient_id' => $clinicA['patient_id'],
                'dentist_id' => $dentistId, 'status' => TreatmentPlan::STATUS_ACCEPTED,
            ]);
            $item = [
                'patient_id' => $plan->patient_id, 'procedure_id' => Procedure::firstOrFail()->id,
                'name' => 'Restauración', 'tooth_number' => '16', 'status' => Treatment::STATUS_PLANNED,
            ];
            $occlusal = $plan->treatments()->create($item + ['surface' => 'O', 'price_mxn' => 375]);
            $distal = $plan->treatments()->create($item + ['surface' => 'D', 'price_mxn' => 610]);

            $draftPlan = $plan->replicate();
            $draftPlan->status = TreatmentPlan::STATUS_DRAFT;
            $draftPlan->save();
            $draftItem = $draftPlan->treatments()->create($item);

            $other = Patient::create(['first_name' => 'Otro', 'last_name' => 'Paciente']);
            $foreignPlan = $plan->replicate();
            $foreignPlan->patient_id = $other->id;
            $foreignPlan->save();
            $foreignItem = $foreignPlan->treatments()->create(array_replace($item, ['patient_id' => $other->id]));

            return [$plan->id, $occlusal->id, $distal->id, $draftItem->id, $foreignItem->id];
        });
        $planVisit = array_replace($visit, ['appointment_id' => $procedureVisit]);
        foreach ([$draftItemId, $foreignItemId] as $invalidItemId) {
            $this->resetRequestAuthentication();
            $this->postJson($recordPath, $planVisit + ['plan_item_id' => $invalidItemId], $dentistHeaders)
                ->assertUnprocessable()->assertJsonValidationErrors('plan_item_id');
        }

        $this->resetRequestAuthentication();
        $this->postJson($recordPath, $planVisit + ['plan_item_id' => $distalId, 'tooth_number' => '18', 'surface' => 'O', 'price_mxn' => 100], $dentistHeaders)
            ->assertOk()->assertJsonPath('data.id', $distalId)->assertJsonPath('data.matched_plan_id', $acceptedPlanId)
            ->assertJsonPath('data.tooth_number', '16')->assertJsonPath('data.surface', 'D')->assertJsonPath('data.price_mxn', '610.00');
        $this->assertSame(Treatment::STATUS_PLANNED, $clinic->run(fn () => Treatment::findOrFail($occlusalId)->status));

        $this->resetRequestAuthentication();
        $this->postJson($recordPath, $planVisit + ['plan_item_id' => $distalId], $dentistHeaders)
            ->assertUnprocessable()->assertJsonValidationErrors('plan_item_id');

        $this->resetRequestAuthentication();
        $this->postJson($recordPath, $planVisit + ['plan_item_id' => $occlusalId], $dentistHeaders)
            ->assertOk()->assertJsonPath('data.id', $occlusalId)->assertJsonPath('data.surface', 'O')->assertJsonPath('data.price_mxn', '375.00');
        $this->assertSame(TreatmentPlan::STATUS_COMPLETED, $clinic->run(fn () => TreatmentPlan::findOrFail($acceptedPlanId)->status));

        $this->assertTreatmentBatch($clinicA, $tokenA, $adminToken, $receptionToken);

        Tenant::findOrFail('clinic-a')->run(function (): void {
            Permission::findByName('clinical.view', 'web')->delete();
        });
        $this->getFromClinic($clinicA['url'], '/api/clinical-notes/'.$noteId, $tokenA)->assertForbidden();

        $this->resetRequestAuthentication();
        $this->travel(1)->minutes();
        $this->post($central.'/login', $credentials)->assertRedirect('/dashboard');
        $this->assertSame(now()->toDateTimeString(), $admin->refresh()->last_login_at->toDateTimeString());
        $this->travelBack();

        $failNextMessageQuery = true;
        DB::listen(function ($query) use (&$failNextMessageQuery): void {
            if ($failNextMessageQuery && str_contains($query->sql, 'incoming_messages')) {
                $failNextMessageQuery = false;
                throw new RuntimeException('Test message processing failure');
            }
        });

        try {
            (new ProcessIncomingMessageJob((string) Str::uuid(), 'clinic-a'))->handle();
            $this->fail('The simulated worker failure did not run.');
        } catch (RuntimeException $error) {
            $this->assertSame('Test message processing failure', $error->getMessage());
        }

        $this->assertFalse(tenancy()->initialized);
        $this->assertSame('central', DB::getDefaultConnection());

        foreach (['missing-clinic', 'clinic-b'] as $tenantId) {
            (new ProcessIncomingMessageJob((string) Str::uuid(), $tenantId))->handle();
            $this->assertFalse(tenancy()->initialized);
            $this->assertSame('central', DB::getDefaultConnection());
        }

        $clinic = Tenant::findOrFail('clinic-a');
        $clinic->update(['status' => 'suspended']);
        $this->getFromClinic($clinicA['url'], '/api/auth/me', $adminToken)->assertForbidden();
        $this->getFromClinic($clinicA['url'], '/api/saas-billing', $adminToken)->assertForbidden();
        app(MercadoPagoService::class)->syncTenantAccessStatus($clinic->id);
        $this->assertSame('suspended', $clinic->refresh()->status);

        $clinic->update(['status' => 'inactive']);
        $this->getFromClinic($clinicA['url'], '/api/auth/me', $adminToken)
            ->assertOk()->assertJsonPath('data.tenant_access', 'billing');
        $this->getFromClinic($clinicA['url'], '/api/saas-billing', $adminToken)->assertOk();
        $this->getFromClinic($clinicA['url'], '/api/patients', $adminToken)->assertForbidden();
        $this->getFromClinic($clinicA['url'], '/api/saas-billing', $tokenA)->assertForbidden();
        app(MercadoPagoService::class)->syncTenantAccessStatus($clinic->id);
        $this->assertSame('active', $clinic->refresh()->status);

        $resetToken = $clinic->run(function (): string {
            $dentist = User::where('role', 'dentist')->firstOrFail();

            return Password::broker('users')->createToken($dentist);
        });
        $this->resetRequestAuthentication();
        $this->postJson($clinicA['url'].'/api/auth/reset-password', [
            'email' => 'dentist@example.test',
            'token' => $resetToken,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertOk();
        $this->getFromClinic($clinicA['url'], '/api/auth/me', $tokenA)->assertUnauthorized();

        $legacyToken = $clinic->run(function (): string {
            $reception = User::where('role', 'receptionist')->firstOrFail();
            $token = $reception->createToken('legacy');
            $token->accessToken->forceFill(['created_at' => now()->subHours(9)])->save();
            $this->assertNull($token->accessToken->expires_at);

            return $token->plainTextToken;
        });
        $this->getFromClinic($clinicA['url'], '/api/auth/me', $legacyToken)->assertUnauthorized();
        $clinic->run(function (): void {
            $reception = User::where('role', 'receptionist')->firstOrFail();
            $reception->update(['is_active' => false]);
            $this->assertSame(0, $reception->tokens()->count());
        });
        $this->getFromClinic($clinicA['url'], '/api/auth/me', $receptionToken)->assertUnauthorized();
    }

    /** @return array{url: string, patient_id: string} */
    private function assertTreatmentBatch(array $fixture, string $dentistToken, string $adminToken, string $receptionToken): void
    {
        $clinic = Tenant::findOrFail('clinic-a');
        [$patient, $dentist, $material, $instrument, $foreign, $inactive, $plan, $item] = $clinic->run(function (): array {
            $dentist = User::where('role', 'dentist')->firstOrFail();
            $patient = Patient::create(['first_name' => 'Lote', 'last_name' => 'Prueba', 'branch_id' => $dentist->branch_id]);
            $material = InventoryItem::create([
                'name' => 'Material del lote', 'branch_id' => $dentist->branch_id, 'stock_quantity' => 5, 'unit' => 'pieza',
            ]);
            $instrument = InventoryItem::create([
                'name' => 'Instrumental del lote', 'stock_quantity' => 1, 'consumable' => false,
            ]);
            $otherBranch = Branch::create(['name' => 'Otra sede', 'slug' => 'otra-sede']);
            $foreign = InventoryItem::create(['name' => 'Material de otra sede', 'branch_id' => $otherBranch->id, 'stock_quantity' => 5]);
            $inactive = InventoryItem::create(['name' => 'Material dado de baja', 'stock_quantity' => 5, 'is_active' => false]);
            $plan = TreatmentPlan::create([
                'patient_id' => $patient->id, 'dentist_id' => $dentist->id,
                'title' => 'Presupuesto de lote', 'status' => TreatmentPlan::STATUS_ACCEPTED,
            ]);
            $item = Treatment::create([
                'patient_id' => $patient->id, 'dentist_id' => $dentist->id, 'treatment_plan_id' => $plan->id,
                'name' => 'Partida del lote', 'status' => Treatment::STATUS_PLANNED,
                'tooth_number' => '16', 'surface' => 'distal', 'price_mxn' => 91,
            ]);

            return [$patient, $dentist, $material, $instrument, $foreign, $inactive, $plan, $item];
        });
        $path = $fixture['url'].'/api/treatments/batch';
        $post = function (array $data, string $token) use ($path): TestResponse {
            $this->resetRequestAuthentication();

            return $this->postJson($path, $data, ['Authorization' => 'Bearer '.$token]);
        };
        $state = fn () => $clinic->run(fn () => [
            ClinicalNote::where('patient_id', $patient->id)->count(),
            Treatment::where('patient_id', $patient->id)->where('status', Treatment::STATUS_COMPLETED)->count(),
            InventoryItem::findOrFail($material->id)->stock_quantity,
            InventoryMovement::where('inventory_item_id', $material->id)->count(),
            DB::table('treatment_batch_operations')->count(),
        ]);
        $materialUse = ['inventory_item_id' => $material->id, 'quantity' => 2, 'unit' => 'pieza'];
        $payload = [
            'operation_id' => (string) Str::uuid(), 'patient_id' => $patient->id, 'dentist_id' => $dentist->id,
            'items' => [
                ['client_id' => 'first', 'name' => 'Tratamiento del lote', 'consumptions' => [$materialUse]],
                ['client_id' => 'second', 'plan_item_id' => $item->id, 'consumptions' => [
                    $materialUse, ['inventory_item_id' => $instrument->id, 'quantity' => 1],
                ]],
            ],
        ];
        $post($payload, $receptionToken)->assertForbidden();
        $badPlan = $payload;
        $badPlan['items'][1]['plan_item_id'] = (string) Str::uuid();
        $post($badPlan, $dentistToken)->assertUnprocessable()->assertJsonValidationErrors('plan_item_id');
        $this->assertSame([0, 0, 5, 0, 0], $state());

        $short = $payload;
        $short['items'][1]['consumptions'][0]['quantity'] = 4;
        $post($short, $dentistToken)->assertUnprocessable()->assertJsonValidationErrors('inventory_shortage');
        $wrongUnit = $payload;
        $wrongUnit['items'][1]['consumptions'][0]['unit'] = 'caja';
        $post($wrongUnit, $dentistToken)->assertUnprocessable()->assertJsonValidationErrors('consumptions');
        foreach ([$foreign, $inactive] as $invalid) {
            $badItem = $payload;
            $badItem['items'][1]['consumptions'][0] = ['inventory_item_id' => $invalid->id, 'quantity' => 1];
            $post($badItem, $dentistToken)->assertUnprocessable()->assertJsonValidationErrors('consumptions');
        }
        $this->assertSame([0, 0, 5, 0, 0], $state());

        $response = $post($payload, $dentistToken)->assertCreated()
            ->assertJsonPath('data.treatments.0.client_id', 'first')
            ->assertJsonPath('data.treatments.1.id', $item->id)
            ->assertJsonPath('data.treatments.1.matched_plan_id', $plan->id)
            ->assertJsonPath('data.treatments.1.surface', 'distal')
            ->assertJsonPath('data.treatments.1.consumptions.1.stock_used', 0);
        $result = $response->json('data');
        $this->assertSame($result['clinical_note_id'], $result['treatments'][0]['clinical_note_id']);
        $this->assertSame($result['clinical_note_id'], $result['treatments'][1]['clinical_note_id']);
        $this->assertSame([1, 2, 1, 2, 1], $state());
        $this->assertSame(1, $clinic->run(fn () => InventoryItem::findOrFail($instrument->id)->stock_quantity));
        $this->assertSame(TreatmentPlan::STATUS_COMPLETED, $clinic->run(fn () => TreatmentPlan::findOrFail($plan->id)->status));
        $post(array_reverse($payload, true), $dentistToken)->assertCreated()->assertExactJson(['data' => $result]);
        $post($short, $dentistToken)->assertConflict();
        $this->assertSame([1, 2, 1, 2, 1], $state());

        $incident = [
            'operation_id' => (string) Str::uuid(), 'patient_id' => $patient->id, 'dentist_id' => $dentist->id,
            'clinical_note_id' => $result['clinical_note_id'], 'inventory_shortage_reason' => 'Consumo clínico ya realizado',
            'items' => [['client_id' => 'short', 'name' => 'Procedimiento con faltante', 'consumptions' => [$materialUse]]],
        ];
        $post($incident, $dentistToken)->assertForbidden();
        $recorded = $post($incident, $adminToken)->assertCreated()
            ->assertJsonPath('data.treatments.0.consumptions.0.quantity', 2)
            ->assertJsonPath('data.treatments.0.consumptions.0.stock_used', 1)
            ->json('data.treatments.0.id');
        $this->assertSame([1, 3, 0, 4, 2], $state());
        $movement = $clinic->run(fn () => InventoryMovement::where('inventory_item_id', $material->id)
            ->where('type', InventoryMovement::TYPE_SHORTAGE)->sole());
        $this->assertSame(0, $movement->quantity);
        $this->assertStringContainsString($recorded, $movement->notes);
        $this->assertStringContainsString($incident['inventory_shortage_reason'], $movement->notes);
        $this->assertSame($clinic->run(fn () => User::where('role', 'clinic_admin')->sole()->id), $movement->user_id);
        $this->resetRequestAuthentication();
        $this->deleteJson($fixture['url'].'/api/treatments/'.$recorded, [], ['Authorization' => 'Bearer '.$adminToken])->assertOk();
        $this->assertSame([1, 2, 1, 5, 2], $state());
        $post($incident, $adminToken)->assertCreated()->assertJsonPath('data.treatments.0.id', $recorded);
        $this->assertSame([1, 2, 1, 5, 2], $state());

        $parallel = [
            'operation_id' => (string) Str::uuid(), 'patient_id' => $patient->id, 'dentist_id' => $dentist->id,
            'clinical_note_id' => $result['clinical_note_id'],
            'items' => [['client_id' => 'parallel', 'name' => 'Registro concurrente', 'consumptions' => [
                ['inventory_item_id' => $material->id, 'quantity' => 1],
            ]]],
        ];
        $configuration = config()->getMany([
            'database.default', 'database.connections.central', 'database.connections.dental_test_template',
            'tenancy.database.central_connection', 'tenancy.database.template_tenant_connection',
            'tenancy.database.prefix', 'tenancy.database.suffix', 'tenancy.central_domains',
        ]);
        $submit = static function () use ($path, $parallel, $dentistToken, $configuration): array {
            config($configuration + ['broadcasting.default' => 'null']);
            $request = \Illuminate\Http\Request::create($path, 'POST', server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$dentistToken,
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ], content: json_encode($parallel, JSON_THROW_ON_ERROR));
            $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
            DB::listen(static function ($event): void {
                if (str_starts_with($event->sql, 'insert ignore into `treatment_batch_operations`')) {
                    usleep(500_000);
                }
            });
            $start = microtime(true);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            return [$response->getStatusCode(), json_decode($response->getContent(), true), $start, microtime(true)];
        };
        [$first, $second] = Concurrency::driver('process')->run([$submit, $submit]);
        $this->assertLessThan(min($first[3], $second[3]), max($first[2], $second[2]));
        $this->assertSame(201, $first[0], json_encode($first[1]));
        $this->assertSame(201, $second[0], json_encode($second[1]));
        $this->assertEquals($first[1], $second[1]);
        $this->assertSame([1, 3, 0, 6, 3], $state());
    }

    private function assertValuationPayment(array $clinicA, array $clinicB, string $receptionToken, string $portalToken, string $noteId): void
    {
        $clinic = Tenant::findOrFail('clinic-a');
        $snapshot = fn () => $clinic->run(fn () => [
            ClinicalNote::findOrFail($noteId)->getAttributes(),
            ClinicalNote::count(),
            Appointment::firstOrFail()->getAttributes(),
            Treatment::count(),
            TreatmentPlan::count(),
        ]);
        $clinicalState = $snapshot();
        $path = '/api/cash-closings/valuation';
        $this->getFromClinic($clinicA['url'], $path, $receptionToken)->assertUnprocessable();
        $procedure = $clinic->run(fn () => Procedure::create([
            'code' => 'CONS', 'name' => 'Consulta de valoración', 'default_price_mxn' => 450.50,
        ]));
        $this->getFromClinic($clinicA['url'], $path, $receptionToken)
            ->assertOk()->assertJsonPath('data.amount', 450.50);
        $this->getFromClinic($clinicA['url'], $path, $portalToken)->assertForbidden();

        $payload = [
            'operation_id' => (string) Str::uuid(), 'patient_id' => $clinicA['patient_id'],
            'amount' => 450.50, 'payment_method' => 'card', 'reference' => 'T046',
        ];
        $post = function (array $data, string $token) use ($clinicA, $path): TestResponse {
            $this->resetRequestAuthentication();

            return $this->postJson($clinicA['url'].$path, $data, ['Authorization' => 'Bearer '.$token]);
        };

        $post($payload, $portalToken)->assertForbidden();
        $post(array_replace($payload, ['patient_id' => $clinicB['patient_id']]), $receptionToken)
            ->assertUnprocessable()->assertJsonValidationErrors('patient_id');
        $post(array_replace($payload, ['amount' => 400]), $receptionToken)
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame(0, $clinic->run(fn () => Invoice::count()));

        $receipt = $post($payload, $receptionToken)->assertSuccessful()
            ->assertJsonPath('data.id', $payload['operation_id'])
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.total', '450.50')
            ->assertJsonPath('data.items.0.description', 'Consulta de valoración')
            ->assertJsonPath('data.payments.0.payment_method', 'card');
        $clinic->run(fn () => Procedure::findOrFail($procedure->id)->update(['default_price_mxn' => 500]));
        $post($payload, $receptionToken)->assertOk()
            ->assertJsonPath('data.payments.0.id', $receipt->json('data.payments.0.id'))
            ->assertJsonCount(1, 'data.payments');
        $post(array_replace($payload, ['payment_method' => 'cash']), $receptionToken)->assertConflict();
        $this->getFromClinic($clinicA['url'], '/api/cash-closings/today-preview', $receptionToken)
            ->assertOk()->assertJsonPath('data.totals.card', 450.50)->assertJsonPath('data.payment_count', 1);
        $this->assertSame($clinicalState, $snapshot());
    }

    private function clinicFixture(string $slug): array
    {
        return $this->provisionTestClinic($slug)->run(function () use ($slug): array {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->seed(RolePermissionSeeder::class);
            if ($slug === 'clinic-b') {
                Role::findByName('dentist')->revokePermissionTo('inventory.view');
            }

            $branch = Branch::create(['name' => 'Principal', 'slug' => 'principal']);
            $dentist = User::create([
                'name' => 'Test dentist '.$slug,
                'email' => 'dentist@example.test',
                'password' => self::PASSWORD,
                'role' => 'dentist',
                'branch_id' => $branch->id,
            ]);
            User::create([
                'name' => 'Test receptionist '.$slug,
                'email' => 'reception@example.test',
                'password' => self::PASSWORD,
                'role' => 'receptionist',
                'branch_id' => $branch->id,
            ]);
            $patient = Patient::create([
                'first_name' => 'Patient',
                'last_name' => $slug,
                'branch_id' => $branch->id,
            ]);
            $start = now()->addDay()->setTime(10, 0);
            Appointment::create([
                'patient_id' => $patient->id,
                'dentist_id' => $dentist->id,
                'branch_id' => $branch->id,
                'start_at' => $start,
                'end_at' => $start->copy()->addMinutes(30),
            ]);
            Procedure::create(['name' => 'Test exam', 'code' => 'EXAM']);
            InventoryItem::create([
                'name' => 'Test material',
                'branch_id' => $branch->id,
                'stock_quantity' => 10,
            ]);
            TreatmentPlan::create([
                'title' => 'Test plan',
                'patient_id' => $patient->id,
                'dentist_id' => $dentist->id,
            ]);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return ['url' => 'https://'.$slug.'.dental-suite.test', 'patient_id' => $patient->id];
        });
    }

    private function loginToClinic(string $url): string
    {
        $this->resetRequestAuthentication();

        return $this->postJson($url.'/api/auth/login', [
            'email' => 'dentist@example.test',
            'password' => self::PASSWORD,
        ])->assertOk()->assertJsonStructure(['data' => ['token']])->json('data.token');
    }

    private function getFromClinic(string $url, string $path, string $token): TestResponse
    {
        $this->resetRequestAuthentication();

        return $this->getJson($url.$path, ['Authorization' => 'Bearer '.$token]);
    }

    private function resetRequestAuthentication(): void
    {
        // The in-process test client reuses the Laravel container between requests.
        Auth::forgetGuards();
        Auth::shouldUse('web');
    }
}
