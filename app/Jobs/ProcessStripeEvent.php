<?php

namespace App\Jobs;

use App\Actions\Billing\SyncSubscription;
use App\Actions\Cinema\ConfirmOrder;
use App\Actions\Cinema\ReleaseOrder;
use App\Models\Order;
use App\Models\StripeEvent;
use App\Services\StripeGateway;
use App\Support\CinemaTransaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessStripeEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;

    public function __construct(public string $eventId) {}

    public function backoff(): array
    {
        return [5, 30, 120, 300];
    }

    public function handle(StripeGateway $stripe): void
    {
        // The lock also orders retrieval and reconciliation across workers.
        \Illuminate\Support\Facades\Cache::lock('stripe:reconcile', 90)->block(5, function () use ($stripe) {
            $event = StripeEvent::findOrFail($this->eventId);
            if ($event->processed_at) {
                return;
            }
            $object = data_get($event->payload, 'data.object');
            // A failed attempt can arrive after the same invoice was paid.
            // Fetch the invoice as well, so stale failures cannot restore Dunning.
            if (str_starts_with($event->type, 'invoice.')) {
                $object = $stripe->request('get', 'invoices/'.$object['id']);
            }
            $subscriptionId = str_starts_with($event->type, 'customer.subscription.') ? $object['id']
                : ($object['subscription'] ?? data_get($object, 'parent.subscription_details.subscription'));
            $remote = $subscriptionId ? $stripe->request('get', 'subscriptions/'.$subscriptionId) : null;
            CinemaTransaction::run(function () use ($event, $object, $remote) {
                if ($event->fresh()->processed_at) {
                    return null;
                }
                if ($remote) {
                    app(SyncSubscription::class)->execute($remote, str_starts_with($event->type, 'invoice.') ? $object : null);
                }
                $refund = null;
                if (str_starts_with($event->type, 'payment_intent.')) {
                    $order = Order::where('stripe_payment_intent_id', $object['id'])->first();
                    if ($order && $event->type === 'payment_intent.succeeded') {
                        abort_unless($object['currency'] === 'brl' && (int) $object['amount_received'] === $order->amount, 422, 'Valor de pagamento divergente.');
                        if (! app(ConfirmOrder::class)->execute($order)) {
                            $refund = $order;
                        }
                    } elseif ($order && $event->type === 'payment_intent.canceled') {
                        app(ReleaseOrder::class)->execute($order, 'canceled');
                    }
                }
                // Refund jobs are durably queued in the same SQLite transaction.
                if ($refund) {
                    RefundOrder::dispatch($refund->id);
                }
                $event->update(['processed_at' => now()]);

                return $refund;
            });
        });
    }
}
