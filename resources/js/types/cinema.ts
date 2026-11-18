export interface Plan { slug: string; name: string; price: number; credits: number | null; rollover: number; formats: string[]; vip: boolean; combo: boolean; snack_discount: number }
export interface Room { id: number; name: string }
export interface CinemaSession { id: number; movie_id: number; starts_at: string; format: string; language: string; price: number; room: Room; movie?: Movie }
export interface Movie { id: number; title: string; original_title: string; synopsis: string; genre: string; duration: number; rating: string; score: number; poster: string; backdrop: string | null; tag: string | null; sessions: CinemaSession[] }
export interface Seat { id: number; label: string; type: string; status: string; mine: boolean }
export interface Ticket { id: string; qr_payload: string; checked_in_at: string | null; subscription_credit: boolean; seat: Seat & { session: CinemaSession & { movie: Movie } } }
export interface Subscription { plan_slug: string; status: string; current_period_start: string; current_period_end: string; cancel_at_period_end: boolean; stripe_subscription_id: string }
export interface Wallet { available_credits: number; used_credits: number; rollover_credits: number; cycle_start: string; expires_at: string }
export interface Order { id: string; status: string; amount: number; expires_at: string; tickets?: Ticket[] }
export interface CheckInResult { message: string; seat: string; checked_in_at: string; session: { id: number; movie: string; room: string; starts_at: string; format: string } }
export interface Dashboard { user: { id: number; name: string; email: string; is_staff: boolean } | null; subscription: Subscription | null; wallet: Wallet | null; movies: Movie[]; plans: Plan[]; tickets: Ticket[]; coupons: { code: string; expires_at: string }[]; pending_orders: Order[]; demo: boolean; stripe_ready: boolean; server_time: string }
