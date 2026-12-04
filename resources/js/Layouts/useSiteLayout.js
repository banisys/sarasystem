import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export function useSiteLayout() {
    const page = usePage();
    const site = computed(() => page.props.site);
    const brandStyle = computed(() => {
        const color = site.value?.tenant.color;
        if (!color) return null;

        return {
            '--brand': color.primary,
            '--brand-contrast': color.contrast,
            '--brand-hover-mix': color.contrast === '#ffffff' ? '#000' : '#fff',
        };
    });

    return { site, brandStyle };
}
