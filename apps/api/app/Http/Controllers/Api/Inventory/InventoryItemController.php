<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Inventory\AdjustInventoryItemRequest;
use App\Http\Requests\Api\Inventory\IndexInventoryItemRequest;
use App\Http\Requests\Api\Inventory\StoreInventoryItemRequest;
use App\Http\Requests\Api\Inventory\UpdateInventoryItemRequest;
use App\Http\Resources\InventoryItemResource;
use App\Models\InventoryItem;
use App\Services\Clinic\InventoryItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryItemController extends Controller
{
    public function __construct(
        private readonly InventoryItemService $items,
    ) {
    }

    public function index(IndexInventoryItemRequest $request): AnonymousResourceCollection
    {
        return InventoryItemResource::collection($this->items->index($request->validated()));
    }

    public function lowStock(): AnonymousResourceCollection
    {
        return InventoryItemResource::collection($this->items->lowStock());
    }

    public function store(StoreInventoryItemRequest $request): JsonResource
    {
        return new InventoryItemResource(
            $this->items->store($request->validated())->load(['branch:id,name']),
        );
    }

    public function show(InventoryItem $inventory_item): JsonResource
    {
        return new InventoryItemResource($inventory_item->load([
            'branch:id,name',
            'movements' => fn ($q) => $q->orderByDesc('created_at'),
        ]));
    }

    public function update(UpdateInventoryItemRequest $request, InventoryItem $inventory_item): JsonResource
    {
        $this->items->update($inventory_item, $request->validated());

        return new InventoryItemResource($inventory_item->fresh()->load(['branch:id,name']));
    }

    public function destroy(InventoryItem $inventory_item): JsonResponse
    {
        $this->items->destroy($inventory_item);

        return response()->json(['message' => 'ok']);
    }

    public function adjust(AdjustInventoryItemRequest $request, InventoryItem $inventory_item): JsonResource
    {
        return new InventoryItemResource(
            $this->items->adjust($inventory_item, $request->validated())->load(['branch:id,name']),
        );
    }
}
