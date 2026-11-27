<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Payment;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return PaymentResource::collection(
            Payment::query()
                ->with('receiver:id,name')
                ->when(request()->query('invoice_id'), fn ($q, $v) => $q->where('invoice_id', $v))
                ->when(request()->query('payment_method'), fn ($q, $v) => $q->where('payment_method', $v))
                ->when(request()->query('from'), fn ($q) => $q->whereDate('paid_at', '>=', request()->query('from')))
                ->when(request()->query('to'), fn ($q) => $q->whereDate('paid_at', '<=', request()->query('to')))
                ->orderByDesc('paid_at')
                ->paginate(request()->query('per_page', 25))
                ->withQueryString()
        );
    }
}