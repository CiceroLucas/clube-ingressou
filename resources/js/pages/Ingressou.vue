<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api, date, money, time } from '@/lib/api';
import type { Dashboard, Movie, Plan, Ticket } from '@/types/cinema';
import Icon from '@/components/Icon.vue';
import MovieCard from '@/components/MovieCard.vue';
import FeaturedCarousel from '@/components/FeaturedCarousel.vue';
import MovieCarousel from '@/components/MovieCarousel.vue';
import AppModal from '@/components/AppModal.vue';
import SeatReservation from '@/components/SeatReservation.vue';
import DigitalTicket from '@/components/DigitalTicket.vue';
import ConcessionQuote from '@/components/ConcessionQuote.vue';
const props = defineProps<{ initial: Dashboard }>();
const data = ref<Dashboard>(props.initial);
const section = ref('overview');
const search = ref('');
const genre = ref('Todos os gêneros');
const format = ref('Todos');
const movie = ref<Movie | null>(null);
const ticket = ref<Ticket | null>(null);
const modal = ref('');
const mobileNav = ref(false);
const notifications = ref(false);
const profile = ref(false);
const toast = ref('');
const toastError = ref(false);
const busy = ref(false);
const actionError = ref('');
const chosenPlan = ref<Plan | null>(null);
const registering = ref(false);
const form = ref({ name: '', email: '', password: '', password_confirmation: '' });
const authTarget = ref<string | null>(null);
const pendingMovie = ref<Movie | null>(null);
const gateSession = ref('');
const gateQr = ref('');
const gateResult = ref('');
const couponCode = ref('');
let toastTimeout: ReturnType<typeof setTimeout>;
let paymentPoll: ReturnType<typeof setInterval> | undefined;
const nav = [{ key: 'overview', name: 'Visão geral', icon: 'grid' }, { key: 'movies', name: 'Em cartaz', icon: 'film' }, { key: 'tickets', name: 'Meus ingressos', icon: 'ticket' }, { key: 'subscription', name: 'Minha assinatura', icon: 'card' }, { key: 'benefits', name: 'Meus benefícios', icon: 'gift' }];
const currentPlan = computed(() => data.value.plans.find(p => p.slug === data.value.subscription?.plan_slug));
const firstName = computed(() => data.value.user?.name.split(' ')[0] ?? 'cinéfilo');
const initials = computed(() => data.value.user?.name.split(' ').map(s => s[0]).slice(0, 2).join('') ?? 'VC');
const genres = computed(() => ['Todos os gêneros', ...new Set(data.value.movies.map(m => m.genre))]);
const movies = computed(() => data.value.movies.filter(m => `${m.title} ${m.genre}`.toLocaleLowerCase('pt-BR').includes(search.value.toLocaleLowerCase('pt-BR')) && (genre.value === 'Todos os gêneros' || genre.value === m.genre) && (format.value === 'Todos' || m.sessions.some(s => s.format === format.value))));
const upcoming = computed(() => data.value.tickets.filter(t => !t.checked_in_at && new Date(t.seat.session.starts_at).getTime() > Date.now()).sort((a, b) => +new Date(a.seat.session.starts_at) - +new Date(b.seat.session.starts_at)));
const nextTicket = computed(() => upcoming.value[0]);
const pageTitle = computed(() => nav.find(n => n.key === section.value)?.name ?? 'Bilheteria digital');
const isActive = computed(() => data.value.subscription?.status === 'active' && +new Date(data.value.subscription.current_period_end) > Date.now());
const realSubscription = computed(() => data.value.subscription && !data.value.subscription.stripe_subscription_id.startsWith('demo_') && data.value.subscription.status !== 'canceled');
const statusLabel = computed(() => ({ active: 'Assinatura ativa', past_due: 'Pagamento pendente', incomplete: 'Aguardando pagamento', canceled: 'Assinatura cancelada' })[data.value.subscription?.status ?? 'incomplete'] ?? 'Assinatura inativa');
const allSessions = computed(() => data.value.gate_sessions?.map(s => ({ ...s, title: s.movie.title })) ?? data.value.movies.flatMap(m => m.sessions.map(s => ({ ...s, title: m.title }))));
const benefits = computed(() => [
    { icon: 'ticket', title: 'Seu +1 paga metade', description: 'Leve um acompanhante com 50% de desconto no ingresso, em qualquer plano.', tag: 'EM TODOS OS PLANOS', available: true },
    { icon: 'refresh', title: 'A história continua', description: 'Acumule até 2 ingressos não utilizados para aproveitar no próximo mês.', tag: 'PLANO CINEASTA', available: currentPlan.value?.slug === 'cineasta' },
    { icon: 'popcorn', title: 'O combo é por nossa conta', description: 'Uma pipoca e um refrigerante gratuitos a cada ciclo da sua assinatura.', tag: 'PLANO IMAX VIP', available: currentPlan.value?.combo },
    { icon: 'seat', title: 'O melhor lugar da sala', description: 'Viva a experiência de assistir aos seus filmes em poltronas VIP e D-BOX.', tag: 'PLANO IMAX VIP', available: currentPlan.value?.vip },
    { icon: 'gift', title: 'Pipoca com um gostinho a mais', description: 'Ganhe 10% de desconto em pipoca e refrigerante na bomboniere.', tag: 'PLANO PIPOCA', available: currentPlan.value?.snack_discount === 10 },
]);
function notify(message: string, error = false) { toast.value = message; toastError.value = error; clearTimeout(toastTimeout); toastTimeout = setTimeout(() => { toast.value = ''; }, 6000); }
function navigate(key: string) { if (key === 'tickets' && !data.value.user) { openAuth(false, key); return; } section.value = key; mobileNav.value = false; profile.value = false; search.value = ''; genre.value = 'Todos os gêneros'; format.value = 'Todos'; window.scrollTo({ top: 0, behavior: 'smooth' }); }
async function reload() { data.value = await api<Dashboard>('/dashboard'); }
async function reserved() { movie.value = null; await reload(); section.value = 'tickets'; notify('Seu lugar está garantido. Bom filme!'); ticket.value = upcoming.value.at(-1) ?? null; }
function selectMovie(value: Movie) { if (!data.value.user) { pendingMovie.value = value; openAuth(false, 'movie'); return; } movie.value = value; }
async function portal() { busy.value = true; try { const result = await api<{ url: string }>('/subscription/portal', 'POST'); location.assign(result.url); } catch (e) { notify((e as Error).message, true); } finally { busy.value = false; } }
function planAction(plan: Plan) { chosenPlan.value = plan; if (!data.value.user) { openAuth(true, 'plan'); return; } modal.value = 'plan'; actionError.value = ''; }
async function applyPlan() {
    if (!chosenPlan.value) return;
    busy.value = true; actionError.value = '';
    try {
        if (realSubscription.value) { const result = await api('/subscription/change', 'POST', { plan: chosenPlan.value.slug }); await reload(); modal.value = ''; notify(result.message); }
        else { const result = await api<{ url: string }>('/subscription/checkout', 'POST', { plan: chosenPlan.value.slug }); location.assign(result.url); }
    } catch (e) { actionError.value = (e as Error).message; }
    finally { busy.value = false; }
}
function openAuth(createAccount = false, target: string | null = null) {
    if (busy.value) return;
    registering.value = createAccount;
    authTarget.value = target;
    actionError.value = '';
    form.value = { name: '', email: '', password: '', password_confirmation: '' };
    profile.value = false; notifications.value = false; mobileNav.value = false;
    modal.value = 'auth';
}
function switchAuth() { registering.value = !registering.value; form.value.password = ''; form.value.password_confirmation = ''; actionError.value = ''; }
async function login() {
    if (busy.value) return;
    busy.value = true; actionError.value = '';
    try {
        const created = registering.value;
        const result = await api(created ? '/register' : '/login', 'POST', form.value);
        await reload();
        modal.value = '';
        form.value = { name: '', email: '', password: '', password_confirmation: '' };
        if (authTarget.value === 'plan' && chosenPlan.value) modal.value = 'plan';
        else if (created) navigate('subscription');
        else if (authTarget.value === 'movie' && pendingMovie.value) movie.value = pendingMovie.value;
        else if (authTarget.value) navigate(authTarget.value);
        else if (section.value === 'gate' && !data.value.user?.is_staff) navigate('overview');
        authTarget.value = null; pendingMovie.value = null;
        notify(result.message);
    } catch (e) { actionError.value = (e as Error).message; }
    finally { busy.value = false; }
}
async function logout() {
    if (busy.value) return;
    busy.value = true;
    try { await api('/logout', 'POST'); location.assign('/'); }
    catch (e) { notify((e as Error).message, true); busy.value = false; }
}
async function checkIn() {
    busy.value = true; gateResult.value = '';
    try { const result = await api<{ message: string; seat: string }>('/tickets/check-in', 'POST', { session_id: Number(gateSession.value), qr: gateQr.value.trim() }); gateResult.value = `${result.message} Poltrona ${result.seat}.`; gateQr.value = ''; }
    catch (e) { notify((e as Error).message, true); }
    finally { busy.value = false; }
}
async function redeemCoupon() { try { const result = await api('/coupons/redeem', 'POST', { code: couponCode.value.trim() }); notify(result.message); couponCode.value = ''; } catch (e) { notify((e as Error).message, true); } }
onMounted(() => {
    const query = new URLSearchParams(location.search);
    if (query.get('checkout') === 'success' || query.has('order') || query.has('payment_intent')) {
        notify('Estamos aguardando a confirmação do pagamento. Seus benefícios aparecerão em instantes.');
        section.value = query.get('checkout') ? 'subscription' : 'tickets';
        let attempts = 0;
        paymentPoll = setInterval(() => { void reload(); if (++attempts >= 30) clearInterval(paymentPoll); }, 3000);
        history.replaceState({}, '', '/');
    } else if (query.get('checkout') === 'canceled') { notify('Checkout cancelado. Você pode escolher um plano quando quiser.'); history.replaceState({}, '', '/'); }
});
onBeforeUnmount(() => { clearTimeout(toastTimeout); clearInterval(paymentPoll); });
</script>
<template>
    <Head :title="pageTitle" />
    <div class="app-shell">
        <div v-if="mobileNav" class="mobile-overlay" @click="mobileNav = false"></div>
        <aside class="sidebar" :class="{ open: mobileNav }">
            <a href="/" class="brand" aria-label="Ingressou, início"><span class="brand-symbol"><Icon name="ticket" :size="25" /></span>ingressou<span class="brand-dot">.</span></a>
            
            <nav class="main-nav" aria-label="Menu principal"><button v-for="item in nav" :key="item.key" :class="{ active: section === item.key }" @click="navigate(item.key)"><Icon :name="item.icon" :size="20" /><span>{{ item.name }}</span><span v-if="item.key === 'tickets' && upcoming.length" class="nav-count">{{ upcoming.length }}</span><i v-if="section === item.key" class="active-dot"></i></button><button v-if="data.user?.is_staff" :class="{ active: section === 'gate' }" @click="navigate('gate')"><Icon name="qr" /><span>Atendente / Catraca</span></button></nav>
            <div class="sidebar-bottom"><div class="club-note"><div class="club-note-icon"><Icon name="sparkles" :size="21" /></div><b>A vida pede mais cinema.</b><button @click="navigate('movies')">Explorar filmes <Icon name="arrow" :size="15" /></button></div><button class="help-button" @click="modal = 'help'"><Icon name="help" :size="19" />Precisa de uma mão?<Icon name="external" :size="14" /></button><div class="sidebar-foot"><span>© {{ new Date(data.server_time).getFullYear() }} Ingressou</span></div></div>
        </aside>
        <div class="main-shell">
            <header class="topbar" :class="{ 'topbar-guest': !data.user }">
                <div class="breadcrumb">
                    <button class="icon-button mobile-menu" aria-label="Abrir menu" @click="mobileNav = true"><Icon name="menu" /></button>
                    <span>Meu clube</span><Icon name="chevron" :size="13" /><b>{{ pageTitle }}</b>
                </div>
                <div class="topbar-actions">
                    <div class="top-search"><Icon name="search" :size="17" /><input v-model="search" aria-label="Buscar filmes" placeholder="Qual é o filme de hoje?" @input="section = 'movies'" /><kbd>/</kbd></div>
                    <template v-if="data.user">
                        <div class="popover-anchor">
                            <button class="notification-button icon-button" aria-label="Notificações" :aria-expanded="notifications" @click="notifications = !notifications; profile = false"><Icon name="bell" :size="21" /><i v-if="upcoming.length"></i></button>
                            <div v-if="notifications" class="popover notification-popover"><b>Seu clube, em dia</b><p v-if="nextTicket">Sua próxima sessão de {{ nextTicket.seat.session.movie.title }} é em {{ date(nextTicket.seat.session.starts_at) }}, às {{ time(nextTicket.seat.session.starts_at) }}.</p><p v-else>Escolha seu próximo filme e garanta seu lugar.</p><button class="text-button" @click="navigate('tickets'); notifications = false">Ver meus ingressos <Icon name="arrow" :size="14" /></button></div>
                        </div>
                        <span class="topbar-divider"></span>
                        <div class="popover-anchor">
                            <button class="profile-button" aria-label="Abrir menu da conta" :aria-expanded="profile" @click="profile = !profile; notifications = false"><span class="avatar">{{ initials }}</span><span class="profile-text"><b>{{ data.user.name }}</b><small>{{ currentPlan?.name ?? 'Minha conta' }}</small></span><Icon name="down" :size="14" /></button>
                            <div v-if="profile" class="popover profile-popover">
                                <div class="profile-identity"><b>{{ data.user.name }}</b><span>{{ data.user.email }}</span></div>
                                <button @click="navigate('subscription')"><Icon name="card" :size="17" />Minha assinatura</button>
                                <button :disabled="busy" @click="openAuth()"><Icon name="user" :size="17" />Trocar de conta</button>
                                <button class="logout-button" :disabled="busy" @click="logout"><Icon name="logout" :size="17" />{{ busy ? 'Saindo…' : 'Sair' }}</button>
                            </div>
                        </div>
                    </template>
                    <div v-else class="auth-entry-actions">
                        <button class="button secondary" @click="openAuth()">Entrar</button>
                        <button class="button primary" @click="openAuth(true)">Criar conta</button>
                    </div>
                </div>
            </header>
            <main class="main-content">
                <template v-if="section === 'overview'">
                    <div class="page-heading"><div><h1>{{ data.user ? 'Bom filme, ' + firstName : 'Seu próximo filme' }}<span class="heading-dot">.</span></h1></div><span class="cinema-location"><Icon name="pin" :size="17" /><span>Cine Ingressou <span class="muted">· São Paulo</span></span></span></div>
                    <div v-if="data.subscription?.status === 'past_due'" class="dunning-banner"><Icon name="card" /><div><b>Vamos colocar sua assinatura em dia?</b><p>Atualize seu pagamento para voltar a resgatar ingressos.</p></div><button class="button secondary" :disabled="busy" @click="portal">Regularizar pagamento <Icon name="arrow" :size="16" /></button></div>
                    <FeaturedCarousel :movies="data.movies" @select="selectMovie" />
                    <section v-if="data.user" class="stats-grid" aria-label="Seu clube em números"><article class="stat-card credit-card"><div class="stat-card-top"><span>Seus ingressos do mês</span><span class="stat-icon"><Icon name="ticket" :size="19" /></span></div><div class="credit-number">{{ currentPlan?.credits === null && isActive ? '∞' : data.wallet?.available_credits ?? 0 }}<span v-if="currentPlan?.credits"> / {{ currentPlan.credits + (data.wallet?.rollover_credits ?? 0) }} disponíveis</span><span v-else> para novas histórias</span></div><div class="stat-card-bottom"><span class="credit-dots"><i v-for="n in (currentPlan?.credits ?? 4)" :key="n" :class="{ used: n > (data.wallet?.available_credits ?? 0) }"></i></span><span>{{ data.wallet ? `Até ${date(data.wallet.expires_at)}` : 'Escolha seu plano' }}</span></div></article><article class="stat-card"><div class="stat-card-top"><span>Sua assinatura</span><span class="status-badge" :class="{ neutral: !isActive }"><i></i>{{ isActive ? 'Ativa' : 'Pendente' }}</span></div><div class="plan-stat-title">{{ currentPlan?.name ?? 'Seu próximo capítulo' }}<span v-if="currentPlan">{{ money(currentPlan.price) }}<small>/mês</small></span></div><div class="stat-card-bottom"><span>{{ data.subscription ? `Renova em ${date(data.subscription.current_period_end)}` : 'Um plano para cada cinéfilo' }}</span><button class="text-button" @click="navigate('subscription')">Ver plano <Icon name="arrow" :size="14" /></button></div></article><article class="stat-card benefit-stat"><div class="stat-card-top"><span>Cinema com companhia</span><span class="stat-icon pale"><Icon name="gift" :size="19" /></span></div><div class="benefit-stat-title">Seu +1 paga <span>metade.</span></div><div class="stat-card-bottom"><span>50% off no ingresso do acompanhante</span><button class="round-arrow" aria-label="Ver benefícios" @click="navigate('benefits')"><Icon name="arrow" :size="17" /></button></div></article></section>
                </template>
                <template v-if="section === 'overview' || section === 'movies'">
                    <div v-if="section === 'movies'" class="section-heading catalog-heading"><h2 class="page-title">Em cartaz</h2><label class="select-control"><Icon name="filter" :size="17" /><select v-model="genre" aria-label="Filtrar por gênero"><option v-for="g in genres" :key="g">{{ g }}</option></select></label></div>
                    <div v-if="section === 'movies'" class="catalog-filters"><div class="filter-tabs"><button v-for="f in ['Todos', '2D', '3D', 'IMAX']" :key="f" :class="{ selected: format === f }" @click="format = f">{{ f === 'Todos' ? 'Todos os filmes' : f }}</button></div><span>{{ movies.length }} {{ movies.length === 1 ? 'filme' : 'filmes' }} para descobrir</span></div>
                    <MovieCarousel v-if="section === 'overview' && movies.length" :movies="movies" @select="selectMovie" @browse="navigate('movies')" />
                    <div v-else-if="movies.length" class="movies-grid"><MovieCard v-for="item in movies" :key="item.id" :movie="item" @select="selectMovie" /></div><div v-else class="empty-state"><Icon name="search" :size="34" /><h3>Nenhum filme por aqui.</h3><p>Tente outro título, gênero ou formato.</p><button class="button secondary" @click="search = ''; genre = 'Todos os gêneros'; format = 'Todos'">Limpar filtros</button></div>
                    <section v-if="section === 'overview' && data.user" class="dashboard-bottom"><div class="next-session-section"><div class="section-heading compact"><h2>Sua próxima sessão</h2><button class="text-button" @click="navigate('tickets')">Meus ingressos <Icon name="arrow" :size="15" /></button></div><div v-if="nextTicket" class="next-session-card"><img :src="nextTicket.seat.session.movie.poster" :alt="nextTicket.seat.session.movie.title" /><div class="next-session-details"><h3>{{ nextTicket.seat.session.movie.title }}</h3><p><Icon name="calendar" :size="14" />{{ date(nextTicket.seat.session.starts_at) }}<span>·</span>{{ time(nextTicket.seat.session.starts_at) }}<span class="next-format">{{ nextTicket.seat.session.format }}</span></p><p><Icon name="pin" :size="14" />{{ nextTicket.seat.session.room.name }}<span>·</span>Poltrona {{ nextTicket.seat.label }}</p></div><button class="qr-button" @click="ticket = nextTicket"><Icon name="qr" :size="27" /><span>Ver ingresso</span></button></div><div v-else class="next-session-card no-session"><Icon name="ticket" :size="32" /><div><h3>Sua próxima história começa aqui.</h3></div><button class="text-button" @click="navigate('movies')">Explorar <Icon name="arrow" :size="16" /></button></div></div><div class="small-promo"><span class="promo-icon"><Icon name="popcorn" :size="30" /></span><div><h3>Benefícios do clube</h3><button class="text-button" @click="navigate('benefits')">Conheça seus benefícios <Icon name="arrow" :size="15" /></button></div></div></section>
                </template>
                <template v-if="section === 'tickets'"><div class="page-heading"><div><h1>Meus ingressos<span class="heading-dot">.</span></h1></div><button class="button primary" @click="navigate('movies')"><Icon name="plus" :size="17" />Escolher um filme</button></div><div v-if="data.tickets.length" class="ticket-list"><article v-for="t in data.tickets" :key="t.id" class="ticket-list-card"><img :src="t.seat.session.movie.poster" :alt="t.seat.session.movie.title" /><div><span class="status-badge" :class="{ neutral: t.checked_in_at || new Date(t.seat.session.starts_at) < new Date() }">{{ t.checked_in_at ? 'Utilizado' : new Date(t.seat.session.starts_at) < new Date() ? 'Sessão encerrada' : 'Lugar garantido' }}</span><h2>{{ t.seat.session.movie.title }}</h2><p>{{ date(t.seat.session.starts_at, { weekday: 'short', day: 'numeric', month: 'long' }) }} · {{ time(t.seat.session.starts_at) }}</p><p>{{ t.seat.session.room.name }} · {{ t.seat.session.format }} · Poltrona <b>{{ t.seat.label }}</b></p><span class="small muted">{{ t.subscription_credit ? 'Resgatado com sua assinatura' : 'Ingresso do acompanhante' }}</span></div><button class="button secondary" @click="ticket = t"><Icon name="qr" :size="19" />Ver ingresso</button></article></div><div v-else class="empty-state large"><Icon name="ticket" :size="44" /><h2>Uma tela cheia de possibilidades.</h2><button class="button primary" @click="navigate('movies')">Ver filmes em cartaz <Icon name="arrow" :size="17" /></button></div><div v-if="data.pending_orders.length" class="pending-orders"><h3>Reservas aguardando pagamento</h3><div v-for="o in data.pending_orders" :key="o.id"><span>{{ money(o.amount) }} · expira às {{ time(o.expires_at) }}</span><button class="text-button" @click="api(`/orders/${o.id}`, 'DELETE').then(reload).catch(e => notify(e.message, true))">Cancelar reserva</button></div></div></template>
                <template v-if="section === 'subscription'"><div class="page-heading"><div><h1>Minha assinatura<span class="heading-dot">.</span></h1></div></div><div v-if="data.subscription" class="current-subscription"><span class="current-plan-icon"><Icon name="card" :size="27" /></span><div><h2>{{ currentPlan?.name }} <span class="status-badge" :class="{ neutral: !isActive }">{{ statusLabel }}</span></h2><p>{{ data.subscription.cancel_at_period_end ? 'Cancelamento agendado para' : 'Próxima renovação em' }} {{ date(data.subscription.current_period_end, { day: 'numeric', month: 'long' }) }} · {{ money(currentPlan?.price ?? 0) }}/mês</p></div><button class="button secondary" :disabled="busy" @click="portal">Gerenciar assinatura <Icon name="external" :size="16" /></button></div><div class="plans-grid"><article v-for="p in data.plans" :key="p.slug" class="plan-card" :class="{ featured: p.slug === 'cineasta' }"><div class="plan-card-icon"><Icon :name="p.slug === 'pipoca' ? 'popcorn' : p.slug === 'cineasta' ? 'film' : 'sparkles'" :size="25" /></div><h2>{{ p.name }}</h2><div class="plan-price">{{ money(p.price).split(',')[0] }}<sup>,{{ money(p.price).split(',')[1] }}</sup><span>/mês</span></div><ul><li><Icon name="check" :size="17" />{{ p.credits === null ? '1 ingresso por dia, todos os dias' : `${p.credits} ingressos por mês` }}</li><li><Icon name="check" :size="17" />Sessões {{ p.formats.join(', ') }}</li><li><Icon name="check" :size="17" />50% off para um acompanhante</li><li v-if="p.rollover"><Icon name="check" :size="17" />Acumule até 2 ingressos por ciclo</li><li v-if="p.snack_discount"><Icon name="check" :size="17" />10% off na bomboniere</li><li v-if="p.vip"><Icon name="check" :size="17" />Assentos VIP e D-BOX</li><li v-if="p.combo"><Icon name="check" :size="17" />1 combo gratuito por mês</li></ul><button class="button full" :class="p.slug === 'cineasta' ? 'primary' : 'secondary'" :disabled="currentPlan?.slug === p.slug && !!realSubscription" @click="planAction(p)">{{ currentPlan?.slug === p.slug && realSubscription ? 'Seu plano atual' : realSubscription ? 'Escolher este plano' : 'Assinar '+p.name }}<Icon v-if="currentPlan?.slug !== p.slug || !realSubscription" name="arrow" :size="16" /></button></article></div><p class="plans-note"><Icon name="shield" :size="17" />Cobrança mensal segura pelo Stripe. Gerencie seu cartão, recibos e cancelamento pelo portal.</p></template>
                <template v-if="section === 'benefits'"><div class="page-heading"><div><h1>Meus benefícios<span class="heading-dot">.</span></h1></div><span class="plan-pill"><Icon name="sparkles" :size="16" />Plano {{ currentPlan?.name ?? 'a escolher' }}</span></div><div class="benefits-grid"><article v-for="b in benefits" :key="b.title" class="benefit-card"><span class="large-benefit-icon"><Icon :name="b.icon" :size="29" /></span><span class="eyebrow">{{ b.tag }}</span><h2>{{ b.title }}</h2><p>{{ b.description }}</p><span v-if="b.available && isActive" class="available-benefit"><Icon name="check" :size="15" />Disponível no seu plano</span><button v-else class="text-button" @click="navigate('subscription')">Conhecer o plano <Icon name="arrow" :size="15" /></button></article></div><div v-for="c in data.coupons" :key="c.code" class="coupon-card"><Icon name="popcorn" :size="32" /><div><h3>Seu combo mensal está liberado.</h3><p>Apresente este código na bomboniere até {{ date(c.expires_at) }}.</p></div><code>{{ c.code }}</code></div><div class="benefit-footnote"><Icon name="help" :size="19" /><p>O desconto do acompanhante é aplicado automaticamente ao reservar 2 lugares. Benefícios da bomboniere são validados pelo atendente com sua assinatura ativa.</p></div></template>
                <template v-if="section === 'gate' && data.user?.is_staff"><div class="page-heading"><div><h1>Atendimento<span class="heading-dot">.</span></h1></div></div><form class="gate-panel" @submit.prevent="checkIn"><span class="large-benefit-icon"><Icon name="qr" :size="30" /></span><h2>Validar ingresso</h2><label>Sessão<select v-model="gateSession" required><option disabled value="">Selecione a sessão</option><option v-for="s in allSessions" :key="s.id" :value="s.id">{{ s.title }} · {{ date(s.starts_at) }} {{ time(s.starts_at) }} · {{ s.room.name }}</option></select></label><label>QR Code<input v-model="gateQr" required placeholder="Escaneie ou cole o conteúdo do QR Code" autocomplete="off" /></label><button class="button primary" :disabled="busy">{{ busy ? 'Validando…' : 'Autorizar entrada' }}<Icon name="arrow" :size="17" /></button><p v-if="gateResult" class="gate-success" role="status">{{ gateResult }}</p></form><form class="gate-panel coupon-form" @submit.prevent="redeemCoupon"><h2>Liberar combo mensal</h2><label>Código do cupom<input v-model="couponCode" required placeholder="COMBO-…" /></label><button class="button secondary">Validar cupom</button></form></template>
                <ConcessionQuote v-if="section === 'gate' && data.user?.is_staff" />
                
            </main>
        </div>
    </div>
    <Transition name="toast"><div v-if="toast" class="toast-message" :class="{ 'toast-error': toastError }" role="status"><Icon :name="toastError ? 'help' : 'check'" :size="20" /><span>{{ toast }}</span><button class="icon-button" aria-label="Dispensar aviso" @click="toast = ''"><Icon name="close" :size="17" /></button></div></Transition>
    <SeatReservation v-if="movie" :movie="movie" :subscription="data.subscription" :user-id="data.user?.id" @close="movie = null; reload()" @confirmed="reserved" @login="movie = null; openAuth()" />
    <DigitalTicket v-if="ticket" :ticket="ticket" @close="ticket = null" />
    <AppModal v-if="modal === 'auth'" :title="registering ? 'Criar conta' : 'Entrar'" @close="!busy && (modal = '')">
        <form class="auth-form" :aria-busy="busy" @submit.prevent="login">
            <label v-if="registering" for="auth-name">Nome completo<input id="auth-name" v-model="form.name" name="name" required maxlength="100" autocomplete="name" placeholder="Seu nome" :disabled="busy" /></label>
            <label for="auth-email">E-mail<input id="auth-email" v-model="form.email" name="email" type="email" required maxlength="254" autocomplete="email" placeholder="voce@exemplo.com" :disabled="busy" /></label>
            <label for="auth-password">Senha<input id="auth-password" v-model="form.password" name="password" type="password" required :minlength="registering ? 8 : undefined" maxlength="72" :autocomplete="registering ? 'new-password' : 'current-password'" :placeholder="registering ? 'Pelo menos 8 caracteres' : 'Sua senha'" :disabled="busy" /></label>
            <label v-if="registering" for="auth-confirmation">Confirmar senha<input id="auth-confirmation" v-model="form.password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="Repita sua senha" :disabled="busy" /></label>
            <p v-if="actionError" class="form-error" role="alert">{{ actionError }}</p>
            <button class="button primary full" :disabled="busy">{{ busy ? 'Só um instante…' : registering ? 'Criar minha conta' : 'Entrar no clube' }}<Icon name="arrow" :size="18" /></button>
            <button type="button" class="text-button auth-switch" :disabled="busy" @click="switchAuth">{{ registering ? 'Já tenho uma conta. Entrar' : 'Criar uma conta' }}</button>
            <details v-if="data.demo && !registering" class="demo-access"><summary>Contas de demonstração</summary><p>Assinante: <b>ana@ingressou.test</b><br />Atendente: <b>atendente@ingressou.test</b><br />Senha: <b>cinema123</b></p></details>
        </form>
    </AppModal>
    <AppModal v-if="modal === 'plan' && chosenPlan" :title="realSubscription ? 'Seu próximo capítulo' : 'Entre para o clube'" @close="!busy && (modal = '')"><div class="plan-confirm"><span class="large-benefit-icon"><Icon name="ticket" :size="30" /></span><h2>{{ chosenPlan.name }}</h2><p class="confirm-price">{{ money(chosenPlan.price) }} <span>/ mês</span></p><p>{{ realSubscription ? 'A troca entra em vigor imediatamente. O Stripe calcula a diferença proporcional ao período restante, e seus créditos são ajustados considerando os ingressos já utilizados.' : 'Você será levado ao checkout seguro do Stripe. Seus ingressos ficam disponíveis assim que o pagamento for confirmado.' }}</p><p v-if="actionError" class="form-error" role="alert">{{ actionError }}</p><button class="button primary full" :disabled="busy" @click="applyPlan">{{ busy ? 'Só um instante…' : realSubscription ? 'Confirmar troca de plano' : 'Continuar para o Stripe' }}<Icon name="arrow" :size="17" /></button></div></AppModal>
    <AppModal v-if="modal === 'help'" title="Pode contar com a gente" @close="modal = ''"><div class="help-content"><span class="large-benefit-icon"><Icon name="help" :size="30" /></span><details open><summary>Como resgatar meu ingresso?</summary><p>Escolha um filme, um horário e sua poltrona. Seu lugar fica reservado por 5 minutos. Confirme o resgate e apresente o QR Code na entrada.</p></details><details><summary>Posso levar alguém comigo?</summary><p>Sim. Selecione dois lugares na mesma reserva: um ingresso usa o seu crédito e o segundo custa metade do valor da sessão.</p></details><details><summary>Como atualizar meu cartão?</summary><p>Abra Minha assinatura e clique em Gerenciar assinatura. O portal seguro do Stripe permite atualizar o cartão, baixar recibos e cancelar.</p></details><details><summary>E se meu pagamento estiver atrasado?</summary><p>O resgate de novos ingressos é suspenso até a regularização. Atualize seu cartão no portal; seus benefícios voltam após a confirmação do pagamento.</p></details><p class="muted small">{{ data.demo ? 'Você está no ambiente de demonstração. Pagamentos usam exclusivamente o modo de teste do Stripe.' : 'Os benefícios e ingressos seguem as regras do seu plano.' }}</p></div></AppModal>
</template>
