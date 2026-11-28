<?php
// POST /api/stripe-webhook – Stripe meldet Zahlungsereignisse.
// Im Stripe-Dashboard als Endpoint eintragen: https://www.kittelundkessel.de/api/stripe-webhook
// Events: checkout.session.completed, checkout.session.async_payment_succeeded,
//         checkout.session.async_payment_failed, checkout.session.expired
declare(strict_types=1);
require __DIR__ . '/../server/bootstrap.php';

use KK\Http;
use KK\StripeWebhook;

Http::requireMethod('POST');
$payload = file_get_contents('php://input') ?: '';
[$status, $body] = StripeWebhook::handle($payload, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
Http::json($status, $body);
