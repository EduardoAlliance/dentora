<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\PatientRecordAccessed;
use App\Models\RecordAccessLog;
use Illuminate\Http\Request;

class WriteRecordAccessLog
{
    public function handle(PatientRecordAccessed $event): void
    {
        RecordAccessLog::create([
            'patient_id' => $event->patient->id,
            'user_id' => $event->user?->id,
            'via' => $event->via,
            'ip_address' => $event->ip,
            'accessed_at' => now(),
        ]);
    }
}
