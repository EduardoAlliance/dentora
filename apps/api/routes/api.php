<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\Appointment\AppointmentController;
use App\Http\Controllers\Api\ClinicalNote\ClinicalNoteController;
use App\Http\Controllers\Api\ClinicalNoteTemplate\ClinicalNoteTemplateController;
use App\Http\Controllers\Api\Invoice\InvoiceController;
use App\Http\Controllers\Api\Notification\NotificationController;
use App\Http\Controllers\Api\NotificationTemplate\NotificationTemplateController;
use App\Http\Controllers\Api\PatientPortal\PatientPortalController;
use App\Http\Controllers\Api\Prescription\PrescriptionController;
use App\Http\Controllers\Api\Odontogram\OdontogramController;
use App\Http\Controllers\Api\Patient\PatientController;
use App\Http\Controllers\Api\Patient\PatientAccountController;
use App\Http\Controllers\Api\Patient\PatientSegmentController;
use App\Http\Controllers\Api\Payment\PaymentController;
use App\Http\Controllers\Api\RolePermissionController;
use App\Http\Controllers\Api\CashClosing\CashClosingController;
use App\Http\Controllers\Api\Procedure\ProcedureController;
use App\Http\Controllers\Api\Schedule\ScheduleController;
use App\Http\Controllers\Api\ScheduleBlock\ScheduleBlockController;
use App\Http\Controllers\Api\Setting\SettingController;
use App\Http\Controllers\Api\TreatmentPlan\TreatmentPlanController;
use App\Http\Controllers\Api\Treatment\TreatmentController;
use App\Http\Controllers\Api\User\UserController;
use App\Http\Controllers\Api\WaitingList\WaitingListController;
use App\Http\Controllers\Api\Webhook\WebhookController;
use App\Http\Controllers\Api\Webhook\MercadoPagoWebhookController;
use App\Http\Controllers\Api\WhatsApp\WhatsAppAccountController;
use App\Http\Controllers\Api\WhatsApp\MetaOnboardingController;
use App\Http\Controllers\Api\GoogleCalendar\GoogleCalendarController;
use App\Http\Controllers\Api\AppointmentConfirmationController;
use App\Http\Controllers\Api\Conversation\ConversationController;
use App\Http\Controllers\Api\Branch\BranchController;
use App\Http\Controllers\Api\Inventory\InventoryItemController;
use App\Http\Controllers\Api\SaasBilling\SaasBillingController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Rutas globales (health) + API de autenticación tenant.
|
| Las rutas /api/auth/* requieren tenancy inicializado por subdominio
| ({tenant}.dental-system.test): garantiza que las credenciales se validen
| contra la DB del tenant correcto.
|
*/

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'version' => '1.0.0',
    ]);
});

Route::get('/health/database', function () {
    try {
        DB::connection('central')->getPdo();

        return response()->json(['status' => 'ok', 'database' => 'central']);
    } catch (Throwable $e) {
        return response()->json(['status' => 'error', 'database' => $e->getMessage()], 500);
    }
});

Route::middleware([
    PreventAccessFromCentralDomains::class,
])->prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me'])->middleware('tenant_access:billing');
        Route::post('logout', [AuthController::class, 'logout'])->middleware('tenant_access:logout');
    });
});

Route::middleware([
    PreventAccessFromCentralDomains::class,
])->get('tenant/info', function () {
    $tenant = tenancy()->tenant;

    if (! $tenant) {
        return response()->json(['data' => null, 'message' => 'Tenant no encontrado.'], 404);
    }

    return response()->json([
        'data' => [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'rfc' => $tenant->rfc,
            'status' => $tenant->status,
            'plan' => $tenant->plan,
            'settings' => $tenant->settings ?? [],
        ],
    ]);
});

