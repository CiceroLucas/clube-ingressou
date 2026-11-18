<?php

namespace App\Actions\Cinema;

use App\Models\User;

class QuoteConcessions
{
    public function execute(User $user, array $items): array
    {
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += config('cinema.concessions.'.$item['product'].'.price') * $item['quantity'];
        }
        $subscription = $user->subscription;
        $percent = $subscription?->usable() ? $subscription->plan()['snack_discount'] : 0;
        $discount = (int) round($subtotal * $percent / 100);

        return ['subtotal' => $subtotal, 'discount_percent' => $percent, 'discount' => $discount, 'total' => $subtotal - $discount];
    }
}
