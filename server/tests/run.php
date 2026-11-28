<?php
// Automatische Tests des Backends gegen die Test-Datenbank kittel_test (lokale Docker-Umgebung).
//   docker compose exec web php server/tests/run.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
define('KK_CONFIG', __DIR__ . '/../config.docker.php');
require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/FakeGateway.php';

use KK\ApiError;
use KK\Clock;
use KK\Config;
use KK\CourseDecisions;
use KK\Courses;
use KK\Db;
use KK\Mailer;
use KK\Payments;
use KK\RateLimit;
use KK\Registrations;
use KK\StripeWebhook;

Config::set('db.name', 'kittel_test');
Config::set('mail.transport', 'memory');
Config::set('payments.provider', 'none');
$gw = new FakeGateway('whsec_test_secret');
Payments::useGateway($gw);

// ---------------------------------------------------------------- Mini-Testframework
$passed = 0;
$failed = [];
function check(bool $cond, string $what): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed[] = $what;
        fwrite(STDOUT, "  ✗ {$what}\n");
    }
}
function expectError(callable $fn, int $status, string $code, string $what): void
{
    try {
        $fn();
        check(false, "{$what} (keine Ausnahme)");
    } catch (ApiError $e) {
        check($e->httpStatus === $status && $e->errorCode === $code, "{$what} (bekam {$e->httpStatus} {$e->errorCode})");
    }
}
function section(string $name): void
{
    fwrite(STDOUT, "▸ {$name}\n");
}
function resetDb(): void
{
    $pdo = Db::pdo();
    foreach (['registrations', 'stripe_events', 'rate_limits', 'courses'] as $t) {
        $pdo->exec("DROP TABLE IF EXISTS {$t}");
    }
    $pdo->exec(file_get_contents(__DIR__ . '/../sql/schema.sql'));
    Mailer::$sent = [];
}
function addCourse(string $id, array $over = []): array
{
    $c = array_replace([
        'id' => $id, 'workshop' => 'archetypen', 'start_at' => '2027-01-23 10:00:00', 'end_at' => '2027-01-23 16:00:00',
        'location_de' => 'Online (Zoom)', 'location_ro' => 'Online (Zoom)', 'price_eur' => '120.00',
        'max_seats' => 6, 'min_seats' => 4, 'registration_deadline' => '2027-01-16', 'status' => 'open', 'created_at' => '2026-11-01 00:00:00',
    ], $over);
    Db::exec('INSERT INTO courses (' . implode(',', array_keys($c)) . ') VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')', array_values($c));
    return $c;
}
function reg(string $course, string $email, string $lang = 'de'): array
{
    return Registrations::create(['courseId' => $course, 'name' => 'Person ' . $email, 'email' => $email, 'lang' => $lang]);
}
function regByEmail(string $email): array
{
    return Db::one('SELECT * FROM registrations WHERE email = ? ORDER BY id DESC LIMIT 1', [$email]);
}
function webhook(FakeGateway $gw, string $type, array $session, ?string $eventId = null): array
{
    [$payload, $sig] = $gw->sign(['id' => $eventId ?? ('evt_' . bin2hex(random_bytes(6))), 'object' => 'event', 'type' => $type, 'data' => ['object' => $session]]);
    return StripeWebhook::handle($payload, $sig);
}
function paidSession(int $regId, string $pi = null, int $amount = 12000): array
{
    return ['id' => 'cs_test_' . $regId, 'object' => 'checkout.session', 'payment_status' => 'paid', 'payment_intent' => $pi ?? 'pi_' . $regId,
            'amount_total' => $amount, 'client_reference_id' => (string) $regId, 'metadata' => ['registration_id' => (string) $regId]];
}

Clock::fix(new DateTimeImmutable('2026-12-01 12:00:00', new DateTimeZone('Europe/Berlin')));

