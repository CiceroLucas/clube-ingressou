<?php

namespace App\Actions\Cinema;

use App\Models\CinemaSession;
use App\Models\Order;
use App\Models\SessionSeat;
use App\Models\TicketWallet;
use App\Models\User;
use App\Support\CinemaTransaction;

class CreateOrder
{
    public function execute(User $user, CinemaSession $session, array $ids): Order
    {
        return CinemaTransaction::run(function () use ($user, $session, $ids) {
            app(ExpireReservations::class)->execute();
            $subscription = $user->subscription()->first();
            abort_unless($subscription?->usable(), 403, 'Sua assinatura precisa estar ativa.');
            $plan = $subscription->plan();
            abort_unless($session->starts_at->isFuture() && in_array($session->format, $plan['formats']), 422, 'Esta sessão não está disponível no seu plano.');
            $wallet = TicketWallet::where('user_id', $user->id)->lockForUpdate()->first();
            abort_unless($wallet?->expires_at?->isFuture(), 422, 'Aguarde a confirmação do pagamento do ciclo.');
            if ($plan['credits'] === null) {
                $dayStart = $session->starts_at->copy()->timezone('America/Sao_Paulo')->startOfDay()->utc();
                $dayEnd = $dayStart->copy()->addDay();
                $daily = Order::where('user_id', $user->id)->where('credit_applied', true)->whereIn('status', ['pending', 'confirmed'])
                    ->whereIn('session_id', CinemaSession::whereBetween('starts_at', [$dayStart, $dayEnd->copy()->subSecond()])->select('id'))->exists();
                abort_if($daily, 422, 'Seu ingresso de assinatura para este dia já foi utilizado.');
            } else {
                abort_unless($wallet->available_credits > 0, 422, 'Você não tem créditos disponíveis neste ciclo.');
            }
            $seats = SessionSeat::where('session_id', $session->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($seats->count() === count($ids), 422, 'Poltronas inválidas.');
            foreach ($seats as $seat) {
                abort_unless($seat->status === 'reserved' && $seat->reserved_by === $user->id && ! $seat->order_id && $seat->reserved_until?->isFuture(), 409, 'A reserva expirou. Selecione as poltronas novamente.');
                abort_if($seat->type !== 'standard' && ! $plan['vip'], 403, 'Poltrona exclusiva do plano VIP.');
            }
            $order = Order::create(['user_id' => $user->id, 'session_id' => $session->id,
                'amount' => (count($ids) - 1) * (int) round($session->price * (100 - config('cinema.companion_discount')) / 100),
                'plan_slug' => $subscription->plan_slug, 'credit_applied' => true, 'credit_cycle_start' => $wallet->cycle_start,
                'expires_at' => $seats->min('reserved_until')]);
            $wallet->update(['available_credits' => max(0, $wallet->available_credits - 1), 'used_credits' => $wallet->used_credits + 1]);
            foreach ($seats as $seat) {
                $seat->update(['order_id' => $order->id]);
            }

            return $order;
        });
    }
}
