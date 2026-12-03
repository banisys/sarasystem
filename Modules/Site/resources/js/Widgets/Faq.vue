<script setup>
import { useId } from 'vue';
import PanelIcon from '@/Components/PanelIcon.vue';

defineProps({
    heading: { type: String, required: true },
    items: { type: Array, required: true },
});

const groupName = useId();
</script>

<template>
    <div v-if="items.length" class="mx-auto max-w-4xl py-10 sm:py-14">
        <h2 class="text-center text-xl font-extrabold wrap-break-word text-ui-ink sm:text-2xl lg:text-3xl">{{ heading }}</h2>
        <div class="mt-3 flex justify-center gap-1.5" aria-hidden="true">
            <span class="size-2 rounded-full bg-brand-600"></span>
            <span class="size-2 rounded-full bg-amber-400"></span>
            <span class="size-2 rounded-full bg-emerald-500"></span>
        </div>

        <div class="mt-8 grid gap-3">
            <details
                v-for="(item, index) in items"
                :key="index"
                :name="groupName"
                class="group rounded-xl border border-ui-line bg-ui-canvas open:border-brand-200 open:bg-ui-paper open:shadow-sm"
            >
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-xl px-5 py-4 text-sm font-bold text-ui-ink focus-visible:outline-2 focus-visible:outline-brand-600 sm:text-base [&::-webkit-details-marker]:hidden">
                    <span class="min-w-0 wrap-break-word">{{ (index + 1).toLocaleString('fa-IR') }}. {{ item.question }}</span>
                    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-700 group-open:rotate-45 group-open:bg-brand-600 group-open:text-brand-contrast motion-safe:transition">
                        <PanelIcon name="plus" class="size-4" />
                    </span>
                </summary>
                <p class="px-5 pb-5 text-sm leading-7 wrap-break-word whitespace-pre-line text-ui-muted">{{ item.answer }}</p>
            </details>
        </div>
    </div>
</template>
