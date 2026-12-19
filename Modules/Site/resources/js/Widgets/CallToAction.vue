<script setup>
defineProps({
    heading: { type: String, required: true },
    description: { type: String, required: true },
    color: { type: String, required: true },
    buttons: { type: Array, required: true },
});

// Background and text, then the first button's and the second button's look.
const colors = {
    brand: ['bg-brand-600 text-brand-contrast', 'bg-white text-slate-900 hover:bg-slate-100', 'border-current hover:bg-white/10'],
    teal: ['bg-teal-700 text-white', 'bg-white text-teal-800 hover:bg-teal-50', 'border-white hover:bg-white/10'],
    amber: ['bg-amber-300 text-slate-950', 'bg-slate-900 text-white hover:bg-slate-800', 'border-slate-900 hover:bg-slate-900/10'],
    slate: ['bg-slate-800 text-white', 'bg-white text-slate-900 hover:bg-slate-100', 'border-white hover:bg-white/10'],
};
</script>

<template>
    <div class="py-6">
        <!-- Text beside the buttons in a wide column, stacked in a narrow one. -->
        <div class="flex flex-col gap-5 rounded-2xl px-6 py-8 shadow-sm @2xl:flex-row @2xl:items-center @2xl:justify-between @2xl:px-10" :class="colors[color][0]">
            <div class="min-w-0">
                <h2 class="text-xl leading-snug font-extrabold wrap-break-word sm:text-2xl">{{ heading }}</h2>
                <p v-if="description" class="mt-2 leading-loose wrap-break-word whitespace-pre-line opacity-90">{{ description }}</p>
            </div>
            <div v-if="buttons.length" class="flex shrink-0 flex-wrap gap-3">
                <a
                    v-for="(button, index) in buttons"
                    :key="index"
                    :href="button.href"
                    class="ui-button rounded-full"
                    :class="index === 0 ? ['border-transparent', colors[color][1]] : colors[color][2]"
                >
                    {{ button.label }}
                </a>
            </div>
        </div>
    </div>
</template>
