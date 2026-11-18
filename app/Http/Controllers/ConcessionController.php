<?php

namespace App\Http\Controllers;

use App\Actions\Cinema\QuoteConcessions;
use App\Models\User;
use Illuminate\Http\Request;

class ConcessionController extends Controller
{
    public function quote(Request $request, QuoteConcessions $action): array
    {
        abort_unless($request->user()->is_staff, 403, 'Acesso exclusivo para atendentes.');
        $data = $request->validate([
            'email' => 'required|email|exists:users,email',
            'items' => 'required|array|min:1|max:2',
            'items.*.product' => 'required|in:popcorn,soda|distinct',
            'items.*.quantity' => 'required|integer|min:1|max:10',
        ]);

        return $action->execute(User::where('email', $data['email'])->firstOrFail(), $data['items']);
    }
}
