<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class StripeGateway
{
    public function request(string $method, string $path, array $data = [], ?string $key = null): array
    {
        $secret = config('cinema.stripe.secret');
        abort_unless(is_string($secret) && str_starts_with($secret, 'sk_test_'), 503, 'Configure uma chave sk_test_ do Stripe para continuar.');
        $client = Http::withBasicAuth($secret, '')->withHeaders([
            'Stripe-Version' => config('cinema.stripe.version'),
            ...($key ? ['Idempotency-Key' => $key] : []),
        ])->acceptJson()->asForm()->connectTimeout(5)->timeout(15);
        $response = $method === 'get'
            ? $client->get('https://api.stripe.com/v1/'.$path, $data)
            : $client->post('https://api.stripe.com/v1/'.$path, $data);
        if ($response->status() === 402) {
            abort(422, 'O pagamento não foi aprovado. Atualize o cartão no portal de assinatura.');
        }
        $response->throw();

        return $response->json();
    }

    public function customer(\App\Models\User $user): string
    {
        if ($user->stripe_customer_id && ! str_starts_with($user->stripe_customer_id, 'demo_')) {
            return $user->stripe_customer_id;
        }
        $customer = $this->request('post', 'customers', ['email' => $user->email, 'name' => $user->name, 'metadata' => ['user_id' => $user->id]], 'customer-'.$user->id);
        $user->forceFill(['stripe_customer_id' => $customer['id']])->save();

        return $customer['id'];
    }
}
