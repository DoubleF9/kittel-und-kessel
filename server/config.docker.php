<?php
// Konfiguration für die lokale Docker-Umgebung (docker-compose.yml). Enthält keine echten Geheimnisse.
// Wird automatisch benutzt, wenn keine server/config.php existiert und KK_DOCKER gesetzt ist.
// Für Stripe-Tests: STRIPE_SECRET_KEY / STRIPE_WEBHOOK_SECRET in .env setzen (siehe README).
$sample = require __DIR__ . '/config.sample.php';

return array_replace_recursive($sample, [
    'site_url' => 'http://localhost:8080',
    'debug'    => true,
    'secret'   => 'local-dev-secret-not-for-production-0000000000',
    'db'       => ['host' => 'db', 'port' => 3306, 'name' => 'kittel', 'user' => 'kittel', 'pass' => 'kittel'],
    'mail'     => ['transport' => 'smtp', 'host' => 'mail', 'port' => 1025, 'secure' => '', 'user' => '', 'pass' => ''],
    'payments' => [
        'provider'       => getenv('STRIPE_SECRET_KEY') ? 'stripe' : 'none',
        'stripe_secret'  => getenv('STRIPE_SECRET_KEY') ?: '',
        'webhook_secret' => getenv('STRIPE_WEBHOOK_SECRET') ?: '',
    ],
    // Lokales Admin-Passwort: "admin-lokal-123"
    'admin' => ['password_hash' => '$2y$10$M6f/q/TYzvTFNIeKB.mcH.IKR/u718l2Ai36G1Mj6Sqkl2xtdnFCe'],
]);
