<?php
// Wiederkehrender Job – bei Hetzner (konsoleH → Cronjobs) stündlich ausführen:
//   php /usr/home/<benutzer>/public_html/server/cron/daily.php
// Ist idempotent: mehrfaches Ausführen schadet nicht.
//   1. Abgelaufene Zahlungs-Reservierungen freigeben
//   2. Nach dem Anmeldeschluss entscheiden: findet statt / wird abgesagt (+ Erstattungen)
//   3. Fehlgeschlagene Erstattungen bei abgesagten Terminen erneut versuchen
//   4. Personendaten alter Anmeldungen löschen, altes Rate-Limit aufräumen
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/../bootstrap.php';

use KK\Clock;
use KK\CourseDecisions;
use KK\RateLimit;
use KK\Registrations;

$log = static fn (string $msg) => fwrite(STDOUT, '[' . Clock::now()->format('Y-m-d H:i:s') . "] {$msg}\n");

try {
    $log('Reservierungen abgelaufen: ' . Registrations::expireStale());
    foreach (CourseDecisions::decideDue() as $d) {
        $log("Entscheidung {$d['id']}: {$d['decision']}");
    }
    $r = CourseDecisions::settleCancelled();
    if ($r['refunded'] || $r['failed'] || $r['notified']) {
        $log("Nachbearbeitung abgesagter Termine: erstattet {$r['refunded']}, fehlgeschlagen {$r['failed']}");
    }
    $log('Anonymisiert: ' . Registrations::anonymizeOld());
    RateLimit::cleanup();
} catch (\Throwable $e) {
    error_log('[kk cron] ' . $e);
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