Route::middleware([
    PreventAccessFromCentralDomains::class,
    'auth:sanctum',
    'tenant_audience:staff',
    'tenant_access:billing',
])->prefix('saas-billing')->group(function () {
    Route::get('/', [SaasBillingController::class, 'index'])->middleware('tenant_permission:saas-billing.manage');
    Route::post('redirect/{paymentKey}', [SaasBillingController::class, 'redirect'])->middleware('tenant_permission:saas-billing.manage');
});

Route::middleware([
    PreventAccessFromCentralDomains::class,
    'auth:sanctum',
    'tenant_audience:staff',
    'tenant_access',
])->prefix('patients')->group(function () {
    Route::get('/', [PatientController::class, 'index'])
        ->middleware('tenant_permission:patients.view');
    Route::post('/', [PatientController::class, 'store'])
        ->middleware('tenant_permission:patients.create');

    Route::get('segments', [PatientSegmentController::class, 'index'])->middleware('tenant_permission:recall.send');
    Route::post('segments/{segment}/campaign', [PatientSegmentController::class, 'campaign'])
        ->middleware('tenant_permission:recall.send');

    Route::get('{patient}', [PatientController::class, 'show'])
        ->middleware('tenant_permission:patients.view');
    Route::match(['put', 'patch'], '{patient}', [PatientController::class, 'update'])
        ->middleware('tenant_permission:patients.edit');
    Route::delete('{patient}', [PatientController::class, 'destroy'])
        ->middleware('tenant_permission:patients.delete');
    Route::post('{patient}/restore', [PatientController::class, 'restore'])
        ->middleware('tenant_permission:patients.edit');
    Route::delete('{patient}/force', [PatientController::class, 'forceDestroy'])
        ->middleware('tenant_permission:patients.delete');
    Route::get('{patient}/account-summary', [TreatmentPlanController::class, 'accountSummary'])
        ->middleware('tenant_permission:invoices.view');
    Route::get('{patient}/account', [PatientAccountController::class, 'account'])
        ->middleware('tenant_permission:invoices.view');
    Route::get('{patient}/account/pdf', [PatientAccountController::class, 'accountPdf'])
        ->middleware('tenant_permission:invoices.view');
});

