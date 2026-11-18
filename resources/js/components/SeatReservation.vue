<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api, date, money, time } from '@/lib/api';
import type { Movie, Seat, CinemaSession, Order, Subscription } from '@/types/cinema';
import AppModal from './AppModal.vue';
import Icon from './Icon.vue';
import StripePayment from './StripePayment.vue';
const props = defineProps<{ movie: Movie; subscription: Subscription | null; userId?: number }>();
const emit = defineEmits<{ close: []; confirmed: []; login: [] }>();
const sessionId = ref(props.movie.sessions[0]?.id ?? 0);
const seats = ref<Seat[]>([]);
const selected = ref<number[]>([]);
const loading = ref(false);
const error = ref('');
const heldUntil = ref('');
const tick = ref(Date.now());
const order = ref<Order | null>(null);
const day = ref(props.movie.sessions[0] ? date(props.movie.sessions[0].starts_at, { day: '2-digit', month: '2-digit' }) : '');
let refresh: ReturnType<typeof setInterval>;
let clock: ReturnType<typeof setInterval>;
const days = computed(() => [...new Set(props.movie.sessions.map(s => date(s.starts_at, { day: '2-digit', month: '2-digit' })))]);
const sessions = computed(() => props.movie.sessions.filter(s => date(s.starts_at, { day: '2-digit', month: '2-digit' }) === day.value));
const session = computed(() => props.movie.sessions.find(s => s.id === sessionId.value));
const rows = computed(() => [...new Set(seats.value.map(s => s.label[0]))]);
const labels = computed(() => seats.value.filter(s => selected.value.includes(s.id)).map(s => s.label));
const seconds = computed(() => Math.max(0, Math.floor((new Date(heldUntil.value).getTime() - tick.value) / 1000)));
const countdown = computed(() => `${Math.floor(seconds.value / 60)}:${String(seconds.value % 60).padStart(2, '0')}`);
async function load() {
    if (!sessionId.value) return;
    try { const result = await api<{ seats: Seat[]; session: CinemaSession }>(`/sessions/${sessionId.value}/seats`); seats.value = result.seats; }
    catch (e) { error.value = (e as Error).message; }
}
async function changeSession(id: number) {
    if (loading.value || order.value) return;
    loading.value = true;
    try {
        if (selected.value.length) await api(`/sessions/${sessionId.value}/hold`, 'DELETE');
        selected.value = []; heldUntil.value = ''; error.value = ''; sessionId.value = id; await load();
    } catch (e) { error.value = (e as Error).message; }
    finally { loading.value = false; }
}
async function changeDay(value: string) {
    day.value = value;
    const next = sessions.value[0];
    if (next) await changeSession(next.id);
}
async function choose(seat: Seat) {
    if (!props.userId) { emit('login'); return; }
    if (loading.value || order.value || (seat.status !== 'available' && !seat.mine)) return;
    const next = selected.value.includes(seat.id) ? selected.value.filter(id => id !== seat.id) : [...selected.value, seat.id];
    if (next.length > 2) { error.value = 'Selecione até 2 lugares: você e um acompanhante.'; return; }
    loading.value = true; error.value = '';
    try {
        if (next.length) { const result = await api<{ reserved_until: string }>(`/sessions/${sessionId.value}/hold`, 'POST', { seats: next }); heldUntil.value = result.reserved_until; }
        else { await api(`/sessions/${sessionId.value}/hold`, 'DELETE'); heldUntil.value = ''; }
        selected.value = next; await load();
    } catch (e) { error.value = (e as Error).message; await load(); }
    finally { loading.value = false; }
}
async function confirm() {
    loading.value = true; error.value = '';
    try {
        const result = await api<{ order: Order }>(`/sessions/${sessionId.value}/orders`, 'POST', { seats: selected.value });
        order.value = result.order;
        if (result.order.status === 'confirmed') emit('confirmed');
    } catch (e) { error.value = (e as Error).message; }
    finally { loading.value = false; }
}
async function close() {
    if (loading.value) return;
    try {
        if (order.value?.status === 'pending') await api(`/orders/${order.value.id}`, 'DELETE');
        else if (selected.value.length && !order.value) await api(`/sessions/${sessionId.value}/hold`, 'DELETE');
        emit('close');
    } catch (e) { error.value = (e as Error).message; }
}
onMounted(() => { void load(); refresh = setInterval(load, 10000); clock = setInterval(() => { tick.value = Date.now(); }, 1000); });
onBeforeUnmount(() => { clearInterval(refresh); clearInterval(clock); });
</script>
<template><AppModal :title="order ? 'Finalize sua reserva' : 'Escolha seu lugar na história'" wide @close="close"><div class="booking-movie"><img :src="movie.poster" :alt="movie.title" /><div><span class="eyebrow">{{ movie.genre }} · {{ movie.duration }} MIN</span><h2>{{ movie.title }}</h2><p>{{ movie.synopsis }}</p></div></div><template v-if="!order"><div class="booking-dates"><button v-for="(value, i) in days" :key="value" :class="{ selected: day === value }" @click="changeDay(value)"><span>{{ i === 0 ? 'Próxima data' : 'Disponível' }}</span><b>{{ value }}</b></button></div><div class="session-options"><button v-for="s in sessions" :key="s.id" :class="{ selected: sessionId === s.id }" @click="changeSession(s.id)"><b>{{ time(s.starts_at) }}</b><span>{{ s.format }} · {{ s.language }}</span></button></div><div v-if="session" class="seat-map"><div class="screen-line"></div><span class="screen-label">TELA</span><div v-for="row in rows" :key="row" class="seat-row"><span class="row-name">{{ row }}</span><button v-for="seat in seats.filter(s => s.label[0] === row)" :key="seat.id" class="seat" :class="{ chosen: selected.includes(seat.id), unavailable: seat.status !== 'available' && !seat.mine, vip: seat.type !== 'standard', aisle: seat.label.slice(1) === '7' }" :disabled="loading || (seat.status !== 'available' && !seat.mine)" :aria-label="`Poltrona ${seat.label}, ${seat.type}, ${seat.status}`" :aria-pressed="selected.includes(seat.id)" @click="choose(seat)">{{ seat.label.slice(1) }}</button><span class="row-name">{{ row }}</span></div><div class="seat-legend"><span><i></i>Disponível</span><span><i class="legend-selected"></i>Seu lugar</span><span><i class="legend-unavailable"></i>Indisponível</span><span><i class="legend-vip"></i>VIP / D-BOX</span></div></div><div v-if="!movie.sessions.length" class="empty-state"><Icon name="calendar" :size="32" /><p>Novas sessões em breve.</p></div><div v-if="selected.length" class="booking-summary"><div><span class="eyebrow">{{ labels.join(' + ') }}</span><p><b>1 ingresso com seu plano</b><span v-if="selected.length > 1"> + acompanhante por {{ money((session?.price ?? 0) / 2) }} <small>(50% off)</small></span></p><span v-if="heldUntil" class="hold-timer"><Icon name="clock" :size="14" />{{ seconds > 0 ? `Reservado por ${countdown}` : 'Reserva expirada. Selecione novamente.' }}</span></div><button class="button primary" :disabled="loading || !seconds" @click="confirm">{{ loading ? 'Confirmando…' : selected.length > 1 ? 'Ir para pagamento' : 'Resgatar ingresso' }}<Icon name="arrow" :size="17" /></button></div><p v-else class="booking-hint">Selecione até dois lugares. Seu acompanhante tem 50% de desconto.</p></template><StripePayment v-else-if="order.status === 'pending'" :order="order" @confirmed="emit('confirmed')" /><p v-if="error" class="form-error" role="alert">{{ error }}</p></AppModal></template>