// ---------------------------------------------------------------- Tests
section('Anmeldung ohne Online-Zahlung');
resetDb();
addCourse('c1');
$r = reg('c1', 'a@example.com', 'ro');
check($r === ['status' => 'confirmed'], 'Antwort confirmed');
check(Courses::booked('c1') === 1, 'booked = 1');
check(count(Mailer::$sent) === 2, 'zwei E-Mails (Teilnehmer + Inhaberin)');
check(Mailer::$sent[0]['to'] === 'a@example.com' && str_contains(Mailer::$sent[0]['subject'], 'Înscriere confirmată'), 'Bestätigung auf Rumänisch');
check(Mailer::$sent[1]['to'] === Config::get('mail.owner') && Mailer::$sent[1]['replyTo'] === 'a@example.com', 'Inhaberin mit Reply-To');
expectError(fn () => reg('c1', 'A@Example.com'), 422, 'duplicate', 'gleiche E-Mail (Groß/klein) abgelehnt');
expectError(fn () => reg('nope', 'x@example.com'), 404, 'not_found', 'unbekannter Termin');
expectError(fn () => Registrations::create(['courseId' => 'c1', 'name' => '', 'email' => 'x@example.com']), 422, 'invalid', 'Name fehlt');
expectError(fn () => Registrations::create(['courseId' => 'c1', 'name' => 'X', 'email' => 'kein-mail']), 422, 'invalid', 'ungültige E-Mail');

section('Keine Überbuchung: max. 6 Plätze');
foreach (['b', 'c', 'd', 'e', 'f'] as $p) {
    reg('c1', "{$p}@example.com");
}
check(Courses::booked('c1') === 6, 'booked = 6');
expectError(fn () => reg('c1', 'g@example.com'), 409, 'full', '7. Anmeldung → 409');

section('Anmeldeschluss und abgesagte Termine');
addCourse('c2', ['registration_deadline' => '2026-11-30']);
expectError(fn () => reg('c2', 'late@example.com'), 422, 'closed', 'nach Anmeldeschluss → closed');
addCourse('c3', ['status' => 'cancelled']);
expectError(fn () => reg('c3', 'x@example.com'), 422, 'closed', 'abgesagter Termin → closed');
$admin = Registrations::create(['courseId' => 'c2', 'name' => 'Telefon', 'email' => 'tel@example.com'], 'admin');
check($admin['status'] === 'confirmed', 'Admin darf nach Anmeldeschluss eintragen');

section('API-Darstellung');
$api = Courses::toApi(Courses::listWithBooked()[0]);
check($api['priceEur'] === 120 && $api['start'] === '2027-01-23T10:00' && $api['location']['de'] === 'Online (Zoom)', 'Felder wie courses-data.js');
check(!array_key_exists('email', $api) && $api['booked'] === 6, 'booked gezählt, keine Personendaten');

section('Stripe: Reservierung, Zahlung, Webhook');
resetDb();
Config::set('payments.provider', 'stripe');
addCourse('s1', ['max_seats' => 2, 'min_seats' => 2]);
addCourse('free', ['price_eur' => null]);
check(reg('free', 'free@example.com')['status'] === 'confirmed', 'Termin ohne Preis → ohne Zahlung bestätigt');
$r = reg('s1', 'p1@example.com');
$p1 = regByEmail('p1@example.com');
check($r['status'] === 'pending' && str_starts_with($r['checkoutUrl'], 'https://checkout.stripe.com/'), 'pending + checkoutUrl');
check($p1['stripe_session_id'] === 'cs_test_' . $p1['id'], 'Session-ID gespeichert');
check($gw->checkouts[0]['amount'] === 12000, 'Betrag in Cent');
check($gw->checkouts[0]['expiresAt'] - Clock::now()->getTimestamp() >= 30 * 60, 'Session läuft mind. 30 Min.');
check($gw->checkouts[0]['expiresAt'] < Clock::parse($p1['expires_at'])->getTimestamp(), 'Session endet vor der Reservierung');
check(Courses::booked('s1') === 1, 'pending zählt als belegt');
check(Mailer::$sent === [] || count(array_filter(Mailer::$sent, fn ($m) => $m['to'] === 'p1@example.com')) === 0, 'noch keine Bestätigung vor Zahlung');

[$status] = webhook($gw, 'checkout.session.completed', paidSession((int) $p1['id']), 'evt_1');
$p1 = regByEmail('p1@example.com');
check($status === 200 && $p1['status'] === 'confirmed' && $p1['amount_eur'] === '120.00' && $p1['stripe_payment_intent'] === 'pi_' . $p1['id'], 'Webhook → confirmed, Betrag + PaymentIntent');
$mails = count(Mailer::$sent);
[$status, $body] = webhook($gw, 'checkout.session.completed', paidSession((int) $p1['id']), 'evt_1');
check($status === 200 && !empty($body['duplicate']) && count(Mailer::$sent) === $mails, 'gleiches Event doppelt → ignoriert');
[$status] = webhook($gw, 'checkout.session.completed', paidSession((int) $p1['id']), 'evt_other');
check($status === 200 && count(Mailer::$sent) === $mails, 'neues Event, schon bestätigt → keine doppelte Mail');
[$status] = StripeWebhook::handle('{"id":"evt_x","type":"checkout.session.completed"}', 't=1,v1=falsch');
check($status === 400, 'falsche Signatur → 400');

