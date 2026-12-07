<?php

namespace App\Modules\SocialPublishing\Http\Resources;

use App\Modules\SocialPublishing\Application\PostMediaStore;
use App\Modules\SocialPublishing\Domain\Models\SocialPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SocialPost */
class SocialPostResource extends JsonResource
{
    /** @var array<int, string> user id => name, filled by the controller */
    public static array $authors = [];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $store = app(PostMediaStore::class);

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'caption' => $this->caption,
            'crop' => $this->crop,
            'status' => $this->status->value,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'permalink' => $this->permalink,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'media' => array_map(fn (array $item) => $item + ['preview_url' => $store->previewUrl($item)], $this->media ?? []),
            'created_by' => $this->created_by === null ? null : [
                'id' => $this->created_by,
                'name' => self::$authors[$this->created_by] ?? null,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
