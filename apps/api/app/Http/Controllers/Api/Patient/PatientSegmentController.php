<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Contracts\Messaging\MessagingMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Patient\SendSegmentCampaignRequest;
use App\Models\Patient;
use App\Services\Clinic\PatientSegmentService;
use App\Services\Messaging\MessagingManager;
use Illuminate\Http\JsonResponse;

class PatientSegmentController extends Controller
{
    public function __construct(private readonly PatientSegmentService $segments)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->segments->segments(),
        ]);
    }

    public function campaign(SendSegmentCampaignRequest $request, string $segment): JsonResponse
    {
        $validated = $request->validated();
        $channel = $validated['channel'];
        $body = $validated['message'];

        $ids = $this->segments->patientIds($segment);
        if ($ids === []) {
            return response()->json(['ok' => true, 'sent' => 0, 'message' => 'Segmento vacío.']);
        }

        /** @var MessagingManager $manager */
        $manager = app(MessagingManager::class);

        $sent = 0;
        foreach (Patient::query()->whereIn('id', $ids)->get() as $patient) {
            $to = $channel === 'email' ? $patient->email : $patient->phone;
            if (empty($to)) {
                continue;
            }

            $message = new MessagingMessage(
                to: $to,
                channel: $channel,
                subject: 'Mensaje de tu clínica',
                body: $body,
                recipientType: 'patient',
                recipientId: $patient->id,
                tenantId: tenant()?->id,
            );

            $result = $manager->driverForMessage($message)->send($message);
            if ($result->ok) {
                $sent++;
            }
        }

        return response()->json([
            'ok' => true,
            'sent' => $sent,
            'total' => count($ids),
        ]);
    }
}
