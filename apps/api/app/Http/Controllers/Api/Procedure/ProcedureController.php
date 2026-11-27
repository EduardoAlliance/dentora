<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Procedure;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Procedure\StoreProcedureRequest;
use App\Http\Requests\Api\Procedure\UpdateProcedureRequest;
use App\Http\Resources\ProcedureResource;
use App\Models\Procedure;
use App\Services\Clinic\ProcedureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProcedureController extends Controller
{
    public function __construct(
        private readonly ProcedureService $procedures,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return ProcedureResource::collection(
            $this->procedures->index($request->only(['search', 'category', 'is_active', 'per_page']))
        );
    }

    public function store(StoreProcedureRequest $request): ProcedureResource
    {
        return new ProcedureResource($this->procedures->store($request->validated()));
    }

    public function update(UpdateProcedureRequest $request, Procedure $procedure): ProcedureResource
    {
        $this->procedures->update($procedure, $request->validated());

        return new ProcedureResource($procedure->fresh());
    }

    public function destroy(Procedure $procedure): JsonResponse
    {
        $this->procedures->destroy($procedure);

        return response()->json([
            'message' => 'Procedimiento eliminado.',
        ]);
    }
}