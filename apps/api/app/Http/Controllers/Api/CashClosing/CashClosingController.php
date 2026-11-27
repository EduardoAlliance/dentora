<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\CashClosing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CashClosing\StoreCashClosingRequest;
use App\Http\Resources\CashClosingResource;
use App\Services\Clinic\CashClosingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashClosingController extends Controller
{
    public function __construct(private readonly CashClosingService $service)
    {
    }

    public function todayPreview(Request $request): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());
        $branchId = $request->query('branch_id');

        return response()->json([
            'data' => $this->service->preview((string) $date, $branchId ? (string) $branchId : null),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $closings = $this->service->history(
            $request->query('from'),
            $request->query('to'),
            $request->query('branch_id'),
        );

        return response()->json([
            'data' => CashClosingResource::collection($closings),
        ]);
    }

    public function store(StoreCashClosingRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $closing = $this->service->close(
            $validated['closing_date'],
            $validated['branch_id'] ?? null,
            $validated['notes'] ?? null,
            (string) $request->user()->id,
        );

        return response()->json([
            'data' => new CashClosingResource($closing),
        ], 201);
    }
}
