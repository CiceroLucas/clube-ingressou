<?php

namespace App\Http\Controllers;

use App\Models\BenefitCoupon;
use App\Models\CinemaSession;
use App\Models\Movie;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user() && app()->environment('local') && config('cinema.demo')) {
            $demo = User::where('email', 'ana@ingressou.test')->first();
            if ($demo) {
                Auth::login($demo);
                $request->session()->regenerate();
            }
        }

        return Inertia::render('Ingressou', ['initial' => $this->data($request)]);
    }

    public function data(Request $request): array
    {
        $user = $request->user();
        $movies = Movie::with(['sessions' => fn ($query) => $query->with('room')->where('starts_at', '>', now())->where('starts_at', '<', now()->addDays(6))->orderBy('starts_at')])->get();

        return [
            'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_staff' => $user->is_staff] : null,
            'subscription' => $user?->subscription,
            'wallet' => $user?->wallet,
            'movies' => $movies,
            'plans' => collect(config('cinema.plans'))->map(fn ($plan, $slug) => ['slug' => $slug, ...collect($plan)->except('stripe_price')->all()])->values(),
            'tickets' => $user ? Ticket::with('seat.session.movie', 'seat.session.room')->where('user_id', $user->id)->latest()->get() : [],
            'coupons' => $user?->subscription?->usable() && $user->subscription->plan()['combo'] ? BenefitCoupon::where('user_id', $user->id)->whereNull('redeemed_at')->where('expires_at', '>', now())->get() : [],
            'pending_orders' => $user ? Order::where('user_id', $user->id)->where('status', 'pending')->where('expires_at', '>', now())->get(['id', 'expires_at', 'amount']) : [],
            'gate_sessions' => $user?->is_staff ? CinemaSession::with('movie', 'room')->whereBetween('starts_at', [now()->subHours(4), now()->addDays(6)])->orderBy('starts_at')->get() : [],
            'demo' => app()->environment('local') && config('cinema.demo'),
            'stripe_ready' => str_starts_with((string) config('cinema.stripe.secret'), 'sk_test_'),
            'server_time' => now()->toIso8601String(),
        ];
    }

    public function seats(CinemaSession $session, Request $request): array
    {
        return ['session' => $session->load('movie', 'room'), 'seats' => $session->seats()->orderBy('id')->get()->map(fn ($seat) => [
            'id' => $seat->id, 'label' => $seat->label, 'type' => $seat->type,
            'status' => $seat->status === 'reserved' && $seat->reserved_until?->isPast() ? 'available' : $seat->status,
            'mine' => $seat->reserved_by === $request->user()?->id,
        ])];
    }
}
