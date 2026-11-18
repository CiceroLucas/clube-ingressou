<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { api, money } from '@/lib/api';
import type { Order } from '@/types/cinema';
interface StripeElement { mount: (el: HTMLElement) => void; destroy: () => void }
interface StripeElements { create: (type: string) => StripeElement }
interface StripeClient { elements: (options: object) => StripeElements; confirmPayment: (options: object) => Promise<{ error?: { message?: string } }> }
declare global { interface Window { Stripe?: (key: string) => StripeClient } }
const props = defineProps<{ order: Order }>();
const emit = defineEmits<{ confirmed: []; error: [message: string] }>();
const mount = ref<HTMLElement>();
const busy = ref(false);
const ready = ref(false);
const message = ref('Carregando pagamento seguro…');
let stripe: StripeClient | undefined;
let elements: StripeElements | undefined;
let element: StripeElement | undefined;
let poll: ReturnType<typeof setInterval> | undefined;
onMounted(async () => {
    try {
        const payment = await api<{ client_secret: string; publishable_key: string }>(`/orders/${props.order.id}/pay`, 'POST');
        if (!payment.publishable_key) throw new Error('Configure STRIPE_KEY com a chave pública de teste.');
        if (!window.Stripe) await new Promise<void>((resolve, reject) => { const script = document.createElement('script'); script.src = 'https://js.stripe.com/v3/'; script.onload = () => resolve(); script.onerror = () => reject(new Error('Não foi possível carregar o Stripe.')); document.head.appendChild(script); });
        stripe = window.Stripe!(payment.publishable_key);
        const theme = getComputedStyle(document.documentElement);
        elements = stripe.elements({ clientSecret: payment.client_secret, appearance: {
            theme: 'stripe',
            variables: {
                colorPrimary: theme.getPropertyValue('--color-control').trim(),
                colorBackground: theme.getPropertyValue('--color-surface').trim(),
                colorText: theme.getPropertyValue('--color-ink').trim(),
                colorTextSecondary: theme.getPropertyValue('--color-muted').trim(),
                colorDanger: theme.getPropertyValue('--color-danger').trim(),
                borderRadius: '8px',
                fontFamily: 'system-ui, sans-serif',
            },
        } });
        element = elements.create('payment');
        element.mount(mount.value!);
        ready.value = true;
        message.value = '';
    } catch (e) { message.value = (e as Error).message; emit('error', message.value); }
});
async function pay() {
    if (!stripe || !elements) return;
    busy.value = true;
    try {
        const result = await stripe.confirmPayment({ elements, confirmParams: { return_url: `${location.origin}/?order=${props.order.id}` }, redirect: 'if_required' });
        if (result.error) throw new Error(result.error.message);
        message.value = 'Pagamento enviado. Aguardando confirmação…';
        poll = setInterval(async () => {
            try {
                const { order } = await api<{ order: Order }>(`/orders/${props.order.id}`);
                if (order.status === 'confirmed') { clearInterval(poll); emit('confirmed'); }
                else if (order.status !== 'pending') { clearInterval(poll); message.value = 'A reserva expirou. Se houve cobrança, o estorno será automático.'; }
            } catch (e) { clearInterval(poll); message.value = (e as Error).message; }
        }, 2000);
    } catch (e) { message.value = (e as Error).message; busy.value = false; }
}
onBeforeUnmount(() => { clearInterval(poll); element?.destroy(); });
</script>
<template><div class="stripe-payment"><div ref="mount"></div><p v-if="message" class="form-message" role="status">{{ message }}</p><button v-if="ready" class="button primary full" :disabled="busy" @click="pay">{{ busy ? 'Confirmando pagamento…' : `Pagar ${money(order.amount)}` }}</button><p class="secure-note">Pagamento processado com segurança pelo Stripe.</p></div></template>
