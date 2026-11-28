<?php
// Kittel & Kessel – Admin: Termine anlegen/bearbeiten, Anmeldungen ansehen, absagen, erstatten.
// Zugang mit dem Passwort aus server/config.php (admin.password_hash).
declare(strict_types=1);
require __DIR__ . '/../server/bootstrap.php';

use KK\ApiError;
use KK\Clock;
use KK\Config;
use KK\CourseDecisions;
use KK\Courses;
use KK\Db;
use KK\RateLimit;
use KK\Registrations;
use KK\Texts;

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");

session_name('kk_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/admin/',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function csrf(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
}

function redirect(string $query = '', ?string $flash = null): never
{
    if ($flash !== null) {
        $_SESSION['flash'] = $flash;
    }
    header('Location: ./' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
}

const STATUS_DE = [
    'open' => 'offen', 'confirmed' => 'bestätigt', 'cancelled' => 'abgesagt',
    'pending' => 'Zahlung läuft', 'refunded' => 'erstattet',
];

// ---------------------------------------------------------------------------- Login
$hash = (string) Config::get('admin.password_hash', '');
$loggedIn = !empty($_SESSION['admin']) && ($_SESSION['admin_until'] ?? 0) > time();
$error = '';

if (!$loggedIn && ($_POST['action'] ?? '') === 'login') {
    try {
        RateLimit::hit('admin-login', 10, 900);
        if ($hash !== '' && password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['admin_until'] = time() + 8 * 3600;
            redirect();
        }
        $error = 'Falsches Passwort.';
    } catch (ApiError $e) {
        $error = 'Zu viele Versuche. Bitte in 15 Minuten erneut probieren.';
    }
}

if (!$loggedIn) {
    page('Anmelden', function () use ($hash, $error) { ?>
        <form method="post" class="card narrow">
            <h1>Admin</h1>
            <?php if ($hash === ''): ?>
                <p class="err">Es ist noch kein Passwort eingerichtet (admin.password_hash in server/config.php).</p>
            <?php endif; ?>
            <?php if ($error): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
            <input type="hidden" name="action" value="login">
            <label>Passwort <input type="password" name="password" autofocus required autocomplete="current-password"></label>
            <button>Anmelden</button>
        </form>
    <?php });
    exit;
}

// ---------------------------------------------------------------------------- Aktionen
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültiges Formular (CSRF). Bitte Seite neu laden.');
    }
    $action = (string) ($_POST['action'] ?? '');
    $id = (string) ($_POST['id'] ?? '');
    try {
        switch ($action) {
            case 'logout':
                session_destroy();
                redirect();

            case 'save_course':
                $id = saveCourse($_POST);
                redirect('view=course&id=' . rawurlencode($id), 'Termin gespeichert.');

            case 'delete_course':
                $n = (int) Db::one('SELECT COUNT(*) AS n FROM registrations WHERE course_id = ?', [$id])['n'];
                if ($n > 0) {
                    redirect('view=course&id=' . rawurlencode($id), 'Termin hat Anmeldungen – bitte stattdessen absagen.');
                }
                Db::exec('DELETE FROM courses WHERE id = ?', [$id]);
                redirect('', 'Termin gelöscht.');

            case 'confirm_course':
                CourseDecisions::confirm($id);
                redirect('view=course&id=' . rawurlencode($id), 'Termin bestätigt, Teilnehmende informiert.');

            case 'cancel_course':
                CourseDecisions::cancel($id, trim((string) ($_POST['reason'] ?? '')) ?: 'Von Hand abgesagt.');
                redirect('view=course&id=' . rawurlencode($id), 'Termin abgesagt, Teilnehmende informiert, Zahlungen erstattet.');

            case 'cancel_registration':
                Registrations::cancelByAdmin((int) $_POST['reg'], !empty($_POST['notify']));
                redirect('view=course&id=' . rawurlencode($id), 'Anmeldung storniert.');

            case 'add_registration':
                Registrations::create([
                    'courseId' => $id,
                    'name'     => $_POST['name'] ?? '',
                    'email'    => $_POST['email'] ?? '',
                    'phone'    => $_POST['phone'] ?? '',
                    'message'  => $_POST['message'] ?? '',
                    'lang'     => $_POST['lang'] ?? 'de',
                    'notify'   => !empty($_POST['notify']),
                ], 'admin');
                redirect('view=course&id=' . rawurlencode($id), 'Anmeldung eingetragen.');
        }
    } catch (ApiError $e) {
        $msg = [
            'full' => 'Der Termin ist voll.', 'duplicate' => 'Diese E-Mail ist für den Termin schon angemeldet.',
            'closed' => 'Der Termin ist abgesagt.', 'invalid' => 'Bitte Eingaben prüfen: ' . ($e->field ?? ''),
        ][$e->errorCode] ?? $e->getMessage();
        redirect($id !== '' ? 'view=course&id=' . rawurlencode($id) : '', 'Fehler: ' . $msg);
    } catch (\Throwable $e) {
        error_log('[kk admin] ' . $e);
        redirect($id !== '' ? 'view=course&id=' . rawurlencode($id) : '', 'Fehler: ' . $e->getMessage());
    }
    redirect();
}

