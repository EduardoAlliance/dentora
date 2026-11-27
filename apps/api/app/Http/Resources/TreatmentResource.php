<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TreatmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $procedure = $this->procedure;
        $note = $this->note;

        return [
            'id' => $this->id,
            'matched_plan_id' => $this->matched_plan_id ?? null,
            'name' => $this->name,
            'description' => $this->description,
            'tooth_number' => $this->tooth_number,
            'surface' => $this->surface,
            'status' => $this->status,
            'price_mxn' => $this->price_mxn,
            'performed_at' => $this->performed_at?->toDateString(),
            'patient_id' => $this->patient_id,
            'dentist_id' => $this->dentist_id,
            'procedure_id' => $this->procedure_id,
            'clinical_note_id' => $this->clinical_note_id,
            'appointment_id' => $this->appointment_id,
            'invoice_id' => $this->invoice_id,
            'procedure' => $procedure ? [
                'id' => $procedure->id,
                'name' => $procedure->name,
                'code' => $procedure->code,
                'default_price_mxn' => $procedure->default_price_mxn,
            ] : null,
            'note' => $note ? [
                'id' => $note->id,
                'subject' => $note->subject,
            ] : null,
            'consumptions' => $this->whenLoaded('consumptions', fn () => $this->consumptions->map(
                fn ($c) => [
                    'id' => $c->id,
                    'inventory_item_id' => $c->inventory_item_id,
                    'item_name' => $c->item?->name,
                    'quantity' => $c->quantity,
                    'stock_used' => $c->stock_used ?? $c->quantity,
                    'unit' => $c->unit,
                ]
            )),
        ];
    }
}
