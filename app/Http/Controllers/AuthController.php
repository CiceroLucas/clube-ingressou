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
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'E-mail ou senha incorretos.']);
        }
        $request->session()->regenerate();

        return ['message' => 'Bem-vindo ao clube.', 'csrf_token' => csrf_token()];
    }

    public function register(Request $request): array
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email|unique:users,email', 'password' => ['required', 'confirmed', Password::min(8)]]);
        Auth::login(User::create($data));
        $request->session()->regenerate();

        return ['message' => 'Sua conta está pronta. Escolha seu plano.', 'csrf_token' => csrf_token()];
    }

    public function logout(Request $request): array
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['message' => 'Você saiu da sua conta.'];
    }
}
