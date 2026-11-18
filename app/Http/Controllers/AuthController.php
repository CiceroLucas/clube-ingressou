<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): array
    {
        $this->normalizeEmail($request);
        $credentials = $request->validate([
            'email' => 'required|string|email|max:254',
            'password' => 'required|string|max:72',
        ], $this->messages());
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'E-mail ou senha incorretos.']);
        }
        $request->session()->regenerate();

        return ['message' => 'Bem-vindo ao clube.', 'csrf_token' => csrf_token()];
    }

    public function register(Request $request): array
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|string|email|max:254|unique:users,email',
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)],
        ], $this->messages());
        Auth::login(User::create(collect($data)->only(['name', 'email', 'password'])->all())->refresh());
        $request->session()->regenerate();

        return ['message' => 'Sua conta está pronta. Escolha seu plano.', 'csrf_token' => csrf_token()];
    }

    public function logout(Request $request): array
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['message' => 'Você saiu da sua conta.', 'csrf_token' => csrf_token()];
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($email = $request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Informe seu nome.',
            'name.max' => 'Use até 100 caracteres no nome.',
            'email.required' => 'Informe seu e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'email.max' => 'Use até 254 caracteres no e-mail.',
            'email.unique' => 'Este e-mail já tem uma conta. Entre com sua senha.',
            'password.required' => 'Informe sua senha.',
            'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'password.max' => 'A senha deve ter no máximo 72 caracteres.',
            'password.confirmed' => 'As senhas não coincidem.',
        ];
    }
}
