<?php
declare(strict_types=1);

namespace KK;

use KK\Payment\Gateway;
use KK\Payment\StripeGateway;

/** Einstieg für alles rund um Zahlungen; das eigentliche Stripe-API steckt im Gateway. */
final class Payments
{
    private static ?Gateway $gateway = null;

    public static function enabled(): bool
    {
        return Config::get('payments.provider', 'none') === 'stripe';
    }

    /** Braucht dieser Termin eine Online-Zahlung? (Stripe aktiv und Preis > 0) */
    public static function required(array $course): bool
    {
        return self::enabled() && $course['price_eur'] !== null && (float) $course['price_eur'] > 0;
    }

    public static function gateway(): Gateway
    {
        return self::$gateway ??= new StripeGateway(
            (string) Config::get('payments.stripe_secret', ''),
            (string) Config::get('payments.webhook_secret', ''),
        );
    }

    /** Nur für Tests. */
    public static function useGateway(?Gateway $g): void
    {
        self::$gateway = $g;
    }

    /** URL der Workshop-Seite in der passenden Sprache, mit ?anmeldung=… */
    public static function returnUrl(string $lang, string $flag): string
    {
        $page = $lang === 'ro' ? '/ro/workshops.html' : '/workshops.html';
        return rtrim((string) Config::get('site_url'), '/') . $page . '?anmeldung=' . $flag;
    }
}
