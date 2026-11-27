<?php

declare(strict_types=1);

namespace App\SuperAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\SuperAdmin\SubscriptionService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $service,
    ) {
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Subscriptions/Index', [
            'subscriptions' => $this->service->index($request->only(['status', 'plan'])),
            'filters' => $request->only(['status', 'plan']),
            'plans' => Plan::query()->orderBy('price_mxn')->get(['id', 'name']),
        ]);
    }
}