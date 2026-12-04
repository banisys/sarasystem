<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import PanelIcon from '@/Components/PanelIcon.vue';
import NavMenu from './NavMenu.vue';

defineProps({
    site: { type: Object, required: true },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const menuRow = ref(null);
const menuToggle = ref(null);
const menuOpen = ref(false);

function closeMenu(event) {
    if (!menuRow.value?.contains(event.target)) menuOpen.value = false;
}

function closeMenuWithEscape(event) {
    if (!menuOpen.value || !menuToggle.value?.offsetWidth) return;

    event.stopPropagation();
    menuOpen.value = false;
    menuToggle.value.focus();
}

onMounted(() => document.addEventListener('click', closeMenu));
onUnmounted(() => document.removeEventListener('click', closeMenu));
watch(() => page.url, () => {
    menuOpen.value = false;
});
</script>

<template>
    <header class="overflow-x-clip border-b border-[var(--tenant-header-border,var(--color-slate-200))] bg-[var(--tenant-header-background,white)] shadow-sm panel-dark:border-(--profile-nav-line) panel-dark:bg-(--profile-nav-surface) panel-dark:text-(--profile-nav-ink)">
        <div class="relative flex items-center gap-2 px-5 py-4 sm:gap-3 lg:px-[200px] lg:py-5">
            <Link :href="site.tenant.url" class="me-auto flex min-w-0 items-center gap-2 rounded-ui font-bold sm:gap-3 lg:max-w-48">
                <img
                    v-if="site.tenant.logo_url"
                    :src="site.tenant.logo_url"
                    alt=""
                    width="40"
                    height="40"
                    class="size-10 shrink-0 rounded-ui object-contain"
                >
                <span v-else class="grid size-10 shrink-0 place-items-center rounded-ui bg-brand-button text-brand-button-text panel-dark:bg-[var(--brand-button-fill,var(--profile-nav-accent))] panel-dark:text-[color:var(--brand-button-text,var(--color-ui-canvas))]">
                    <PanelIcon name="book" class="size-5" />
                </span>
                <span class="min-w-0 wrap-break-word">{{ site.tenant.display_name }}</span>
            </Link>
            <div v-if="site.navigation.length" ref="menuRow" class="shrink-0 lg:min-w-0 lg:flex-1" @keydown.esc="closeMenuWithEscape">
                <button
                    ref="menuToggle"
                    type="button"
                    class="grid size-10 shrink-0 place-items-center rounded-lg text-slate-700 hover:bg-slate-50 hover:text-brand-700 panel-dark:text-(--profile-nav-ink) panel-dark:hover:bg-(--profile-nav-fill) panel-dark:hover:text-(--profile-nav-accent) lg:hidden"
                    aria-label="منوی سایت"
                    aria-controls="public-site-navigation"
                    :aria-expanded="menuOpen"
                    @click="menuOpen = !menuOpen"
                >
                    <PanelIcon :name="menuOpen ? 'close' : 'menu'" class="size-5" />
                </button>
                <nav
                    id="public-site-navigation"
                    aria-label="منوی سایت"
                    class="absolute inset-x-5 top-full z-50 mt-2 max-h-[60dvh] overflow-y-auto overscroll-contain rounded-xl bg-[var(--tenant-header-background,white)] shadow-lg ring-1 ring-slate-900/5 lg:static lg:mt-0 lg:block lg:max-h-none lg:overflow-visible lg:rounded-none lg:shadow-none lg:ring-0 panel-dark:bg-(--profile-nav-surface) panel-dark:ring-(--profile-nav-line)"
                    :class="{ hidden: !menuOpen }"
                >
                    <NavMenu :key="site.tenant.url" :items="site.navigation" class="lg:justify-center" />
                </nav>
            </div>
            <Link
                :href="user ? route('dashboard') : route('login')"
                class="ui-button min-h-10 gap-2 rounded-full border-brand-200 bg-[var(--brand-button-fill,var(--color-brand-50))] ps-1.5 pe-3 text-xs whitespace-nowrap text-[color:var(--brand-button-text,var(--color-ui-ink))] shadow-xs hover:border-brand-300 hover:bg-[var(--brand-button-hover,var(--color-brand-100))] focus-visible:outline-brand-600 sm:pe-4 sm:text-sm panel-dark:border-(--profile-nav-line) panel-dark:bg-[var(--brand-button-fill,var(--profile-nav-fill))] panel-dark:text-[color:var(--brand-button-text,var(--profile-nav-ink))] panel-dark:hover:border-(--profile-nav-accent) panel-dark:hover:bg-[var(--brand-button-hover,var(--profile-nav-line))] panel-dark:focus-visible:outline-(--profile-nav-accent)"
            >
                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-600 text-brand-button-text panel-dark:bg-[var(--brand-button-icon-fill,var(--profile-nav-accent))] panel-dark:text-[color:var(--brand-button-text,var(--profile-nav-surface))]">
                    <PanelIcon :name="user ? 'squares' : 'login'" class="size-5 stroke-2" :class="{ 'rtl:-scale-x-100': !user }" />
                </span>
                {{ user ? 'پنل کاربری' : 'ورود' }}
            </Link>
        </div>
    </header>
</template>