Route::middleware([
    PreventAccessFromCentralDomains::class,
    'auth:sanctum',
    'tenant_audience:staff',
    'tenant_access',
])->group(function () {
    Route::prefix('appointments')->group(function () {
        Route::get('/', [AppointmentController::class, 'index'])
            ->middleware('tenant_permission:appointments.view');
        Route::post('/', [AppointmentController::class, 'store'])
            ->middleware('tenant_permission:appointments.create');
        Route::get('{appointment}', [AppointmentController::class, 'show'])
            ->middleware('tenant_permission:appointments.view');
        Route::match(['put', 'patch'], '{appointment}', [AppointmentController::class, 'update'])
            ->middleware('tenant_permission:appointments.edit');
        Route::delete('{appointment}', [AppointmentController::class, 'destroy'])
            ->middleware('tenant_permission:appointments.cancel');
        Route::post('{appointment}/status', [AppointmentController::class, 'changeStatus'])
            ->middleware('tenant_permission:appointments.cancel');
    });

    Route::prefix('schedules')->group(function () {
        Route::get('/', [ScheduleController::class, 'index'])->middleware('tenant_permission:appointments.view');
        Route::post('bulk', [ScheduleController::class, 'bulk'])->middleware('tenant_permission:schedules.manage');
        Route::post('/', [ScheduleController::class, 'store'])->middleware('tenant_permission:schedules.manage');
        Route::get('{schedule}', [ScheduleController::class, 'show'])->middleware('tenant_permission:appointments.view');
        Route::match(['put', 'patch'], '{schedule}', [ScheduleController::class, 'update'])->middleware('tenant_permission:schedules.manage');
        Route::delete('{schedule}', [ScheduleController::class, 'destroy'])->middleware('tenant_permission:schedules.manage');
    });

    Route::prefix('schedule-blocks')->group(function () {
        Route::get('/', [ScheduleBlockController::class, 'index'])->middleware('tenant_permission:appointments.view');
        Route::post('/', [ScheduleBlockController::class, 'store'])->middleware('tenant_permission:schedules.manage');
        Route::match(['put', 'patch'], '{block}', [ScheduleBlockController::class, 'update'])->middleware('tenant_permission:schedules.manage');
        Route::delete('{block}', [ScheduleBlockController::class, 'destroy'])->middleware('tenant_permission:schedules.manage');
    });

    Route::get('availability', [AppointmentController::class, 'availability'])->middleware('tenant_permission:appointments.view');

    Route::get('users/dentists', [UserController::class, 'dentists'])->middleware('tenant_permission:appointments.view');

    Route::prefix('users')->middleware('tenant_permission:roles.manage')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::match(['put', 'patch'], '{user}', [UserController::class, 'update']);
    });

    Route::prefix('settings')->middleware('tenant_permission:settings.manage')->group(function () {
        Route::get('/', [SettingController::class, 'show']);
        Route::match(['put', 'patch'], '/', [SettingController::class, 'update']);
        Route::post('logo', [SettingController::class, 'uploadLogo']);
        Route::delete('logo', [SettingController::class, 'destroyLogo']);
    });

    Route::prefix('waiting-list')->group(function () {
        Route::get('/', [WaitingListController::class, 'index'])->middleware('tenant_permission:appointments.view');
        Route::post('/', [WaitingListController::class, 'store'])->middleware('tenant_permission:appointments.edit');
        Route::post('reorder', [WaitingListController::class, 'reorder'])->middleware('tenant_permission:appointments.edit');
        Route::post('{entry}/status', [WaitingListController::class, 'changeStatus'])->middleware('tenant_permission:appointments.edit');
        Route::delete('{entry}', [WaitingListController::class, 'destroy'])->middleware('tenant_permission:appointments.edit');
    });

    Route::prefix('odontograms')->group(function () {
        Route::get('/', [OdontogramController::class, 'index'])->middleware('tenant_permission:clinical.view');
        Route::get('latest', [OdontogramController::class, 'latest'])->middleware('tenant_permission:clinical.view');
        Route::get('current', [OdontogramController::class, 'current'])->middleware('tenant_permission:clinical.view');
        Route::post('/', [OdontogramController::class, 'store'])->middleware('tenant_permission:clinical.write');
        Route::post('tooth-status', [OdontogramController::class, 'updateTooth'])->middleware('tenant_permission:clinical.write');
        Route::post('periodontal', [OdontogramController::class, 'periodontal'])->middleware('tenant_permission:clinical.write');
        Route::get('{odontogram}', [OdontogramController::class, 'show'])->middleware('tenant_permission:clinical.view');
        Route::delete('{odontogram}', [OdontogramController::class, 'destroy'])->middleware('tenant_permission:clinical.write');
    });

    Route::prefix('clinical-notes')->group(function () {
        Route::get('/', [ClinicalNoteController::class, 'index'])->middleware('tenant_permission:clinical.view');
        Route::post('/', [ClinicalNoteController::class, 'store'])->middleware('tenant_permission:clinical.write');
        Route::get('{note}', [ClinicalNoteController::class, 'show'])->middleware('tenant_permission:clinical.view');
        Route::match(['put', 'patch'], '{note}', [ClinicalNoteController::class, 'update'])->middleware('tenant_permission:clinical.write');
        Route::post('{note}/sign', [ClinicalNoteController::class, 'sign'])->middleware('tenant_permission:clinical.sign');
        Route::delete('{note}', [ClinicalNoteController::class, 'destroy'])->middleware('tenant_permission:clinical.write');
    });

    Route::prefix('clinical-note-templates')->group(function () {
        Route::get('/', [ClinicalNoteTemplateController::class, 'index'])->middleware('tenant_permission:clinical.view');
        Route::post('/', [ClinicalNoteTemplateController::class, 'store'])->middleware('tenant_permission:settings.manage');
        Route::get('{template}', [ClinicalNoteTemplateController::class, 'show'])->middleware('tenant_permission:clinical.view');
        Route::match(['put', 'patch'], '{template}', [ClinicalNoteTemplateController::class, 'update'])->middleware('tenant_permission:settings.manage');
        Route::delete('{template}', [ClinicalNoteTemplateController::class, 'destroy'])->middleware('tenant_permission:settings.manage');
    });

    Route::prefix('invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])
            ->middleware('tenant_permission:invoices.view');
        Route::post('/', [InvoiceController::class, 'store'])
            ->middleware('tenant_permission:invoices.create');
        Route::get('{invoice}', [InvoiceController::class, 'show'])
            ->middleware('tenant_permission:invoices.view');
        Route::match(['put', 'patch'], '{invoice}', [InvoiceController::class, 'update'])
            ->middleware('tenant_permission:invoices.create');
        Route::delete('{invoice}', [InvoiceController::class, 'destroy'])
            ->middleware('tenant_permission:invoices.create');
        Route::post('{invoice}/status', [InvoiceController::class, 'changeStatus'])
            ->middleware('tenant_permission:invoices.create');
        Route::post('{invoice}/payments', [InvoiceController::class, 'addPayment'])
            ->middleware('tenant_permission:invoices.pay');
        Route::get('{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])
            ->middleware('tenant_permission:invoices.view');
    });

    Route::prefix('payments')->group(function () {
        Route::get('/', [PaymentController::class, 'index'])->middleware('tenant_permission:invoices.view');
    });

    Route::prefix('treatment-plans')->group(function () {
        Route::get('/', [TreatmentPlanController::class, 'index'])->middleware('tenant_permission:plans.view');
        Route::post('/', [TreatmentPlanController::class, 'store'])->middleware('tenant_permission:plans.manage');
        Route::get('{plan}', [TreatmentPlanController::class, 'show'])->middleware('tenant_permission:plans.view');
        Route::match(['put', 'patch'], '{plan}', [TreatmentPlanController::class, 'update'])->middleware('tenant_permission:plans.manage');
        Route::delete('{plan}', [TreatmentPlanController::class, 'destroy'])->middleware('tenant_permission:plans.manage');
        Route::post('{plan}/status', [TreatmentPlanController::class, 'changeStatus'])->middleware('tenant_permission:plans.manage');
        Route::post('{plan}/propose', [TreatmentPlanController::class, 'propose'])->middleware('tenant_permission:plans.manage');
        Route::post('{plan}/accept', [TreatmentPlanController::class, 'accept'])->middleware('tenant_permission:plans.manage');
        Route::post('{plan}/reject', [TreatmentPlanController::class, 'reject'])->middleware('tenant_permission:plans.manage');
        Route::get('{plan}/pdf', [TreatmentPlanController::class, 'downloadPdf'])->middleware('tenant_permission:plans.view');
    });

    Route::prefix('procedures')->group(function () {
        Route::get('/', [ProcedureController::class, 'index'])->middleware('tenant_permission:catalog.view');
        Route::post('/', [ProcedureController::class, 'store'])
            ->middleware('tenant_permission:catalog.manage');
        Route::match(['put', 'patch'], '{procedure}', [ProcedureController::class, 'update'])
            ->middleware('tenant_permission:catalog.manage');
        Route::delete('{procedure}', [ProcedureController::class, 'destroy'])
            ->middleware('tenant_permission:catalog.manage');
    });

    Route::prefix('prescriptions')->group(function () {
        Route::get('/', [PrescriptionController::class, 'index'])->middleware('tenant_permission:clinical.view');
        Route::post('/', [PrescriptionController::class, 'store'])->middleware('tenant_permission:clinical.write');
        Route::get('{prescription}', [PrescriptionController::class, 'show'])->middleware('tenant_permission:clinical.view');
        Route::match(['put', 'patch'], '{prescription}', [PrescriptionController::class, 'update'])->middleware('tenant_permission:clinical.write');
        Route::delete('{prescription}', [PrescriptionController::class, 'destroy'])->middleware('tenant_permission:clinical.write');
        Route::get('{prescription}/pdf', [PrescriptionController::class, 'downloadPdf'])->middleware('tenant_permission:clinical.view');
    });

    Route::prefix('inventory-items')->group(function () {
        Route::get('/', [InventoryItemController::class, 'index'])
            ->middleware('tenant_permission:inventory.view');
        Route::get('low-stock', [InventoryItemController::class, 'lowStock'])
            ->middleware('tenant_permission:inventory.view');
        Route::post('/', [InventoryItemController::class, 'store'])
            ->middleware('tenant_permission:inventory.manage');
        Route::get('{inventory_item}', [InventoryItemController::class, 'show'])
            ->middleware('tenant_permission:inventory.view');
        Route::match(['put', 'patch'], '{inventory_item}', [InventoryItemController::class, 'update'])
            ->middleware('tenant_permission:inventory.manage');
        Route::delete('{inventory_item}', [InventoryItemController::class, 'destroy'])
            ->middleware('tenant_permission:inventory.manage');
        Route::post('{inventory_item}/adjust', [InventoryItemController::class, 'adjust'])
            ->middleware('tenant_permission:inventory.manage');
    });

    Route::prefix('cash-closings')->group(function () {
        Route::get('valuation', [InvoiceController::class, 'valuation'])
            ->middleware(['tenant_permission:cash.view', 'tenant_permission:invoices.pay', 'tenant_permission:patients.view']);
        Route::post('valuation', [InvoiceController::class, 'payValuation'])
            ->middleware(['tenant_permission:cash.view', 'tenant_permission:invoices.pay', 'tenant_permission:patients.view']);
        Route::get('today-preview', [CashClosingController::class, 'todayPreview'])
            ->middleware('tenant_permission:cash.view');
        Route::get('/', [CashClosingController::class, 'index'])
            ->middleware('tenant_permission:cash.view');
        Route::post('/', [CashClosingController::class, 'store'])
            ->middleware('tenant_permission:cash.close');
    });

    Route::prefix('treatments')->group(function () {
        Route::post('batch', [TreatmentController::class, 'storeBatch'])->middleware('tenant_permission:clinical.write');
        Route::get('drafts', [TreatmentController::class, 'drafts'])->middleware('tenant_permission:clinical.write');
        Route::post('drafts', [TreatmentController::class, 'openDraft'])->middleware('tenant_permission:clinical.write');
        Route::get('/', [TreatmentController::class, 'index'])->middleware('tenant_permission:clinical.view');
        Route::post('/', [TreatmentController::class, 'store'])->middleware('tenant_permission:clinical.write');
        Route::delete('{treatment}', [TreatmentController::class, 'destroy'])->middleware('tenant_permission:clinical.write');
    });

    Route::prefix('notification-templates')->group(function () {
        Route::get('/', [NotificationTemplateController::class, 'index'])->middleware('tenant_permission:settings.manage');
        Route::post('/', [NotificationTemplateController::class, 'store'])->middleware('tenant_permission:settings.manage');
        Route::match(['put', 'patch'], '{template}', [NotificationTemplateController::class, 'update'])->middleware('tenant_permission:settings.manage');
        Route::delete('{template}', [NotificationTemplateController::class, 'destroy'])->middleware('tenant_permission:settings.manage');
    });

    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/', [NotificationController::class, 'store'])->middleware('tenant_permission:notifications.manage');
        Route::post('send', [NotificationController::class, 'send'])->middleware('tenant_permission:notifications.manage');
        Route::get('logs', [NotificationController::class, 'logs'])->middleware('tenant_permission:notifications.manage');
        Route::get('unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('read-all', [NotificationController::class, 'readAll']);
        Route::post('{notification}/read', [NotificationController::class, 'markRead']);
        Route::delete('{notification}', [NotificationController::class, 'destroy']);
    });

    Route::prefix('whatsapp-accounts')->middleware('tenant_permission:whatsapp.manage')->group(function () {
        Route::get('/', [WhatsAppAccountController::class, 'index']);
        Route::post('/', [WhatsAppAccountController::class, 'store']);
        Route::match(['put', 'patch'], '{whatsapp_account}', [WhatsAppAccountController::class, 'update']);
        Route::delete('{whatsapp_account}', [WhatsAppAccountController::class, 'destroy']);
        Route::post('oauth/exchange', [MetaOnboardingController::class, 'exchange']);
    });

        Route::prefix('google-calendar')->middleware('tenant_permission:settings.manage')->group(function () {
            Route::get('status', [GoogleCalendarController::class, 'status']);
            Route::get('auth', [GoogleCalendarController::class, 'auth']);
            Route::delete('disconnect', [GoogleCalendarController::class, 'disconnect']);
        });

        Route::prefix('conversations')->middleware('tenant_permission:conversations.reply')->group(function () {
            Route::get('/', [ConversationController::class, 'index']);
            Route::get('{conversation}', [ConversationController::class, 'show']);
            Route::post('{conversation}/messages', [ConversationController::class, 'send']);
            Route::match(['put', 'patch'], '{conversation}', [ConversationController::class, 'update']);
        });

        Route::prefix('roles')->middleware('tenant_permission:roles.manage')->group(function () {
            Route::get('/', [RolePermissionController::class, 'index']);
            Route::post('{role}/permissions', [RolePermissionController::class, 'sync']);
        });

        Route::prefix('audit-log')->middleware('tenant_permission:roles.manage')->group(function () {
            Route::get('/', [AuditController::class, 'index']);
            Route::get('access', [AuditController::class, 'accessLogs']);
        });

        Route::get('branches', [BranchController::class, 'index'])->middleware('tenant_permission:patients.view');


});

