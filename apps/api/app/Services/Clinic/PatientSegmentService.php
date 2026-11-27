<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Support\Collection;

class PatientSegmentService
{
    public const SEGMENT_NO_SHOW = 'no_shows';
    public const SEGMENT_PENDING_PAYMENT = 'pending_payment';
    public const SEGMENT_BIRTHDAYS = 'birthdays';
    public const SEGMENT_OVERDUE_CLEANING = 'overdue_cleaning';

    /**
     * @return array<int, array{key:string,label:string,count:int,patients:array<int,array<string,mixed>>>>
     */
    public function segments(int $sampleLimit = 50): array
    {
        return [
            $this->build(self::SEGMENT_NO_SHOW, 'No regresaron', $this->noShows()),
            $this->build(self::SEGMENT_PENDING_PAYMENT, 'Pagos pendientes', $this->pendingPayment()),
            $this->build(self::SEGMENT_BIRTHDAYS, 'Cumpleaños próximos', $this->birthdays()),
            $this->build(self::SEGMENT_OVERDUE_CLEANING, 'Limpieza vencida', $this->overdueCleaning()),
        ];
    }

    public function patientIds(string $segment): array
    {
        return match ($segment) {
            self::SEGMENT_NO_SHOW => $this->noShows()->pluck('id')->all(),
            self::SEGMENT_PENDING_PAYMENT => $this->pendingPayment()->pluck('id')->all(),
            self::SEGMENT_BIRTHDAYS => $this->birthdays()->pluck('id')->all(),
            self::SEGMENT_OVERDUE_CLEANING => $this->overdueCleaning()->pluck('id')->all(),
            default => [],
        };
    }

    private function build(string $key, string $label, Collection $patients): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'count' => $patients->count(),
            'patients' => $patients->take(50)->map(fn (Patient $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'phone' => $p->phone,
                'email' => $p->email,
            ])->all(),
        ];
    }

    private function noShows(): Collection
    {
        return Patient::query()
            ->whereHas('appointments', function ($q) {
                $q->where('status', Appointment::STATUS_NO_SHOW)
                    ->where('start_at', '>=', now()->subDays(180));
            })
            ->whereNotNull('phone')
            ->get();
    }

    private function pendingPayment(): Collection
    {
        $ids = Invoice::query()
            ->whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIAL])
            ->pluck('patient_id')
            ->unique()
            ->all();

        return Patient::query()
            ->whereIn('id', $ids)
            ->whereNotNull('phone')
            ->get();
    }

    private function birthdays(): Collection
    {
        $patients = collect();
        for ($i = 0; $i < 7; $i++) {
            $day = now()->addDays($i);
            $matches = Patient::query()
                ->whereMonth('birth_date', $day->month)
                ->whereDay('birth_date', $day->day)
                ->whereNotNull('phone')
                ->get();
            $patients = $patients->merge($matches);
        }

        return $patients->unique('id');
    }

    private function overdueCleaning(): Collection
    {
        $active = Appointment::query()
            ->where('status', Appointment::STATUS_COMPLETED)
            ->where('start_at', '>=', now()->subDays(180))
            ->pluck('patient_id')
            ->unique()
            ->all();

        return Patient::query()
            ->whereNotIn('id', $active)
            ->whereNotNull('phone')
            ->get();
    }
}
