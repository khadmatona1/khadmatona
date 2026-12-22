<?php

namespace App\Modules\Rental\Infrastructure;

use App\Modules\Rental\Domain\Models\StayContract;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * ID copies and signatures of the guests, on the private disk. Written
 * encrypted (".enc"), so neither the disk nor a backup shows a passport.
 * Files from before encryption are still read as they are.
 */
class StayContractFiles
{
    private const SUFFIX = '.enc';

    public function store(StayContract $contract, string $name, string $content): string
    {
        $path = 'stay-contracts/'.$contract->id.'/'.$name.self::SUFFIX;
        if (! $this->disk()->put($path, Crypt::encryptString($content))) {
            throw ValidationException::withMessages(['identity_document' => __('stay_contract.storage_failed')]);
        }

        return $path;
    }

    public function storeUpload(StayContract $contract, string $name, UploadedFile $file): string
    {
        return $this->store($contract, $name.'.'.$file->extension(), (string) $file->get());
    }

    /** @return array{content: string, mime: string}|null */
    public function read(?string $path): ?array
    {
        if (! $path || ! $this->disk()->exists($path)) {
            return null;
        }
        $content = (string) $this->disk()->get($path);
        $name = $path;
        if (str_ends_with($path, self::SUFFIX)) {
            $content = Crypt::decryptString($content);
            $name = substr($path, 0, -strlen(self::SUFFIX));
        }

        return ['content' => $content, 'mime' => match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'heic' => 'image/heic',
            default => 'image/jpeg',
        }];
    }

    public function signatureDataUrl(StayContract $contract): ?string
    {
        $file = $this->read($contract->signature_path);

        return $file ? 'data:image/png;base64,'.base64_encode($file['content']) : null;
    }

    public function deleteIdentity(StayContract $contract): void
    {
        $this->disk()->delete(array_values(array_filter([$contract->identity_document_path, $contract->identity_document_back_path])));
        $contract->update(['identity_document_path' => null, 'identity_document_back_path' => null, 'identity_purged_at' => now()]);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
