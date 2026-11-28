<?php
declare(strict_types=1);

namespace KK;

/** Anmeldungen: anlegen, Zahlung verbuchen, stornieren, ablaufen lassen. */
final class Registrations
{
    public static function find(int $id, bool $forUpdate = false): ?array
    {
        return Db::one('SELECT * FROM registrations WHERE id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$id]);
    }

    /** Prüft und normalisiert die Formulardaten. */
    public static function validate(array $in): array
    {
        $str = static fn (string $k, int $max): string => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $v = [
            'courseId' => $str('courseId', 64),
            'name'     => $str('name', 200),
            'email'    => $str('email', 254),
            'phone'    => $str('phone', 50),
            'message'  => $str('message', 2000),
            'lang'     => Texts::lang($in['lang'] ?? 'de'),
        ];
        if ($v['courseId'] === '') {
            throw new ApiError(422, 'invalid', '', 'courseId');
        }
        if ($v['name'] === '') {
            throw new ApiError(422, 'invalid', '', 'name');
        }
        if (filter_var($v['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new ApiError(422, 'invalid', '', 'email');
        }
        return $v;
    }

    /**
     * POST /api/registrations
     * @return array{status:string,checkoutUrl?:string}
     */
    public static function create(array $input, string $source = 'web'): array
    {
        $v = self::validate($input);
        $now = Clock::now();
        $holdMinutes = max(32, (int) Config::get('payments.hold_minutes', 35));

        // 1) Platz verbindlich prüfen und belegen – in einer Transaktion mit Sperre auf dem Termin.
        [$course, $reg, $stalePending] = Db::tx(function () use ($v, $now, $holdMinutes, $source) {
            $course = Courses::find($v['courseId'], true);
            if ($course === null) {
                throw new ApiError(404, 'not_found');
            }

            // Gleiche E-Mail hat noch eine laufende Zahlung? → alte Reservierung freigeben (neuer Versuch).
            $stale = Db::all(
                "SELECT * FROM registrations r WHERE r.course_id = :c AND LOWER(r.email) = LOWER(:e) AND r.status = 'pending'
                   AND r.expires_at > :now",
                ['c' => $course['id'], 'e' => $v['email'], 'now' => Clock::sql($now)],
            );
            foreach ($stale as $s) {
                Db::exec("UPDATE registrations SET status = 'cancelled', cancelled_at = ? WHERE id = ? AND status = 'pending'", [Clock::sql($now), $s['id']]);
            }

            $dup = Db::one(
                "SELECT id FROM registrations r WHERE r.course_id = :c AND LOWER(r.email) = LOWER(:e) AND " . Courses::SEAT_CONDITION,
                ['c' => $course['id'], 'e' => $v['email'], 'now' => Clock::sql($now)],
            );
            if ($dup !== null) {
                throw new ApiError(422, 'duplicate');
            }

            $state = Courses::state($course, Courses::booked($course['id'], $now), $now);
            if ($state['key'] === 'full') {
                throw new ApiError(409, 'full');
            }
            // Admin darf auch nach dem Anmeldeschluss noch eintragen (z. B. telefonische Anmeldung).
            if ($state['key'] === 'cancelled' || ($state['key'] === 'closed' && $source === 'web')) {
                throw new ApiError(422, 'closed');
            }

            $pay = $source === 'web' && Payments::required($course);
            Db::exec(
                'INSERT INTO registrations (course_id, name, email, phone, message, lang, status, source, created_at, expires_at, confirmed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $course['id'], $v['name'], $v['email'], $v['phone'] ?: null, $v['message'] ?: null, $v['lang'],
                    $pay ? 'pending' : 'confirmed', $source, Clock::sql($now),
                    $pay ? Clock::sql($now->modify("+{$holdMinutes} minutes")) : null,
                    $pay ? null : Clock::sql($now),
                ],
            );
            $reg = self::find((int) Db::pdo()->lastInsertId());
            return [$course, $reg, $stale];
        });

        foreach ($stalePending as $s) {
            if ($s['stripe_session_id']) {
                Payments::gateway()->expireCheckout($s['stripe_session_id']);
            }
        }

        // 2a) Ohne Online-Zahlung: sofort bestätigt.
        if ($reg['status'] === 'confirmed') {
            if ($source === 'web' || !empty($input['notify'])) {
                Mails::registrationConfirmed($course, $reg, false);
            }
            if ($source === 'web') {
                Mails::ownerNewRegistration($course, $reg, Courses::booked($course['id']), false);
            }
            return ['status' => 'confirmed'];
        }

        // 2b) Mit Stripe: Checkout-Session anlegen (außerhalb der Transaktion – Netzwerkaufruf).
        try {
            // Session läuft kurz vor der Reservierung ab, damit keine Zahlung auf einen freigegebenen Platz trifft.
            $expiresAt = min(Clock::parse($reg['expires_at'])->getTimestamp() - 60, $now->getTimestamp() + 24 * 3600);
            $session = Payments::gateway()->createCheckout($course, $reg, $expiresAt);
        } catch (\Throwable $e) {
            error_log('[kk] Stripe Checkout fehlgeschlagen: ' . $e->getMessage());
            Db::exec("UPDATE registrations SET status = 'cancelled', cancelled_at = ? WHERE id = ?", [Clock::sql(Clock::now()), $reg['id']]);
            throw new ApiError(502, 'payment_unavailable');
        }
        Db::exec('UPDATE registrations SET stripe_session_id = ? WHERE id = ?', [$session['id'], $reg['id']]);
        return ['status' => 'pending', 'checkoutUrl' => $session['url']];
    }

    /**
     * Zahlung erfolgreich (Webhook). Idempotent.
     * Kommt die Zahlung zu spät (Reservierung abgelaufen und Platz weg / Termin abgesagt) → automatische Erstattung.
     */
    public static function markPaid(int $regId, string $paymentIntent, ?int $amountCents): string
    {
        $pre = self::find($regId);
        if ($pre === null) {
            return 'unknown';
        }
        $now = Clock::now();
        $amount = $amountCents !== null ? number_format($amountCents / 100, 2, '.', '') : null;

        $outcome = Db::tx(function () use ($pre, $regId, $paymentIntent, $amount, $now) {
            $course = Courses::find($pre['course_id'], true); // immer zuerst den Termin sperren
            $reg = self::find($regId, true);
            if (in_array($reg['status'], ['confirmed', 'refunded'], true)) {
                return 'noop';
            }
            $holdsSeat = $reg['status'] === 'pending'
                && ($reg['expires_at'] === null || Clock::parse($reg['expires_at']) > $now);
            if ($course['status'] === 'cancelled') {
                $canConfirm = false;
            } elseif ($holdsSeat) {
                $canConfirm = true;
            } else { // Reservierung abgelaufen: nur bestätigen, wenn noch ein Platz frei ist
                $canConfirm = Courses::booked($course['id'], $now) < (int) $course['max_seats'];
            }
            Db::exec(
                "UPDATE registrations SET status = ?, confirmed_at = ?, cancelled_at = ?, expires_at = NULL, stripe_payment_intent = ?, amount_eur = ? WHERE id = ?",
                [$canConfirm ? 'confirmed' : 'cancelled', $canConfirm ? Clock::sql($now) : null, $canConfirm ? null : Clock::sql($now), $paymentIntent, $amount, $regId],
            );
            return $canConfirm ? 'confirmed' : 'late';
        });

        $course = Courses::find($pre['course_id']);
        $reg = self::find($regId);
        if ($outcome === 'confirmed') {
            Mails::registrationConfirmed($course, $reg, true);
            Mails::ownerNewRegistration($course, $reg, Courses::booked($course['id']), true);
        } elseif ($outcome === 'late') {
            self::refund($reg);
            Mails::lateRefund($course, self::find($regId));
            Mails::ownerNotice(
                'Zahlung automatisch erstattet: ' . $reg['name'],
                "Die Zahlung von {$reg['name']} ({$reg['email']}) für {$course['id']} kam nach Ablauf der Reservierung an; "
                . 'es war kein Platz mehr frei oder der Termin ist abgesagt. Der Betrag wurde automatisch erstattet.',
            );
        }
        return $outcome;
    }

    /** Checkout abgeschlossen, Zahlung aber verzögert (z. B. SEPA): Platz bleibt reserviert, ohne Ablauf. */
    public static function markAwaitingPayment(int $regId): void
    {
        Db::exec("UPDATE registrations SET expires_at = NULL WHERE id = ? AND status = 'pending'", [$regId]);
    }

    /** Verzögerte Zahlung fehlgeschlagen. */
    public static function markPaymentFailed(int $regId): void
    {
        $n = Db::exec("UPDATE registrations SET status = 'cancelled', cancelled_at = ? WHERE id = ? AND status = 'pending'", [Clock::sql(Clock::now()), $regId]);
        if ($n > 0) {
            $reg = self::find($regId);
            Mails::paymentFailed(Courses::find($reg['course_id']), $reg);
        }
    }

    /** Checkout-Session abgelaufen / abgebrochen → Platz freigeben. */
    public static function markExpired(int $regId): void
    {
        Db::exec("UPDATE registrations SET status = 'cancelled', cancelled_at = ? WHERE id = ? AND status = 'pending'", [Clock::sql(Clock::now()), $regId]);
    }

    /** Cron: abgelaufene Reservierungen freigeben (falls der Webhook nicht ankam). */
    public static function expireStale(): int
    {
        $now = Clock::sql(Clock::now());
        return Db::exec(
            "UPDATE registrations SET status = 'cancelled', cancelled_at = ? WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at <= ?",
            [$now, $now],
        );
    }

    /**
     * Erstattet eine bezahlte Anmeldung (falls bezahlt) und setzt den Status.
     * Ohne Zahlung → 'cancelled'. Gibt true zurück, wenn tatsächlich Geld erstattet wurde.
     * Schlägt die Erstattung fehl, bleibt der Status unverändert und die Ausnahme wird geworfen.
     */
    public static function refund(array $reg): bool
    {
        $now = Clock::sql(Clock::now());
        if (empty($reg['stripe_payment_intent'])) {
            Db::exec("UPDATE registrations SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, ?) WHERE id = ? AND status <> 'refunded'", [$now, $reg['id']]);
            return false;
        }
        if ($reg['status'] === 'refunded') {
            return true;
        }
        $refundId = Payments::gateway()->refund($reg['stripe_payment_intent'], 'refund-reg-' . $reg['id']);
        Db::exec("UPDATE registrations SET status = 'refunded', stripe_refund_id = ?, cancelled_at = COALESCE(cancelled_at, ?) WHERE id = ?", [$refundId, $now, $reg['id']]);
        return true;
    }

    /** Admin: einzelne Anmeldung stornieren (mit Erstattung, falls bezahlt). */
    public static function cancelByAdmin(int $regId, bool $notify): void
    {
        $reg = self::find($regId);
        if ($reg === null || in_array($reg['status'], ['cancelled', 'refunded'], true)) {
            return;
        }
        if ($reg['status'] === 'pending' && $reg['stripe_session_id']) {
            Payments::gateway()->expireCheckout($reg['stripe_session_id']);
        }
        $refunded = self::refund($reg);
        if ($notify) {
            Mails::registrationCancelled(Courses::find($reg['course_id']), $reg, $refunded);
        }
    }

    /** Daten-Minimierung: Personendaten nach Ablauf der Aufbewahrungsfrist entfernen. */
    public static function anonymizeOld(): int
    {
        $days = max(1, (int) Config::get('retention_days', 90));
        $cutoff = Clock::sql(Clock::now()->modify("-{$days} days"));
        return Db::exec(
            "UPDATE registrations r JOIN courses c ON c.id = r.course_id
                SET r.name = '[gelöscht]', r.email = '', r.phone = NULL, r.message = NULL, r.anonymized_at = ?
              WHERE r.anonymized_at IS NULL AND COALESCE(c.end_at, c.start_at) < ? AND r.status <> 'pending'",
            [Clock::sql(Clock::now()), $cutoff],
        );
    }
}
