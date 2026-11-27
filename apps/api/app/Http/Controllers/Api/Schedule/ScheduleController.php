<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Schedule;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Schedule\BulkScheduleRequest;
use App\Http\Requests\Api\Schedule\StoreScheduleRequest;
use App\Http\Requests\Api\Schedule\UpdateScheduleRequest;
use App\Http\Resources\ScheduleResource;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Clinic\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ScheduleController extends Controller
{
    public function __construct(
        private readonly ScheduleService $schedules,
    ) {
    }

    public function index(): AnonymousResourceCollection
    {
        return ScheduleResource::collection(
            $this->schedules->forUser(request()->query('user_id'))
        );
    }

    public function bulk(BulkScheduleRequest $request): JsonResponse
    {
        $user = User::findOrFail($request->validated('user_id'));

        $this->schedules->syncForUser($user, $request->validated('days'));

        return response()->json([
            'message' => 'Horarios guardados correctamente.',
        ]);
    }

    public function store(StoreScheduleRequest $request): ScheduleResource
    {
        return new ScheduleResource($this->schedules->store($request->validated()));
    }

    public function show(Schedule $schedule): ScheduleResource
    {
        return new ScheduleResource($schedule);
    }

    public function update(UpdateScheduleRequest $request, Schedule $schedule): ScheduleResource
    {
        $this->schedules->update($schedule, $request->validated());

        return new ScheduleResource($schedule->fresh());
    }

    public function destroy(Schedule $schedule): JsonResponse
    {
        $this->schedules->destroy($schedule);

        return response()->json([
            'message' => 'Día de horario eliminado correctamente.',
        ]);
    }
}