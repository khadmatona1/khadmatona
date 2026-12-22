<?php

namespace App\Modules\Rental\Application;

use App\Core\Notification\Notifications\SystemAlert;
use App\Core\Support\Contracts\AgencyIdentity;
use App\Core\Support\Contracts\PropertyDirectory;
use App\Models\User;
use App\Modules\Rental\Application\Jobs\SendStayContractLink;
use App\Modules\Rental\Domain\Enums\ReservationStatus;
use App\Modules\Rental\Domain\Models\BookingRequest;
use App\Modules\Rental\Domain\Models\Reservation;
use App\Modules\Rental\Domain\Models\StayContract;
use App\Modules\Rental\Domain\Support\Money;
use App\Modules\Rental\Infrastructure\StayContractFiles;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;

/** The digital contract of a stay: its secret link, what the guest sees, and the signature. */
class StayContractService
{
    public function __construct(
        private readonly PropertyDirectory $properties,
        private readonly AgencyIdentity $agency,
        private readonly StayContractFiles $files,
    ) {}

    /** A new reservation: creates its link and sends it to the guest. */
    public function open(Reservation $reservation, ?BookingRequest $booking = null): ?StayContract
    {
        $today = CarbonImmutable::now((string) config('app.business_timezone'))->toDateString();
        if ($reservation->check_out_date->toDateString() < $today) {
            return null; // A past stay entered for the accounts: nothing to sign.
        }
        $contract = $this->ensure($reservation, $booking);

        // Airbnb guests are only contacted inside Airbnb: the team pastes the link there.
        if ($contract->wasRecentlyCreated && ! $contract->isRegistration()) {
            SendStayContractLink::dispatch($contract->id)->afterCommit();
        }

        return $contract;
    }

    public function ensure(Reservation $reservation, ?BookingRequest $booking = null): StayContract
    {
        $token = Str::random(64);
        $kind = StayContract::kindFor($reservation->channel);

        $contract = StayContract::firstOrCreate(
            ['reservation_id' => $reservation->id],
            [
                'booking_request_id' => $booking?->id,
                'kind' => $kind,
                'access_token' => $token,
                'access_token_hash' => hash('sha256', $token),
                'expires_at' => $reservation->check_out_date->copy()->endOfDay(),
            ],
        );
        if (! $contract->signed_at && $contract->kind !== $kind) {
            $contract->update(['kind' => $kind]); // The channel was corrected after the stay was entered.
        }

        return $contract;
    }

    public function find(string $token): StayContract
    {
        $contract = StayContract::query()
            ->with(['bookingRequest', 'reservation'])
            ->where('access_token_hash', hash('sha256', $token))
            ->firstOrFail();

        if ($contract->isClosed()) {
            throw new GoneHttpException(__('stay_contract.expired'));
        }

        return $contract;
    }

    /** Off until the CNDP authorises it (law 09-08, art. 12): the team then checks IDs on arrival only. */
    public function asksIdentity(): bool
    {
        return $this->agency->current()['asks_identity'];
    }

    public function markOpened(StayContract $contract): void
    {
        if (! $contract->opened_at && ! $contract->signed_at) {
            $contract->update(['opened_at' => now()]);
        }
    }

