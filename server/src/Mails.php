<?php
declare(strict_types=1);

namespace KK;

/**
 * Texte der E-Mails. Teilnehmende bekommen ihre Sprache (DE/RO), die Inhaberin Deutsch.
 * Alle Funktionen versenden direkt über Mailer::send().
 */
final class Mails
{
    private const SIGNATURE = [
        'de' => "Herzliche Grüße\nOana Walther\nKittel & Kessel\nkontakt@kittelundkessel.de · 09403 9675710",
        'ro' => "Cu drag,\nOana Walther\nKittel & Kessel\nkontakt@kittelundkessel.de · +49 9403 9675710",
    ];

    private static function details(array $course, string $lang): string
    {
        $label = $lang === 'ro'
            ? ['Atelier', 'Data', 'Locul', 'Preț']
            : ['Workshop', 'Termin', 'Ort', 'Preis'];
        return sprintf(
            "%s: %s\n%s: %s\n%s: %s\n%s: %s",
            $label[0], Texts::workshop($course['workshop'], $lang),
            $label[1], Texts::when($course, $lang),
            $label[2], Texts::location($course, $lang),
            $label[3], Texts::price($course['price_eur'], $lang),
        );
    }

    private static function toParticipant(array $reg, string $subject, string $body): void
    {
        $lang = Texts::lang($reg['lang']);
        Mailer::send($reg['email'], $subject, $body . "\n\n" . self::SIGNATURE[$lang], Mailer::owner());
    }

    // ---------------------------------------------------------------- Teilnehmende

    public static function registrationConfirmed(array $course, array $reg, bool $paid): void
    {
        $lang = Texts::lang($reg['lang']);
        $title = Texts::workshop($course['workshop'], $lang);
        $min = (int) $course['min_seats'];
        $deadline = Texts::date($course['registration_deadline'], $lang);
        if ($lang === 'ro') {
            $subject = "Înscriere confirmată: {$title}";
            $body = "Bună, {$reg['name']},\n\nîți mulțumesc pentru înscriere! Locul tău este confirmat.\n\n"
                . self::details($course, $lang) . "\n\n"
                . ($paid ? "Plata a fost primită. Chitanța o primești separat de la Stripe.\n\n"
                         : ($course['price_eur'] !== null ? "Factura o primești separat prin e-mail.\n\n" : ''))
                . "Atelierul are loc de la {$min} participanți. După termenul de înscriere ({$deadline}) îți scriu dacă atelierul are loc. "
                . "Dacă se anulează, primești înapoi sumele deja plătite.";
        } else {
            $subject = "Anmeldung bestätigt: {$title}";
            $body = "Hallo {$reg['name']},\n\ndanke für deine Anmeldung! Dein Platz ist bestätigt.\n\n"
                . self::details($course, $lang) . "\n\n"
                . ($paid ? "Deine Zahlung ist eingegangen. Den Beleg bekommst du separat von Stripe.\n\n"
                         : ($course['price_eur'] !== null ? "Die Rechnung schicke ich dir separat per E-Mail.\n\n" : ''))
                . "Der Workshop findet ab {$min} Teilnehmenden statt. Nach dem Anmeldeschluss ({$deadline}) gebe ich dir Bescheid, ob er stattfindet. "
                . "Wird er abgesagt, bekommst du bereits gezahlte Beträge vollständig zurück.";
        }
        self::toParticipant($reg, $subject, $body);
    }

    public static function courseTakesPlace(array $course, array $reg): void
    {
        $lang = Texts::lang($reg['lang']);
        $title = Texts::workshop($course['workshop'], $lang);
        if ($lang === 'ro') {
            $subject = "Atelierul are loc: {$title}";
            $body = "Bună, {$reg['name']},\n\nvești bune: atelierul are loc!\n\n" . self::details($course, $lang)
                . "\n\nCu câteva zile înainte îți trimit toate detaliile practice. Mă bucur să te cunosc!";
        } else {
            $subject = "Der Workshop findet statt: {$title}";
            $body = "Hallo {$reg['name']},\n\ngute Nachrichten: Der Workshop findet statt!\n\n" . self::details($course, $lang)
                . "\n\nEinige Tage vorher schicke ich dir alle praktischen Hinweise. Ich freue mich auf dich!";
        }
        self::toParticipant($reg, $subject, $body);
    }

    public static function courseCancelled(array $course, array $reg, bool $refunded): void
    {
        $lang = Texts::lang($reg['lang']);
        $title = Texts::workshop($course['workshop'], $lang);
        if ($lang === 'ro') {
            $subject = "Atelier anulat: {$title}";
            $body = "Bună, {$reg['name']},\n\ndin păcate, atelierul de mai jos nu poate avea loc și a fost anulat.\n\n"
                . self::details($course, $lang) . "\n\n"
                . ($refunded ? "Suma plătită îți este returnată automat; ajunge în câteva zile lucrătoare pe aceeași cale de plată.\n\n" : '')
                . "Îmi pare rău. Dacă vrei, te anunț despre următoarele date.";
        } else {
            $subject = "Workshop abgesagt: {$title}";
            $body = "Hallo {$reg['name']},\n\nleider kann der folgende Workshop nicht stattfinden und ist abgesagt.\n\n"
                . self::details($course, $lang) . "\n\n"
                . ($refunded ? "Deine Zahlung wird automatisch erstattet und ist in einigen Werktagen auf demselben Zahlungsweg zurück.\n\n" : '')
                . "Das tut mir leid. Wenn du möchtest, informiere ich dich über die nächsten Termine.";
        }
        self::toParticipant($reg, $subject, $body);
    }

