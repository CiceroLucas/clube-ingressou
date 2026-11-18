<?php

namespace App\Actions\Cinema;

use App\Models\Order;
use App\Models\SessionSeat;

class ExpireReservations
{
    public function execute(): void
    {
        foreach (Order::where('status', 'pending')->where('expires_at', '<=', now())->get() as $order) {
            app(ReleaseOrder::class)->execute($order);
        }
        SessionSeat::where('status', 'reserved')->whereNull('order_id')->where('reserved_until', '<=', now())
            ->update(['status' => 'available', 'reserved_by' => null, 'reserved_until' => null]);
    }
}
