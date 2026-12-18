<script setup>
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    page: { type: Object, required: true },
    // Visible widgets in page order from Modules\Site\Widgets\Widgets::render().
    widgets: { type: Array, required: true },
});

const startsWithHero = computed(() => props.widgets[0]?.component === 'HeroBanner');

// Widget components by name (Widgets/Html.vue → "Html").
const components = Object.fromEntries(
    Object.entries(import.meta.glob('../Widgets/*.vue', { eager: true })).map(([path, module]) => [
        path.split('/').pop().replace('.vue', ''),
        module.default,
    ]),
);
</script>

<template>
    <Head :title="page.title" />

    <PublicLayout full-width>
        <article>
            <h1 :class="startsWithHero ? 'sr-only' : 'px-[5%] pt-8 text-3xl font-extrabold wrap-break-word text-ui-ink sm:px-[15%] sm:text-4xl'">{{ page.title }}</h1>

            <section
                v-for="(widget, index) in widgets"
                :key="index"
                :style="{
                    paddingInline: `${widget.paddingPercentage}%`,
                    paddingTop: `${widget.paddingTopPercentage}%`,
                    paddingBottom: `${widget.paddingBottomPercentage}%`,
                }"
            >
                <h2 v-if="widget.title" class="mb-3 text-xl font-bold wrap-break-word text-ui-ink">{{ widget.title }}</h2>
                <component :is="components[widget.component]" v-bind="widget.props" />
            </section>
        </article>
    </PublicLayout>
</template>
