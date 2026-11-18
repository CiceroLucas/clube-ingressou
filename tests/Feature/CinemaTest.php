<?php

namespace Tests\Feature;

use App\Actions\Billing\SyncSubscription;
use App\Actions\Cinema\{ConfirmOrder, ExpireReservations};
use App\Jobs\{ProcessStripeEvent, RefundOrder};
use App\Models\{BenefitCoupon, CinemaSession, Movie, Order, Room, SessionSeat, StripeEvent, Subscription, Ticket, TicketWallet, User};
use App\Services\StripeGateway;
use App\Support\CinemaTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CinemaTest extends TestCase
{
    use RefreshDatabase;

    private CinemaSession $screening;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        config(['cinema.plans.pipoca.stripe_price' => 'price_pipoca', 'cinema.plans.cineasta.stripe_price' => 'price_cineasta', 'cinema.plans.imax-vip.stripe_price' => 'price_vip', 'cinema.stripe.secret' => 'sk_test_fake', 'cinema.stripe.webhook_secret' => 'whsec_test']);
        $movie = Movie::create(['title' => 'Teste', 'synopsis' => 'Um filme', 'genre' => 'Drama', 'duration' => 120, 'rating' => '12', 'score' => 8, 'poster' => '/poster.jpg']);
        $room = Room::create(['name' => 'Sala teste', 'layout' => []]);
        $this->screening = CinemaSession::create(['movie_id' => $movie->id, 'room_id' => $room->id, 'starts_at' => now()->addMinutes(30), 'format' => '2D', 'price' => 4000]);
        foreach (['D1', 'D2', 'D3', 'F12'] as $label) {
            $this->screening->seats()->create(['label' => $label, 'type' => $label === 'F12' ? 'dbox' : 'standard']);
        }
        $this->member = $this->newMember();
    }

    private function newMember(string $plan = 'cineasta'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['stripe_customer_id' => 'cus_'.$user->id])->save();
        Subscription::create(['user_id' => $user->id, 'stripe_subscription_id' => 'sub_'.$user->id, 'plan_slug' => $plan, 'status' => 'active', 'current_period_start' => now()->subDays(10), 'current_period_end' => now()->addDays(20)]);
        TicketWallet::create(['user_id' => $user->id, 'available_credits' => config('cinema.plans.'.$plan.'.credits') ?? 0, 'cycle_start' => now()->subDays(10), 'expires_at' => now()->addDays(20)]);

        return $user;
    }

    private function seat(string $label): int
    {
        return $this->screening->seats()->where('label', $label)->value('id');
    }

    private function order(array $labels = ['D1']): Order
    {
        $ids = array_map(fn ($label) => $this->seat($label), $labels);
        $this->actingAs($this->member)->postJson('/api/sessions/'.$this->screening->id.'/hold', ['seats' => $ids])->assertOk();
        $response = $this->postJson('/api/sessions/'.$this->screening->id.'/orders', ['seats' => $ids])->assertOk();

        return Order::findOrFail($response->json('order.id'));
    }

    private function remote(string $plan = 'cineasta', ?int $start = null, ?int $end = null): array
    {
        return ['id' => 'sub_'.$this->member->id, 'customer' => $this->member->stripe_customer_id, 'status' => 'active', 'latest_invoice' => 'in_renew', 'cancel_at_period_end' => false,
            'items' => ['data' => [['id' => 'si_test', 'price' => ['id' => config('cinema.plans.'.$plan.'.stripe_price')], 'current_period_start' => $start ?? now()->subDays(10)->timestamp, 'current_period_end' => $end ?? now()->addDays(20)->timestamp]]]];
    }

    public function test_only_one_member_can_hold_a_seat_and_hold_cannot_be_extended(): void
    {
        $route = '/api/sessions/'.$this->screening->id.'/hold';
        $this->actingAs($this->member)->postJson($route, ['seats' => [$this->seat('D1')]])->assertOk();
        $expiry = SessionSeat::find($this->seat('D1'))->reserved_until->timestamp;
        $this->travel(1)->minutes();
        $this->postJson($route, ['seats' => [$this->seat('D1')]])->assertOk();
        $this->assertSame($expiry, SessionSeat::find($this->seat('D1'))->reserved_until->timestamp);
        $this->actingAs($this->newMember())->postJson($route, ['seats' => [$this->seat('D1')]])->assertStatus(409);
        $this->travel(5)->minutes();
        $this->postJson($route, ['seats' => [$this->seat('D1')]])->assertOk();
    }

    public function test_mixed_checkout_reserves_one_credit_and_only_charges_companion(): void
    {
        $order = $this->order(['D1', 'D2']);
        $this->assertSame(2000, $order->amount);
        $this->assertSame('pending', $order->status);
        $this->assertSame(3, $this->member->wallet->available_credits);
        $this->assertSame(0, Ticket::count());
        CinemaTransaction::run(fn () => app(ConfirmOrder::class)->execute($order));
        CinemaTransaction::run(fn () => app(ConfirmOrder::class)->execute($order->fresh()));
        $this->assertSame(2, Ticket::count());
        $this->assertSame(1, Ticket::where('subscription_credit', true)->count());
    }

    public function test_expired_order_returns_credit_once_and_releases_seats(): void
    {
        $order = $this->order(['D1', 'D2']);
        $this->travel(6)->minutes();
        CinemaTransaction::run(fn () => app(ExpireReservations::class)->execute());
        CinemaTransaction::run(fn () => app(ExpireReservations::class)->execute());
        $this->assertSame('expired', $order->fresh()->status);
        $this->assertSame(4, $this->member->wallet->available_credits);
        $this->assertSame(0, SessionSeat::where('status', 'reserved')->count());
    }

    public function test_pending_order_prevents_spending_the_same_credit_twice(): void
    {
        $this->member->wallet()->update(['available_credits' => 1, 'used_credits' => 3]);
        $this->order(['D1', 'D2']);
        $this->postJson('/api/sessions/'.$this->screening->id.'/hold', ['seats' => [$this->seat('D3')]])->assertOk();
        $this->postJson('/api/sessions/'.$this->screening->id.'/orders', ['seats' => [$this->seat('D3')]])->assertStatus(422);
        $this->assertSame(0, $this->member->wallet->available_credits);
    }

    public function test_past_due_blocks_reservations(): void
    {
        $this->member->subscription()->update(['status' => 'past_due']);
        $this->actingAs($this->member)->postJson('/api/sessions/'.$this->screening->id.'/hold', ['seats' => [$this->seat('D1')]])->assertForbidden();
    }

    public function test_basic_plan_cannot_use_3d_or_premium_seats(): void
    {
        $this->member->subscription()->update(['plan_slug' => 'pipoca']);
        $this->actingAs($this->member)->postJson('/api/sessions/'.$this->screening->id.'/hold', ['seats' => [$this->seat('F12')]])->assertForbidden();
        $this->screening->update(['format' => '3D']);
        $this->postJson('/api/sessions/'.$this->screening->id.'/hold', ['seats' => [$this->seat('D1')]])->assertStatus(422);
        $this->postJson('/api/sessions/'.$this->screening->id.'/orders', ['seats' => [$this->seat('D1')]])->assertStatus(422);
    }

    public function test_single_credit_issues_encrypted_qr_and_check_in_is_once_only(): void
    {
        $this->order();
        $ticket = Ticket::firstOrFail();
        $this->assertNotSame($ticket->qr_payload, $ticket->getRawOriginal('qr_payload'));
        $this->assertSame(hash('sha256', $ticket->qr_payload), $ticket->qr_code_hash);
        $payload = ['qr' => $ticket->qr_payload];
        $this->postJson('/api/tickets/check-in', $payload)->assertForbidden();
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->actingAs($staff)->postJson('/api/tickets/check-in', $payload)->assertOk()
            ->assertJsonPath('seat', 'D1')->assertJsonPath('session.id', $this->screening->id)
            ->assertJsonPath('session.movie', 'Teste')->assertJsonPath('session.room', 'Sala teste')
            ->assertJsonPath('session.format', '2D')->assertJsonStructure(['checked_in_at', 'session' => ['starts_at']]);
        $this->postJson('/api/tickets/check-in', $payload)->assertStatus(409);
    }

    public function test_check_in_identifies_the_session_from_the_qr_and_ignores_a_submitted_session(): void
    {
        $this->order();
        $ticket = Ticket::firstOrFail();
        $otherSession = $this->screening->replicate();
        $otherSession->starts_at = now()->addDays(2);
        $otherSession->save();
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();

        $this->actingAs($staff)->postJson('/api/tickets/check-in', [
            'qr' => $ticket->qr_payload, 'session_id' => $otherSession->id,
        ])->assertOk()->assertJsonPath('session.id', $this->screening->id)->assertJsonPath('seat', 'D1');
        $this->assertNotNull($ticket->fresh()->checked_in_at);
    }

    public function test_check_in_requires_staff_and_a_known_qr(): void
    {
        $this->postJson('/api/tickets/check-in', ['qr' => 'unknown'])->assertUnauthorized();
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();

        $this->actingAs($staff)->postJson('/api/tickets/check-in', [])
            ->assertUnprocessable()->assertJsonValidationErrors('qr');
        $this->postJson('/api/tickets/check-in', ['qr' => 'unknown'])->assertNotFound();
    }

    public function test_check_in_validates_the_time_window_of_the_session_identified_by_qr(): void
    {
        $this->order();
        $ticket = Ticket::firstOrFail();
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->actingAs($staff);

        foreach ([now()->addHours(2), now()->subMinutes(121)] as $startsAt) {
            $this->screening->update(['starts_at' => $startsAt]);
            $this->postJson('/api/tickets/check-in', ['qr' => $ticket->qr_payload])->assertUnprocessable();
            $this->assertNull($ticket->fresh()->checked_in_at);
        }

        $this->screening->update(['starts_at' => now()->addMinutes(30)]);
        $this->postJson('/api/tickets/check-in', ['qr' => $ticket->qr_payload])->assertOk();
    }

    public function test_qr_alone_does_not_bypass_subscription_or_seat_validation(): void
    {
        $this->order();
        $ticket = Ticket::firstOrFail();
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->actingAs($staff);

        $this->member->subscription()->update(['status' => 'past_due']);
        $this->postJson('/api/tickets/check-in', ['qr' => $ticket->qr_payload])->assertForbidden();
        $this->assertNull($ticket->fresh()->checked_in_at);

        $this->member->subscription()->update(['status' => 'active']);
        $ticket->seat()->update(['status' => 'available']);
        $this->postJson('/api/tickets/check-in', ['qr' => $ticket->qr_payload])->assertUnprocessable();
        $this->assertNull($ticket->fresh()->checked_in_at);
    }

    public function test_imax_limits_one_subscription_redemption_per_screening_day(): void
    {
        $this->member->subscription()->update(['plan_slug' => 'imax-vip']);
        $this->order(['F12']);
        $this->postJson('/api/sessions/'.$this->screening->id.'/hold', ['seats' => [$this->seat('D2')]])->assertOk();
        $this->postJson('/api/sessions/'.$this->screening->id.'/orders', ['seats' => [$this->seat('D2')]])->assertStatus(422);
    }

    public function test_renewal_rollover_is_capped_and_same_cycle_cannot_mint_twice(): void
    {
        $this->member->wallet()->update(['available_credits' => 3]);
        $start = now()->timestamp;
        $end = now()->addMonth()->timestamp;
        $remote = $this->remote('cineasta', $start, $end);
        $invoice = ['id' => 'in_renew', 'status' => 'paid', 'billing_reason' => 'subscription_cycle', 'lines' => ['data' => [['period' => ['start' => $start, 'end' => $end]]]]];
        CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($remote, $invoice));
        $this->assertSame(6, $this->member->wallet->available_credits);
        $this->member->wallet()->update(['available_credits' => 5, 'used_credits' => 1]);
        CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($remote, $invoice));
        $this->assertSame(5, $this->member->wallet()->first()->available_credits);
    }

    public function test_upgrades_and_downgrades_preserve_usage_without_reminting(): void
    {
        $this->member->subscription()->update(['plan_slug' => 'pipoca']);
        $this->member->wallet()->update(['available_credits' => 1, 'used_credits' => 1]);
        foreach (['cineasta', 'pipoca', 'cineasta'] as $plan) {
            CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($this->remote($plan)));
            $this->assertSame(config('cinema.plans.'.$plan.'.credits') - 1, $this->member->wallet()->first()->available_credits);
        }
    }

    public function test_subscription_updated_does_not_grant_unpaid_next_cycle(): void
    {
        $remote = $this->remote('cineasta', now()->timestamp, now()->addMonth()->timestamp);
        CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($remote));
        $this->assertSame(now()->subDays(10)->timestamp, $this->member->wallet->cycle_start->timestamp);
        $this->assertSame(4, $this->member->wallet->available_credits);
    }

    public function test_proration_invoice_does_not_renew_wallet(): void
    {
        $this->member->wallet()->update(['available_credits' => 1, 'used_credits' => 3]);
        CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($this->remote(), ['id' => 'in_update', 'status' => 'paid', 'billing_reason' => 'subscription_update', 'lines' => ['data' => []]]));
        $this->assertSame(1, $this->member->wallet->available_credits);
    }

    public function test_premium_coupon_is_only_created_once_per_paid_cycle(): void
    {
        $remote = $this->remote('imax-vip');
        CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($remote));
        CinemaTransaction::run(fn () => app(SyncSubscription::class)->execute($remote));
        $this->assertSame(1, BenefitCoupon::count());
    }

    public function test_webhook_rejects_invalid_signature_and_accepts_duplicate_delivery_safely(): void
    {
        Queue::fake();
        $this->postJson('/api/stripe/webhook', ['id' => 'evt_bad'])->assertStatus(400);
        $payload = json_encode(['id' => 'evt_test', 'type' => 'invoice.paid', 'livemode' => false, 'data' => ['object' => ['id' => 'in_test']]]);
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');
        foreach ([1, 2] as $attempt) {
            $this->call('POST', '/api/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $payload)->assertOk();
        }
        $this->assertSame(1, StripeEvent::count());
        Queue::assertPushed(ProcessStripeEvent::class);
    }

    public function test_late_payment_queues_refund_and_does_not_issue_ticket(): void
    {
        Queue::fake();
        $order = $this->order(['D1', 'D2']);
        $order->update(['stripe_payment_intent_id' => 'pi_test']);
        $this->travel(6)->minutes();
        StripeEvent::create(['id' => 'evt_late', 'type' => 'payment_intent.succeeded', 'payload' => ['data' => ['object' => ['id' => 'pi_test', 'currency' => 'brl', 'amount_received' => 2000]]]]);
        app(ProcessStripeEvent::class, ['eventId' => 'evt_late'])->handle(app(StripeGateway::class));
        $this->assertSame('refund_pending', $order->fresh()->status);
        $this->assertSame(0, Ticket::count());
        $this->assertSame(4, $this->member->wallet->available_credits);
        Queue::assertPushed(RefundOrder::class);
    }

    public function test_out_of_order_failure_cannot_override_current_paid_status(): void
    {
        $remote = $this->remote();
        $remote['latest_invoice'] = 'in_new';
        Http::fake([
            'api.stripe.com/v1/invoices/*' => Http::response(['id' => 'in_old', 'subscription' => $remote['id'], 'status' => 'open']),
            'api.stripe.com/v1/subscriptions/*' => Http::response($remote),
        ]);
        StripeEvent::create(['id' => 'evt_old', 'type' => 'invoice.payment_failed', 'payload' => ['data' => ['object' => ['id' => 'in_old', 'subscription' => $remote['id'], 'status' => 'open']]]]);
        (new ProcessStripeEvent('evt_old'))->handle(app(StripeGateway::class));
        $this->assertSame('active', $this->member->subscription->status);
    }

    public function test_guest_cannot_spend_or_access_another_users_order(): void
    {
        $this->postJson('/api/sessions/'.$this->screening->id.'/orders', ['seats' => [$this->seat('D1')]])->assertUnauthorized();
        $order = $this->order();
        $this->actingAs($this->newMember())->getJson('/api/orders/'.$order->id)->assertForbidden();
    }

    public function test_old_failure_of_now_paid_invoice_does_not_revoke_access(): void
    {
        $remote = $this->remote();
        Http::fake([
            'api.stripe.com/v1/invoices/*' => Http::response(['id' => 'in_renew', 'subscription' => $remote['id'], 'status' => 'paid', 'billing_reason' => 'subscription_update']),
            'api.stripe.com/v1/subscriptions/*' => Http::response($remote),
        ]);
        StripeEvent::create(['id' => 'evt_old_failure', 'type' => 'invoice.payment_failed', 'payload' => ['data' => ['object' => ['id' => 'in_renew', 'subscription' => $remote['id'], 'status' => 'open']]]]);
        (new ProcessStripeEvent('evt_old_failure'))->handle(app(StripeGateway::class));
        $this->assertSame('active', $this->member->subscription->status);
    }

    public function test_concession_discount_is_calculated_on_server_only_for_active_basic_plan(): void
    {
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->member->subscription()->update(['plan_slug' => 'pipoca']);
        $payload = ['email' => $this->member->email, 'items' => [['product' => 'popcorn', 'quantity' => 1], ['product' => 'soda', 'quantity' => 1]], 'total' => 1];
        $this->actingAs($this->member)->postJson('/api/snacks/quote', $payload)->assertForbidden();
        $this->actingAs($staff)->postJson('/api/snacks/quote', $payload)->assertOk()->assertJson(['subtotal' => 2500, 'discount' => 250, 'total' => 2250]);
        $this->member->subscription()->update(['status' => 'past_due']);
        $this->postJson('/api/snacks/quote', $payload)->assertOk()->assertJsonPath('discount', 0);
    }

    public function test_monthly_combo_cannot_be_used_twice_or_after_downgrade(): void
    {
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->member->subscription()->update(['plan_slug' => 'imax-vip']);
        $coupon = BenefitCoupon::create(['user_id' => $this->member->id, 'kind' => 'combo', 'cycle_start' => now(), 'expires_at' => now()->addMonth(), 'code' => 'COMBO-TEST']);
        $this->actingAs($staff)->postJson('/api/coupons/redeem', ['code' => $coupon->code])->assertOk();
        $this->postJson('/api/coupons/redeem', ['code' => $coupon->code])->assertStatus(409);
        $coupon->update(['redeemed_at' => null]);
        $this->member->subscription()->update(['plan_slug' => 'pipoca']);
        $this->postJson('/api/coupons/redeem', ['code' => $coupon->code])->assertForbidden();
    }
}
