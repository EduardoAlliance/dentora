<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ClinicalNoteTemplate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ClinicalNoteTemplate\StoreClinicalNoteTemplateRequest;
use App\Http\Requests\Api\ClinicalNoteTemplate\UpdateClinicalNoteTemplateRequest;
use App\Http\Resources\ClinicalNoteTemplateResource;
use App\Models\ClinicalNoteTemplate;
use App\Services\Clinic\ClinicalNoteTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ClinicalNoteTemplateController extends Controller
{
    public function __construct(
        private readonly ClinicalNoteTemplateService $templates,
    ) {
    }

    public function index(): AnonymousResourceCollection
    {
        return ClinicalNoteTemplateResource::collection(
            $this->templates->index(request()->only(['specialty', 'is_active']))
        );
    }

    public function store(StoreClinicalNoteTemplateRequest $request): ClinicalNoteTemplateResource
    {
        return new ClinicalNoteTemplateResource($this->templates->store($request->validated()));
    }

    public function show(ClinicalNoteTemplate $template): ClinicalNoteTemplateResource
    {
        return new ClinicalNoteTemplateResource($template);
    }

    public function update(
        UpdateClinicalNoteTemplateRequest $request,
        ClinicalNoteTemplate $template,
    ): ClinicalNoteTemplateResource {
        $this->templates->update($template, $request->validated());

        return new ClinicalNoteTemplateResource($template->fresh());
    }

    public function destroy(ClinicalNoteTemplate $template): JsonResponse
    {
        $this->templates->destroy($template);

        return response()->json([
            'message' => 'Plantilla eliminada.',
        ]);
    }
}