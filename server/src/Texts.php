<?php
declare(strict_types=1);

namespace KK;

use DateTimeImmutable;

/** Workshop-Titel und Datumsformat in DE/RO (ohne intl-Erweiterung). */
final class Texts
{
    public const WORKSHOPS = [
        'archetypen'           => ['de' => 'Archetypen im Dialog', 'ro' => 'Arhetipuri în dialog'],
        'symptomaufstellungen' => ['de' => 'Symptomaufstellungen', 'ro' => 'Constelații ale simptomelor'],
    ];

    private const MONTHS = [
        'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
        'ro' => ['ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'],
    ];

    private const WEEKDAYS = [ // ISO: 1 = Montag
        'de' => [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'],
        'ro' => [1 => 'luni', 'marți', 'miercuri', 'joi', 'vineri', 'sâmbătă', 'duminică'],
    ];

    public static function lang(?string $lang): string
    {
        return $lang === 'ro' ? 'ro' : 'de';
    }

    public static function workshop(string $key, string $lang): string
    {
        return self::WORKSHOPS[$key][self::lang($lang)] ?? $key;
    }

    /** „23. Januar 2027“ / „23 ianuarie 2027“ */
    public static function date(DateTimeImmutable|string $d, string $lang): string
    {
        $d = is_string($d) ? Clock::parse($d) : $d;
        $lang = self::lang($lang);
        $month = self::MONTHS[$lang][(int) $d->format('n') - 1];
        return $lang === 'de'
            ? $d->format('j') . '. ' . $month . ' ' . $d->format('Y')
            : $d->format('j') . ' ' . $month . ' ' . $d->format('Y');
    }

    /** „Samstag, 23. Januar 2027 · 10:00–16:00 Uhr“ */
    public static function when(array $course, string $lang): string
    {
        $lang = self::lang($lang);
        $start = Clock::parse($course['start_at']);
        $day = self::WEEKDAYS[$lang][(int) $start->format('N')] . ', ' . self::date($start, $lang);
        $time = $start->format('H:i');
        if (!empty($course['end_at'])) {
            $time .= '–' . Clock::parse($course['end_at'])->format('H:i');
        }
        return $day . ' · ' . $time . ($lang === 'de' ? ' Uhr' : '');
    }

    public static function price(?string $eur, string $lang): string
    {
        if ($eur === null) {
            return $lang === 'ro' ? 'Preț la cerere' : 'Preis auf Anfrage';
        }
        $v = (float) $eur;
        $decimals = fmod($v, 1.0) === 0.0 ? 0 : 2;
        return number_format($v, $decimals, ',', '.') . ' €';
    }

    public static function location(array $course, string $lang): string
    {
        return self::lang($lang) === 'ro' ? $course['location_ro'] : $course['location_de'];
    }
}
