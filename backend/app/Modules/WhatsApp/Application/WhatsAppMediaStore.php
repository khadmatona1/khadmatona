<?php

namespace App\Modules\WhatsApp\Application;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Photos and videos the commercials send on WhatsApp (from the composer or
 * attached to an "étiquette"). Same flow as the social posts: the browser
 * uploads straight to Cloudinary with a ticket signed here, and we keep the
 * public_id; Meta then downloads a link built from it. Without Cloudinary
 * (local dev) files go to the public disk.
 */
class WhatsAppMediaStore
{
    public const FOLDER = 'khadmatona/whatsapp';

    private const LOCAL_DIR = 'whatsapp-media';

    /** WhatsApp: images JPEG/PNG up to 5 MB, videos MP4 (H.264 + AAC) up to 16 MB. */
    private const IMAGE_TRANSFORMATION = 'c_limit,w_1600/f_jpg,q_auto:good';

    private const VIDEO_TRANSFORMATION = 'c_limit,w_1280/vc_h264,ac_aac,q_auto:eco';

    public function usesCloudinary(): bool
    {
        return filled($this->config('cloud')) && filled($this->config('key')) && filled($this->config('secret'));
    }

    /** @return array<string, mixed> */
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

        if (! in_array($item['kind'] ?? null, ['image', 'video'], true)) {
            return false;
        }

        return match ($item['source'] ?? null) {
            'cloudinary' => $this->usesCloudinary()
                && preg_match('#^'.preg_quote(self::FOLDER, '#').'/[A-Za-z0-9_-]{1,120}$#', $ref) === 1,
            'local' => preg_match('#^'.self::LOCAL_DIR.'/[A-Za-z0-9]{32}\.(jpe?g|png|webp|mp4|mov)$#', $ref) === 1
                && Storage::disk('public')->exists($ref),
            default => false,
        };
    }

    /**
     * Keeps only kind/source/ref of a client-sent item and adds its preview.
     *
     * @param  array<string, mixed>  $item
     * @return array{kind: string, source: string, ref: string, preview_url: string}
     */
    public function normalize(array $item): array
    {
        $clean = ['kind' => (string) $item['kind'], 'source' => (string) $item['source'], 'ref' => (string) $item['ref']];

        return $clean + ['preview_url' => $this->previewUrl($clean)];
    }

    /** @param  array{kind: string, source: string, ref: string}  $item */
    public function sendUrl(array $item): string
    {
        if ($item['source'] === 'local') {
            return Storage::disk('public')->url($item['ref']);
        }

        return $item['kind'] === 'video'
            ? $this->cloudinaryUrl('video', self::VIDEO_TRANSFORMATION, $item['ref'], '.mp4')
            : $this->cloudinaryUrl('image', self::IMAGE_TRANSFORMATION, $item['ref'], '.jpg');
    }

    /**
     * Whether Cloudinary has finished building a video's file (a long video is
     * transformed in the background and meanwhile served as a no-store
     * "processing" clip, which must not be handed to Meta).
     *
     * @param  array{kind: string, source: string, ref: string}  $item
     */
    public function isReady(array $item): bool
    {
        if ($item['kind'] !== 'video' || $item['source'] !== 'cloudinary') {
            return true;
        }

        try {
            $response = Http::timeout(20)->head($this->sendUrl($item));
        } catch (Throwable) {
            return true;
        }

        return ! str_contains(strtolower((string) $response->header('Cache-Control')), 'no-store');
    }

    /** @param  array{kind: string, source: string, ref: string}  $item */
    public function previewUrl(array $item): string
    {
        if ($item['source'] === 'local') {
            return Storage::disk('public')->url($item['ref']);
        }

        return $item['kind'] === 'video'
            ? $this->cloudinaryUrl('video', 'so_0,c_fill,w_480,h_360', $item['ref'], '.jpg')
            : $this->cloudinaryUrl('image', 'c_limit,w_640/f_auto,q_auto', $item['ref']);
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
