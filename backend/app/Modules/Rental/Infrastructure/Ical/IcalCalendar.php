<?php

namespace App\Modules\Rental\Infrastructure\Ical;

use Carbon\CarbonImmutable;

/** Minimal RFC 5545 reader/writer: all-day VEVENTs, which is what Airbnb and Booking.com exchange. */
class IcalCalendar
{
    /**
     * @return list<array{uid: string, start: string, end: string, summary: ?string}> dates as Y-m-d, end exclusive
     */
    public static function parse(string $ics): array
    {
        if (! str_contains($ics, 'BEGIN:VCALENDAR')) {
            throw new \InvalidArgumentException('Not an iCal calendar.');
        }
        // Unfold continuation lines (RFC 5545 §3.1).
        $ics = preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $ics));
        $events = [];
        $current = null;
        foreach (explode("\n", $ics) as $line) {
            $line = rtrim($line, "\r");
            if ($line === 'BEGIN:VEVENT') {
                $current = [];

                continue;
            }
            if ($line === 'END:VEVENT') {
                if ($current !== null && isset($current['DTSTART'])) {
                    $start = self::date($current['DTSTART']);
                    $end = isset($current['DTEND']) ? self::date($current['DTEND']) : $start->addDay();
                    if ($end->lessThanOrEqualTo($start)) {
                        $end = $start->addDay();
                    }
                    $uid = $current['UID'] ?? sha1($start->toDateString().$end->toDateString().($current['SUMMARY'] ?? ''));
                    $events[] = [
                        'uid' => mb_substr($uid, 0, 255),
                        'start' => $start->toDateString(),
                        'end' => $end->toDateString(),
                        'summary' => isset($current['SUMMARY']) ? mb_substr(self::unescape($current['SUMMARY']), 0, 255) : null,
                    ];
                }
                $current = null;

                continue;
            }
            if ($current === null || ! str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            $key = strtoupper(explode(';', $name, 2)[0]);
            if (in_array($key, ['DTSTART', 'DTEND', 'UID', 'SUMMARY'], true)) {
                $current[$key] = trim($value);
            }
        }

        return $events;
    }

    private static function date(string $value): CarbonImmutable
    {
        // 20261220 or 20261220T140000(Z): stays are whole days, the time is dropped.
        if (! preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $m)) {
            throw new \InvalidArgumentException("Bad iCal date: {$value}");
        }

        return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    private static function unescape(string $text): string
    {
        return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $text);
    }

    /**
     * @param  iterable<array{uid: string, start: string, end: string, summary: string}>  $events
     */
    public static function write(string $name, iterable $events): string
    {
        $stamp = gmdate('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Khadmatona Group//Calendrier//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($name),
        ];
        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.$event['uid'];
            $lines[] = 'DTSTAMP:'.$stamp;
            $lines[] = 'DTSTART;VALUE=DATE:'.str_replace('-', '', $event['start']);
            $lines[] = 'DTEND;VALUE=DATE:'.str_replace('-', '', $event['end']);
            $lines[] = 'SUMMARY:'.self::escape($event['summary']);
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
    }
}
