<?php

namespace App\Modules\Property\Infrastructure\Repositories;

use App\Core\Media\SocialImageUrl;
use App\Core\Support\Contracts\PropertyDirectory;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\Property\Http\Resources\PropertyResource;
use Illuminate\Support\Facades\DB;

class EloquentPropertyDirectory implements PropertyDirectory
{
    public function bookingListings(array $ids, int $page, string $search): array
    {
        $properties = Property::query()->with(['city.translations', 'district.translations', 'media'])
            ->whereIn('id', $ids)->where('approval_status', 'approved')->where('status', 'disponible')
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(12, ['*'], 'page', $page);

        return [
            'properties' => PropertyResource::collection($properties)->resolve(),
            'pagination' => ['current_page' => $properties->currentPage(), 'last_page' => $properties->lastPage(), 'per_page' => $properties->perPage(), 'total' => $properties->total()],
        ];
    }

    public function isPubliclyAvailable(int $id): bool
    {
        return Property::query()->whereKey($id)->where('approval_status', 'approved')->where('status', 'disponible')->exists();
    }

    public function socialListing(int $id): ?array
    {
        $property = Property::query()->with(['city.translations', 'district.translations', 'media'])->find($id);

        if ($property === null) {
            return null;
        }

        return [
            'title' => $property->title,
            'type' => $property->type->value,
            'transaction_type' => $property->transaction_type,
            'price_period' => $property->price_period,
            'city' => $property->city?->translate('name', 'fr'),
            'district' => $property->district?->translate('name', 'fr'),
            'price_cents' => $property->price,
            'surface' => $property->surface,
            'bedrooms' => $property->bedrooms,
            'bathrooms' => $property->bathrooms,
            'url' => rtrim((string) config('app.frontend_url'), '/').'/properties/'.$property->id,
            'image_urls' => $property->getMedia('gallery')->map(fn ($media) => SocialImageUrl::for($media))->values()->all(),
            'created_at' => $property->created_at->toIso8601String(),
        ];
    }

    public function matchListings(array $criteria, int $limit = 3): array
    {
        $min = $criteria['min_cents'] ?? null;
        $max = $criteria['max_cents'] ?? null;
        $types = array_values(array_filter($criteria['types'] ?? []));

        $candidates = Property::query()->with(['city.translations', 'district.translations'])
            ->where('approval_status', 'approved')->where('status', 'disponible')
            ->where('transaction_type', $criteria['transaction'])
            ->when(($criteria['period'] ?? null) !== null, fn ($q) => $q->where('price_period', $criteria['period']))
            ->when($types !== [], fn ($q) => $q->whereIn('type', $types))
            ->when($min !== null, fn ($q) => $q->where('price', '>=', $min))
            ->when($max !== null, fn ($q) => $q->where('price', '<=', $max))
            ->where('price', '>', 0)
            ->limit(60)->get();

        $target = $criteria['target_cents'] ?? ($min !== null && $max !== null ? intdiv($min + $max, 2) : ($min ?? $max ?? 0));
        $district = mb_strtolower(trim((string) ($criteria['district'] ?? '')));
        $front = rtrim((string) config('app.frontend_url'), '/');

        return $candidates
            ->map(fn (Property $p) => [
                'id' => $p->id,
                'title' => (string) $p->title,
                'type' => $p->type->value,
                'transaction_type' => $p->transaction_type,
                'price_period' => $p->price_period,
                'city' => $p->city?->translate('name', 'fr'),
                'district' => $p->district?->translate('name', 'fr'),
                'price_cents' => (int) $p->price,
                'surface' => (int) $p->surface,
                'bedrooms' => (int) $p->bedrooms,
                'bathrooms' => (int) $p->bathrooms,
                'url' => $front.'/properties/'.$p->id,
            ])
            ->sortBy(fn (array $l) => [
                $district !== '' && $l['district'] !== null && str_contains(mb_strtolower($l['district']), $district) ? 0 : 1,
                abs($l['price_cents'] - $target),
            ])
            ->take($limit)->values()->all();
    }

    public function financeCards(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $properties = Property::withTrashed()->with('media')->whereIn('id', $ids)->get(['id', 'title', 'owner_contact_id']);
        // Contacts by table name only - Contact is a peer module (PROJECT_RULES.md §3).
        $owners = DB::table('contacts')->whereIn('id', $properties->pluck('owner_contact_id')->filter()->unique())->pluck('name', 'id')->all();

        return $properties->mapWithKeys(fn (Property $property) => [$property->id => [
            'title' => (string) $property->title,
            'cover_image' => $property->getFirstMediaUrl('gallery', 'medium') ?: null,
            'owner_contact_id' => $property->owner_contact_id ? (int) $property->owner_contact_id : null,
            'owner_name' => $owners[$property->owner_contact_id] ?? null,
        ]])->all();
    }

    public function titles(array $ids): array
    {
        return Property::withTrashed()->whereIn('id', $ids)->pluck('title', 'id')->all();
    }

    public function search(string $search): array
    {
        return Property::query()->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->orderBy('title')->limit(50)->get(['id', 'title'])->toArray();
    }
}
