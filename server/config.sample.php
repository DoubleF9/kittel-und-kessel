<?php
// Kittel & Kessel – Backend-Konfiguration.
// Kopiere diese Datei nach server/config.php und trage die echten Werte ein.
// config.php enthält Passwörter und Schlüssel: NIE ins Git-Repository (steht in .gitignore).

return [
    // Öffentliche Adresse der Website, ohne Schrägstrich am Ende (für Stripe-Rücksprung und E-Mails).
    'site_url' => 'https://www.kittelundkessel.de',

    // true nur lokal: zeigt PHP-Fehler im Browser an.
    'debug' => false,

    // Geheimer Zufallswert (mind. 32 Zeichen) für Rate-Limit-Hashes.
    // Erzeugen z. B. mit: php -r "echo bin2hex(random_bytes(32));"
    'secret' => 'BITTE-AENDERN',

    // MariaDB/MySQL-Datenbank (bei Hetzner: konsoleH → Datenbanken).
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'kittel',
        'user' => 'kittel',
        'pass' => '',
    ],

    // E-Mail-Versand. transport: 'smtp' (empfohlen) | 'mail' (PHP mail()) | 'log' (nur ins Log schreiben).
    // Das Postfach kontakt@ liegt bei IONOS: Host smtp.ionos.de, Port 587 + 'tls'.
    // (Falls das Postfach später zu Hetzner umzieht: Host mail.your-server.de, Port 587 + 'tls'.)
    'mail' => [
        'transport' => 'smtp',
        'host'      => 'smtp.ionos.de',
        'port'      => 587,
        'secure'    => 'tls',     // 'tls' | 'ssl' | ''
        'user'      => 'kontakt@kittelundkessel.de',
        'pass'      => '',
        'from'      => 'kontakt@kittelundkessel.de',
        'from_name' => 'Kittel & Kessel',
        'owner'     => 'kontakt@kittelundkessel.de', // bekommt Anmeldungen, Kontaktanfragen, Hinweise
    ],

    // Zahlung. provider: 'none' = Anmeldung sofort bestätigt, Zahlung per Rechnung
    //                    'stripe' = Stripe Checkout (Termine ohne Preis bleiben ohne Online-Zahlung).
    'payments' => [
        'provider'        => 'none',
        'stripe_secret'   => '',  // sk_test_… / sk_live_…  (Stripe Dashboard → Entwickler → API-Schlüssel)
        'webhook_secret'  => '',  // whsec_…  (Stripe Dashboard → Webhooks → Endpoint …/api/stripe-webhook)
        // Leer = Zahlungsmethoden aus dem Stripe-Dashboard. Sonst z. B. ['card', 'paypal'].
        'payment_method_types' => [],
        // So lange bleibt ein Platz während der Zahlung reserviert (Stripe verlangt mind. 30 Minuten).
        'hold_minutes'    => 35,
    ],

    // Admin-Bereich (/admin/). Passwort-Hash erzeugen mit:
    //   php server/tools/hash-password.php "mein-passwort"
    'admin' => [
        'password_hash' => '',
    ],

    // Personenbezogene Daten von Anmeldungen werden so viele Tage nach dem Workshop gelöscht
    // (anonymisiert). Zahlungsbeträge und Stripe-IDs bleiben für die Buchhaltung erhalten.
    'retention_days' => 90,
];
