<?php
declare(strict_types=1);

namespace KK;

use DateTimeImmutable;

/** Termine: Lesen, belegte Plätze zählen, Zustand ableiten. */
final class Courses
{
    /**
     * Belegte Plätze = bestätigte Anmeldungen + laufende Zahlungen.
     * Eine pending-Anmeldung zählt, solange expires_at in der Zukunft liegt oder NULL ist
     * (NULL = Zahlung angestoßen, aber verzögert, z. B. SEPA-Lastschrift).
     */
    public const SEAT_CONDITION = "(r.status = 'confirmed' OR (r.status = 'pending' AND (r.expires_at IS NULL OR r.expires_at > :now)))";

    public static function find(string $id, bool $forUpdate = false): ?array
    {
        return Db::one('SELECT * FROM courses WHERE id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$id]);
    }

    public static function booked(string $courseId, ?DateTimeImmutable $now = null): int
    {
        $row = Db::one(
            'SELECT COUNT(*) AS n FROM registrations r WHERE r.course_id = :id AND ' . self::SEAT_CONDITION,
            ['id' => $courseId, 'now' => Clock::sql($now ?? Clock::now())],
        );
        return (int) $row['n'];
    }

    /** Alle Termine ab gestern, mit belegten Plätzen (für die API und den Admin). */
    public static function listWithBooked(?string $from = null): array
    {
        $now = Clock::now();
        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM registrations r WHERE r.course_id = c.id AND ' . self::SEAT_CONDITION . ') AS booked
                FROM courses c';
        $params = ['now' => Clock::sql($now)];
        if ($from !== null) {
            $sql .= ' WHERE c.start_at >= :from';
            $params['from'] = $from;
        }
        $sql .= ' ORDER BY c.start_at';
        return Db::all($sql, $params);
    }

    /** Öffentliche Darstellung – dieselben Felder wie js/courses-data.js, ohne Personendaten. */
    public static function toApi(array $c): array
    {
        $price = $c['price_eur'] === null ? null : (float) $c['price_eur'];
        if ($price !== null && fmod($price, 1.0) === 0.0) {
            $price = (int) $price;
        }
        return [
            'id'                   => $c['id'],
            'workshop'             => $c['workshop'],
            'start'                => Clock::parse($c['start_at'])->format('Y-m-d\TH:i'),
            'end'                  => $c['end_at'] ? Clock::parse($c['end_at'])->format('Y-m-d\TH:i') : null,
            'location'             => ['de' => $c['location_de'], 'ro' => $c['location_ro']],
            'priceEur'             => $price,
            'maxSeats'             => (int) $c['max_seats'],
            'minSeats'             => (int) $c['min_seats'],
            'booked'               => (int) $c['booked'],
            'registrationDeadline' => $c['registration_deadline'],
            'status'               => $c['status'],
        ];
    }

    /** Ende des letzten Anmeldetags (23:59:59). */
    public static function deadlineEnd(array $c): DateTimeImmutable
    {
        return Clock::parse($c['registration_deadline'] . ' 23:59:59');
    }

    /**
     * Abgeleiteter Zustand – gleiche Regel wie courseState() in js/booking.js.
     * key: 'open' | 'full' | 'closed' | 'cancelled'
     */
    public static function state(array $c, int $booked, ?DateTimeImmutable $now = null): array
    {
        $now ??= Clock::now();
        $free = max(0, (int) $c['max_seats'] - $booked);
        $missing = max(0, (int) $c['min_seats'] - $booked);
        $key = 'open';
        if ($c['status'] === 'cancelled') {
            $key = 'cancelled';
        } elseif ($free === 0) {
            $key = 'full';
        } elseif ($now > self::deadlineEnd($c) || $now >= Clock::parse($c['start_at'])) {
            $key = 'closed';
        }
        return ['key' => $key, 'free' => $free, 'missing' => $missing, 'takesPlace' => $c['status'] === 'confirmed' || $missing === 0];
    }

    /** Neue, eindeutige ID: workshop-YYYY-MM-DD (bei mehreren Terminen am selben Tag -2, -3 …). */
    public static function newId(string $workshop, string $date): string
    {
        $base = $workshop . '-' . $date;
        $id = $base;
        for ($i = 2; self::find($id) !== null; $i++) {
            $id = $base . '-' . $i;
        }
        return $id;
    }
}
