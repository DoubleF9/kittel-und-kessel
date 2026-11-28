<?php
declare(strict_types=1);

namespace KK;

/**
 * POST /api/stripe-webhook – verarbeitet Stripe-Events.
 * Signatur wird geprüft; jedes Event wird nur einmal verarbeitet (Tabelle stripe_events).
 * Bei einem Fehler wird der Eintrag wieder entfernt und 500 geantwortet → Stripe versucht es erneut.
 */
final class StripeWebhook
{
    public const EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'checkout.session.expired',
    ];

    /** @return array{0:int,1:array} HTTP-Status und Antwort */
    public static function handle(string $payload, string $signature): array
    {
        try {
            $event = Payments::gateway()->parseWebhook($payload, $signature);
        } catch (\UnexpectedValueException $e) {
            return [400, ['error' => 'invalid_signature']];
        }

        $type = (string) ($event['type'] ?? '');
        if (!in_array($type, self::EVENTS, true)) {
            return [200, ['ignored' => $type]];
        }
        $isNew = Db::exec('INSERT IGNORE INTO stripe_events (id, type, received_at) VALUES (?, ?, ?)', [$event['id'], $type, Clock::sql(Clock::now())]);
        if ($isNew === 0) {
            return [200, ['duplicate' => true]];
        }

        try {
            self::process($type, $event['data']['object'] ?? []);
        } catch (\Throwable $e) {
            Db::exec('DELETE FROM stripe_events WHERE id = ?', [$event['id']]);
            error_log('[kk] Webhook ' . $type . ' fehlgeschlagen: ' . $e);
            return [500, ['error' => 'processing_failed']];
        }
        return [200, ['received' => true]];
    }

    private static function process(string $type, array $session): void
    {
        $regId = (int) ($session['metadata']['registration_id'] ?? $session['client_reference_id'] ?? 0);
        if ($regId <= 0) {
            return; // Nicht von dieser Website.
        }
        $pi = is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : ($session['payment_intent']['id'] ?? '');

        switch ($type) {
            case 'checkout.session.completed':
                if (($session['payment_status'] ?? '') === 'paid') {
                    Registrations::markPaid($regId, $pi, $session['amount_total'] ?? null);
                } else {
                    Registrations::markAwaitingPayment($regId);
                }
                break;
            case 'checkout.session.async_payment_succeeded':
                Registrations::markPaid($regId, $pi, $session['amount_total'] ?? null);
                break;
            case 'checkout.session.async_payment_failed':
                Registrations::markPaymentFailed($regId);
                break;
            case 'checkout.session.expired':
                Registrations::markExpired($regId);
                break;
        }
    }
}
