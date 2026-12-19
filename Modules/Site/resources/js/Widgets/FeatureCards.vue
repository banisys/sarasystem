<script setup>
import PanelIcon from '@/Components/PanelIcon.vue';

defineProps({
    heading: { type: String, required: true },
    cards: { type: Array, required: true },
});

const colors = {
    teal: 'bg-teal-700 text-white',
    amber: 'bg-amber-300 text-slate-950',
    slate: 'bg-slate-800 text-white',
    brand: 'bg-brand-600 text-brand-contrast',
};
</script>

<template>
    <div v-if="cards.length" class="py-6 sm:py-10">
        <h2 class="mx-auto max-w-4xl text-center text-lg leading-snug font-extrabold wrap-break-word text-ui-ink sm:text-xl lg:text-2xl">
            {{ heading }}
        </h2>
        <ul class="mt-12 grid gap-x-6 gap-y-12 @md:grid-cols-2 @2xl:grid-cols-3">
            <li
                v-for="(card, index) in cards"
                :key="index"
                class="relative flex min-w-0 flex-col items-center rounded-2xl px-5 pt-11 pb-7 text-center shadow-sm"
                :class="[colors[card.color], { 'hover:shadow-lg motion-safe:transition motion-safe:hover:-translate-y-1': card.href }]"
            >
                <span class="absolute -top-6 grid size-12 place-items-center rounded-full bg-white text-slate-800 shadow-md">
                    <PanelIcon :name="card.icon" class="size-6" />
                </span>
                <h3 class="text-xl font-bold wrap-break-word">
                    <a
                        v-if="card.href"
                        :href="card.href"
                        class="focus-visible:outline-none after:absolute after:inset-0 after:rounded-2xl focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-brand-600"
                    >
                        {{ card.title }}
                    </a>
                    <template v-else>{{ card.title }}</template>
                </h3>
                <p v-if="card.description" class="mt-2 text-sm leading-7 wrap-break-word whitespace-pre-line opacity-90">
                    {{ card.description }}
                </p>
            </li>
        </ul>
    </div>
</template>