Route::middleware([
    PreventAccessFromCentralDomains::class,
    'auth:sanctum',
    'tenant_audience:patient',
    'tenant_access',
])->prefix('patient')->group(function () {
        Route::get('dentists', [UserController::class, 'dentists']);
        Route::get('profile', [PatientPortalController::class, 'profile']);
        Route::put('profile', [PatientPortalController::class, 'updateProfile']);
        Route::get('dashboard', [PatientPortalController::class, 'dashboard']);

        Route::get('appointments', [PatientPortalController::class, 'appointments']);
        Route::post('appointments', [PatientPortalController::class, 'bookAppointment']);
        Route::get('appointments/availability', [PatientPortalController::class, 'availability']);
        Route::get('appointments/{appointmentId}', [PatientPortalController::class, 'showAppointment']);
        Route::post('appointments/{appointmentId}/cancel', [PatientPortalController::class, 'cancelAppointment']);

        Route::get('clinical-notes', [PatientPortalController::class, 'clinicalNotes']);

        Route::get('invoices', [PatientPortalController::class, 'invoices']);
        Route::get('invoices/{invoiceId}', [PatientPortalController::class, 'showInvoice']);
        Route::get('invoices/{invoiceId}/pdf', [PatientPortalController::class, 'invoicePdf']);
});

Route::match(['get', 'post'], 'webhooks/{channel}', [WebhookController::class, 'handle']);

// MercadoPago webhook (PÚBLICO - sin tenancy, sin auth)
Route::post('webhook/mercadopago', [MercadoPagoWebhookController::class, 'handle']);

Route::get('google/calendar/callback', [GoogleCalendarController::class, 'callback']);

// Reverb (tiempo real): auth de canales privados vía token sanctum.
// El endpoint queda en /api/broadcasting/auth; Echo usará authEndpoint ahí.
Broadcast::routes(['middleware' => ['auth:sanctum', 'tenant_access']]);

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Route::middleware([PreventAccessFromCentralDomains::class])
    ->get('appointments/confirm/{token}', AppointmentConfirmationController::class)
    ->middleware('tenant_access:public');
