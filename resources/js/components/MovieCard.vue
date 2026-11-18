<script setup lang="ts">
import type { Movie } from '@/types/cinema';
import Icon from './Icon.vue';
defineProps<{ movie: Movie }>();
defineEmits<{ select: [movie: Movie] }>();
</script>
<template>
    <button class="movie-card" @click="$emit('select', movie)">
        <div class="poster-wrap"><img :src="movie.poster" :alt="`Pôster de ${movie.title}`" loading="lazy" /><span class="movie-format">{{ [...new Set(movie.sessions.map(s => s.format))].join(' · ') || '2D' }}</span><span class="poster-action">Escolher sessão <Icon name="arrow" :size="17" /></span></div>
        <div class="movie-info"><div class="movie-title-line"><h3>{{ movie.title }}</h3><span class="age-rating" :class="`age-${movie.rating}`">{{ movie.rating }}</span></div><p>{{ movie.genre }} <span>·</span> {{ movie.duration }} min</p><div class="movie-score"><Icon name="star" :size="13" /><b>{{ Number(movie.score).toFixed(1) }}</b><span>IMDb</span><span class="session-count">{{ movie.sessions.length ? 'Ver sessões' : 'Em breve' }} <Icon name="chevron" :size="12" /></span></div></div>
    </button>
</template>
