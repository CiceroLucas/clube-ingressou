<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue';
import { api, date, time } from '@/lib/api';
import type { CheckInResult } from '@/types/cinema';
import Icon from './Icon.vue';

const reader = ref<HTMLInputElement>();
const qr = ref('');
const busy = ref(false);
const error = ref('');
const result = ref<CheckInResult | null>(null);

async function checkIn() {
    if (busy.value || !qr.value.trim()) return;
    const payload = qr.value.trim();
    busy.value = true;
    error.value = '';
    result.value = null;
    try {
        result.value = await api<CheckInResult>('/tickets/check-in', 'POST', { qr: payload });
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        qr.value = '';
        busy.value = false;
        await nextTick();
        reader.value?.focus();
    }
}

function readPastedQr(event: ClipboardEvent) {
    const payload = event.clipboardData?.getData('text').trim();
    if (!payload || busy.value) return;
    event.preventDefault();
    qr.value = payload;
    void checkIn();
}

onMounted(() => reader.value?.focus());
</script>

<template>
    <form class="gate-panel ticket-scanner" :aria-busy="busy" @submit.prevent="checkIn">
        <span class="large-benefit-icon"><Icon name="qr" :size="30" /></span>
        <h2>Validar ingresso</h2>
        <label for="ticket-qr">QR Code
            <input id="ticket-qr" ref="reader" v-model="qr" name="qr" required maxlength="200" placeholder="Escaneie o QR Code do ingresso" autocomplete="off" autocapitalize="off" :spellcheck="false" :disabled="busy" @paste="readPastedQr" />
        </label>
        <button class="button primary" :disabled="busy || !qr.trim()">{{ busy ? 'Validando…' : 'Autorizar entrada' }}<Icon name="arrow" :size="17" /></button>
        <p v-if="error" class="form-error" role="alert">{{ error }}</p>
        <div v-if="result" class="gate-success" role="status">
            <b>{{ result.message }}</b>
            <p>{{ result.session.movie }}</p>
            <p>{{ result.session.room }} · Poltrona {{ result.seat }} · {{ result.session.format }}</p>
            <p>{{ date(result.session.starts_at) }} · {{ time(result.session.starts_at) }}</p>
        </div>
    </form>
</template>

<style scoped>
.gate-success { line-height: 1.8; }
.gate-success b { font-weight: 600; }
.gate-success p { margin-top: 4px; }
.ticket-scanner input:focus-visible { border-color: var(--color-muted); box-shadow: 0 0 0 3px var(--color-surface-soft); }
</style>