section('Stripe: neuer Versuch, Ablauf, verspätete Zahlung');
reg('s1', 'p2@example.com');
$old = regByEmail('p2@example.com');
reg('s1', 'p2@example.com'); // Zahlung abgebrochen, neu versucht
$new = regByEmail('p2@example.com');
check(Registrations::find((int) $old['id'])['status'] === 'cancelled' && $new['status'] === 'pending', 'alter Versuch storniert, neuer pending');
check(in_array($old['stripe_session_id'], $gw->expired, true), 'alte Checkout-Session beendet');
expectError(fn () => reg('s1', 'p3@example.com'), 409, 'full', 'voll während Zahlung läuft');

Clock::fix(Clock::now()->modify('+40 minutes'));
check(Registrations::expireStale() === 1, 'Cron gibt abgelaufene Reservierung frei');
check(Courses::booked('s1') === 1, 'Platz wieder frei');
reg('s1', 'p3@example.com');
$p3 = regByEmail('p3@example.com');
webhook($gw, 'checkout.session.completed', paidSession((int) $p3['id']));
check(regByEmail('p3@example.com')['status'] === 'confirmed', 'p3 bezahlt → confirmed (Termin jetzt voll)');

// p2 bezahlt doch noch, obwohl die Reservierung abgelaufen und der Platz weg ist → automatische Erstattung
webhook($gw, 'checkout.session.completed', paidSession((int) $new['id'], 'pi_late'));
check(regByEmail('p2@example.com')['status'] === 'refunded' && in_array('pi_late', $gw->refunds, true), 'verspätete Zahlung ohne Platz → erstattet');
check(count(array_filter(Mailer::$sent, fn ($m) => $m['to'] === 'p2@example.com' && str_contains($m['subject'], 'erstattet'))) === 1, 'Mail „Zahlung erstattet“');

section('Stripe: abgelaufene Session, SEPA (verzögert), Fehler bei Stripe');
addCourse('s2');
reg('s2', 'q1@example.com');
$q1 = regByEmail('q1@example.com');
webhook($gw, 'checkout.session.expired', ['id' => $q1['stripe_session_id'], 'metadata' => ['registration_id' => (string) $q1['id']]]);
check(regByEmail('q1@example.com')['status'] === 'cancelled', 'session.expired → cancelled');
reg('s2', 'q2@example.com');
$q2 = regByEmail('q2@example.com');
webhook($gw, 'checkout.session.completed', ['payment_status' => 'unpaid', 'payment_intent' => 'pi_q2', 'metadata' => ['registration_id' => (string) $q2['id']]]);
check(regByEmail('q2@example.com')['expires_at'] === null, 'SEPA: Platz ohne Ablauf reserviert');
Clock::fix(Clock::now()->modify('+2 days'));
Registrations::expireStale();
check(regByEmail('q2@example.com')['status'] === 'pending' && Courses::booked('s2') === 1, 'SEPA-Reservierung läuft nicht ab');
webhook($gw, 'checkout.session.async_payment_succeeded', paidSession((int) $q2['id'], 'pi_q2'));
check(regByEmail('q2@example.com')['status'] === 'confirmed', 'async_payment_succeeded → confirmed');
reg('s2', 'q3@example.com');
$q3 = regByEmail('q3@example.com');
webhook($gw, 'checkout.session.completed', ['payment_status' => 'unpaid', 'metadata' => ['registration_id' => (string) $q3['id']]]);
webhook($gw, 'checkout.session.async_payment_failed', ['metadata' => ['registration_id' => (string) $q3['id']]]);
check(regByEmail('q3@example.com')['status'] === 'cancelled', 'async_payment_failed → cancelled');
$gw->failCheckout = true;
expectError(fn () => reg('s2', 'q4@example.com'), 502, 'payment_unavailable', 'Stripe nicht erreichbar → 502');
check(regByEmail('q4@example.com')['status'] === 'cancelled', '… und Platz nicht blockiert');
$gw->failCheckout = false;

