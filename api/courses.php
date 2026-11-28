<?php
// GET /api/courses – alle Termine ab gestern, ohne Personendaten.
declare(strict_types=1);
require __DIR__ . '/../server/bootstrap.php';

use KK\Clock;
use KK\Courses;
use KK\Http;

Http::requireMethod('GET');
Http::run(static function (): array {
    $from = Clock::sql(Clock::now()->modify('-1 day'));
    return array_map([Courses::class, 'toApi'], Courses::listWithBooked($from));
});
