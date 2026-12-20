<?php

namespace App\Modules\Rental\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dates taken on Airbnb / Booking.com, as their iCal link says ([start, end) like a stay). */
class CalendarBlock extends Model
{
    protected $table = 'rental_calendar_blocks';

    protected $fillable = ['feed_id', 'rental_property_id', 'uid', 'start_date', 'end_date', 'summary'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'rental_property_id' => 'integer'];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(CalendarFeed::class, 'feed_id');
    }
}
