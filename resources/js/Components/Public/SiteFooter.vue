<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    footer: { type: Object, required: true },
});

const settings = computed(() => props.footer.settings);
const sections = computed(() => settings.value.sections ?? []);
const columns = computed(() => Math.min(settings.value.columns ?? 1, sections.value.length));
const centered = computed(() => settings.value.alignment === 'center');
const style = computed(() => ({
    '--footer-background': `var(--tenant-footer-background, ${settings.value.background_color ?? 'var(--color-white)'})`,
    '--footer-text': `var(--tenant-footer-text, ${settings.value.text_color ?? 'var(--color-ui-muted)'})`,
    '--footer-heading': `var(--tenant-footer-heading, ${settings.value.heading_color ?? 'var(--color-ui-ink)'})`,
    '--footer-link': `var(--tenant-footer-link, ${settings.value.link_color ?? 'var(--color-ui-muted)'})`,
    '--footer-columns': columns.value,
}));

const padding = {
    compact: 'py-4',
    normal: 'py-6',
    spacious: 'py-10 sm:py-12',
};

const linkClass = 'inline-flex min-h-9 items-center rounded-sm text-(--footer-link) underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-2 focus-visible:outline-offset-2 panel-dark:text-(--profile-nav-ink) panel-dark:hover:text-(--profile-nav-accent) panel-dark:focus-visible:outline-(--profile-nav-accent)';
</script>

<template>
    <footer
        v-if="settings.enabled && (sections.length || footer.tenants.length || settings.bottom_text)"
        class="bg-(--footer-background) text-sm text-(--footer-text) panel-dark:bg-(--profile-nav-surface) panel-dark:text-(--profile-nav-muted)"
        :class="{ 'border-t border-ui-line panel-dark:border-(--profile-nav-line)': settings.show_border !== false }"
        :style="style"
    >
        <div
            class="mx-auto flex flex-col gap-4 px-4 sm:px-8"
            :class="[
                settings.width === 'full' ? 'w-full' : 'max-w-6xl',
                centered ? 'text-center' : 'text-start',
                padding[settings.spacing ?? 'normal'],
            ]"
        >
            <div
                v-if="sections.length"
                class="grid gap-x-8 gap-y-6 lg:grid-cols-[repeat(var(--footer-columns),minmax(0,1fr))]"
                :class="{ 'sm:grid-cols-2': columns > 1 }"
            >
                <section v-for="(section, index) in sections" :key="index" class="flex min-w-0 flex-col gap-2 wrap-anywhere">
                    <h2 class="text-base font-semibold text-(--footer-heading) panel-dark:text-(--profile-nav-ink)">{{ section.title }}</h2>
                    <p v-if="section.text" class="leading-relaxed whitespace-pre-line">{{ section.text }}</p>
                    <ul v-if="section.links.length">
                        <li v-for="(link, linkIndex) in section.links" :key="linkIndex">
                            <a
                                :href="link.url"
                                :target="link.new_tab ? '_blank' : undefined"
                                :rel="link.new_tab ? 'noopener' : undefined"
                                :class="linkClass"
                            >
                                {{ link.label }}
                            </a>
                        </li>
                    </ul>
                </section>
            </div>
            <nav v-if="footer.tenants.length" :aria-label="footer.tenant_label">
                <p class="mb-2 font-semibold text-(--footer-heading) panel-dark:text-(--profile-nav-ink)">{{ footer.tenant_label }}</p>
                <ul class="flex flex-wrap gap-x-4 gap-y-2" :class="{ 'justify-center': centered }">
                    <li v-for="tenant in footer.tenants" :key="tenant.url">
                        <Link :href="tenant.url" :class="linkClass">{{ tenant.name }}</Link>
                    </li>
                </ul>
            </nav>
            <p v-if="settings.bottom_text" class="wrap-anywhere">{{ settings.bottom_text }}</p>
        </div>
    </footer>
</template>
