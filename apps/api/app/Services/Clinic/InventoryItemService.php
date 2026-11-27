<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Treatment;
use App\Models\TreatmentConsumption;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class InventoryItemService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {
    }

    public function index(array $filters): LengthAwarePaginator
    {
        return InventoryItem::query()
            ->with(['branch:id,name'])
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when(($filters['search'] ?? null) !== null, fn ($q) => $q
                ->where('name', 'like', '%'.$filters['search'].'%')
                ->orWhere('sku', 'like', '%'.$filters['search'].'%'))
            ->when(($filters['low_stock'] ?? null), fn ($q) => $q->whereColumn('stock_quantity', '<=', 'min_stock'))
            ->when(($filters['is_active'] ?? null) !== null, fn ($q) => $q->where('is_active', $filters['is_active']))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function store(array $data): InventoryItem
    {
        return DB::transaction(function () use ($data) {
            $item = InventoryItem::create($data);

            if (($item->stock_quantity ?? 0) > 0) {
                $this->recordMovement(
                    $item,
                    InventoryMovement::TYPE_INITIAL,
                    $item->stock_quantity,
                    'Inventario inicial',
                );
            }

            $this->alertIfLow($item);

            return $item;
        });
    }

    public function update(InventoryItem $item, array $data): InventoryItem
    {
        return DB::transaction(function () use ($item, $data) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $oldStock = $item->stock_quantity;

            $item->update($data);

            if (array_key_exists('stock_quantity', $data) && (int) $data['stock_quantity'] !== (int) $oldStock) {
                $diff = (int) $data['stock_quantity'] - (int) $oldStock;
                $this->recordMovement(
                    $item,
                    $diff >= 0 ? InventoryMovement::TYPE_ADJUST_IN : InventoryMovement::TYPE_ADJUST_OUT,
                    abs($diff),
                    'Edición manual de stock',
                );
            }

            $this->alertIfLow($item->fresh());

            return $item;
        });
    }

    public function destroy(InventoryItem $item): void
    {
        $item->delete();
    }

    public function adjust(InventoryItem $item, array $data): InventoryItem
    {
        return DB::transaction(function () use ($item, $data) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $type = $data['type'];
            $qty = (int) $data['quantity'];

            if ($type === InventoryMovement::TYPE_ADJUST_OUT) {
                $item->stock_quantity = (int) $item->stock_quantity - $qty;
            } else {
                $item->stock_quantity = (int) $item->stock_quantity + $qty;
            }

            $item->save();

            $signed = $type === InventoryMovement::TYPE_ADJUST_OUT ? -$qty : $qty;
            $this->recordMovement($item, $type, $signed, $data['notes'] ?? null);

            $this->alertIfLow($item->fresh());

            return $item;
        });
    }

    public function lowStock(): Collection
    {
        return InventoryItem::query()
            ->where('is_active', true)
            ->whereColumn('stock_quantity', '<=', 'min_stock')
            ->with(['branch:id,name'])
            ->orderBy('name')
            ->get();
    }

    public function prepareTreatmentConsumptions(array $rows, ?string $branchId, ?string $shortageReason): array
    {
        $ids = array_column(array_merge(...$rows), 'inventory_item_id');
        if ($ids === []) {
            return array_fill_keys(array_keys($rows), []);
        }

        $items = $this->lockItems($ids);
        $balances = $items->map->stock_quantity->all();
        $prepared = [];
        foreach ($rows as $index => $consumptions) {
            $prepared[$index] = [];
            foreach ($consumptions as $consumption) {
                $id = $consumption['inventory_item_id'];
                $item = $items->get($id);
                $qty = (int) $consumption['quantity'];
                $field = 'consumptions';
                if ($item === null || ! $item->is_active) {
                    throw ValidationException::withMessages([$field => 'Uno de los insumos seleccionados ya no está activo.']);
                }
                if ($item->branch_id !== null && $item->branch_id !== $branchId) {
                    throw ValidationException::withMessages([$field => "El insumo {$item->name} pertenece a otra sede."]);
                }
                if (array_key_exists('unit', $consumption) && $consumption['unit'] !== ($item->unit === '' ? null : $item->unit)) {
                    throw ValidationException::withMessages([$field => "La unidad de {$item->name} cambió. Vuelve a seleccionar el insumo."]);
                }
                if ($qty < 1 || $qty > 2147483647) {
                    throw ValidationException::withMessages([$field => "La cantidad de {$item->name} no es válida."]);
                }

                $available = $balances[$id] ?? 0;
                $used = $item->consumable ? min($qty, $available) : 0;
                $missing = $item->consumable ? $qty - $used : 0;
                if ($missing > 0 && $shortageReason === null) {
                    throw ValidationException::withMessages([
                        'inventory_shortage' => "Stock insuficiente de {$item->name}. Disponible: {$available} {$item->unit}. Cantidad solicitada en esta fila: {$qty}.",
                    ]);
                }

                $balances[$id] = $available - $used;
                $prepared[$index][] = ['item' => $item, 'quantity' => $qty, 'used' => $used, 'missing' => $missing];
            }
        }

        return $prepared;
    }

    public function consumeForTreatment(Treatment $treatment, array $consumptions, ?string $shortageReason): void
    {
        foreach ($consumptions as $consumption) {
            $item = $consumption['item'];
            $used = $consumption['used'];
            $missing = $consumption['missing'];

            TreatmentConsumption::create([
                'treatment_id' => $treatment->id,
                'inventory_item_id' => $item->id,
                'quantity' => $consumption['quantity'],
                'stock_used' => $used,
                'unit' => $item->unit,
                'unit_cost_mxn' => $item->cost_mxn,
                'branch_id' => $item->branch_id,
            ]);

            if ($used > 0) {
                $item->stock_quantity -= $used;
                $item->save();
                $this->recordMovement($item, InventoryMovement::TYPE_CONSUMPTION, -$used,
                    'Consumo en tratamiento #'.$treatment->id);
            }

            if ($missing > 0) {
                $this->recordMovement($item, InventoryMovement::TYPE_SHORTAGE, 0,
                    "Tratamiento #{$treatment->id}. Faltante: {$missing} {$item->unit}. Motivo: {$shortageReason}");
            }
        }
    }

    public function alertAfterTreatmentCommit(array $rows): void
    {
        $ids = collect(array_merge(...$rows))
            ->filter(fn (array $row) => $row['used'] > 0 || $row['missing'] > 0)
            ->map(fn (array $row) => $row['item']->id)
            ->unique()->all();

        if ($ids === []) {
            return;
        }

        DB::afterCommit(function () use ($ids): void {
            try {
                foreach (InventoryItem::whereKey($ids)->get() as $item) {
                    $this->alertIfLow($item);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /**
     * Revierte el stock consumido al borrar/cancelar un tratamiento.
     * Solo restituye artículos consumibles; elimina los registros de consumo.
     */
    public function reverseForTreatment(Treatment $treatment): void
    {
        $rows = TreatmentConsumption::where('treatment_id', $treatment->id)->lockForUpdate()->get();
        $items = $this->lockItems($rows->pluck('inventory_item_id')->all());

        foreach ($rows as $row) {
            $item = $items->get($row->inventory_item_id);
            $used = $row->stock_used ?? $row->quantity;

            if ($item !== null && $used > 0) {
                $item->stock_quantity += $used;
                $item->save();

                $this->recordMovement(
                    $item,
                    InventoryMovement::TYPE_REVERSAL,
                    $used,
                    'Reversión tratamiento #'.$treatment->id,
                );
            }

            $row->delete();
        }
    }

    private function lockItems(array $ids): Collection
    {
        return InventoryItem::whereKey(array_values(array_unique($ids)))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function recordMovement(InventoryItem $item, string $type, int $signedQty, ?string $notes): void
    {
        InventoryMovement::create([
            'inventory_item_id' => $item->id,
            'branch_id' => $item->branch_id,
            'type' => $type,
            'quantity' => $signedQty,
            'balance_after' => $item->stock_quantity,
            'user_id' => auth()->id(),
            'notes' => $notes,
        ]);
    }

    private function alertIfLow(InventoryItem $item): void
    {
        if (! $item->isLow()) {
            return;
        }

        $admins = User::role('clinic_admin')->get();

        foreach ($admins as $admin) {
            $this->notifications->push([
                'recipient_type' => 'user',
                'recipient_id' => $admin->id,
                'type' => 'inventory',
                'title' => 'Inventario bajo: '.$item->name,
                'body' => 'Quedan '.$item->stock_quantity.' '.$item->unit
                    .' (mínimo '.$item->min_stock.').',
                'data' => ['inventory_item_id' => $item->id],
            ]);
        }
    }
}
