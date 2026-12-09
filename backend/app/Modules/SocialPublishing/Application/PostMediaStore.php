<?php

namespace App\Modules\SocialPublishing\Application;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Where the photos and videos of free posts live, and the URLs Meta
 * downloads them from.
 *
 * In production files go straight from the browser to Cloudinary with a
 * signed upload (videos are too big for the API's own upload limit), and
 * the post only keeps the public_id. URLs are rebuilt from it here, never
 * taken from the client. Without Cloudinary (local dev) files land on the
 * 'public' disk instead.
 */
class PostMediaStore
{
    public const FOLDER = 'khadmatona/social-posts';

    private const LOCAL_DIR = 'social-posts';

    /** Instagram: JPEG, sRGB, aspect ratio between 4:5 and 1.91:1 (9:16 for Stories). */
    private const IMAGE_TRANSFORMATIONS = [
        '9:16' => 'c_fill,g_auto,ar_9:16,w_1080/cs_srgb,f_jpg,q_auto:good',
        '4:5' => 'c_fill,g_auto,ar_4:5,w_1080/cs_srgb,f_jpg,q_auto:good',
        '1:1' => 'c_fill,g_auto,ar_1:1,w_1080/cs_srgb,f_jpg,q_auto:good',
    ];

    /** Reels and video Stories: MP4, H.264 + AAC, at most 1080 wide. */
    private const VIDEO_TRANSFORMATION = 'c_limit,w_1080/vc_h264,ac_aac,q_auto';

    public function usesCloudinary(): bool
    {
        return filled($this->config('cloud')) && filled($this->config('key')) && filled($this->config('secret'));
    }

    /**
     * What the browser needs to upload one file straight to Cloudinary.
     *
     * @return array<string, mixed>
     */
    public function uploadTicket(): array
    {
        if (! $this->usesCloudinary()) {
            return ['mode' => 'server'];
        }

        $params = ['folder' => self::FOLDER, 'timestamp' => (string) now()->timestamp];
        ksort($params);
        $toSign = collect($params)->map(fn ($value, $key) => "{$key}={$value}")->implode('&');

        return [
            'mode' => 'cloudinary',
            'upload_url' => 'https://api.cloudinary.com/v1_1/'.$this->config('cloud').'/auto/upload',
            'api_key' => $this->config('key'),
            'folder' => $params['folder'],
            'timestamp' => $params['timestamp'],
            'signature' => sha1($toSign.$this->config('secret')),
        ];
    }

    /** @return array{kind: string, source: string, ref: string} */
    public function storeLocally(UploadedFile $file): array
    {
        $kind = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
        $name = Str::random(32).'.'.($kind === 'video' ? 'mp4' : ($file->guessExtension() ?: 'jpg'));
        $path = $file->storeAs(self::LOCAL_DIR, $name, 'public');

        return ['kind' => $kind, 'source' => 'local', 'ref' => (string) $path];
    }

    /** @param  array<string, mixed>  $item */
    public function isValidReference(array $item): bool
    {
        $ref = (string) ($item['ref'] ?? '');

        return match ($item['source'] ?? null) {
            'cloudinary' => $this->usesCloudinary()
                && preg_match('#^'.preg_quote(self::FOLDER, '#').'/[A-Za-z0-9_-]{1,120}$#', $ref) === 1,
            'local' => preg_match('#^'.self::LOCAL_DIR.'/[A-Za-z0-9]{32}\.(jpe?g|png|webp|mp4|mov)$#', $ref) === 1
                && Storage::disk('public')->exists($ref),
            default => false,
        };
    }

    /** @param  array{kind: string, source: string, ref: string}  $item */
    public function publishUrl(array $item, string $crop): string
    {
        if ($item['source'] === 'local') {
            return Storage::disk('public')->url($item['ref']);
        }

        return $item['kind'] === 'video'
            ? $this->cloudinaryUrl('video', self::VIDEO_TRANSFORMATION, $item['ref'], '.mp4')
            : $this->cloudinaryUrl('image', self::IMAGE_TRANSFORMATIONS[$crop] ?? self::IMAGE_TRANSFORMATIONS['4:5'], $item['ref']);
    }

    /**
     * A small still for the back-office (a video's first frame).
     *
     * @param  array{kind: string, source: string, ref: string}  $item
     */
    public function previewUrl(array $item): string
    {
        if ($item['source'] === 'local') {
            return Storage::disk('public')->url($item['ref']);
        }

        return $item['kind'] === 'video'
            ? $this->cloudinaryUrl('video', 'so_0,c_fill,ar_4:5,w_480', $item['ref'], '.jpg')
            : $this->cloudinaryUrl('image', 'c_fill,g_auto,ar_4:5,w_480/f_auto,q_auto', $item['ref']);
    }

    private function cloudinaryUrl(string $resource, string $transformation, string $publicId, string $extension = ''): string
    {
        $encoded = implode('/', array_map(rawurlencode(...), explode('/', $publicId)));

        return 'https://res.cloudinary.com/'.$this->config('cloud')."/{$resource}/upload/{$transformation}/{$encoded}{$extension}";
    }

    private function config(string $key): mixed
    {
        return config("filesystems.disks.cloudinary.{$key}");
    }
}
