<?php

namespace App\Modules\SocialPublishing\Domain\Models;

use App\Modules\SocialPublishing\Domain\Enums\PostStatus;
use App\Modules\SocialPublishing\Domain\Enums\PostType;
use App\Modules\SocialPublishing\Domain\Enums\SocialPlatform;
use Illuminate\Database\Eloquent\Model;

/**
 * A free Instagram post planned in the back-office.
 *
 * @property array<int, array{kind: string, source: string, ref: string}> $media
 */
class SocialPost extends Model
{
    protected $fillable = [
        'created_by',
        'platform',
        'type',
        'caption',
        'media',
        'crop',
        'status',
        'scheduled_at',
        'published_at',
        'platform_post_id',
        'permalink',
        'platform_container_id',
        'error_code',
        'error_message',
        'retry_count',
        'locked_at',
        'next_run_at',
    ];

    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'type' => PostType::class,
            'status' => PostStatus::class,
            'media' => 'array',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'locked_at' => 'datetime',
            'next_run_at' => 'datetime',
        ];
    }
}
