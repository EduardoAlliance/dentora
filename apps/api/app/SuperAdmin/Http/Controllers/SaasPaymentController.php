<?php

declare(strict_types=1);

namespace App\SuperAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\SaasPayment;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SaasPaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $query = SaasPayment::with('tenant:id,name')
            ->orderByDesc('created_at');

        // Filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', $request->tenant_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('uuid', 'like', "%{$search}%")
                    ->orWhereHas('tenant', fn ($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }

        $payments = $query->paginate(25)->withQueryString();

        return Inertia::render('SaasPayments/Index', [
            'payments' => $payments,
            'filters' => $request->only(['status', 'tenant_id', 'date_from', 'date_to', 'search']),
            'tenants' => Tenant::query()->get(['id', 'name']),
            'statuses' => [
                SaasPayment::STATUS_PENDING => 'Pendiente',
                SaasPayment::STATUS_PAID => 'Pagado',
                SaasPayment::STATUS_OVERDUE => 'Vencido',
                SaasPayment::STATUS_FAILED => 'Fallido',
                SaasPayment::STATUS_CANCELLED => 'Cancelado',
            ],
        ]);
    }
}