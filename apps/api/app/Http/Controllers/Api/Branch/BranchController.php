<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Branch;

use App\Models\Branch;
use Illuminate\Http\JsonResponse;

class BranchController
{
    public function index(): JsonResponse
    {
        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['data' => $branches]);
    }
}
