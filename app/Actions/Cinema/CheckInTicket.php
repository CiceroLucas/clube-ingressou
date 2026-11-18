<?php

namespace App\Actions\Cinema;

use App\Models\Subscription;
use App\Models\Ticket;
use App\Support\CinemaTransaction;

class CheckInTicket
{
    public function execute(string $payload, int $sessionId): Ticket
    {
        return CinemaTransaction::run(function () use ($payload, $sessionId) {
            $ticket = Ticket::where('qr_code_hash', hash('sha256', $payload))->lockForUpdate()->first();
            abort_unless($ticket, 404, 'Ingresso não encontrado.');
            abort_unless($ticket->seat->session_id === $sessionId, 422, 'Este ingresso pertence a outra sessão.');
            abort_unless($ticket->seat->status === 'occupied', 422, 'Poltrona inválida.');
            abort_unless(Subscription::where('user_id', $ticket->user_id)->first()?->usable(), 403, 'A assinatura do titular não está ativa.');
            abort_if($ticket->checked_in_at, 409, 'Ingresso já utilizado.');
            $session = $ticket->seat->session;
            abort_unless(now()->between($session->starts_at->copy()->subHour(), $session->starts_at->copy()->addMinutes($session->movie->duration)), 422, 'Check-in disponível a partir de 1 hora antes da sessão.');
            $ticket->update(['checked_in_at' => now()]);

            return $ticket;
        });
    }
}
