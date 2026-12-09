<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateMeRequest;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(private readonly PostgresRlsContext $rlsContext) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships = $this->rlsContext->run(
            $user->id,
            null,
            fn () => $user->activeMemberships()->with('organization')->get(),
        );

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'memberships' => MembershipResource::collection($memberships),
                'global_role' => null,
            ],
        ]);
    }

    public function update(UpdateMeRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->fill($request->validated());
        $user->save();

        return response()->json([
            'data' => new UserResource($user),
        ]);
    }
}
