<script setup>
import { computed } from 'vue';
import PanelIcon from '@/Components/PanelIcon.vue';

const props = defineProps({
    heading: { type: String, required: true },
    address: { type: String, required: true },
    phone: { type: String, required: true },
    phoneHref: { type: String, default: null },
    email: { type: String, default: null },
    hours: { type: String, required: true },
    mapUrl: { type: String, default: null },
});

const hasDetails = computed(() => Boolean(props.address || props.phone || props.email || props.hours));
</script>

<template>
    <div v-if="hasDetails || mapUrl" class="py-6">
        <h2 v-if="heading" class="mb-4 text-xl font-extrabold wrap-break-word text-ui-ink">{{ heading }}</h2>
        <!-- Details beside the map in a wide column, stacked in a narrow one. -->
        <div class="grid gap-6" :class="{ '@3xl:grid-cols-2': hasDetails && mapUrl }">
            <dl v-if="hasDetails" class="grid content-start gap-4 text-sm">
                <div v-if="address" class="flex gap-3">
                    <dt><PanelIcon name="pin" class="size-5 text-brand-600" /><span class="sr-only">نشانی</span></dt>
                    <dd class="min-w-0 leading-7 wrap-break-word whitespace-pre-line text-ui-ink">{{ address }}</dd>
                </div>
                <div v-if="phone" class="flex gap-3">
                    <dt><PanelIcon name="phone" class="size-5 text-brand-600" /><span class="sr-only">تلفن</span></dt>
                    <dd class="min-w-0 leading-7 text-ui-ink">
                        <a v-if="phoneHref" :href="phoneHref" dir="ltr" class="hover:text-brand-700 hover:underline">{{ phone }}</a>
                        <span v-else dir="ltr">{{ phone }}</span>
                    </dd>
                </div>
                <div v-if="email" class="flex gap-3">
                    <dt><PanelIcon name="envelope" class="size-5 text-brand-600" /><span class="sr-only">ایمیل</span></dt>
                    <dd class="min-w-0 leading-7 break-all text-ui-ink">
                        <a :href="`mailto:${email}`" dir="ltr" class="hover:text-brand-700 hover:underline">{{ email }}</a>
                    </dd>
                </div>
                <div v-if="hours" class="flex gap-3">
                    <dt><PanelIcon name="clock" class="size-5 text-brand-600" /><span class="sr-only">ساعات کاری</span></dt>
                    <dd class="min-w-0 leading-7 wrap-break-word whitespace-pre-line text-ui-ink">{{ hours }}</dd>
                </div>
            </dl>
            <iframe
                v-if="mapUrl"
                :src="mapUrl"
                :title="heading || 'نقشه'"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                allowfullscreen
                class="aspect-[4/3] w-full rounded-2xl border border-ui-line bg-ui-canvas"
            />
        </div>
    </div>
</template>
