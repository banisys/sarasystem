<script setup>
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    page: { type: Object, required: true },
    // { main, rightSidebar, leftSidebar }: each column's visible widgets in
    // order, a switched-off sidebar null (Modules\Site\Widgets\Widgets::render()).
    columns: { type: Object, required: true },
});

const hasSidebar = computed(() => props.columns.rightSidebar !== null || props.columns.leftSidebar !== null);

const startsWithHero = computed(() => !hasSidebar.value && props.columns.main[0]?.component === 'HeroBanner');

// Side by side from the lg breakpoint (RTL: right sidebar, main, left
// sidebar); a sidebar takes a quarter, the main column the rest, so a
// switched-off sidebar leaves no gap. Stacked below lg, main column first.
const columnList = computed(() =>
    [
        { key: 'rightSidebar', widgets: props.columns.rightSidebar, class: 'order-2 lg:order-none lg:w-1/4 lg:shrink-0' },
        { key: 'main', widgets: props.columns.main, class: 'order-1 lg:order-none lg:flex-1' },
        { key: 'leftSidebar', widgets: props.columns.leftSidebar, class: 'order-3 lg:order-none lg:w-1/4 lg:shrink-0' },
    ].filter((column) => column.widgets !== null),
);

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

            <div class="flex flex-col items-start lg:flex-row lg:gap-x-6">
                <div v-for="column in columnList" :key="column.key" :class="['w-full min-w-0', column.class]">
                    <!-- A container: widgets lay out by their own width, which a column narrows. -->
                    <section
                        v-for="(widget, index) in column.widgets"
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