/** Validiert das Terminformular und legt an / aktualisiert. Gibt die ID zurück. */
function saveCourse(array $p): string
{
    $workshop = (string) ($p['workshop'] ?? '');
    $date = (string) ($p['date'] ?? '');
    $start = (string) ($p['start'] ?? '');
    $end = (string) ($p['end'] ?? '');
    $deadline = (string) ($p['deadline'] ?? '');
    $locDe = trim((string) ($p['location_de'] ?? ''));
    $locRo = trim((string) ($p['location_ro'] ?? '')) ?: $locDe;
    $price = trim(str_replace(',', '.', (string) ($p['price'] ?? '')));
    $max = (int) ($p['max_seats'] ?? 6);
    $min = (int) ($p['min_seats'] ?? 4);

    $isDate = static fn ($s) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $s);
    $isTime = static fn ($s) => (bool) preg_match('/^\d{2}:\d{2}$/', $s);
    if (!isset(Texts::WORKSHOPS[$workshop])) throw new ApiError(422, 'invalid', '', 'Workshop');
    if (!$isDate($date)) throw new ApiError(422, 'invalid', '', 'Datum');
    if (!$isTime($start)) throw new ApiError(422, 'invalid', '', 'Beginn');
    if ($end !== '' && (!$isTime($end) || $end <= $start)) throw new ApiError(422, 'invalid', '', 'Ende');
    if (!$isDate($deadline) || $deadline > $date) throw new ApiError(422, 'invalid', '', 'Anmeldeschluss (muss vor dem Termin liegen)');
    if ($locDe === '') throw new ApiError(422, 'invalid', '', 'Ort');
    if ($price !== '' && (!is_numeric($price) || (float) $price < 0)) throw new ApiError(422, 'invalid', '', 'Preis');
    if ($max < 1 || $max > 50) throw new ApiError(422, 'invalid', '', 'Max. Plätze');
    if ($min < 1 || $min > $max) throw new ApiError(422, 'invalid', '', 'Mindestzahl');

    $row = [
        'workshop' => $workshop, 'start_at' => "{$date} {$start}:00", 'end_at' => $end !== '' ? "{$date} {$end}:00" : null,
        'location_de' => $locDe, 'location_ro' => $locRo, 'price_eur' => $price !== '' ? number_format((float) $price, 2, '.', '') : null,
        'max_seats' => $max, 'min_seats' => $min, 'registration_deadline' => $deadline,
    ];

    $id = (string) ($p['id'] ?? '');
    if ($id === '') {
        $id = Courses::newId($workshop, $date);
        Db::exec(
            'INSERT INTO courses (id, workshop, start_at, end_at, location_de, location_ro, price_eur, max_seats, min_seats, registration_deadline, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'open\', ?)',
            [$id, ...array_values($row), Clock::sql(Clock::now())],
        );
        return $id;
    }
    if (Courses::find($id) === null) throw new ApiError(404, 'not_found');
    if ($max < Courses::booked($id)) throw new ApiError(422, 'invalid', '', 'Max. Plätze (kleiner als bereits belegt)');
    Db::exec(
        'UPDATE courses SET workshop = ?, start_at = ?, end_at = ?, location_de = ?, location_ro = ?, price_eur = ?, max_seats = ?, min_seats = ?, registration_deadline = ? WHERE id = ?',
        [...array_values($row), $id],
    );
    return $id;
}

