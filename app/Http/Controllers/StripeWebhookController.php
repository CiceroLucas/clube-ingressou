<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessStripeEvent;
use App\Models\StripeEvent;
use Illuminate\Http\Request;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request): array
    {
        $secret = config('cinema.stripe.webhook_secret');
        abort_unless($secret, 503, 'Webhook não configurado.');
        $parts = explode(',', $request->header('Stripe-Signature', ''));
        $timestamp = null;
        $signatures = [];
        foreach ($parts as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }
        abort_unless($timestamp && abs(time() - $timestamp) <= 300, 400, 'Assinatura Stripe expirada.');
        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        abort_unless(collect($signatures)->contains(fn ($sig) => hash_equals($expected, $sig)), 400, 'Assinatura Stripe inválida.');
        $payload = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        abort_unless(isset($payload['id'], $payload['type'], $payload['data']['object']) && ($payload['livemode'] ?? true) === false, 400, 'Somente eventos Stripe de teste são aceitos.');
        $types = ['invoice.paid', 'invoice.payment_failed', 'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'payment_intent.succeeded', 'payment_intent.canceled'];
        if (! in_array($payload['type'], $types)) {
            return ['received' => true, 'ignored' => true];
        }
        $event = StripeEvent::firstOrCreate(['id' => $payload['id']], ['type' => $payload['type'], 'payload' => $payload]);
        if (! $event->processed_at) {
            ProcessStripeEvent::dispatch($event->id);
        }

        return ['received' => true];
    }
}
