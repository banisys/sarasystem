<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, default: null },
    variant: { type: String, default: 'primary' },
    type: { type: String, default: 'button' },
});

const variants = {
    primary: 'border-transparent bg-brand-button text-brand-button-text hover:bg-brand-button-hover',
    outline: 'border-ui-line bg-white text-ui-ink hover:bg-ui-canvas',
    'outline-brand': 'border-brand-600 bg-white text-brand-700 hover:bg-brand-50',
    ghost: 'border-transparent text-ui-muted hover:bg-ui-canvas hover:text-ui-ink',
};
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        :href="href || undefined"
        :type="href ? undefined : type"
        class="ui-button"
        :class="variants[variant]"
    >
        <slot />
    </component>
</template>
