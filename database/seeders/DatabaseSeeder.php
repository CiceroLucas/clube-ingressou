<?php

namespace Database\Seeders;

use App\Models\{User, Movie, Room, CinemaSession, SessionSeat, Subscription, TicketWallet, Order, Ticket};
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $movies = [
            ['title' => 'Duna: Parte Dois', 'original_title' => 'Dune: Part Two', 'genre' => 'Ficção científica', 'duration' => 166, 'rating' => '14', 'score' => 8.8, 'poster' => '/images/dune.jpg', 'backdrop' => '/images/dune-backdrop.jpg', 'tag' => 'DESTAQUE DA SEMANA', 'synopsis' => 'Paul Atreides se une a Chani e aos Fremen em uma jornada de vingança e descoberta. Entre o amor e o destino do universo, ele precisa escolher seu próprio caminho.'],
            ['title' => 'Pobres Criaturas', 'original_title' => 'Poor Things', 'genre' => 'Fantasia', 'duration' => 141, 'rating' => '18', 'score' => 8.1, 'poster' => '/images/poor-things.jpg', 'tag' => 'PREMIADO', 'synopsis' => 'Trazida de volta à vida por um cientista, Bella Baxter embarca em uma aventura extraordinária pelo mundo, movida por uma curiosidade sem limites.'],
            ['title' => 'Oppenheimer', 'original_title' => 'Oppenheimer', 'genre' => 'Drama', 'duration' => 180, 'rating' => '16', 'score' => 8.6, 'poster' => '/images/oppenheimer.jpg', 'tag' => null, 'synopsis' => 'A história do físico J. Robert Oppenheimer e do projeto que mudou para sempre o rumo da humanidade. Um retrato sobre ambição, ciência e responsabilidade.'],
            ['title' => 'Homem-Aranha: Através do Aranhaverso', 'original_title' => 'Spider-Man: Across the Spider-Verse', 'genre' => 'Animação', 'duration' => 140, 'rating' => '10', 'score' => 8.6, 'poster' => '/images/spiderverse.jpg', 'tag' => null, 'synopsis' => 'Miles Morales atravessa o multiverso e encontra uma equipe de Pessoas-Aranha. Quando os heróis entram em conflito, Miles precisa redefinir o que significa ser um herói.'],
            ['title' => 'Interestelar', 'original_title' => 'Interstellar', 'genre' => 'Ficção científica', 'duration' => 169, 'rating' => '10', 'score' => 8.7, 'poster' => '/images/interstellar.jpg', 'tag' => 'DE VOLTA ÀS TELAS', 'synopsis' => 'Um grupo de exploradores viaja além desta galáxia para descobrir se a humanidade tem um futuro entre as estrelas. Uma história sobre tempo, amor e o desconhecido.'],
        ];
        $layout = [];
        foreach (range('A', 'F') as $row) {
            foreach (range(1, 12) as $number) {
                $layout[] = ['label' => $row.$number, 'type' => $row === 'F' ? ($number > 6 ? 'dbox' : 'vip') : 'standard'];
            }
        }
        $room = Room::firstOrCreate(['name' => 'Sala 01'], ['layout' => $layout]);
        foreach ($movies as $index => $data) {
            $movie = Movie::firstOrCreate(['title' => $data['title']], $data);
            for ($day = 0; $day < 6; $day++) {
                foreach (['14:00', '18:00', '21:30'] as $time) {
                    $starts = now('America/Sao_Paulo')->addDays($day)->setTimeFromTimeString($time)->utc();
                    if ($starts->isPast()) {
                        continue;
                    }
                    // Separate rooms avoid overlapping screening schedules.
                    $screen = Room::firstOrCreate(['name' => 'Sala '.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)], ['layout' => $layout]);
                    $session = CinemaSession::firstOrCreate(['movie_id' => $movie->id, 'room_id' => $screen->id, 'starts_at' => $starts], ['format' => $time === '21:30' ? '3D' : '2D', 'language' => 'Legendado', 'price' => 4000]);
                    foreach ($layout as $seat) {
                        SessionSeat::firstOrCreate(['session_id' => $session->id, 'label' => $seat['label']], ['type' => $seat['type']]);
                    }
                }
            }
        }
        if (! config('cinema.demo') || ! app()->environment(['local', 'testing'])) {
            return;
        }
        $user = User::firstOrCreate(['email' => 'ana@ingressou.test'], ['name' => 'Ana Martins', 'password' => 'cinema123']);
        $staff = User::firstOrCreate(['email' => 'atendente@ingressou.test'], ['name' => 'Atendente Ingressou', 'password' => 'cinema123']);
        $staff->forceFill(['is_staff' => true])->save();
        Subscription::firstOrCreate(['user_id' => $user->id], ['stripe_subscription_id' => 'demo_ana', 'plan_slug' => 'cineasta', 'status' => 'active', 'current_period_start' => now()->subDays(12)->startOfDay(), 'current_period_end' => now()->addDays(18)->startOfDay()]);
        TicketWallet::firstOrCreate(['user_id' => $user->id], ['available_credits' => 3, 'used_credits' => 1, 'cycle_start' => now()->subDays(12)->startOfDay(), 'expires_at' => now()->addDays(18)->startOfDay()]);
        if (! Ticket::where('user_id', $user->id)->exists()) {
            $session = CinemaSession::where('movie_id', Movie::where('title', 'Interestelar')->value('id'))->where('starts_at', '>', now()->addDay())->first();
            $seat = $session->seats()->where('label', 'D7')->first();
            $order = Order::create(['user_id' => $user->id, 'session_id' => $session->id, 'status' => 'confirmed', 'amount' => 0, 'plan_slug' => 'cineasta', 'credit_cycle_start' => $user->wallet->cycle_start, 'expires_at' => now()]);
            $payload = 'ingressou:'.\Illuminate\Support\Str::random(48);
            Ticket::create(['user_id' => $user->id, 'session_seat_id' => $seat->id, 'order_id' => $order->id, 'qr_code_hash' => hash('sha256', $payload), 'qr_payload' => $payload, 'subscription_credit' => true]);
            $seat->update(['status' => 'occupied', 'order_id' => $order->id]);
        }
    }
}
