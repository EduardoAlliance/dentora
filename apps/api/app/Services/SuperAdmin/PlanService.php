<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * CRUD de planes (panel central). Lógica de límites y catálogo de features.
 */
class PlanService
{
    public const FEATURES = [
        'patients',
        'appointments',
        'waiting_list',
        'odontogram',
        'clinical_notes',
        'treatments',
        'invoices',
        'notifications',
        'inventory',
        'reports',
        'patient_portal',
    ];

    public function index(array $filters): LengthAwarePaginator
    {
        return Plan::query()
            ->when(! empty($filters['search']), fn ($q) => $q->where('name', 'like', "%{$filters['search']}%"))
            ->withCount('subscriptions')
            ->orderBy('price_mxn')
            ->paginate(15)
            ->withQueryString();
    }

    public function store(array $data): Plan
    {
        return Plan::create($this->payload($data));
    }

    public function update(Plan $plan, array $data): Plan
    {
        $plan->update($this->payload($data));

        return $plan;
    }

    /**
     * @return bool true si se eliminó; false si el plan tiene suscripciones activas.
     */
    public function delete(Plan $plan): bool
    {
        if ($plan->subscriptions()->exists()) {
            return false;
        }

        $plan->delete();

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        $limits = $data['limits'] ?? [];

        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'price_mxn' => $data['price_mxn'],
            'is_active' => $data['is_active'] ?? true,
            'limits' => [
                'max_branches' => (int) ($limits['max_branches'] ?? 0) ?: null,
                'max_users' => (int) ($limits['max_users'] ?? 0) ?: null,
                'max_patients' => (int) ($limits['max_patients'] ?? 0) ?: null,
                'features' => $limits['features'] ?? [],
            ],
        ];
    }
}