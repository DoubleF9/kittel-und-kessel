<?php
declare(strict_types=1);

use KK\Payment\Gateway;

/** Stripe-Ersatz für Tests: merkt sich Aufrufe; Webhook-Signatur wird echt geprüft. */
final class FakeGateway implements Gateway
{
    public array $checkouts = [];
    public array $expired = [];
    public array $refunds = [];
    public bool $failRefunds = false;
    public bool $failCheckout = false;

    public function __construct(private readonly string $webhookSecret)
    {
    }

    public function createCheckout(array $course, array $reg, int $expiresAt): array
    {
        if ($this->failCheckout) {
            throw new RuntimeException('Stripe nicht erreichbar');
        }
        $id = 'cs_test_' . $reg['id'];
        $this->checkouts[] = ['id' => $id, 'reg' => (int) $reg['id'], 'expiresAt' => $expiresAt, 'amount' => (int) round((float) $course['price_eur'] * 100)];
        return ['id' => $id, 'url' => 'https://checkout.stripe.com/c/pay/' . $id];
    }

    public function expireCheckout(string $sessionId): void
    {
        $this->expired[] = $sessionId;
    }

    public function refund(string $paymentIntentId, string $idempotencyKey): string
    {
        if ($this->failRefunds) {
            throw new RuntimeException('Refund fehlgeschlagen');
        }
        $this->refunds[] = $paymentIntentId;
        return 're_' . $paymentIntentId;
    }

    public function parseWebhook(string $payload, string $signatureHeader): array
    {
        try {
            return \Stripe\Webhook::constructEvent($payload, $signatureHeader, $this->webhookSecret)->toArray();
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            throw new UnexpectedValueException('Ungültige Signatur');
        }
    }

    /** Erzeugt Payload + Stripe-Signatur-Header wie Stripe selbst. */
    public function sign(array $event): array
    {
        $payload = json_encode($event);
        $t = time();
        return [$payload, "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$payload}", $this->webhookSecret)];
    }
}
