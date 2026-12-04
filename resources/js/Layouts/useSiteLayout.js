import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export function useSiteLayout() {
    const page = usePage();
    const site = computed(() => page.props.site);
    const hasPalette = computed(() => Boolean(site.value?.tenant.palette));
    const brandStyle = computed(() => {
        const color = site.value?.tenant.color;
        if (!color) return null;

        const pink = color.primary.toLowerCase() === '#ec4899';

        return {
            '--brand': color.primary,
            '--brand-contrast': color.contrast,
            '--brand-hover-mix': color.contrast === '#ffffff' ? '#000' : '#fff',
            ...(pink ? {
                '--brand-button-fill': 'var(--brand-shade-600)',
                '--brand-button-text': '#fff',
                '--brand-button-icon-fill': 'var(--brand)',
                '--brand-button-hover': 'var(--brand-shade-700)',
                '--brand-button-active': 'var(--brand-shade-800)',
            } : {}),
            ...Object.fromEntries(Object.entries(site.value.tenant.palette ?? {})
                .map(([shade, value]) => [`--brand-shade-${shade}`, value])),
        };
    });

    return { site, brandStyle, hasPalette };
}
