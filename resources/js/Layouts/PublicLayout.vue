<script setup>
import SiteHeader from '@/Components/Public/SiteHeader.vue';
import SiteFooter from '@/Components/Public/SiteFooter.vue';
import TutorialBar from '@/Components/TutorialBar.vue';
import { useSiteLayout } from './useSiteLayout.js';

defineProps({
    wide: { type: Boolean, default: false },
    fullWidth: { type: Boolean, default: false },
});

const { site, brandStyle, hasPalette } = useSiteLayout();
</script>

<template>
    <div class="flex min-h-screen flex-col bg-ui-paper text-ui-ink" :class="{ 'site-brand': brandStyle, 'tenant-palette': hasPalette }" :style="brandStyle">
        <TutorialBar />
        <SiteHeader :site="site" />

        <main
            class="w-full flex-1"
            :class="fullWidth ? '' : ['mx-auto px-4 py-8 sm:px-8 sm:py-12', wide ? 'max-w-[88rem]' : 'max-w-6xl']"
        >
            <slot />
        </main>

        <SiteFooter :footer="site.footer" />
    </div>
</template>
