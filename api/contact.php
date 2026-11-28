<?php
// POST /api/contact – Kontaktformular → E-Mail an die Inhaberin (ersetzt FormSubmit).
declare(strict_types=1);
require __DIR__ . '/../server/bootstrap.php';

use KK\ApiError;
use KK\Http;
use KK\Mails;
use KK\RateLimit;
use KK\Texts;

Http::requireMethod('POST');
Http::run(static function (): array {
    $in = Http::jsonBody();
    if (!empty($in['website'])) { // Honeypot
        return ['ok' => true];
    }
    $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 200);
    $email = mb_substr(trim((string) ($in['email'] ?? '')), 0, 254);
    $message = mb_substr(trim((string) ($in['message'] ?? '')), 0, 5000);
    if ($name === '') {
        throw new ApiError(422, 'invalid', '', 'name');
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new ApiError(422, 'invalid', '', 'email');
    }
    if ($message === '') {
        throw new ApiError(422, 'invalid', '', 'message');
    }
    RateLimit::hit('contact', 5, 3600);
    Mails::contact($name, $email, $message, Texts::lang($in['lang'] ?? 'de'));
    return ['ok' => true];
});
