<script setup>
defineProps({
    heading: { type: String, required: true },
    text: { type: String, required: true },
    image: { type: String, default: null },
    alt: { type: String, required: true },
    imageSide: { type: String, required: true },
    button: { type: Object, default: null },
});
</script>

<template>
    <!-- Side by side when the column is wide enough, stacked otherwise. -->
    <div class="grid items-center gap-6 py-6 @2xl:gap-10" :class="{ '@2xl:grid-cols-2': image }">
        <div class="min-w-0">
            <h2 v-if="heading" class="text-xl leading-snug font-extrabold wrap-break-word text-ui-ink sm:text-2xl">{{ heading }}</h2>
            <p class="leading-loose wrap-break-word whitespace-pre-line text-ui-muted" :class="{ 'mt-3': heading }">{{ text }}</p>
            <a
                v-if="button"
                :href="button.href"
                class="ui-button mt-5 rounded-full border-transparent bg-brand-button text-brand-button-text hover:bg-brand-button-hover"
            >
                {{ button.label }}
            </a>
        </div>
        <img
            v-if="image"
            :src="image"
            :alt="alt"
            loading="lazy"
            class="aspect-[4/3] w-full min-w-0 rounded-2xl bg-ui-canvas object-cover shadow-md"
            :class="imageSide === 'right' ? 'rtl:@2xl:order-first' : 'ltr:@2xl:order-first'"
        />
    </div>
</template>