    public function details(StayContract $contract): array
    {
        // A signed contract shows what was signed, whatever changed on the stay since.
        $signed = $contract->signed_at ? ($contract->contract_snapshot ?? []) : [];
        $live = $this->live($contract);

        return [
            'reference' => $signed['reference'] ?? $live['reference'],
            'kind' => $contract->kind,
            'status' => $contract->signed_at ? 'signed' : 'pending_signature',
            'asks_identity' => $this->asksIdentity(),
            'agency' => $signed['agency'] ?? $live['agency'],
            'agency_stamp' => $contract->signed_at && ! $contract->isRegistration() ? $this->agency->current()['stamp'] : '',
            'guest' => $signed['guest'] ?? $live['guest'],
            'stay' => $signed['stay'] ?? $live['stay'],
            // Contracts signed before the full terms existed carry none.
            'terms' => $contract->signed_at ? ($signed['terms'] ?? []) : $live['terms'],
            'privacy' => $signed['privacy'] ?? $live['privacy'],
            'contract' => $contract->signed_at ? [
                'full_name' => $contract->full_name ?? $signed['guest']['name'] ?? $live['guest']['name'],
                'sex' => $contract->sex,
                'nationality' => $contract->nationality,
                'residence_country' => $contract->residence_country,
                'document_type' => $contract->document_type,
                'identity_number' => $contract->identity_number,
                'birth_date' => $contract->birth_date->toDateString(),
                'birth_place' => $contract->birth_place,
                'address' => $contract->address,
                'children_count' => $contract->children_count ?? 0,
                'occupants' => $contract->occupants ?? [],
                'estimated_arrival_time' => $contract->estimated_arrival_time ? substr($contract->estimated_arrival_time, 0, 5) : null,
                'signed_at' => $contract->signed_at->toIso8601String(),
                'signature' => $this->files->signatureDataUrl($contract),
            ] : null,
            'expires_at' => $contract->reservation->check_out_date->copy()->endOfDay()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> The contract as it reads now, in the current language. */
    private function live(StayContract $contract): array
    {
        $stay = $contract->reservation;
        $agency = $this->agency->current();
        $asksIdentity = $agency['asks_identity'];
        unset($agency['stamp'], $agency['asks_identity']);
        $title = $this->properties->titles([$stay->property_id])[$stay->property_id] ?? __('stay_contract.property');
        $total = Money::toMad($stay->total_amount);
        $values = [
            'agency' => $agency['name'], 'address' => $agency['address'], 'phone' => $agency['phone'], 'property' => $title,
            'check_in' => $stay->check_in_date->format('d/m/Y'), 'check_out' => $stay->check_out_date->format('d/m/Y'),
            'guests' => $stay->guests_count, 'total' => number_format($total, 2, ',', "\u{00A0}"),
            'months' => (int) round(config('rental.identity_retention_days') / 30.4),
        ];
        if (app()->getLocale() === 'ar') {
            // Isolated, so Latin names, dates and phone numbers keep their order inside Arabic text.
            $values = array_map(fn ($value) => "\u{2068}{$value}\u{2069}", $values);
        }
        $privacy = __('stay_contract.privacy', [...$values, 'identity' => match (true) {
            ! $asksIdentity => __('stay_contract.privacy_id_on_arrival'),
            $contract->isRegistration() => '',
            default => __('stay_contract.privacy_id_copy', $values),
        }]);
        $privacy = str_replace('  ', ' ', $privacy);
        if ($agency['cndp'] !== '') {
            $privacy .= ' '.__('stay_contract.privacy_cndp', ['number' => $agency['cndp']]);
        }

        return [
            'reference' => $contract->bookingRequest?->reference ?? sprintf('KH-SEJ-%s-%04d', $contract->created_at->format('Y'), $contract->id),
            'agency' => $agency,
            'guest' => ['name' => $stay->guest_name, 'phone' => $stay->guest_phone, 'email' => $stay->guest_email],
            'stay' => [
                'property_title' => $title,
                'guests_count' => $stay->guests_count,
                'check_in_date' => $stay->check_in_date->toDateString(),
                'check_out_date' => $stay->check_out_date->toDateString(),
                // The price of an Airbnb stay is between the guest and Airbnb.
                'total_amount' => $contract->isRegistration() ? null : $total,
                'currency' => 'MAD',
            ],
            'terms' => $contract->isRegistration() ? [] : array_map(fn (array $article) => [
                'title' => $article['title'],
                'body' => strtr($article['body'], collect($values)->mapWithKeys(fn ($v, $k) => [':'.$k => (string) $v])->all()),
            ], (array) trans('stay_contract.terms')),
            'privacy' => $privacy,
        ];
    }

    public function sign(StayContract $contract, array $attributes, ?UploadedFile $front, ?UploadedFile $back, ?string $ip, ?string $userAgent): StayContract
    {
        if ($contract->signed_at) {
            return $contract;
        }

        $signature = base64_decode(substr($attributes['signature'], strlen('data:image/png;base64,')), true);
        if ($signature === false || ! str_starts_with($signature, "\x89PNG\r\n\x1a\n")) {
            throw ValidationException::withMessages(['signature' => __('stay_contract.invalid_signature')]);
        }
        unset($attributes['signature'], $attributes['accept_terms'], $attributes['accept_privacy']);
        if ($contract->isRegistration()) {
            $front = $back = null;
        }

        $signed = DB::transaction(function () use ($contract, $attributes, $signature, $front, $back, $ip, $userAgent) {
            $locked = StayContract::query()->with(['bookingRequest', 'reservation'])->lockForUpdate()->findOrFail($contract->id);
            if ($locked->signed_at) {
                return $locked;
            }

            $signedAt = now();
            $locked->update([
                ...$attributes,
                'signature_path' => $this->files->store($locked, 'signature.png', $signature),
                'identity_document_path' => $front ? $this->files->storeUpload($locked, 'identity-front', $front) : null,
                'identity_document_back_path' => $back ? $this->files->storeUpload($locked, 'identity-back', $back) : null,
                'contract_snapshot' => [
                    ...$this->live($locked),
                    'client' => $attributes,
                    'language' => app()->getLocale(),
                    // Lets us show later that the stored files are the ones that were signed.
                    'sha256' => array_filter([
                        'signature' => hash('sha256', $signature),
                        'identity_front' => $front ? hash_file('sha256', $front->getRealPath()) : null,
                        'identity_back' => $back ? hash_file('sha256', $back->getRealPath()) : null,
                    ]),
                    'terms_accepted_at' => $signedAt->toIso8601String(),
                    'signed_at' => $signedAt->toIso8601String(),
                ],
                'terms_accepted_at' => $signedAt,
                'signed_at' => $signedAt,
                'signed_ip' => $ip,
                'signed_user_agent' => Str::limit((string) $userAgent, 490, ''),
            ]);

            return $locked->refresh()->load(['bookingRequest', 'reservation']);
        });

        if (! $contract->signed_at && $signed->wasChanged('signed_at')) {
            $this->announce($signed);
        }

        return $signed;
    }

    /** True when the stay changed after the guest signed. */
    public function isOutdated(StayContract $contract): bool
    {
        $signed = $contract->contract_snapshot['stay'] ?? null;
        if (! $contract->signed_at || ! $signed) {
            return false;
        }
        $live = $this->live($contract)['stay'];

        // Loose: JSON gives back 1500 for 1500.0.
        return collect(['check_in_date', 'check_out_date', 'guests_count', 'total_amount'])
            ->contains(fn (string $key) => ($signed[$key] ?? null) != $live[$key]);
    }

    /** Signed contracts of cancelled stays are kept, but nothing more is sent. */
    public function canSend(StayContract $contract): bool
    {
        return ! $contract->signed_at && ! $contract->isClosed()
            && $contract->reservation->status !== ReservationStatus::CheckedOut;
    }

    private function announce(StayContract $contract): void
    {
        $stay = $contract->reservation;
        $alert = new SystemAlert(
            ($contract->isRegistration() ? 'Fiche voyageur remplie · ' : 'Contrat de séjour signé · ').$stay->guest_name,
            'Arrivée le '.$stay->check_in_date->format('d/m/Y').($contract->estimated_arrival_time ? ' vers '.substr($contract->estimated_arrival_time, 0, 5) : '').'. À voir dans Gestion locative > Réservations.',
        );
        User::role('Admin')->where('is_active', true)->get()->each(fn (User $user) => $user->notify($alert));
    }
}
