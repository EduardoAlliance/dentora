<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Consultas de suscripciones (panel central, solo lectura en esta fase).
 */
class SubscriptionService
{
    public function index(array $filters): LengthAwarePaginator
    {
        return Subscription::query()
            ->with(['tenant:id,name', 'plan:id,name,price_mxn'])
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['plan']), fn ($q) => $q->where('plan_id', $filters['plan']))
            ->latest()
            ->paginate(15)
            ->withQueryString();
    }
}