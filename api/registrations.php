<?php
// POST /api/registrations – Anmeldung zu einem Termin (siehe docs/inscriere-arhitectura.md).
declare(strict_types=1);
require __DIR__ . '/../server/bootstrap.php';

use KK\Http;
use KK\RateLimit;
use KK\Registrations;

Http::requireMethod('POST');
Http::run(static function (): array {
    $body = Http::jsonBody();
    if (!empty($body['website'])) { // Honeypot ausgefüllt → Bot; so tun, als ob alles gut ging
        return ['status' => 'confirmed'];
    }
    RateLimit::hit('register', 10, 3600);
    return Registrations::create($body);
});
