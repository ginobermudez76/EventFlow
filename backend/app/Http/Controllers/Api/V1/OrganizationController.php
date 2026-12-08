<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $name = $request->string('name')->toString();
        $requestedSlug = $request->input('slug');

        $organization = DB::transaction(function () use ($user, $name, $requestedSlug): Organization {
            if (is_string($requestedSlug) && $requestedSlug !== '') {
                $exists = Organization::query()->where('slug', $requestedSlug)->exists();
                if ($exists) {
                    throw new ConflictException(
                        message: 'Ya existe una organización con este slug.',
                        slug: 'organization-slug-taken',
                        title: 'Organization slug already taken',
                    );
                }
                $slug = $requestedSlug;
            } else {
                $slug = $this->uniqueSlug($name);
            }

            $org = Organization::create([
                'name' => $name,
                'slug' => $slug,
                'status' => 'active',
            ]);

            Membership::create([
                'user_id' => $user->id,
                'organization_id' => $org->id,
                'role' => Membership::ROLE_OWNER,
                'status' => 'active',
            ]);

            return $org;
        });

        return response()->json([
            'data' => new OrganizationResource($organization),
        ], 201);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'organizacion';
        }

        $slug = $base;
        $counter = 2;
        while (Organization::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
