<?php
// Erzeugt den Hash für das Admin-Passwort (Eintrag admin.password_hash in server/config.php).
//   php server/tools/hash-password.php "mein-sicheres-passwort"
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
$pw = $argv[1] ?? '';
if (strlen($pw) < 12) {
    fwrite(STDERR, "Bitte ein Passwort mit mindestens 12 Zeichen angeben.\n");
    exit(1);
}
echo password_hash($pw, PASSWORD_DEFAULT), "\n";
