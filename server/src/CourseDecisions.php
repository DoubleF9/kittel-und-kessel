<?php
declare(strict_types=1);

namespace KK;

/**
 * Regel „findet ab 4 Teilnehmenden statt“: nach dem letzten Anmeldetag wird entschieden.
 *   ≥ min_seats bestätigt → Termin 'confirmed', alle bekommen „findet statt“.
 *   <  min_seats          → Termin 'cancelled', alle bekommen eine Absage, Zahlungen werden erstattet.
 * Läuft per Cron (server/cron/daily.php); Absage/Bestätigung geht auch von Hand im Admin.
 */
final class CourseDecisions
{
    /** @return list<array{id:string,decision:string}> */
    public static function decideDue(): array
    {
        $now = Clock::now();
        $today = $now->format('Y-m-d');
        $due = Db::all("SELECT * FROM courses WHERE status = 'open' AND registration_deadline < ? ORDER BY start_at, id", [$today]);
        $done = [];
        foreach ($due as $course) {
            // Laufen noch Zahlungen (Anmeldung kurz vor Mitternacht)? Dann beim nächsten Lauf entscheiden.
            $pending = Db::one(
                "SELECT COUNT(*) AS n FROM registrations r WHERE r.course_id = :c AND r.status = 'pending' AND (r.expires_at IS NULL OR r.expires_at > :now)",
                ['c' => $course['id'], 'now' => Clock::sql($now)],
            );
            if ((int) $pending['n'] > 0) {
                continue;
            }
            $confirmed = self::confirmedCount($course['id']);
            if ($confirmed >= (int) $course['min_seats']) {
                self::confirm($course['id']);
                $done[] = ['id' => $course['id'], 'decision' => 'confirmed'];
            } else {
                self::cancel($course['id'], "Mindestteilnehmerzahl nicht erreicht ({$confirmed} von {$course['min_seats']}).");
                $done[] = ['id' => $course['id'], 'decision' => 'cancelled'];
            }
        }
        return $done;
    }

    public static function confirmedCount(string $courseId): int
    {
        return (int) Db::one("SELECT COUNT(*) AS n FROM registrations WHERE course_id = ? AND status = 'confirmed'", [$courseId])['n'];
    }

    public static function confirm(string $courseId): void
    {
        $n = Db::exec("UPDATE courses SET status = 'confirmed', decided_at = ? WHERE id = ? AND status = 'open'", [Clock::sql(Clock::now()), $courseId]);
        if ($n === 0) {
            return;
        }
        $course = Courses::find($courseId);
        $regs = Db::all("SELECT * FROM registrations WHERE course_id = ? AND status = 'confirmed'", [$courseId]);
        foreach ($regs as $reg) {
            Mails::courseTakesPlace($course, $reg);
        }
        Mails::ownerNotice(
            'Workshop findet statt: ' . Texts::workshop($course['workshop'], 'de') . ' – ' . Texts::date($course['start_at'], 'de'),
            count($regs) . " bestätigte Anmeldungen. Alle Teilnehmenden wurden informiert.\n\n" . self::list($regs),
        );
    }

    /** Termin absagen: Status setzen, dann alle Anmeldungen erstatten/stornieren und informieren. */
    public static function cancel(string $courseId, string $reason): void
    {
        Db::exec("UPDATE courses SET status = 'cancelled', decided_at = ? WHERE id = ? AND status <> 'cancelled'", [Clock::sql(Clock::now()), $courseId]);
        $result = self::settleCancelled($courseId);
        $course = Courses::find($courseId);
        Mails::ownerNotice(
            'Workshop abgesagt: ' . Texts::workshop($course['workshop'], 'de') . ' – ' . Texts::date($course['start_at'], 'de'),
            "Grund: {$reason}\n\nInformiert: {$result['notified']}, erstattet: {$result['refunded']}"
            . ($result['failed'] ? "\n\nACHTUNG: {$result['failed']} Erstattung(en) fehlgeschlagen – wird beim nächsten Cron-Lauf erneut versucht. Details im Fehlerlog." : ''),
        );
    }

    /**
     * Für abgesagte Termine: alle noch aktiven Anmeldungen erstatten/stornieren und informieren.
     * Idempotent – der Cron ruft das für alle abgesagten Termine erneut auf (wiederholt fehlgeschlagene Erstattungen).
     */
    public static function settleCancelled(?string $courseId = null): array
    {
        $sql = "SELECT r.* FROM registrations r JOIN courses c ON c.id = r.course_id
                WHERE c.status = 'cancelled' AND r.status IN ('pending', 'confirmed')";
        $params = [];
        if ($courseId !== null) {
            $sql .= ' AND r.course_id = ?';
            $params[] = $courseId;
        }
        $result = ['notified' => 0, 'refunded' => 0, 'failed' => 0];
        foreach (Db::all($sql, $params) as $reg) {
            if ($reg['status'] === 'pending' && $reg['stripe_session_id']) {
                Payments::gateway()->expireCheckout($reg['stripe_session_id']);
            }
            try {
                $refunded = Registrations::refund($reg);
            } catch (\Throwable $e) {
                error_log('[kk] Erstattung für Anmeldung ' . $reg['id'] . ' fehlgeschlagen: ' . $e->getMessage());
                $result['failed']++;
                continue;
            }
            $result['refunded'] += $refunded ? 1 : 0;
            if ($reg['status'] === 'confirmed') { // pending = hat nie bezahlt, keine Absage-Mail nötig
                Mails::courseCancelled(Courses::find($reg['course_id']), $reg, $refunded);
                $result['notified']++;
            }
        }
        return $result;
    }

    private static function list(array $regs): string
    {
        return implode("\n", array_map(static fn ($r) => "- {$r['name']} <{$r['email']}>", $regs));
    }
}
