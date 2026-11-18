import useEmblaCarousel from 'embla-carousel-vue';
import { ref, watch } from 'vue';

export function useCinemaCarousel(loop = false) {
    const reduceMotion = typeof window !== 'undefined'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const [viewport, carousel] = useEmblaCarousel({
        align: 'start',
        loop,
        containScroll: 'trimSnaps',
        duration: reduceMotion ? 0 : 28,
    });
    const selected = ref(0);
    const canPrevious = ref(false);
    const canNext = ref(false);

    watch(carousel, (api, _, onCleanup) => {
        if (!api) return;
        const update = () => {
            selected.value = api.selectedScrollSnap();
            canPrevious.value = api.canScrollPrev();
            canNext.value = api.canScrollNext();
        };
        api.on('select', update).on('reInit', update);
        update();
        onCleanup(() => {
            api.off('select', update).off('reInit', update);
        });
    }, { immediate: true });

    return {
        viewport, selected, canPrevious, canNext,
        previous: () => carousel.value?.scrollPrev(reduceMotion),
        next: () => carousel.value?.scrollNext(reduceMotion),
        goTo: (index: number) => carousel.value?.scrollTo(index, reduceMotion),
    };
}