section('Entscheidung nach Anmeldeschluss');
resetDb();
Config::set('payments.provider', 'none');
Clock::fix(new DateTimeImmutable('2027-01-10 12:00:00', new DateTimeZone('Europe/Berlin')));
addCourse('ok', ['registration_deadline' => '2027-01-15']);
addCourse('ko', ['registration_deadline' => '2027-01-15']);
foreach (['o1', 'o2', 'o3', 'o4'] as $p) {
    reg('ok', "{$p}@example.com");
}
reg('ko', 'k1@example.com');
reg('ko', 'k2@example.com');
Db::exec("UPDATE registrations SET stripe_payment_intent = 'pi_k1', amount_eur = 120 WHERE email = 'k1@example.com'");
check(CourseDecisions::decideDue() === [], 'vor Anmeldeschluss: keine Entscheidung');
Clock::fix(new DateTimeImmutable('2027-01-15 23:00:00', new DateTimeZone('Europe/Berlin')));
check(CourseDecisions::decideDue() === [], 'am letzten Anmeldetag: noch keine Entscheidung');
Clock::fix(new DateTimeImmutable('2027-01-16 01:00:00', new DateTimeZone('Europe/Berlin')));
Mailer::$sent = [];
$gw->refunds = [];
$d = CourseDecisions::decideDue();
check($d === [['id' => 'ko', 'decision' => 'cancelled'], ['id' => 'ok', 'decision' => 'confirmed']], 'ok findet statt, ko abgesagt');
check(Courses::find('ok')['status'] === 'confirmed' && Courses::find('ko')['status'] === 'cancelled', 'Status gesetzt');
check(count(array_filter(Mailer::$sent, fn ($m) => str_contains($m['subject'], 'findet statt'))) === 5, '4× „findet statt“ + Inhaberin');
check(regByEmail('k1@example.com')['status'] === 'refunded' && $gw->refunds === ['pi_k1'], 'bezahlte Anmeldung erstattet');
check(regByEmail('k2@example.com')['status'] === 'cancelled', 'unbezahlte Anmeldung storniert');
check(CourseDecisions::decideDue() === [], 'zweiter Lauf: nichts mehr zu tun');

section('Absage mit fehlgeschlagener Erstattung → später erneut');
addCourse('rf');
reg('rf', 'r1@example.com');
Db::exec("UPDATE registrations SET stripe_payment_intent = 'pi_r1' WHERE email = 'r1@example.com'");
$gw->failRefunds = true;
CourseDecisions::cancel('rf', 'Test');
check(regByEmail('r1@example.com')['status'] === 'confirmed', 'Erstattung fehlgeschlagen → Status bleibt');
check(count(array_filter(Mailer::$sent, fn ($m) => str_contains($m['body'], 'ACHTUNG'))) === 1, 'Inhaberin gewarnt');
$gw->failRefunds = false;
$res = CourseDecisions::settleCancelled();
check($res['refunded'] === 1 && regByEmail('r1@example.com')['status'] === 'refunded', 'Cron wiederholt Erstattung erfolgreich');

section('Admin-Storno einer Anmeldung');
addCourse('st');
reg('st', 's1@example.com');
$s = regByEmail('s1@example.com');
Registrations::cancelByAdmin((int) $s['id'], true);
check(regByEmail('s1@example.com')['status'] === 'cancelled' && Courses::booked('st') === 0, 'storniert, Platz frei');

section('Datenschutz: Anonymisierung nach Frist');
Clock::fix(new DateTimeImmutable('2027-05-01 12:00:00', new DateTimeZone('Europe/Berlin')));
$n = Registrations::anonymizeOld();
check($n > 0, "anonymisiert: {$n}");
check(Db::one("SELECT COUNT(*) AS n FROM registrations WHERE email LIKE '%@example.com'")['n'] === 0, 'keine E-Mail-Adressen mehr');
$k1 = Db::one("SELECT * FROM registrations WHERE stripe_payment_intent = 'pi_k1'");
check($k1['amount_eur'] === '120.00' && $k1['name'] === '[gelöscht]' && $k1['anonymized_at'] !== null, 'Beträge + Stripe-IDs bleiben, Name gelöscht');

section('Rate-Limit');
for ($i = 0; $i < 3; $i++) {
    RateLimit::hit('test', 3, 60, '1.2.3.4');
}
expectError(fn () => RateLimit::hit('test', 3, 60, '1.2.3.4'), 429, 'too_many_requests', '4. Treffer → 429');
RateLimit::hit('test', 3, 60, '5.6.7.8');
check(true, 'andere IP nicht betroffen');

// ---------------------------------------------------------------- Ergebnis
fwrite(STDOUT, "\n{$passed} bestanden, " . count($failed) . " fehlgeschlagen\n");
exit($failed ? 1 : 0);
