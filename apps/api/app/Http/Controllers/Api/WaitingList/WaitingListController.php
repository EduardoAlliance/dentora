<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\WaitingList;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\WaitingList\ChangeWaitingStatusRequest;
use App\Http\Requests\Api\WaitingList\ReorderWaitingListRequest;
use App\Http\Requests\Api\WaitingList\StoreWaitingEntryRequest;
use App\Http\Resources\WaitingListEntryResource;
use App\Models\WaitingListEntry;
use App\Services\Clinic\WaitingListService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WaitingListController extends Controller
{
    public function __construct(
        private readonly WaitingListService $waitingList,
    ) {
    }

    public function index(): AnonymousResourceCollection
    {
        $branchId = request()->query('branch_id') ?? auth()->user()?->branch_id;

        return WaitingListEntryResource::collection(
            $this->waitingList->index($branchId, request()->query('status'))
        );
    }

    public function store(StoreWaitingEntryRequest $request): WaitingListEntryResource
    {
        $entry = $this->waitingList->checkIn($request->validated());

        return new WaitingListEntryResource(
            $entry->load(['patient:id,first_name,last_name,phone', 'appointment:id,start_at,appointment_type', 'dentist:id,name', 'branch:id,name'])
        );
    }

    public function changeStatus(
        ChangeWaitingStatusRequest $request,
        WaitingListEntry $entry,
    ): WaitingListEntryResource {
        $entry = $this->waitingList->changeStatus($entry, $request->validated('status'));

        return new WaitingListEntryResource(
            $entry->load(['patient:id,first_name,last_name,phone', 'appointment:id,start_at,appointment_type', 'dentist:id,name', 'branch:id,name'])
        );
    }

    public function destroy(WaitingListEntry $entry): AnonymousResourceCollection
    {
        $branchId = $entry->branch_id;
        $this->waitingList->remove($entry);

        return WaitingListEntryResource::collection($this->waitingList->index($branchId));
    }

    public function reorder(ReorderWaitingListRequest $request): AnonymousResourceCollection
    {
        return WaitingListEntryResource::collection(
            $this->waitingList->reorder(
                $request->validated('branch_id'),
                $request->validated('order'),
            )
        );
    }
}