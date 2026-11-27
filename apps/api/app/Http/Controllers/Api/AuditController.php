<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecordAccessLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OwenIt\Auditing\Models\Audit;

/**
 * Bitácora de auditoría (solo clinic_admin vía middleware roles.manage).
 * Expone los cambios de modelo (tabla `audits`) y el registro de accesos.
 */
class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Audit::query()->with('user');

        if ($request->filled('auditable_type')) {
            $query->where('auditable_type', $request->string('auditable_type'));
        }

        if ($request->filled('auditable_id')) {
            $query->where('auditable_id', $request->string('auditable_id'));
        }

        if ($request->filled('event')) {
            $query->where('event', $request->string('event'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->string('user_id'));
        }

        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->string('from') . ' 00:00:00');
        }

        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->string('to') . ' 23:59:59');
        }

        $logs = $query->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 25))
            ->through(function (Audit $audit) {
                return [
                    'id' => $audit->id,
                    'user_id' => $audit->user_id,
                    'user_name' => $audit->user?->name,
                    'event' => $audit->event,
                    'auditable_type' => $audit->auditable_type,
                    'auditable_id' => $audit->auditable_id,
                    'old_values' => $audit->old_values,
                    'new_values' => $audit->new_values,
                    'url' => $audit->url,
                    'ip_address' => $audit->ip_address,
                    'created_at' => $audit->created_at,
                ];
            });

        return response()->json($logs);
    }

    public function accessLogs(Request $request): JsonResponse
    {
        $query = RecordAccessLog::query()->with(['patient', 'user']);

        if ($request->filled('patient_id')) {
            $query->where('patient_id', $request->string('patient_id'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->string('user_id'));
        }

        if ($request->filled('via')) {
            $query->where('via', $request->string('via'));
        }

        if ($request->filled('from')) {
            $query->where('accessed_at', '>=', $request->string('from') . ' 00:00:00');
        }

        if ($request->filled('to')) {
            $query->where('accessed_at', '<=', $request->string('to') . ' 23:59:59');
        }

        $logs = $query->orderByDesc('accessed_at')
            ->paginate($request->integer('per_page', 25))
            ->through(function (RecordAccessLog $log) {
                return [
                    'id' => $log->id,
                    'patient_id' => $log->patient_id,
                    'patient_name' => $log->patient?->name,
                    'user_id' => $log->user_id,
                    'user_name' => $log->user?->name,
                    'via' => $log->via,
                    'ip_address' => $log->ip_address,
                    'accessed_at' => $log->accessed_at,
                ];
            });

        return response()->json($logs);
    }
}
