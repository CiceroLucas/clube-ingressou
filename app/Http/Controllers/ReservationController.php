<?php

namespace App\Http\Controllers;

use App\Actions\Cinema\ConfirmOrder;
use App\Actions\Cinema\CreateOrder;
use App\Actions\Cinema\HoldSeats;
use App\Actions\Cinema\ReleaseOrder;
use App\Models\CinemaSession;
use App\Models\Order;
use App\Services\StripeGateway;
use App\Support\CinemaTransaction;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    private function selection(Request $request): array
    {
        return $request->validate(['seats' => 'required|array|min:1|max:2', 'seats.*' => 'required|integer|distinct'])['seats'];
    }

    public function hold(Request $request, CinemaSession $session, HoldSeats $action): array
    {
        return $action->execute($request->user(), $session, $this->selection($request));
    }

    public function release(Request $request, CinemaSession $session): array
    {
        CinemaTransaction::run(fn () => $session->seats()->where('reserved_by', $request->user()->id)->whereNull('order_id')
            ->update(['status' => 'available', 'reserved_by' => null, 'reserved_until' => null]));

        return ['message' => 'Poltronas liberadas.'];
    }

    public function store(Request $request, CinemaSession $session, CreateOrder $action): array
    {
        $order = $action->execute($request->user(), $session, $this->selection($request));
        if ($order->amount === 0) {
            CinemaTransaction::run(fn () => app(ConfirmOrder::class)->execute($order->fresh()));
        }

        return ['order' => $order->fresh()->load('tickets')];
    }

    public function pay(Request $request, Order $order, StripeGateway $stripe): array
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->status === 'pending' && $order->expires_at->isFuture(), 409, 'Pedido expirado.');
        abort_unless(str_starts_with((string) config('services.stripe.key'), 'pk_test_'), 503, 'Configure STRIPE_KEY com sua chave pública de teste.');
        $intent = $stripe->request('post', 'payment_intents', [
            'amount' => $order->amount, 'currency' => 'brl', 'customer' => $stripe->customer($request->user()),
            'payment_method_types' => ['card'], 'metadata' => ['order_id' => $order->id],
        ], 'intent-'.$order->id);
        $order->update(['stripe_payment_intent_id' => $intent['id']]);
        // Elements cannot confirm payment until the intent is durably associated.
        return ['client_secret' => $intent['client_secret'], 'publishable_key' => config('services.stripe.key')];
    }

    public function show(Request $request, Order $order): array
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        return ['order' => $order->load('tickets')];
    }

    public function cancel(Request $request, Order $order): array
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        CinemaTransaction::run(fn () => app(ReleaseOrder::class)->execute($order->fresh(), 'canceled'));

        return ['message' => 'Reserva cancelada.'];
    }
}
