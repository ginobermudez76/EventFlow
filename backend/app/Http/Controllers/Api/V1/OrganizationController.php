<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auditing\AuditLogger;
use App\Services\Cache\EventFlowCache;
use App\Services\Tenancy\PostgresRlsContext;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PostgresRlsContext $rlsContext,
        private readonly EventFlowCache $cache,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $organizations = $this->rlsContext->run(
            $user->id,
            null,
            fn () => $user->activeMemberships()
                ->with('organization')
                ->get()
                ->pluck('organization')
                ->filter()
                ->values(),
        );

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

        $organization = $this->rlsContext->run($user->id, null, function () use ($user, $name, $requestedSlug): Organization {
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

            $this->rlsContext->applyLocal($user->id, $org->id);

            $membership = Membership::create([
                'user_id' => $user->id,
                'organization_id' => $org->id,
                'role' => Membership::ROLE_OWNER,
                'status' => 'active',
            ]);

            $this->auditLogger->record($user, $org, 'organization.created', $org, after: ['name' => $org->name, 'slug' => $org->slug]);
            $this->auditLogger->record($user, $org, 'membership.created', $membership, after: ['role' => Membership::ROLE_OWNER, 'status' => 'active']);

            DB::afterCommit(function () use ($org): void {
                $this->cache->invalidateOrganizationSummary($org->id);
            });

            return $org;
        });

        return response()->json([
            'data' => new OrganizationResource($organization),
        ], 201);
    }

    public function summary(Request $request, TenantContext $tenantContext): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $org = $tenantContext->organization();
        $membership = $tenantContext->membership();

        $data = $this->cache->rememberOrganizationSummary(
            $org,
            $user,
            $membership,
            fn (): array => $this->rlsContext->run($user->id, $org->id, function () use ($org, $request): array {
                $publishedEvents = Event::query()
                    ->where('organization_id', $org->id)
                    ->where('status', Event::STATUS_PUBLISHED)
                    ->count();

                $upcomingEventsQuery = Event::query()
                    ->where('organization_id', $org->id)
                    ->where('status', Event::STATUS_PUBLISHED)
                    ->where('start_at', '>=', now());

                $upcomingEvents = (clone $upcomingEventsQuery)->count();

                $activeRegistrations = (int) Event::query()
                    ->where('organization_id', $org->id)
                    ->sum('confirmed_count');

                $upcoming = $upcomingEventsQuery
                    ->orderBy('start_at')
                    ->limit(5)
                    ->get()
                    ->map(fn (Event $event): array => [
                        'id' => $event->id,
                        'title' => $event->title,
                        'slug' => $event->slug,
                        'status' => $event->status,
                        'start_at' => $event->start_at?->toIso8601String(),
                        'end_at' => $event->end_at?->toIso8601String(),
                        'modality' => $event->modality,
                        'location' => $event->location,
                    ])
                    ->all();

                return [
                    'organization' => (new OrganizationResource($org))->resolve($request),
                    'published_events' => $publishedEvents,
                    'upcoming_events' => $upcomingEvents,
                    'active_registrations' => $activeRegistrations,
                    'upcoming' => $upcoming,
                ];
            }),
        );

        return response()->json([
            'data' => $data,
        ]);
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
