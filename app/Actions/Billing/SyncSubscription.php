<?php

namespace App\Actions\Billing;

use App\Models\BenefitCoupon;
use App\Models\Subscription;
use App\Models\TicketWallet;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class SyncSubscription
{
    // Called inside CinemaTransaction, using a freshly retrieved Stripe snapshot.
    public function execute(array $remote, ?array $invoice = null): void
    {
        $user = User::where('stripe_customer_id', $remote['customer'])->first();
        if (! $user) {
            return;
        }
        $item = data_get($remote, 'items.data.0', []);
        $price = data_get($item, 'price.id');
        $slug = collect(config('cinema.plans'))->search(fn ($plan) => $plan['stripe_price'] && $plan['stripe_price'] === $price);
        if ($slug === false) {
            throw new \RuntimeException('Preço Stripe desconhecido. Confira STRIPE_PRICE_* e reprocesse o evento.');
        }
        $start = Carbon::createFromTimestampUTC($item['current_period_start'] ?? $remote['current_period_start']);
        $end = Carbon::createFromTimestampUTC($item['current_period_end'] ?? $remote['current_period_end']);
        $existing = Subscription::where('user_id', $user->id)->first();
        if ($existing && $existing->stripe_subscription_id !== $remote['id'] && ! str_starts_with($existing->stripe_subscription_id, 'demo_') && $existing->status !== 'canceled') {
            return;
        }
        $oldSlug = $existing?->plan_slug;
        $status = $remote['status'];
        if ($invoice && ($invoice['status'] ?? '') !== 'paid' && ($remote['latest_invoice'] ?? null) === $invoice['id'] && ! in_array($status, ['canceled', 'unpaid', 'incomplete_expired'])) {
            $status = 'past_due';
        }
        $subscription = Subscription::updateOrCreate(['user_id' => $user->id], [
            'stripe_subscription_id' => $remote['id'], 'plan_slug' => $slug, 'status' => $status,
            'current_period_start' => $start, 'current_period_end' => $end,
            'cancel_at_period_end' => $remote['cancel_at_period_end'] ?? false,
        ]);
        $plan = $subscription->plan();
        $wallet = TicketWallet::firstOrCreate(['user_id' => $user->id]);
        $paidCycle = $invoice && ($invoice['status'] ?? '') === 'paid'
            && in_array($invoice['billing_reason'] ?? '', ['subscription_create', 'subscription_cycle'])
            && collect(data_get($invoice, 'lines.data', []))->contains(fn ($line) => (int) data_get($line, 'period.start') === $start->timestamp && (int) data_get($line, 'period.end') === $end->timestamp);
        if ($paidCycle && $status === 'active' && (! $wallet->cycle_start || $wallet->cycle_start->lt($start))) {
            $rollover = $wallet->cycle_start ? min($wallet->available_credits, $plan['rollover']) : 0;
            $wallet->update(['available_credits' => ($plan['credits'] ?? 0) + $rollover, 'rollover_credits' => $rollover,
                'used_credits' => 0, 'cycle_start' => $start, 'expires_at' => $end]);
        } elseif ($oldSlug !== $slug && $status === 'active' && $wallet->cycle_start?->eq($start)) {
            $rollover = min($wallet->rollover_credits, $plan['rollover']);
            $wallet->update(['rollover_credits' => $rollover,
                'available_credits' => $plan['credits'] === null ? 0 : max(0, $plan['credits'] + $rollover - $wallet->used_credits)]);
        }
        if ($status === 'active' && $plan['combo'] && $wallet->cycle_start?->eq($start) && $wallet->expires_at?->isFuture()) {
            BenefitCoupon::firstOrCreate(['user_id' => $user->id, 'kind' => 'combo', 'cycle_start' => $start],
                ['code' => 'COMBO-'.Str::upper(Str::random(10)), 'expires_at' => $end]);
        }
    }
}
