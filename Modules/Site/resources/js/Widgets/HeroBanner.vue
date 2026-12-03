<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import PanelIcon from '@/Components/PanelIcon.vue';

const props = defineProps({
    heading: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
    description: { type: String, default: '' },
    sliderSide: { type: String, default: 'left' },
    autoplay: { type: Boolean, default: true },
    slides: { type: Array, required: true },
    buttons: { type: Array, required: true },
});

const activeIndex = ref(0);
const playing = ref(false);
const pointerInside = ref(false);
const focusInside = ref(false);
const currentSlide = computed(() => props.slides[activeIndex.value]);
let timer;

function goTo(index) {
    activeIndex.value = (index + props.slides.length) % props.slides.length;
}

function stopTimer() {
    window.clearInterval(timer);
}

onMounted(() => {
    playing.value = props.autoplay && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
});

watch(() => props.slides, () => {
    activeIndex.value = 0;
});

watch([playing, pointerInside, focusInside, () => props.slides.length], () => {
    stopTimer();

    if (playing.value && !pointerInside.value && !focusInside.value && props.slides.length > 1) {
        timer = window.setInterval(() => goTo(activeIndex.value + 1), 5500);
    }
});

onUnmounted(stopTimer);
</script>

<template>
    <div class="grid items-center gap-8 md:grid-cols-2 lg:gap-12">
        <div class="min-w-0">
            <p v-if="eyebrow" class="mb-4 inline-flex rounded-full bg-brand-50 px-4 py-1.5 text-sm font-bold text-brand-700">
                {{ eyebrow }}
            </p>
            <h2 class="text-3xl leading-tight font-extrabold wrap-break-word text-ui-ink sm:text-4xl lg:text-5xl">
                {{ heading }}
            </h2>
            <p v-if="description" class="mt-4 max-w-prose leading-loose whitespace-pre-line text-ui-muted">
                {{ description }}
            </p>
            <div v-if="buttons.length" class="mt-6 flex flex-wrap gap-3">
                <a
                    v-for="(button, index) in buttons"
                    :key="index"
                    :href="button.href"
                    class="ui-button rounded-full"
                    :class="index === 0
                        ? 'border-transparent bg-brand-600 text-brand-contrast hover:bg-brand-action-hover'
                        : 'border-brand-600 text-brand-700 hover:bg-brand-50'"
                >
                    {{ button.label }}
                </a>
            </div>
        </div>

        <div
            v-if="currentSlide"
            role="region"
            aria-label="اسلایدر بنر"
            class="relative min-w-0"
            :class="sliderSide === 'right' ? 'rtl:md:order-first' : 'ltr:md:order-first'"
            @mouseenter="pointerInside = true"
            @mouseleave="pointerInside = false"
            @focusin="focusInside = true"
            @focusout="focusInside = $event.currentTarget.contains($event.relatedTarget)"
        >
            <component
                :is="currentSlide.href ? 'a' : 'div'"
                :href="currentSlide.href || undefined"
                class="block aspect-[8/5] overflow-hidden rounded-2xl bg-ui-canvas shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
            >
                <img
                    :src="currentSlide.image"
                    :alt="currentSlide.alt"
                    :fetchpriority="activeIndex === 0 ? 'high' : undefined"
                    width="800"
                    height="500"
                    class="size-full object-cover"
                />
            </component>

            <div v-if="slides.length > 1" class="mt-3 flex items-center justify-center gap-2">
                <button type="button" class="grid size-9 place-items-center rounded-full text-ui-muted hover:bg-brand-50 hover:text-brand-700" aria-label="اسلاید قبلی" @click="goTo(activeIndex - 1)">
                    <PanelIcon name="chevron-right" class="size-4 ltr:rotate-180" />
                </button>
                <div class="flex flex-wrap justify-center">
                    <button
                        v-for="(slide, index) in slides"
                        :key="index"
                        type="button"
                        class="grid size-7 place-items-center rounded-full"
                        :aria-label="`اسلاید ${(index + 1).toLocaleString('fa-IR')}`"
                        :aria-current="index === activeIndex ? 'true' : undefined"
                        @click="goTo(index)"
                    >
                        <span class="size-2 rounded-full" :class="index === activeIndex ? 'bg-brand-600' : 'bg-ui-line'" />
                    </button>
                </div>
                <button type="button" class="grid size-9 place-items-center rounded-full text-ui-muted hover:bg-brand-50 hover:text-brand-700" aria-label="اسلاید بعدی" @click="goTo(activeIndex + 1)">
                    <PanelIcon name="chevron-right" class="size-4 rtl:rotate-180" />
                </button>
                <button v-if="autoplay" type="button" class="min-h-9 rounded-full px-2 text-xs text-ui-muted hover:bg-brand-50 hover:text-brand-700" @click="playing = !playing">
                    {{ playing ? 'توقف' : 'پخش' }}
                </button>
            </div>
        </div>
    </div>
</template>
