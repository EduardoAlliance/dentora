<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ScheduleBlock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ScheduleBlock\StoreScheduleBlockRequest;
use App\Http\Requests\Api\ScheduleBlock\UpdateScheduleBlockRequest;
use App\Http\Resources\ScheduleBlockResource;
use App\Models\ScheduleBlock;
use App\Services\Clinic\ScheduleBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ScheduleBlockController extends Controller
{
    public function __construct(
        private readonly ScheduleBlockService $blocks,
    ) {
    }

    public function index(): AnonymousResourceCollection
    {
        return ScheduleBlockResource::collection(
            $this->blocks->forUser(request()->query('user_id'))
        );
    }

    public function store(StoreScheduleBlockRequest $request): ScheduleBlockResource
    {
        return new ScheduleBlockResource($this->blocks->store($request->validated()));
    }

    public function update(UpdateScheduleBlockRequest $request, ScheduleBlock $block): ScheduleBlockResource
    {
        $this->blocks->update($block, $request->validated());

        return new ScheduleBlockResource($block->fresh());
    }

    public function destroy(ScheduleBlock $block): JsonResponse
    {
        $this->blocks->destroy($block);

        return response()->json([
            'message' => 'Bloqueo eliminado correctamente.',
        ]);
    }
}