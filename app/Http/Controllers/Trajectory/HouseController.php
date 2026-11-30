<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Models\Trajectory\Space;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\HouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HouseController extends Controller
{
    public function __invoke(Request $request, Space $space, FinanceAccess $access, HouseService $service): JsonResponse
    {
        $access->authorize($request->user(), $space);
        abort_unless($space->kind === 'household', 404);
        $input = $request->validate(['account_id' => ['sometimes', 'integer', 'min:1']]);

        return response()->json($service->build($space, isset($input['account_id']) ? (int) $input['account_id'] : null))
            ->header('Cache-Control', 'private, no-store');
    }
}
