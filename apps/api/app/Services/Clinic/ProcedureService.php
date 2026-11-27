<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Procedure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ProcedureService
{
    public function index(array $filters): LengthAwarePaginator
    {
        return Procedure::query()
            ->when($filters['search'] ?? null, function ($q, $v) {
                $q->where(function ($q) use ($v) {
                    $q->where('name', 'like', "%{$v}%")
                        ->orWhere('code', 'like', "%{$v}%");
                });
            })
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when(isset($filters['is_active']), fn ($q) => $q->where('is_active', (bool) $filters['is_active']))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function store(array $data): Procedure
    {
        return Procedure::create($data);
    }

    public function update(Procedure $procedure, array $data): bool
    {
        return $procedure->update($data);
    }

    public function destroy(Procedure $procedure): void
    {
        $procedure->delete();
    }
}