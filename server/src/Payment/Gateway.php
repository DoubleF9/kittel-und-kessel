<?php
declare(strict_types=1);

namespace KK\Payment;

/** Schnittstelle zum Zahlungsanbieter (Stripe; in Tests ein Fake). */
interface Gateway
{
    /**
     * Legt eine Checkout-Session an.
     * @return array{id:string,url:string}
     */
    public function createCheckout(array $course, array $reg, int $expiresAt): array;

    /** Beendet eine offene Checkout-Session (Fehler werden ignoriert). */
    public function expireCheckout(string $sessionId): void;

    /** Erstattet eine Zahlung vollständig; gibt die Refund-ID zurück. */
    public function refund(string $paymentIntentId, string $idempotencyKey): string;

    /**
     * Prüft die Webhook-Signatur und gibt das Event als Array zurück.
     * @throws \UnexpectedValueException bei ungültiger Signatur oder Payload
     */
    public function parseWebhook(string $payload, string $signatureHeader): array;
}
