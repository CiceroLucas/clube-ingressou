<?php

namespace App\Actions\Cinema;

use App\Models\Order;
use App\Models\TicketWallet;

class ReleaseOrder
{
    public function execute(Order $order, string $status = 'expired'): void
    {
        if ($order->status !== 'pending') {
            return;
        }
        if ($order->credit_applied) {
            $wallet = TicketWallet::where('user_id', $order->user_id)->first();
            if ($wallet && $wallet->cycle_start?->eq($order->credit_cycle_start) && $wallet->expires_at?->isFuture()) {
                $subscription = \App\Models\Subscription::where('user_id', $order->user_id)->first();
                $plan = $subscription?->plan();
                $used = max(0, $wallet->used_credits - 1);
                $wallet->update(['used_credits' => $used, 'available_credits' => isset($plan['credits']) ? max(0, $plan['credits'] + $wallet->rollover_credits - $used) : 0]);
            }
        }
        $order->seats()->where('status', 'reserved')->update(['status' => 'available', 'reserved_by' => null, 'reserved_until' => null, 'order_id' => null]);
        $order->update(['status' => $status]);
    }
}
