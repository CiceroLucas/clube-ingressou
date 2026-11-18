<?php

namespace App\Http\Controllers;

use App\Actions\Billing\SyncSubscription;
use App\Services\StripeGateway;
use App\Support\CinemaTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SubscriptionController extends Controller
{
    public function checkout(Request $request, StripeGateway $stripe): array
    {
        $slug = $request->validate(['plan' => 'required|in:pipoca,cineasta,imax-vip'])['plan'];
        $current = $request->user()->subscription;
        abort_if($current && ! str_starts_with($current->stripe_subscription_id, 'demo_') && ! in_array($current->status, ['canceled', 'incomplete_expired']), 409, 'Você já possui uma assinatura. Use Gerenciar assinatura.');
        $price = config('cinema.plans.'.$slug.'.stripe_price');
        abort_unless($price, 503, 'Configure os preços de teste do Stripe. Consulte o README.');
        $result = $stripe->request('post', 'checkout/sessions', [
            'customer' => $stripe->customer($request->user()), 'mode' => 'subscription',
            'line_items' => [['price' => $price, 'quantity' => 1]],
            'subscription_data' => ['metadata' => ['user_id' => $request->user()->id]],
            'client_reference_id' => $request->user()->id,
            'payment_method_types' => ['card'],
            'success_url' => url('/').'?checkout=success', 'cancel_url' => url('/').'?checkout=canceled',
        ], 'subscription-'.$request->user()->id.'-'.Str::uuid());

        return ['url' => $result['url']];
    }

    public function portal(Request $request, StripeGateway $stripe): array
    {
        $customer = $stripe->customer($request->user());
        $portal = $stripe->request('post', 'billing_portal/sessions', ['customer' => $customer, 'return_url' => url('/')], (string) Str::uuid());

        return ['url' => $portal['url']];
    }

    public function change(Request $request, StripeGateway $stripe): array
    {
        $slug = $request->validate(['plan' => 'required|in:pipoca,cineasta,imax-vip'])['plan'];
        $subscription = $request->user()->subscription;
        abort_unless($subscription?->usable() && ! str_starts_with($subscription->stripe_subscription_id, 'demo_'), 422, 'Inicie uma assinatura de teste para trocar de plano.');
        abort_if($slug === $subscription->plan_slug, 422, 'Este já é o seu plano.');
        $price = config('cinema.plans.'.$slug.'.stripe_price');
        abort_unless($price, 503, 'Preço Stripe não configurado.');
        $remote = $stripe->request('get', 'subscriptions/'.$subscription->stripe_subscription_id);
        $updated = $stripe->request('post', 'subscriptions/'.$subscription->stripe_subscription_id, [
            'items' => [['id' => data_get($remote, 'items.data.0.id'), 'price' => $price]],
            'proration_behavior' => 'always_invoice', 'payment_behavior' => 'error_if_incomplete',
        ], 'change-'.$subscription->id.'-'.$remote['items']['data'][0]['price']['id'].'-'.$slug.'-'.Str::uuid());
        CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($updated));

        return ['message' => 'Plano atualizado. O Stripe aplicou o valor proporcional ao ciclo.'];
    }
}
