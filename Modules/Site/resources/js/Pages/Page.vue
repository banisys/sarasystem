<script setup>
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    page: { type: Object, required: true },
    // The layout's columns (1 to 3), each with its visible widgets in order,
    // from Modules\Site\Widgets\Widgets::render().
    columns: { type: Array, required: true },
});

const startsWithHero = computed(() => props.columns.length === 1 && props.columns[0][0]?.component === 'HeroBanner');

// Columns sit side by side from the md breakpoint and stack on phones.
const gridClass = computed(() => ({ 2: 'md:grid-cols-2', 3: 'md:grid-cols-3' })[props.columns.length] ?? '');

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

            <div :class="['grid grid-cols-1 items-start', gridClass, { 'gap-x-6': columns.length > 1 }]">
                <div v-for="(widgets, columnIndex) in columns" :key="columnIndex" class="min-w-0">
                    <!-- A container: widgets lay out by their own width, which a column narrows. -->
                    <section
                        v-for="(widget, index) in widgets"
                        :key="index"
                        class="@container"
                        :style="{
                            paddingInline: `${widget.paddingPercentage}%`,
                            paddingTop: `${widget.paddingTopPercentage}%`,
                            paddingBottom: `${widget.paddingBottomPercentage}%`,
                        }"
                    >
                        <h2 v-if="widget.title" class="mb-3 text-xl font-bold wrap-break-word text-ui-ink">{{ widget.title }}</h2>
                        <component :is="components[widget.component]" v-bind="widget.props" />
                    </section>
                </div>
            </div>
        </article>
    </PublicLayout>
</template>
