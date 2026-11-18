<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('cinema:expire', function () {
    \App\Support\CinemaTransaction::run(fn () => app(\App\Actions\Cinema\ExpireReservations::class)->execute());
    $this->info('Reservas expiradas liberadas.');
})->purpose('Libera reservas de poltronas e devolve créditos pendentes');

Artisan::command('stripe:catalog', function () {
    $stripe = app(\App\Services\StripeGateway::class);
    foreach (config('cinema.plans') as $slug => $plan) {
        $lookup = 'ingressou-'.$slug.'-monthly-v1';
        $prices = $stripe->request('get', 'prices', ['lookup_keys' => [$lookup]]);
        $price = data_get($prices, 'data.0');
        if (! $price) {
            $product = $stripe->request('post', 'products', ['name' => 'Ingressou · '.$plan['name'], 'metadata' => ['plan_slug' => $slug]], 'product-'.$lookup);
            $price = $stripe->request('post', 'prices', ['product' => $product['id'], 'unit_amount' => $plan['price'], 'currency' => 'brl', 'recurring' => ['interval' => 'month'], 'lookup_key' => $lookup], 'price-'.$lookup);
        }
        $variable = 'STRIPE_PRICE_'.strtoupper(str_replace('-', '_', $slug));
        $this->line($variable.'='.$price['id']);
    }
})->purpose('Cria ou consulta os três planos no catálogo Stripe em Test Mode');

Artisan::command('stripe:replay {event}', function (string $event) {
    \App\Jobs\ProcessStripeEvent::dispatch($event);
    $this->info('Evento reenfileirado.');
})->purpose('Reprocessa um evento Stripe persistido');

Schedule::command('cinema:expire')->everyMinute()->withoutOverlapping();
// Recover the small window between persisting a webhook and dispatching its job.
Schedule::call(function () {
    \App\Models\StripeEvent::whereNull('processed_at')->where('updated_at', '<', now()->subMinutes(5))->limit(50)->get()
        ->each(fn ($event) => \App\Jobs\ProcessStripeEvent::dispatch($event->id));
})->everyFiveMinutes()->name('stripe:recover')->withoutOverlapping();
