<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends Model
{
    use HasFactory, HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'organization_id',
        'title',
        'slug',
        'description',
        'cover_image_url',
        'status',
        'modality',
        'visibility',
        'location',
        'timezone',
        'start_at',
        'end_at',
        'registration_opens_at',
        'registration_closes_at',
        'capacity',
        'confirmed_count',
        'waitlist_enabled',
        'published_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'confirmed_count' => 'integer',
            'waitlist_enabled' => 'boolean',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
