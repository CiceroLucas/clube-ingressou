<script setup lang="ts">
import type { Movie } from '@/types/cinema';
import { useCinemaCarousel } from '@/composables/useCinemaCarousel';
import Icon from './Icon.vue';

defineProps<{ movies: Movie[] }>();
defineEmits<{ select: [movie: Movie] }>();
const { viewport, selected, canPrevious, canNext, previous, next, goTo } = useCinemaCarousel(true);
</script>

<template>
    <section v-if="movies.length" class="hero-banner featured-carousel" role="region" aria-roledescription="carrossel" aria-label="Filmes em destaque">
        <div ref="viewport" class="featured-viewport" tabindex="0" aria-label="Navegar pelos destaques" @keydown.left.prevent="previous" @keydown.right.prevent="next">
            <div class="featured-track">
                <article v-for="(movie, index) in movies" :key="movie.id" class="featured-slide" role="group" aria-roledescription="slide" :aria-label="`${index + 1} de ${movies.length}: ${movie.title}`" :aria-hidden="index !== selected" :inert="index !== selected">
                    <img :src="movie.backdrop || movie.poster" alt="" class="hero-image" :class="{ 'featured-poster-background': !movie.backdrop }" draggable="false" />
                    <div class="hero-shade"></div>
                    <img v-if="!movie.backdrop" :src="movie.poster" alt="" class="featured-poster" draggable="false" />
                    <div class="hero-content">
                        <h2 :class="{ 'featured-long-title': movie.title.length > 30 }"><template v-for="(part, partIndex) in movie.title.split(': ')" :key="partIndex"><br v-if="partIndex" />{{ part }}{{ partIndex < movie.title.split(': ').length - 1 ? ':' : '' }}</template></h2>
                        <button class="button hero-button" @click="$emit('select', movie)">Escolher minha sessão <Icon name="arrow" :size="18" /></button>
                    </div>
                </article>
            </div>
        </div>
        <template v-if="movies.length > 1">
            <div class="featured-dots" aria-label="Escolher destaque"><button v-for="(movie, index) in movies" :key="movie.id" class="featured-dot" :class="{ active: selected === index }" :aria-label="`Ver destaque: ${movie.title}`" :aria-current="selected === index ? 'true' : undefined" @click="goTo(index)"><span></span></button></div>
            <div class="featured-navigation"><button class="carousel-arrow featured-arrow" :disabled="!canPrevious" aria-label="Destaque anterior" @click="previous"><Icon name="chevron-left" :size="19" /></button><button class="carousel-arrow featured-arrow" :disabled="!canNext" aria-label="Próximo destaque" @click="next"><Icon name="chevron" :size="19" /></button></div>
            <span class="sr-only" aria-live="polite" aria-atomic="true">{{ movies[selected]?.title }}</span>
        </template>
    </section>
</template>
