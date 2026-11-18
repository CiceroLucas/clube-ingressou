<script setup lang="ts">
import { onMounted, ref } from 'vue';
import QRCode from 'qrcode';
import { date, time } from '@/lib/api';
import type { Ticket } from '@/types/cinema';
import AppModal from './AppModal.vue';
import Icon from './Icon.vue';
const props = defineProps<{ ticket: Ticket }>();
defineEmits<{ close: [] }>();
const qr = ref('');
onMounted(async () => { qr.value = await QRCode.toDataURL(props.ticket.qr_payload, { width: 320, margin: 2, color: { dark: '#243244', light: '#FFFFFF' } }); });
</script>
<template><AppModal title="Seu ingresso digital" @close="$emit('close')"><div class="digital-ticket"><h2>{{ ticket.seat.session.movie.title }}</h2><p>{{ date(ticket.seat.session.starts_at, { weekday: 'long', day: 'numeric', month: 'long' }) }} · {{ time(ticket.seat.session.starts_at) }}</p><div class="ticket-facts"><span><small>SALA</small><b>{{ ticket.seat.session.room.name }}</b></span><span><small>POLTRONA</small><b>{{ ticket.seat.label }}</b></span><span><small>FORMATO</small><b>{{ ticket.seat.session.format }}</b></span></div><div class="ticket-perforation"></div><img v-if="qr" :src="qr" alt="QR Code único do ingresso" class="qr-image" /><span class="status-badge" :class="ticket.checked_in_at ? 'neutral' : ''">{{ ticket.checked_in_at ? 'Ingresso utilizado' : 'Pronto para a sua sessão' }}</span><p class="muted small">Apresente este código na entrada da sala.<br />Cada ingresso pode ser validado uma única vez.</p><a v-if="qr" :href="qr" :download="`ingressou-${ticket.seat.label}.png`" class="button secondary"><Icon name="download" :size="17" /> Baixar QR Code</a></div></AppModal></template>
