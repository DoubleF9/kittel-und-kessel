<?php
declare(strict_types=1);

namespace KK;

/** Zählt Anfragen pro Aktion und IP (gehasht) in einem Zeitfenster. */
final class RateLimit
{
    public static function bucket(string $action, string $ip): string
    {
        return hash_hmac('sha256', $action . '|' . $ip, (string) Config::get('secret', ''));
    }

    /** Wirft 429, wenn mehr als $max Treffer in $windowSeconds; zählt sonst den Treffer. */
    public static function hit(string $action, int $max, int $windowSeconds, ?string $ip = null): void
    {
        $bucket = self::bucket($action, $ip ?? Http::clientIp());
        $now = Clock::now();
        $since = Clock::sql($now->modify("-{$windowSeconds} seconds"));
        $row = Db::one('SELECT COUNT(*) AS n FROM rate_limits WHERE bucket = ? AND hit_at > ?', [$bucket, $since]);
        if ((int) $row['n'] >= $max) {
            throw new ApiError(429, 'too_many_requests');
        }
        Db::exec('INSERT INTO rate_limits (bucket, hit_at) VALUES (?, ?)', [$bucket, Clock::sql($now)]);
    }

    public static function cleanup(): int
    {
        return Db::exec('DELETE FROM rate_limits WHERE hit_at < ?', [Clock::sql(Clock::now()->modify('-2 days'))]);
    }
}
