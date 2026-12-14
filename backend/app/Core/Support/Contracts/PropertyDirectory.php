<?php

namespace App\Core\Support\Contracts;

interface PropertyDirectory
{
    /** @return array<int, string> Historical titles, including archived properties. */
    public function titles(array $ids): array;

    /** @return array<int, array{id: int, title: string}> */
    public function search(string $search): array;

    public function isPubliclyAvailable(int $id): bool;

    public function bookingListings(array $ids, int $page, string $search): array;

    /**
     * Everything a social post needs, in French regardless of the request
     * locale. Null if the property doesn't exist.
     *
     * @return array{title: string, type: string, transaction_type: ?string, price_period: ?string, city: ?string, district: ?string, price_cents: int, surface: int, bedrooms: int, bathrooms: int, url: string, image_urls: array<int, string>, created_at: string}|null
     */
    public function socialListing(int $id): ?array;

    /**
     * Published, available properties for the WhatsApp lead bot, best first:
     * closest to `target_cents` (else the middle of the range), the ones in
     * `district` (French name, loose match) ahead of the others.
     *
     * @param  array{transaction: 'sale'|'rent', period?: ?string, types?: array<int, string>, min_cents?: ?int, max_cents?: ?int, target_cents?: ?int, district?: ?string}  $criteria
     * @return array<int, array{id: int, title: string, type: string, transaction_type: ?string, price_period: ?string, city: ?string, district: ?string, price_cents: int, surface: int, bedrooms: int, bathrooms: int, url: string}>
     */
    public function matchListings(array $criteria, int $limit = 3): array;

    /**
     * Title, cover photo and owner of each property (archived included), for finance reports.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{title: string, cover_image: ?string, owner_contact_id: ?int, owner_name: ?string}> Keyed by id.
     */
    public function financeCards(array $ids): array;
}
