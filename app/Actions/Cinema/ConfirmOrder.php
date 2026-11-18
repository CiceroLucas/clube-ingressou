<?php

namespace App\Actions\Cinema;

use App\Models\Order;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketWallet;
use Illuminate\Support\Str;

class ConfirmOrder
{
    public function execute(Order $order): bool
    {
        if ($order->status === 'confirmed') {
            return true;
        }
        $subscription = Subscription::where('user_id', $order->user_id)->first();
        $wallet = TicketWallet::where('user_id', $order->user_id)->first();
        $valid = $order->status === 'pending' && $order->expires_at->isFuture() && $subscription?->usable()
            && $wallet?->expires_at?->isFuture() && $wallet->cycle_start?->eq($order->credit_cycle_start)
            && $subscription->plan_slug === $order->plan_slug
            && \App\Models\CinemaSession::find($order->session_id)?->starts_at->isFuture();
        $seats = $order->seats()->orderBy('id')->lockForUpdate()->get();
        $valid = $valid && $seats->isNotEmpty() && $seats->every(fn ($seat) => $seat->status === 'reserved' && $seat->reserved_by === $order->user_id && $seat->reserved_until?->isFuture());
        if (! $valid) {
            app(ReleaseOrder::class)->execute($order, $order->amount > 0 ? 'refund_pending' : 'expired');
            if ($order->amount > 0 && $order->status !== 'confirmed') {
                $order->update(['status' => 'refund_pending']);
            }

            return false;
        }
        foreach ($seats as $index => $seat) {
            $payload = 'ingressou:'.Str::random(48);
            Ticket::create(['user_id' => $order->user_id, 'session_seat_id' => $seat->id, 'order_id' => $order->id,
                'qr_code_hash' => hash('sha256', $payload), 'qr_payload' => $payload, 'subscription_credit' => $index === 0]);
            $seat->update(['status' => 'occupied', 'reserved_by' => null, 'reserved_until' => null]);
        }
        $order->update(['status' => 'confirmed']);

        return true;
    }
}
