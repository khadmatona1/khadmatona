<?php

namespace App\Modules\Rental\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An Airbnb / Booking.com iCal export link, imported every 15 minutes. */
class CalendarFeed extends Model
{
    protected $table = 'rental_calendar_feeds';

    protected $fillable = ['rental_property_id', 'channel', 'url', 'last_synced_at', 'last_error', 'events_count'];

    protected $hidden = ['url'];

    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'last_synced_at' => 'datetime',
            'events_count' => 'integer',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(ManagedProperty::class, 'rental_property_id')->withoutGlobalScopes();
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(CalendarBlock::class, 'feed_id');
    }

    /** The link with its secret masked, for display. */
    public function maskedUrl(): string
    {
        $parts = parse_url((string) $this->url);

        return ($parts['host'] ?? '?').(isset($parts['path']) ? preg_replace('#/[^/]{6,}(?=/|$|\.ics)#', '/…', $parts['path']) : '');
    }
}
