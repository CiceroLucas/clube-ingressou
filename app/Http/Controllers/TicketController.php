<?php

namespace App\Http\Controllers;

use App\Actions\Cinema\CheckInTicket;
use App\Models\BenefitCoupon;
use App\Support\CinemaTransaction;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function checkIn(Request $request, CheckInTicket $action): array
    {
        abort_unless($request->user()->is_staff, 403, 'Acesso exclusivo para atendentes.');
        $data = $request->validate(['qr' => 'required|string|max:200', 'session_id' => 'required|integer|exists:sessions,id']);
        $ticket = $action->execute($data['qr'], $data['session_id']);

        return ['message' => 'Entrada autorizada.', 'seat' => $ticket->seat->label, 'checked_in_at' => $ticket->checked_in_at];
    }

    public function redeemCoupon(Request $request): array
    {
        abort_unless($request->user()->is_staff, 403, 'Acesso exclusivo para atendentes.');
        $code = $request->validate(['code' => 'required|string|max:40'])['code'];
        return CinemaTransaction::run(function () use ($code) {
            $coupon = BenefitCoupon::where('code', $code)->lockForUpdate()->firstOrFail();
            $subscription = \App\Models\Subscription::where('user_id', $coupon->user_id)->first();
            abort_unless($subscription?->usable() && $subscription->plan()['combo'], 403, 'O combo exige uma assinatura IMAX VIP ativa.');
            abort_if($coupon->redeemed_at || $coupon->expires_at->isPast(), 409, 'Cupom utilizado ou expirado.');
            $coupon->update(['redeemed_at' => now()]);

            return ['message' => 'Combo liberado.'];
        });
    }
}
