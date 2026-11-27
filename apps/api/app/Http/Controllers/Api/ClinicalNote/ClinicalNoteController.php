<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ClinicalNote;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ClinicalNote\IndexClinicalNoteRequest;
use App\Http\Requests\Api\ClinicalNote\StoreClinicalNoteRequest;
use App\Http\Requests\Api\ClinicalNote\UpdateClinicalNoteRequest;
use App\Http\Resources\ClinicalNoteResource;
use App\Models\ClinicalNote;
use App\Services\Clinic\ClinicalNoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ClinicalNoteController extends Controller
{
    public function __construct(
        private readonly ClinicalNoteService $notes,
    ) {
    }

    public function index(IndexClinicalNoteRequest $request): AnonymousResourceCollection
    {
        return ClinicalNoteResource::collection(
            $this->notes->index($request->validated())
        );
    }

    public function store(StoreClinicalNoteRequest $request): ClinicalNoteResource
    {
        $author = $request->validated('dentist_id');
        abort_if($author && $author !== $request->user()->id && $request->user()->role !== 'clinic_admin', 403);
        $note = $this->notes->store($request->validated());

        return new ClinicalNoteResource(
            $note->load(['patient:id,first_name,last_name', 'appointment:id,start_at,appointment_type', 'dentist:id,name', 'template:id,name', 'treatments.consumptions.item'])
        );
    }

    public function show(ClinicalNote $note): ClinicalNoteResource
    {
        return new ClinicalNoteResource(
            $note->load(['patient:id,first_name,last_name', 'appointment:id,start_at,appointment_type', 'dentist:id,name', 'template:id,name', 'treatments.consumptions.item', 'signer:id,name'])
        );
    }

    public function update(UpdateClinicalNoteRequest $request, ClinicalNote $note): ClinicalNoteResource
    {
        abort_unless($note->dentist_id === $request->user()->id || $request->user()->role === 'clinic_admin', 403);
        $this->notes->update($note, $request->validated());

        return new ClinicalNoteResource(
            $note->fresh(['patient:id,first_name,last_name', 'appointment:id,start_at,appointment_type', 'dentist:id,name', 'template:id,name', 'treatments.consumptions.item'])
        );
    }

    public function destroy(ClinicalNote $note): JsonResponse
    {
        abort_unless($note->dentist_id === auth()->id() || auth()->user()->role === 'clinic_admin', 403);
        $this->notes->destroy($note);

        return response()->json([
            'message' => 'Nota clínica eliminada.',
        ]);
    }

    public function sign(ClinicalNote $note): ClinicalNoteResource
    {
        abort_unless($note->dentist_id === auth()->id(), 403);
        $note = $this->notes->sign($note);

        return new ClinicalNoteResource(
            $note->load(['patient:id,first_name,last_name', 'appointment:id,start_at,appointment_type', 'dentist:id,name', 'template:id,name', 'treatments.consumptions.item', 'signer:id,name'])
        );
    }
}
