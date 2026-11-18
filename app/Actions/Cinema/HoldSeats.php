<?php

namespace App\Actions\Cinema;

use App\Models\CinemaSession;
use App\Models\SessionSeat;
use App\Models\User;
use App\Support\CinemaTransaction;

class HoldSeats
{
    public function execute(User $user, CinemaSession $session, array $ids): array
    {
        return CinemaTransaction::run(function () use ($user, $session, $ids) {
            app(ExpireReservations::class)->execute();
            abort_unless($session->starts_at->isFuture(), 422, 'Esta sessão já começou.');
            abort_unless($user->subscription?->usable(), 403, 'Regularize sua assinatura para reservar.');
            abort_unless(in_array($session->format, $user->subscription->plan()['formats']), 422, 'Este formato não está incluído no seu plano.');
            $seats = SessionSeat::where('session_id', $session->id)->whereIn('id', $ids)->lockForUpdate()->get();
            abort_unless($seats->count() === count($ids), 422, 'Selecione poltronas válidas.');
            foreach ($seats as $seat) {
                abort_if($seat->status === 'occupied' || $seat->order_id || ($seat->status === 'reserved' && $seat->reserved_by !== $user->id), 409, 'Uma poltrona foi reservada por outra pessoa. Atualize o mapa.');
                abort_if($seat->type !== 'standard' && ! $user->subscription->plan()['vip'], 403, 'Assentos VIP e D-BOX são exclusivos do IMAX VIP.');
            }
            // A selection can shrink; only this user's uncommitted seats are released.
            SessionSeat::where('session_id', $session->id)->where('reserved_by', $user->id)->whereNull('order_id')->whereNotIn('id', $ids)
                ->update(['status' => 'available', 'reserved_by' => null, 'reserved_until' => null]);
            $until = now()->addMinutes(config('cinema.hold_minutes'));
            foreach ($seats as $seat) {
                // Existing holds never gain time through repeated requests.
                $seat->update(['status' => 'reserved', 'reserved_by' => $user->id, 'reserved_until' => $seat->reserved_until ?? $until]);
            }

            return ['reserved_until' => $seats->min('reserved_until')?->toIso8601String()];
        });
    }
}
