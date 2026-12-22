<?php

namespace App\Modules\Rental\Domain\Models;

use App\Modules\Rental\Domain\Enums\ReservationChannel;
use App\Modules\Rental\Domain\Enums\ReservationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * What a guest completes and signs online before a stay, behind a secret link.
 *
 * kind "contract": the rental contract with a copy of the ID.
 * kind "registration": only the guest form the law asks of a lodging (law
 * 80-14, art. 37). Used for Airbnb, whose rules forbid a separate rental
 * contract and keeping an ID copy unless the law requires it.
 */
class StayContract extends Model
{
    use LogsActivity;

    public const CONTRACT = 'contract';

    public const REGISTRATION = 'registration';

    /** A signed page stays readable by the guest this long after the stay. */
    private const SIGNED_LINK_DAYS = 30;

    protected $table = 'rental_stay_contracts';

    protected $attributes = ['kind' => self::CONTRACT];

    protected $fillable = [
        'booking_request_id', 'reservation_id', 'kind', 'access_token', 'access_token_hash',
        'full_name', 'sex', 'nationality', 'residence_country', 'document_type', 'identity_number', 'birth_date', 'birth_place',
        'address', 'children_count', 'occupants', 'estimated_arrival_time',
        'identity_document_path', 'identity_document_back_path', 'identity_purged_at', 'signature_path', 'contract_snapshot',
        'terms_accepted_at', 'signed_at', 'signed_ip', 'signed_user_agent', 'expires_at',
        'opened_at', 'whatsapp_sent_at', 'email_sent_at', 'whatsapp_status', 'reminded_at',
    ];

    protected $hidden = ['access_token', 'access_token_hash', 'identity_document_path', 'identity_document_back_path', 'signature_path'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'birth_date' => 'date:Y-m-d',
            'children_count' => 'integer',
            'occupants' => 'array',
            'contract_snapshot' => 'array',
            'terms_accepted_at' => 'datetime',
            'signed_at' => 'datetime',
            'expires_at' => 'datetime',
            'identity_purged_at' => 'datetime',
            'opened_at' => 'datetime',
            'whatsapp_sent_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    /** Never the guest's identity: the activity log would keep a second copy of it forever. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['reservation_id', 'kind', 'signed_at', 'identity_purged_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public static function kindFor(ReservationChannel $channel): string
    {
        return $channel === ReservationChannel::Airbnb ? self::REGISTRATION : self::CONTRACT;
    }

    public function bookingRequest(): BelongsTo
    {
        return $this->belongsTo(BookingRequest::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function isRegistration(): bool
    {
        return $this->kind === self::REGISTRATION;
    }

    /** Unsigned: usable until the end of the stay. Signed: readable a little longer. */
    public function isClosed(): bool
    {
        $stay = $this->reservation;
        if (! $stay || $stay->status === ReservationStatus::Cancelled) {
            return true;
        }
        $lastDay = CarbonImmutable::parse($stay->check_out_date->toDateString(), config('app.business_timezone'))->endOfDay();

        return $this->signed_at ? $lastDay->addDays(self::SIGNED_LINK_DAYS)->isPast() : $lastDay->isPast();
    }

    public function url(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/stay-contract/'.rawurlencode($this->access_token);
    }

    /** @return array{kind: string, status: string, signed_at: ?string, sent: bool} */
    public function summary(): array
    {
        return [
            'kind' => $this->kind,
            'status' => $this->signed_at ? 'signed' : ($this->opened_at ? 'opened' : 'pending_signature'),
            'signed_at' => $this->signed_at?->toIso8601String(),
            'sent' => $this->whatsapp_sent_at !== null || $this->email_sent_at !== null,
        ];
    }
}
