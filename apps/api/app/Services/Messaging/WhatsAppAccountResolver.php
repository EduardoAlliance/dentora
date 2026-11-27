<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Models\Patient;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\DB;

class WhatsAppAccountResolver
{
    /**
     * Pick the connected WhatsApp account for the current tenant that should
     * send a message to a patient. Prefers the account tied to the patient's
     * branch; falls back to the first connected account of the tenant. Returns
     * null when nothing is connected (callers fall back to the stub driver).
     */
    public function resolveForPatient(?string $patientId): ?WhatsAppAccount
    {
        $tenantId = tenant()?->id;
        if ($tenantId === null) {
            return null;
        }

        if ($patientId !== null) {
            $patient = Patient::find($patientId);
            if ($patient?->branch_id) {
                $account = WhatsAppAccount::query()
                    ->forTenant($tenantId)
                    ->connected()
                    ->where('branch_id', $patient->branch_id)
                    ->first();
                if ($account) {
                    return $account;
                }
            }
        }

        return WhatsAppAccount::query()
            ->forTenant($tenantId)
            ->connected()
            ->first();
    }

    /**
     * Resolve the central WhatsAppAccount (and thus its tenant) from the
     * phone_number_id Meta sends in the inbound webhook metadata.
     */
    public function resolveByPhoneNumberId(string $phoneNumberId): ?WhatsAppAccount
    {
        return WhatsAppAccount::query()
            ->where('phone_number_id', $phoneNumberId)
            ->first();
    }
}
