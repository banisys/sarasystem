<script setup>
import PanelIcon from '@/Components/PanelIcon.vue';

defineProps({
    heading: { type: String, required: true },
    links: { type: Array, required: true },
});
</script>

<template>
    <nav v-if="links.length" :aria-label="heading || undefined" class="py-4">
        <h2 v-if="heading" class="mb-3 text-lg font-bold wrap-break-word text-ui-ink">{{ heading }}</h2>
        <ul class="grid gap-1">
            <li v-for="(link, index) in links" :key="index">
                <a
                    :href="link.href"
                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-ui-ink hover:bg-brand-50 hover:text-brand-700 focus-visible:outline-2 focus-visible:outline-brand-600"
                >
                    <PanelIcon :name="link.icon" class="size-5 shrink-0 text-brand-600" />
                    <span class="min-w-0 wrap-break-word">{{ link.label }}</span>
                </a>
            </li>
        </ul>
    </nav>
</template>
