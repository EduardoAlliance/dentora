<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class PatientRecordAccessed
{
    use Dispatchable;

    public function __construct(
        public readonly Patient $patient,
        public readonly ?User $user,
        public readonly string $via, // staff | portal
        public readonly ?string $ip = null,
    ) {
    }
}
