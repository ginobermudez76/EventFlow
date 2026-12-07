<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $organizations = $user->activeMemberships()
            ->with('organization')
            ->get()
            ->pluck('organization')
            ->filter()
            ->values();

        return response()->json([
            'data' => OrganizationResource::collection($organizations),
        ]);
    }
}
