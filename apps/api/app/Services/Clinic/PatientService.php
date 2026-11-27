<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class PatientService
{
    private const SORTABLE = [
        'name' => 'last_name',
        'last_name' => 'last_name',
        'email' => 'email',
        'phone' => 'phone',
        'created_at' => 'created_at',
    ];

    public function index(array $filters): LengthAwarePaginator
    {
        $query = Patient::query()
            ->with(['branch:id,name'])
            ->latest('created_at');

        $this->applyFilters($query, $filters);

        return $query->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function store(array $data): Patient
    {
        $data['branch_id'] ??= auth()->user()?->branch_id;

        return Patient::create($data);
    }

    public function update(Patient $patient, array $data): bool
    {
        return $patient->update($data);
    }

    public function destroy(Patient $patient): void
    {
        $patient->delete();
    }

    public function restore(Patient $patient): void
    {
        $patient->restore();
    }

    public function forceDestroy(Patient $patient): void
    {
        $patient->forceDelete();
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['gender'])) {
            $query->where('gender', $filters['gender']);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }

        $sort = $filters['sort'] ?? 'created_at';
        $direction = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        if ($sort === 'name') {
            $query->orderBy('last_name', $direction)
                ->orderBy('first_name', $direction);
        } else {
            $query->orderBy(self::SORTABLE[$sort] ?? 'created_at', $direction);
        }
    }
}