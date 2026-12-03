<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import PanelIcon from '@/Components/PanelIcon.vue';
import NavMenu from '@/Components/Public/NavMenu.vue';
import TutorialBar from '@/Components/TutorialBar.vue';
import UiButton from '@/Components/Ui/UiButton.vue';

defineProps({
    wide: { type: Boolean, default: false },
    fullWidth: { type: Boolean, default: false },
});

const page = usePage();
const site = computed(() => page.props.site);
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

const brandStyle = computed(() => {
    const color = site.value.tenant.color;
    if (!color) return null;

    return {
        '--brand': color.primary,
        '--brand-contrast': color.contrast,
        '--brand-hover-mix': color.contrast === '#ffffff' ? '#000' : '#fff',
    };
});
</script>

<template>
    <div class="flex min-h-screen flex-col bg-ui-paper text-ui-ink" :class="{ 'site-brand': brandStyle }" :style="brandStyle">
        <TutorialBar />
        <header class="overflow-x-clip border-b border-slate-200/70 bg-white shadow-sm">
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-2.5 sm:px-8">
                <Link :href="site.tenant.url" class="flex min-w-0 items-center gap-3 rounded-ui font-bold">
                    <span class="grid size-10 shrink-0 place-items-center rounded-ui bg-brand-600 text-brand-contrast">
                        <PanelIcon name="book" class="size-5" />
                    </span>
                    <span class="min-w-0 wrap-break-word">{{ site.tenant.name }}</span>
                </Link>
                <UiButton :href="user ? route('dashboard') : route('login')" variant="outline-brand">
                    {{ user ? 'پنل کاربری' : 'ورود' }}
                </UiButton>
            </div>
            <div v-if="site.navigation.length" ref="menuRow" class="relative border-t border-slate-100" @keydown.esc="closeMenuWithEscape">
                <div class="mx-auto flex max-w-7xl justify-end px-4 py-1 sm:px-8 lg:justify-center lg:px-4 lg:py-2 xl:px-8">
                    <button
                        ref="menuToggle"
                        type="button"
                        class="grid size-10 place-items-center rounded-lg text-slate-700 hover:bg-slate-50 hover:text-brand-700 lg:hidden"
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
                        class="absolute inset-x-4 top-full z-50 mt-2 max-h-[60dvh] overflow-y-auto overscroll-contain rounded-xl bg-white shadow-lg ring-1 ring-slate-900/5 lg:static lg:mt-0 lg:block lg:max-h-none lg:overflow-visible lg:rounded-none lg:shadow-none lg:ring-0"
                        :class="{ hidden: !menuOpen }"
                    >
                        <NavMenu :key="site.tenant.url" :items="site.navigation" />
                    </nav>
                </div>
            </div>
        </header>

        <main
            class="w-full flex-1"
            :class="fullWidth ? '' : ['mx-auto px-4 py-8 sm:px-8 sm:py-12', wide ? 'max-w-[88rem]' : 'max-w-6xl']"
        >
            <slot />
        </main>

        <footer class="border-t border-ui-line bg-white">
            <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6 text-sm text-ui-muted sm:px-8">
                <nav v-if="site.otherTenants.length" :aria-label="`سایر ${page.props.tenant.label}‌ها`">
                    <p class="mb-2 font-semibold text-ui-ink">سایر {{ page.props.tenant.label }}‌ها</p>
                    <ul class="flex flex-wrap gap-x-4 gap-y-2">
                        <li v-for="other in site.otherTenants" :key="other.url">
                            <Link :href="other.url" class="inline-flex min-h-9 items-center underline-offset-4 hover:underline">
                                {{ other.name }}
                            </Link>
                        </li>
                    </ul>
                </nav>
                <p>{{ site.tenant.name }} · {{ page.props.appName }}</p>
            </div>
        </footer>
    </div>
</template>
