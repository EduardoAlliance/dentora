<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\ClinicalNoteTemplate;
use Illuminate\Support\Collection;

class ClinicalNoteTemplateService
{
    public function index(array $filters): Collection
    {
        return ClinicalNoteTemplate::query()
            ->when($filters['specialty'] ?? null, fn ($q, $v) => $q->where('specialty', $v))
            ->when(isset($filters['is_active']), fn ($q) => $q->where('is_active', (bool) $filters['is_active']))
            ->orderBy('name')
            ->get();
    }

    public function store(array $data): ClinicalNoteTemplate
    {
        $this->applyDefault($data);

        return ClinicalNoteTemplate::create($data);
    }

    public function update(ClinicalNoteTemplate $template, array $data): bool
    {
        $this->applyDefault($data);

        return $template->update($data);
    }

    public function destroy(ClinicalNoteTemplate $template): void
    {
        $template->delete();
    }

    private function applyDefault(array &$data): void
    {
        if (! ($data['is_default'] ?? false)) {
            return;
        }

        ClinicalNoteTemplate::query()
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}