// ---------------------------------------------------------------------------- Ansichten
$view = (string) ($_GET['view'] ?? 'list');
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($view === 'edit') {
    $c = isset($_GET['id']) ? Courses::find((string) $_GET['id']) : null;
    page($c ? 'Termin bearbeiten' : 'Neuer Termin', function () use ($c, $flash) {
        $start = $c ? Clock::parse($c['start_at']) : null;
        $v = static fn ($k, $d = '') => h($c[$k] ?? $d);
        ?>
        <p><a href="./">← Alle Termine</a></p>
        <?php flash($flash); ?>
        <form method="post" class="card">
            <h1><?= $c ? 'Termin bearbeiten' : 'Neuer Termin' ?></h1>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_course">
            <input type="hidden" name="id" value="<?= $v('id') ?>">
            <div class="grid">
                <label>Workshop
                    <select name="workshop">
                        <?php foreach (Texts::WORKSHOPS as $k => $t): ?>
                            <option value="<?= h($k) ?>" <?= ($c['workshop'] ?? '') === $k ? 'selected' : '' ?>><?= h($t['de']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Datum <input type="date" name="date" required value="<?= $start ? h($start->format('Y-m-d')) : '' ?>"></label>
                <label>Beginn <input type="time" name="start" required value="<?= $start ? h($start->format('H:i')) : '10:00' ?>"></label>
                <label>Ende <input type="time" name="end" value="<?= !empty($c['end_at']) ? h(Clock::parse($c['end_at'])->format('H:i')) : ($c ? '' : '16:00') ?>"></label>
                <label>Ort (Deutsch) <input name="location_de" required value="<?= $v('location_de', 'Online (Zoom)') ?>"></label>
                <label>Ort (Rumänisch) <input name="location_ro" value="<?= $v('location_ro') ?>" placeholder="leer = wie Deutsch"></label>
                <label>Preis in € <input name="price" inputmode="decimal" value="<?= $c && $c['price_eur'] !== null ? h(rtrim(rtrim($c['price_eur'], '0'), '.')) : '' ?>" placeholder="leer = Preis auf Anfrage"></label>
                <label>Anmeldeschluss <input type="date" name="deadline" required value="<?= $v('registration_deadline') ?>">
                    <small>Am Tag danach entscheidet das System: findet statt oder wird abgesagt.</small></label>
                <label>Max. Plätze <input type="number" name="max_seats" min="1" max="50" value="<?= $v('max_seats', '6') ?>"></label>
                <label>Findet statt ab <input type="number" name="min_seats" min="1" max="50" value="<?= $v('min_seats', '4') ?>"></label>
            </div>
            <button>Speichern</button>
        </form>
        <script>
            // Neuer Termin: Anmeldeschluss automatisch 7 Tage vor dem Datum vorschlagen.
            const d = document.querySelector('[name=date]'), dl = document.querySelector('[name=deadline]');
            d.addEventListener('change', () => {
                if (dl.dataset.touched || !d.value) return;
                const t = new Date(d.value + 'T12:00'); t.setDate(t.getDate() - 7);
                dl.value = t.toISOString().slice(0, 10);
            });
            dl.addEventListener('input', () => { dl.dataset.touched = '1'; });
        </script>
    <?php });
    exit;
}

if ($view === 'course') {
    $c = Courses::find((string) ($_GET['id'] ?? ''));
    if ($c === null) {
        redirect('', 'Termin nicht gefunden.');
    }
    $booked = Courses::booked($c['id']);
    $regs = Db::all('SELECT * FROM registrations WHERE course_id = ? ORDER BY created_at', [$c['id']]);
    page(Texts::workshop($c['workshop'], 'de'), function () use ($c, $booked, $regs, $flash) {
        $state = Courses::state($c, $booked);
        $paid = array_sum(array_map(static fn ($r) => $r['status'] === 'confirmed' ? (float) $r['amount_eur'] : 0, $regs));
        ?>
        <p><a href="./">← Alle Termine</a></p>
        <?php flash($flash); ?>
        <div class="card">
            <h1><?= h(Texts::workshop($c['workshop'], 'de')) ?></h1>
            <p><?= h(Texts::when($c, 'de')) ?><br><?= h($c['location_de']) ?> · <?= h(Texts::price($c['price_eur'], 'de')) ?></p>
            <p><strong><?= $booked ?> von <?= (int) $c['max_seats'] ?></strong> belegt · findet ab <?= (int) $c['min_seats'] ?> statt ·
                Anmeldeschluss <?= h(Texts::date($c['registration_deadline'], 'de')) ?> ·
                Status: <span class="badge s-<?= h($c['status']) ?>"><?= h(STATUS_DE[$c['status']]) ?></span>
                <?= $paid > 0 ? ' · bezahlt online: ' . h(Texts::price((string) $paid, 'de')) : '' ?></p>
            <div class="actions">
                <a class="btn" href="?view=edit&id=<?= h(rawurlencode($c['id'])) ?>">Bearbeiten</a>
                <?php if ($c['status'] === 'open'): ?>
                    <form method="post" onsubmit="return confirm('Termin bestätigen? Alle Teilnehmenden bekommen eine E-Mail „findet statt“.')">
                        <?= csrfField() ?><input type="hidden" name="action" value="confirm_course"><input type="hidden" name="id" value="<?= h($c['id']) ?>">
                        <button>Findet statt bestätigen</button>
                    </form>
                <?php endif; ?>
                <?php if ($c['status'] !== 'cancelled'): ?>
                    <form method="post" onsubmit="return confirm('Termin wirklich absagen? Alle werden informiert und Zahlungen automatisch erstattet.')">
                        <?= csrfField() ?><input type="hidden" name="action" value="cancel_course"><input type="hidden" name="id" value="<?= h($c['id']) ?>">
                        <input name="reason" placeholder="Grund (nur für dich)">
                        <button class="danger">Termin absagen</button>
                    </form>
                <?php endif; ?>
                <?php if (!$regs): ?>
                    <form method="post" onsubmit="return confirm('Termin löschen?')">
                        <?= csrfField() ?><input type="hidden" name="action" value="delete_course"><input type="hidden" name="id" value="<?= h($c['id']) ?>">
                        <button class="danger">Löschen</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <h2>Anmeldungen</h2>
            <?php if (!$regs): ?><p>Noch keine Anmeldungen.</p><?php else: ?>
            <div class="scroll"><table>
                <tr><th>Name</th><th>Kontakt</th><th>Nachricht</th><th>Status</th><th>Bezahlt</th><th>Angemeldet</th><th></th></tr>
                <?php foreach ($regs as $r): ?>
                <tr class="<?= in_array($r['status'], ['cancelled', 'refunded'], true) ? 'muted' : '' ?>">
                    <td><?= h($r['name']) ?> <small>(<?= h(strtoupper($r['lang'])) ?><?= $r['source'] === 'admin' ? ', von Hand' : '' ?>)</small></td>
                    <td><a href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a><?= $r['phone'] ? '<br>' . h($r['phone']) : '' ?></td>
                    <td><?= nl2br(h($r['message'])) ?></td>
                    <td><span class="badge s-<?= h($r['status']) ?>"><?= h(STATUS_DE[$r['status']]) ?></span></td>
                    <td><?= $r['amount_eur'] !== null ? h(Texts::price($r['amount_eur'], 'de')) : '–' ?></td>
                    <td><?= h(Clock::parse($r['created_at'])->format('d.m.Y H:i')) ?></td>
                    <td>
                        <?php if (in_array($r['status'], ['confirmed', 'pending'], true)): ?>
                        <form method="post" onsubmit="return confirm('Anmeldung stornieren<?= $r['stripe_payment_intent'] ? ' und Zahlung erstatten' : '' ?>?')">
                            <?= csrfField() ?><input type="hidden" name="action" value="cancel_registration">
                            <input type="hidden" name="id" value="<?= h($c['id']) ?>"><input type="hidden" name="reg" value="<?= (int) $r['id'] ?>">
                            <label class="inline"><input type="checkbox" name="notify" value="1" checked> E-Mail</label>
                            <button class="small danger">Stornieren<?= $r['stripe_payment_intent'] ? ' + erstatten' : '' ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <?php endif; ?>
        </div>

        <?php if ($c['status'] !== 'cancelled' && $state['free'] > 0): ?>
        <form method="post" class="card">
            <h2>Anmeldung von Hand eintragen</h2>
            <p><small>Z. B. bei telefonischer Anmeldung. Wird sofort bestätigt, ohne Online-Zahlung.</small></p>
            <?= csrfField() ?><input type="hidden" name="action" value="add_registration"><input type="hidden" name="id" value="<?= h($c['id']) ?>">
            <div class="grid">
                <label>Name <input name="name" required></label>
                <label>E-Mail <input type="email" name="email" required></label>
                <label>Telefon <input name="phone"></label>
                <label>Sprache <select name="lang"><option value="de">Deutsch</option><option value="ro">Rumänisch</option></select></label>
            </div>
            <label>Notiz <textarea name="message" rows="2"></textarea></label>
            <label class="inline"><input type="checkbox" name="notify" value="1" checked> Bestätigung per E-Mail senden</label>
            <button>Eintragen</button>
        </form>
        <?php endif; ?>
    <?php });
    exit;
}

// Liste
$all = Courses::listWithBooked();
$today = Clock::now()->format('Y-m-d');
$upcoming = array_values(array_filter($all, static fn ($c) => substr($c['start_at'], 0, 10) >= $today));
$past = array_reverse(array_values(array_filter($all, static fn ($c) => substr($c['start_at'], 0, 10) < $today)));

page('Termine', function () use ($upcoming, $past, $flash) {
    $table = static function (array $rows) { ?>
        <div class="scroll"><table>
            <tr><th>Datum</th><th>Workshop</th><th>Ort</th><th>Preis</th><th>Belegt</th><th>Anmeldeschluss</th><th>Status</th></tr>
            <?php foreach ($rows as $c): ?>
            <tr class="<?= $c['status'] === 'cancelled' ? 'muted' : '' ?>">
                <td><a href="?view=course&id=<?= h(rawurlencode($c['id'])) ?>"><?= h(Clock::parse($c['start_at'])->format('d.m.Y H:i')) ?></a></td>
                <td><?= h(Texts::workshop($c['workshop'], 'de')) ?></td>
                <td><?= h($c['location_de']) ?></td>
                <td><?= h(Texts::price($c['price_eur'], 'de')) ?></td>
                <td><?= (int) $c['booked'] ?> / <?= (int) $c['max_seats'] ?> <?= (int) $c['booked'] >= (int) $c['min_seats'] ? '✓' : '' ?></td>
                <td><?= h(Clock::parse($c['registration_deadline'])->format('d.m.Y')) ?></td>
                <td><span class="badge s-<?= h($c['status']) ?>"><?= h(STATUS_DE[$c['status']]) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
    <?php };
    ?>
    <?php flash($flash); ?>
    <div class="card">
        <div class="head"><h1>Kommende Termine</h1><a class="btn" href="?view=edit">+ Neuer Termin</a></div>
        <?php if ($upcoming) { $table($upcoming); } else { echo '<p>Keine kommenden Termine.</p>'; } ?>
    </div>
    <?php if ($past): ?>
    <details class="card"><summary><strong>Vergangene Termine</strong></summary><?php $table($past); ?></details>
    <?php endif; ?>
<?php });

// ---------------------------------------------------------------------------- Layout
function flash(?string $msg): void
{
    if ($msg) {
        echo '<p class="flash' . (str_starts_with($msg, 'Fehler') ? ' err' : '') . '">' . h($msg) . '</p>';
    }
}

function page(string $title, callable $body): void
{
    $loggedIn = !empty($_SESSION['admin']);
    ?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title) ?> · Kittel &amp; Kessel Admin</title>
<style>
  :root { --bg:#f6f3ee; --card:#fff; --ink:#2b2622; --muted:#8a8178; --line:#e4ddd3; --accent:#7a5c3e; --danger:#a33b2b; --ok:#2f6b45; }
  * { box-sizing: border-box; }
  body { margin:0; font:15px/1.5 system-ui, sans-serif; background:var(--bg); color:var(--ink); }
  header { display:flex; justify-content:space-between; align-items:center; padding:12px 20px; background:var(--ink); color:#fff; }
  header a { color:#fff; text-decoration:none; font-weight:600; }
  header form { margin:0; }
  main { max-width:1100px; margin:0 auto; padding:20px 16px 60px; }
  .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:20px; margin-bottom:18px; }
  .narrow { max-width:380px; margin:60px auto; }
  h1 { font-size:22px; margin:0 0 12px; } h2 { font-size:18px; margin:0 0 12px; }
  .head { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
  .grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px 18px; margin-bottom:14px; }
  label { display:block; font-weight:600; font-size:14px; margin-bottom:10px; }
  label.inline { display:inline-flex; gap:6px; align-items:center; font-weight:400; margin:0 8px 0 0; }
  label small { display:block; font-weight:400; color:var(--muted); }
  input, select, textarea { display:block; width:100%; margin-top:4px; padding:8px 10px; border:1px solid var(--line); border-radius:6px; font:inherit; background:#fff; }
  input[type=checkbox] { width:auto; display:inline; margin:0; }
  button, .btn { display:inline-block; padding:8px 16px; border:0; border-radius:6px; background:var(--accent); color:#fff; font:inherit; font-weight:600; cursor:pointer; text-decoration:none; }
  button.danger { background:var(--danger); } button.small { padding:4px 10px; font-size:13px; }
  header button { background:transparent; border:1px solid #fff6; }
  .actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
  .actions form { display:flex; gap:8px; margin:0; } .actions input { width:auto; margin:0; }
  td form { display:flex; align-items:center; gap:4px; margin:0; }
  .scroll { overflow-x:auto; }
  table { width:100%; border-collapse:collapse; font-size:14px; }
  th, td { text-align:left; padding:8px; border-bottom:1px solid var(--line); vertical-align:top; }
  th { color:var(--muted); font-weight:600; }
  tr.muted td { color:var(--muted); }
  .badge { display:inline-block; padding:1px 8px; border-radius:20px; font-size:12px; background:var(--line); white-space:nowrap; }
  .s-confirmed { background:#dcefe2; color:var(--ok); } .s-cancelled, .s-refunded { background:#f3dcd8; color:var(--danger); }
  .s-pending { background:#f6ecd3; color:#7a5a12; }
  .flash { background:#dcefe2; padding:10px 14px; border-radius:8px; } .err { background:#f3dcd8; color:var(--danger); padding:10px 14px; border-radius:8px; }
  details summary { cursor:pointer; margin-bottom:10px; }
  a { color:var(--accent); }
</style>
</head>
<body>
<header>
  <a href="./">Kittel &amp; Kessel · Admin</a>
  <?php if ($loggedIn): ?>
  <form method="post"><?= csrfField() ?><input type="hidden" name="action" value="logout"><button>Abmelden</button></form>
  <?php endif; ?>
</header>
<main><?php $body(); ?></main>
</body>
</html><?php
}
