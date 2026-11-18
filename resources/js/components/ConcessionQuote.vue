<script setup lang="ts">
import { ref } from 'vue';
import { api, money } from '@/lib/api';
import Icon from './Icon.vue';
const email = ref('');
const popcorn = ref(1);
const soda = ref(1);
const busy = ref(false);
const error = ref('');
const quote = ref<{ subtotal: number; discount: number; discount_percent: number; total: number } | null>(null);
async function calculate() {
    busy.value = true; error.value = ''; quote.value = null;
    try {
        const items = [{ product: 'popcorn', quantity: popcorn.value }, { product: 'soda', quantity: soda.value }].filter(i => i.quantity > 0);
        quote.value = await api('/snacks/quote', 'POST', { email: email.value, items });
    } catch (e) { error.value = (e as Error).message; }
    finally { busy.value = false; }
}
</script>
<template><form class="gate-panel coupon-form" @submit.prevent="calculate"><h2>Benefício da bomboniere</h2><label>E-mail do cliente<input v-model="email" required type="email" placeholder="cliente@exemplo.com" /></label><div class="concession-quantities"><label>Pipocas<input v-model.number="popcorn" type="number" min="0" max="10" required /></label><label>Refrigerantes<input v-model.number="soda" type="number" min="0" max="10" required /></label></div><button class="button secondary" :disabled="busy">{{ busy ? 'Consultando…' : 'Calcular desconto' }}<Icon name="arrow" :size="16" /></button><div v-if="quote" class="concession-result" role="status"><span>Subtotal <b>{{ money(quote.subtotal) }}</b></span><span>Desconto do plano ({{ quote.discount_percent }}%) <b>− {{ money(quote.discount) }}</b></span><span class="concession-total">Total no caixa <b>{{ money(quote.total) }}</b></span></div><p v-if="error" class="form-error" role="alert">{{ error }}</p></form></template>
