<script setup>
import { reactive, useId } from 'vue';
import PanelIcon from '@/Components/PanelIcon.vue';

defineOptions({ name: 'NavMenu' });

defineProps({
    // [{title, url (null = no link), new_tab, children: [...]}]
    items: { type: Array, required: true },
    depth: { type: Number, default: 0 },
    id: { type: String, default: undefined },
});

const listId = useId();
const expanded = reactive(new Set());

function toggle(index) {
    if (expanded.has(index)) {
        expanded.delete(index);
    } else {
        expanded.add(index);
    }
}

function positionSubmenu(event) {
    const item = event.currentTarget;
    const submenu = item.querySelector(':scope > .site-submenu');
    if (!submenu || !submenu.offsetWidth) return;

    item.classList.toggle('opens-opposite', Boolean(item.parentElement.closest('li.opens-opposite')));
    const overflow = () => {
        const { left, right } = submenu.getBoundingClientRect();
        return Math.max(0, 8 - left, right - document.documentElement.clientWidth + 8);
    };
    const preferredOverflow = overflow();

    if (preferredOverflow > 0) {
        item.classList.toggle('opens-opposite');
        if (overflow() >= preferredOverflow) item.classList.toggle('opens-opposite');
    }
}
</script>

<template>
    <ul :id="id" :class="depth === 0 ? 'p-2 lg:flex lg:flex-wrap lg:items-center lg:gap-0.5 lg:p-0' : 'site-submenu'">
        <li
            v-for="(item, index) in items"
            :key="index"
            class="site-menu-item"
            :class="{ 'site-menu-root': depth === 0 }"
            @mouseenter="positionSubmenu"
            @focusin="positionSubmenu"
        >
            <div class="site-menu-row">
                <a
                    v-if="item.url"
                    :href="item.url"
                    :target="item.new_tab ? '_blank' : null"
                    :rel="item.new_tab ? 'noopener' : null"
                    class="site-menu-label"
                >
                    {{ item.title }}
                    <PanelIcon
                        v-if="item.children.length"
                        name="chevron-right"
                        class="site-menu-arrow hidden lg:block"
                        :class="{ 'rotate-90': depth === 0 }"
                    />
                </a>
                <span
                    v-else
                    class="site-menu-label"
                    :class="{ 'site-menu-heading': item.children.length }"
                    :tabindex="item.children.length ? 0 : undefined"
                >
                    {{ item.title }}
                    <PanelIcon
                        v-if="item.children.length"
                        name="chevron-right"
                        class="site-menu-arrow"
                        :class="{ 'rotate-90': depth === 0 }"
                    />
                </span>

                <button
                    v-if="item.children.length"
                    type="button"
                    class="site-menu-label"
                    :aria-label="item.url ? `زیرمنوی ${item.title}` : undefined"
                    :aria-controls="`${listId}-${index}`"
                    :aria-expanded="expanded.has(index)"
                    @click="toggle(index)"
                >
                    <span v-if="!item.url">{{ item.title }}</span>
                    <PanelIcon
                        name="chevron-right"
                        class="site-menu-arrow"
                        :class="expanded.has(index) ? '-rotate-90' : 'rotate-90'"
                    />
                </button>
            </div>

            <NavMenu
                v-if="item.children.length"
                :id="`${listId}-${index}`"
                :items="item.children"
                :depth="depth + 1"
                :class="{ 'site-submenu-expanded': expanded.has(index) }"
            />
        </li>
    </ul>
</template>

<style scoped>
@reference "../../../css/app.css";

.site-menu-row {
    @apply flex items-center rounded-lg text-slate-900 transition-colors hover:bg-slate-50 hover:text-brand-700 focus-within:text-brand-700;
    @apply panel-dark:text-(--profile-nav-ink) panel-dark:hover:bg-(--profile-nav-fill) panel-dark:hover:text-(--profile-nav-accent) panel-dark:focus-within:text-(--profile-nav-accent);
}

.site-menu-label {
    @apply flex min-h-11 flex-1 items-center justify-between gap-2 rounded-lg px-3 py-2 text-start text-sm font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 panel-dark:focus-visible:outline-(--profile-nav-accent);
}

.site-menu-row a + button {
    @apply flex-none px-3;
}

.site-menu-arrow {
    @apply size-3 shrink-0 text-slate-400 transition-transform panel-dark:text-(--profile-nav-muted);
}

.site-submenu {
    @apply ms-3 hidden border-s-2 border-slate-100 ps-2 panel-dark:border-(--profile-nav-line);
}

@media (width < 64rem) {
    .site-menu-heading {
        @apply hidden;
    }

    .site-menu-root + .site-menu-root {
        @apply border-t border-slate-100 panel-dark:border-(--profile-nav-line);
    }

    .site-submenu-expanded {
        @apply block;
    }

    .site-submenu .site-menu-label {
        @apply text-sm font-normal;
    }
}

@media (width >= 64rem) {
    .site-menu-row > button {
        @apply hidden;
    }

    .site-menu-item {
        @apply relative;
    }

    .site-menu-label {
        @apply min-h-0 gap-6 text-sm wrap-break-word;
    }

    .site-menu-root > .site-menu-row > .site-menu-label {
        @apply min-h-10 gap-1 px-2 py-1;
    }

    .site-menu-item:is(:hover, :focus-within) > .site-menu-row {
        @apply bg-brand-50 text-brand-700 panel-dark:bg-(--profile-nav-fill) panel-dark:text-(--profile-nav-accent);
    }

    .site-menu-root:is(:hover, :focus-within) > .site-menu-row .site-menu-arrow {
        @apply -rotate-90 text-brand-600 panel-dark:text-(--profile-nav-accent);
    }

    .site-submenu {
        @apply invisible absolute top-0 start-full z-50 ms-0 block w-max min-w-52 max-w-72 rounded-xl border-0 bg-white bg-clip-padding p-1.5 opacity-0 ring-1 ring-slate-900/5 shadow-lg panel-dark:bg-(--profile-nav-surface) panel-dark:ring-(--profile-nav-line);
    }

    .site-menu-root > .site-submenu {
        @apply start-0 top-full;
    }

    .site-submenu .site-menu-arrow {
        @apply rtl:rotate-180;
    }

    .opens-opposite > .site-submenu {
        @apply start-auto end-full;
    }

    .site-menu-root.opens-opposite > .site-submenu {
        @apply start-auto end-0;
    }

    .site-submenu .opens-opposite > .site-menu-row .site-menu-arrow {
        @apply ltr:rotate-180 rtl:rotate-0;
    }

    .site-menu-item:is(:hover, :focus-within) > .site-submenu {
        @apply visible opacity-100;
    }
}
</style>
