<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Icon from './Icon.vue';
defineProps<{ title: string; wide?: boolean }>();
const emit = defineEmits<{ close: [] }>();
const panel = ref<HTMLElement>();
let previous: HTMLElement | null = null;
function key(event: KeyboardEvent) {
    if (event.key === 'Escape') emit('close');
    if (event.key === 'Tab' && panel.value) {
        const nodes = [...panel.value.querySelectorAll<HTMLElement>('button:not(:disabled),input,select,textarea,a[href],[tabindex="0"]')];
        if (event.shiftKey && document.activeElement === nodes[0]) { event.preventDefault(); nodes.at(-1)?.focus(); }
        else if (!event.shiftKey && document.activeElement === nodes.at(-1)) { event.preventDefault(); nodes[0]?.focus(); }
    }
}
onMounted(() => { previous = document.activeElement as HTMLElement; document.body.style.overflow = 'hidden'; document.addEventListener('keydown', key); panel.value?.focus(); });
onBeforeUnmount(() => { document.body.style.overflow = ''; document.removeEventListener('keydown', key); previous?.focus(); });
</script>
<template>
    <Teleport to="body"><div class="modal-backdrop" @mousedown.self="emit('close')"><section ref="panel" tabindex="-1" role="dialog" aria-modal="true" :aria-label="title" class="modal" :class="{ 'modal-wide': wide }"><div class="modal-top"><h2>{{ title }}</h2><button class="icon-button" aria-label="Fechar" @click="emit('close')"><Icon name="close" /></button></div><slot /></section></div></Teleport>
</template>