    public static function registrationCancelled(array $course, array $reg, bool $refunded): void
    {
        $lang = Texts::lang($reg['lang']);
        $title = Texts::workshop($course['workshop'], $lang);
        if ($lang === 'ro') {
            $subject = "Înscriere anulată: {$title}";
            $body = "Bună, {$reg['name']},\n\nînscrierea ta la atelierul de mai jos a fost anulată.\n\n" . self::details($course, $lang)
                . ($refunded ? "\n\nSuma plătită îți este returnată în câteva zile lucrătoare." : '');
        } else {
            $subject = "Anmeldung storniert: {$title}";
            $body = "Hallo {$reg['name']},\n\ndeine Anmeldung zum folgenden Workshop wurde storniert.\n\n" . self::details($course, $lang)
                . ($refunded ? "\n\nDeine Zahlung wird in einigen Werktagen erstattet." : '');
        }
        self::toParticipant($reg, $subject, $body);
    }

    /** Zahlung kam an, nachdem der reservierte Platz schon wieder vergeben war → erstattet. */
    public static function lateRefund(array $course, array $reg): void
    {
        $lang = Texts::lang($reg['lang']);
        $title = Texts::workshop($course['workshop'], $lang);
        if ($lang === 'ro') {
            $subject = "Plata ta a fost returnată: {$title}";
            $body = "Bună, {$reg['name']},\n\nplata ta a ajuns după ce rezervarea locului expirase, iar între timp locul nu mai era liber"
                . " (sau atelierul nu mai are loc). De aceea am returnat automat întreaga sumă.\n\n" . self::details($course, $lang)
                . "\n\nÎmi pare rău! Scrie-mi dacă vrei să te anunț despre alte date.";
        } else {
            $subject = "Deine Zahlung wurde erstattet: {$title}";
            $body = "Hallo {$reg['name']},\n\ndeine Zahlung kam erst an, nachdem die Platzreservierung abgelaufen war, und inzwischen war"
                . " kein Platz mehr frei (oder der Termin findet nicht mehr statt). Deshalb habe ich den Betrag automatisch vollständig erstattet.\n\n"
                . self::details($course, $lang) . "\n\nDas tut mir leid! Schreib mir gern, wenn du über andere Termine informiert werden möchtest.";
        }
        self::toParticipant($reg, $subject, $body);
    }

    public static function paymentFailed(array $course, array $reg): void
    {
        $lang = Texts::lang($reg['lang']);
        $title = Texts::workshop($course['workshop'], $lang);
        if ($lang === 'ro') {
            $subject = "Plata nu a reușit: {$title}";
            $body = "Bună, {$reg['name']},\n\nplata pentru atelierul de mai jos nu a reușit, așa că locul rezervat a fost eliberat."
                . " Te poți înscrie din nou pe site, dacă mai sunt locuri libere.\n\n" . self::details($course, $lang);
        } else {
            $subject = "Zahlung fehlgeschlagen: {$title}";
            $body = "Hallo {$reg['name']},\n\ndie Zahlung für den folgenden Workshop ist leider fehlgeschlagen, daher wurde der reservierte Platz"
                . " wieder freigegeben. Du kannst dich auf der Website erneut anmelden, solange Plätze frei sind.\n\n" . self::details($course, $lang);
        }
        self::toParticipant($reg, $subject, $body);
    }

    // ---------------------------------------------------------------- Inhaberin

    public static function ownerNewRegistration(array $course, array $reg, int $booked, bool $paid): void
    {
        $title = Texts::workshop($course['workshop'], 'de');
        $date = Texts::date($course['start_at'], 'de');
        $body = "Neue Anmeldung" . ($paid ? ' (bezahlt über Stripe)' : ($course['price_eur'] !== null ? ' (Zahlung per Rechnung)' : '')) . ":\n\n"
            . "Name: {$reg['name']}\nE-Mail: {$reg['email']}\nTelefon: " . ($reg['phone'] ?: '–')
            . "\nSprache: " . strtoupper($reg['lang']) . "\nNachricht: " . ($reg['message'] ?: '–') . "\n\n"
            . self::details($course, 'de') . "\n\nBelegt: {$booked} von {$course['max_seats']} (findet ab {$course['min_seats']} statt)\n\n"
            . 'Übersicht: ' . rtrim((string) Config::get('site_url'), '/') . '/admin/?view=course&id=' . rawurlencode($course['id']);
        Mailer::send(Mailer::owner(), "Anmeldung: {$title} – {$date} – {$reg['name']}", $body, $reg['email']);
    }

    public static function ownerNotice(string $subject, string $body): void
    {
        Mailer::send(Mailer::owner(), $subject, $body . "\n\n— automatische Nachricht der Website");
    }

    public static function contact(string $name, string $email, string $message, string $lang): void
    {
        $body = "Neue Nachricht über das Kontaktformular (" . strtoupper($lang) . "):\n\n"
            . "Name: {$name}\nE-Mail: {$email}\n\n{$message}";
        Mailer::send(Mailer::owner(), "Anfrage über die Website – {$name}", $body, $email);
    }
}
