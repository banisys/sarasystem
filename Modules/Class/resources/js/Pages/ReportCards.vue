<script setup>
import PanelButton from '@/Components/Ui/PanelButton.vue';
import PanelCard from '@/Components/Ui/PanelCard.vue';
import PanelEmpty from '@/Components/Ui/PanelEmpty.vue';
import PanelIcon from '@/Components/PanelIcon.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import { Head } from '@inertiajs/vue3';
import { ElSelect } from 'element-plus';
import 'element-plus/es/components/select/style/css';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

// «کارنامه» (ADR 0032): the person's published report cards, or a ward's
// for their guardian (`ward`, ADR 0027).
const props = defineProps({
    cards: { type: Array, required: true },
    ward: { type: Object, default: null },
});

const title = computed(() => (props.ward ? `کارنامه‌ی ${props.ward.name}` : 'کارنامه'));
const selectedPdfUrl = ref(null);
const card = computed(() => props.cards.find((report) => report.pdf_url === selectedPdfUrl.value) ?? props.cards[0]);
const options = computed(() => props.cards.map((report) => ({
    value: report.pdf_url,
    label: [report.period, report.year, report.classroom].filter(Boolean).join(' · '),
})));
</script>

<template>
    <AppLayout>
        <Head :title="title" />

        <div class="grid min-w-0 gap-4 sm:gap-5">
            <UiPageHeader :title="title" icon="academic">
                <template v-if="cards.length > 1" #actions>
                    <div class="grid w-80 max-w-full gap-1.5">
                        <label for="report-card-select" class="text-sm font-semibold text-ui-ink">انتخاب کارنامه</label>
                        <ElSelect
                            id="report-card-select"
                            :model-value="card?.pdf_url"
                            :options="options"
                            append-to="#profile-overlays"
                            @update:model-value="selectedPdfUrl = $event"
                        />
                    </div>
                </template>
            </UiPageHeader>

            <PanelCard v-if="!cards.length">
                <PanelEmpty description="کارنامه‌ای منتشر نشده است." />
            </PanelCard>

            <PanelCard v-else-if="card" :key="card.pdf_url" class="@container min-w-0">
                <article class="grid gap-4 p-3 @sm:p-4 @2xl:gap-5 @2xl:p-5">
                    <header class="grid items-start gap-3 @lg:grid-cols-[minmax(0,1fr)_auto]">
                        <div class="min-w-0 space-y-1.5 wrap-anywhere">
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <h2 class="text-lg font-bold text-ui-ink">{{ card.period }}</h2>
                                <bdi class="text-sm text-ui-muted">{{ card.year }}</bdi>
                            </div>
                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-ui-muted">
                                <span v-if="card.grade">{{ card.grade }}</span>
                                <span v-if="card.major">رشته: {{ card.major }}</span>
                                <span v-if="card.classroom">کلاس: {{ card.classroom }}</span>
                                <span v-if="card.tenant">{{ card.tenant }}</span>
                            </div>
                        </div>
                        <PanelButton
                            :href="card.pdf_url"
                            :aria-label="`دریافت PDF کارنامهٔ ${card.period} ${card.year}${card.classroom ? ` - ${card.classroom}` : ''}`"
                            full-page
                            variant="outline-brand"
                            class="w-full @lg:w-auto"
                        >
                            <PanelIcon name="document" class="me-2 size-4" />
                            دریافت PDF
                        </PanelButton>
                    </header>

                    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-ui border border-ui-line bg-ui-line text-sm @2xl:flex">
                        <div v-if="card.scale === 'numeric'" class="space-y-1 bg-brand-50 px-3 py-2.5 @2xl:flex-1">
                            <dt class="text-ui-muted">معدل</dt>
                            <dd class="font-bold text-ui-ink"><bdi>{{ card.average ?? '—' }}</bdi></dd>
                        </div>
                        <div class="space-y-1 bg-ui-canvas px-3 py-2.5 @2xl:flex-1">
                            <dt class="text-ui-muted">غیبت</dt>
                            <dd class="flex flex-wrap items-baseline gap-x-2">
                                <bdi class="font-bold">{{ card.absences }}</bdi>
                                <span v-if="card.excused" class="text-xs text-ui-muted"><bdi dir="ltr">+{{ card.excused }}</bdi> موجه</span>
                            </dd>
                        </div>
                        <div
                            class="space-y-1 bg-ui-canvas px-3 py-2.5 @2xl:flex-1"
                            :class="{ 'col-span-2': card.scale === 'numeric' && card.homework_average == null }"
                        >
                            <dt class="text-ui-muted">تأخیر</dt>
                            <dd class="font-bold"><bdi>{{ card.lates }}</bdi></dd>
                        </div>
                        <div
                            v-if="card.homework_average != null"
                            class="space-y-1 bg-ui-canvas px-3 py-2.5 @2xl:flex-1"
                            :class="{ 'col-span-2': card.scale !== 'numeric' }"
                        >
                            <dt class="text-ui-muted">میانگین تکالیف</dt>
                            <dd><bdi class="font-bold">{{ card.homework_average }}</bdi> <span class="text-xs text-ui-muted">از ۲۰</span></dd>
                        </div>
                    </dl>

                    <div v-if="card.rows.length" class="overflow-hidden rounded-ui border border-ui-line">
                        <table class="w-full table-fixed text-start text-sm wrap-anywhere">
                            <caption class="sr-only">نمره‌های {{ card.period }} · {{ card.year }}</caption>
                            <thead class="bg-ui-canvas text-ui-muted">
                                <tr class="border-b border-ui-line">
                                    <th scope="col" class="px-3 py-2.5 text-start font-semibold">درس</th>
                                    <th v-if="card.scale === 'numeric'" scope="col" class="w-12 px-1 py-2.5 text-center font-semibold @lg:w-20">ضریب</th>
                                    <template v-if="card.has_continuous_score">
                                        <th scope="col" class="w-12 px-1 py-2.5 text-center font-semibold @lg:w-20">مستمر</th>
                                        <th scope="col" class="w-12 px-1 py-2.5 text-center font-semibold @lg:w-20">پایانی</th>
                                    </template>
                                    <th
                                        scope="col"
                                        class="px-2 py-2.5 text-center font-semibold"
                                        :class="card.scale === 'numeric' ? 'w-14 @lg:w-24' : 'w-24 @lg:w-36'"
                                    >
                                        {{ card.scale === 'numeric' ? 'نمره' : 'ارزشیابی' }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ui-line">
                                <tr v-for="(row, index) in card.rows" :key="index">
                                    <th scope="row" class="px-3 py-2.5 text-start align-top font-semibold">
                                        {{ row.subject }}
                                        <p v-if="row.note" dir="auto" class="mt-1 text-start text-xs leading-relaxed font-normal whitespace-pre-line text-ui-muted">{{ row.note }}</p>
                                    </th>
                                    <td v-if="card.scale === 'numeric'" class="px-1 py-2.5 text-center align-top text-ui-muted"><bdi>{{ row.coefficient }}</bdi></td>
                                    <template v-if="card.has_continuous_score">
                                        <td class="px-1 py-2.5 text-center align-top"><bdi>{{ row.continuous ?? '—' }}</bdi></td>
                                        <td class="px-1 py-2.5 text-center align-top"><bdi>{{ row.final ?? '—' }}</bdi></td>
                                    </template>
                                    <td class="px-2 py-2.5 text-center align-top font-semibold"><bdi>{{ row.result ?? '—' }}</bdi></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="rounded-ui border border-ui-line p-3 text-center text-sm text-ui-muted">درسی برای این کارنامه ثبت نشده است.</p>
                </article>
            </PanelCard>
        </div>
    </AppLayout>
</template>
