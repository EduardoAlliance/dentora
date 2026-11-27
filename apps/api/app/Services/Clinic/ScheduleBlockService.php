<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\ScheduleBlock;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ScheduleBlockService
{
    public function forUser(string $userId): Collection
    {
        return ScheduleBlock::query()
            ->where('user_id', $userId)
            ->orderBy('start_at')
            ->get();
    }

    public function store(array $data): ScheduleBlock
    {
        $this->guardAgainstConflicts(
            Carbon::parse($data['start_at']),
            Carbon::parse($data['end_at']),
            $data['user_id'],
        );

        return ScheduleBlock::create($data);
    }

    public function update(ScheduleBlock $block, array $data): bool
    {
        $this->guardAgainstConflicts(
            Carbon::parse($data['start_at']),
            Carbon::parse($data['end_at']),
            $data['user_id'] ?? $block->user_id,
            ignoreId: $block->id,
        );

        return $block->update($data);
    }

    public function destroy(ScheduleBlock $block): void
    {
        $block->delete();
    }

    private function guardAgainstConflicts(
        Carbon $start,
        Carbon $end,
        string $userId,
        ?string $ignoreId = null,
    ): void {
        $query = ScheduleBlock::query()
            ->where('user_id', $userId)
            ->where(function ($q) use ($start, $end) {
                $q->where('start_at', '<', $end)
                    ->where('end_at', '>', $start);
            });

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'start_at' => 'El horario ya está bloqueado en ese rango.',
            ]);
        }
    }
}