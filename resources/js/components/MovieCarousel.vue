<script setup lang="ts">
import type { Movie } from '@/types/cinema';
import { useCinemaCarousel } from '@/composables/useCinemaCarousel';
import Icon from './Icon.vue';
import MovieCard from './MovieCard.vue';

defineProps<{ movies: Movie[] }>();
defineEmits<{ select: [movie: Movie]; browse: [] }>();
const { viewport, canPrevious, canNext, previous, next } = useCinemaCarousel();
</script>

<template>
    <section class="movie-carousel" role="region" aria-roledescription="carrossel" aria-labelledby="movie-carousel-heading">
        <div class="section-heading movie-carousel-heading">
            <h2 id="movie-carousel-heading">Em cartaz<span class="section-dot"></span></h2>
            <div class="movie-carousel-actions"><button class="text-button view-all" @click="$emit('browse')">Ver todos os filmes <Icon name="arrow" :size="17" /></button><div class="movie-carousel-navigation"><button class="carousel-arrow" :disabled="!canPrevious" aria-label="Filmes anteriores" @click="previous"><Icon name="chevron-left" :size="18" /></button><button class="carousel-arrow" :disabled="!canNext" aria-label="Próximos filmes" @click="next"><Icon name="chevron" :size="18" /></button></div></div>
        </div>
        <div ref="viewport" class="movie-carousel-viewport" tabindex="0" aria-label="Navegar pelos filmes em cartaz" @keydown.left.prevent="previous" @keydown.right.prevent="next">
            <div class="movie-carousel-track"><div v-for="(movie, index) in movies" :key="movie.id" class="movie-carousel-slide" role="group" aria-roledescription="slide" :aria-label="`${index + 1} de ${movies.length}`"><MovieCard :movie="movie" @select="$emit('select', $event)" /></div></div>
        </div>
    </section>
</template>
