<?php
declare(strict_types=1);

namespace KK\Payment;

use KK\Config;
use KK\Payments;
use KK\Texts;
use Stripe\StripeClient;
use Stripe\Webhook;

final class StripeGateway implements Gateway
{
    private ?StripeClient $client = null;

    public function __construct(private readonly string $secretKey, private readonly string $webhookSecret)
    {
    }

    private function client(): StripeClient
    {
        if ($this->secretKey === '') {
            throw new \RuntimeException('payments.stripe_secret fehlt in server/config.php');
        }
        // Wiederholungen bei Netzwerkfehlern sind in stripe-php global (nicht im Client-Array) einzustellen.
        \Stripe\Stripe::setMaxNetworkRetries(2);
        return $this->client ??= new StripeClient(['api_key' => $this->secretKey]);
    }

    public function createCheckout(array $course, array $reg, int $expiresAt): array
    {
        $lang = Texts::lang($reg['lang']);
        $meta = ['registration_id' => (string) $reg['id'], 'course_id' => $course['id']];
        $params = [
            'mode'                => 'payment',
            'customer_email'      => $reg['email'],
            'client_reference_id' => (string) $reg['id'],
            'metadata'            => $meta,
            'payment_intent_data' => [
                'metadata'    => $meta,
                'description' => Texts::workshop($course['workshop'], 'de') . ' – ' . Texts::date($course['start_at'], 'de'),
            ],
            'line_items' => [[
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => 'eur',
                    'unit_amount'  => (int) round((float) $course['price_eur'] * 100),
                    'product_data' => [
                        'name'        => Texts::workshop($course['workshop'], $lang),
                        'description' => Texts::when($course, $lang) . ' · ' . Texts::location($course, $lang),
                    ],
                ],
            ]],
            'locale'      => $lang,
            'expires_at'  => $expiresAt,
            'success_url' => Payments::returnUrl($lang, 'ok'),
            'cancel_url'  => Payments::returnUrl($lang, 'abgebrochen'),
        ];
        $types = Config::get('payments.payment_method_types', []);
        if (is_array($types) && $types !== []) {
            $params['payment_method_types'] = array_values($types);
        }
        $s = $this->client()->checkout->sessions->create($params, ['idempotency_key' => 'checkout-reg-' . $reg['id']]);
        return ['id' => $s->id, 'url' => $s->url];
    }

    public function expireCheckout(string $sessionId): void
    {
        try {
            $this->client()->checkout->sessions->expire($sessionId);
        } catch (\Throwable $e) {
            // Bereits abgelaufen/abgeschlossen – egal.
        }
    }

    public function refund(string $paymentIntentId, string $idempotencyKey): string
    {
        $r = $this->client()->refunds->create(['payment_intent' => $paymentIntentId], ['idempotency_key' => $idempotencyKey]);
        return $r->id;
    }

    public function parseWebhook(string $payload, string $signatureHeader): array
    {
        if ($this->webhookSecret === '') {
            throw new \UnexpectedValueException('payments.webhook_secret fehlt');
        }
        try {
            $event = Webhook::constructEvent($payload, $signatureHeader, $this->webhookSecret);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            throw new \UnexpectedValueException('Ungültige Signatur', 0, $e);
        }
        return $event->toArray();
    }
}
