<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Collection;

class ScheduleService
{
    public function forUser(string $userId): Collection
    {
        return Schedule::query()
            ->where('user_id', $userId)
            ->orderBy('day_of_week')
            ->get();
    }

    public function upsertForUser(User $user, array $days): void
    {
        foreach ($days as $day) {
            Schedule::updateOrCreate(
                ['user_id' => $user->id, 'day_of_week' => $day['day_of_week']],
                collect($day)->except(['user_id', 'day_of_week'])->all(),
            );
        }
    }

    /**
     * Reemplaza la semana completa del usuario: crea/actualiza los días
     * enviados y elimina los que ya no están en la lista.
     *
     * @param  list<array<string, mixed>>  $days
     */
    public function syncForUser(User $user, array $days): void
    {
        $providedDays = [];

        foreach ($days as $day) {
            $providedDays[] = (int) $day['day_of_week'];

            Schedule::updateOrCreate(
                ['user_id' => $user->id, 'day_of_week' => $day['day_of_week']],
                collect($day)->except(['user_id', 'day_of_week'])->all(),
            );
        }

        Schedule::query()
            ->where('user_id', $user->id)
            ->whereNotIn('day_of_week', $providedDays)
            ->delete();
    }

    public function store(array $data): Schedule
    {
        return Schedule::create($data);
    }

    public function update(Schedule $schedule, array $data): bool
    {
        return $schedule->update($data);
    }

    public function destroy(Schedule $schedule): void
    {
        $schedule->delete();
    }
}