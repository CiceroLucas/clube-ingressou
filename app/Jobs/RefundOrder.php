<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\StripeGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefundOrder implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 30;

    public function __construct(public string $orderId) {}

    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(StripeGateway $stripe): void
    {
        $order = Order::findOrFail($this->orderId);
        if ($order->status !== 'refund_pending') {
            return;
        }
        $stripe->request('post', 'refunds', ['payment_intent' => $order->stripe_payment_intent_id], 'refund-'.$order->id);
        $order->update(['status' => 'refunded']);
    }
}
