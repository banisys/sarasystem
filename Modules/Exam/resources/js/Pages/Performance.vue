<script setup>
import PanelCard from '@/Components/Ui/PanelCard.vue';
import PanelEmpty from '@/Components/Ui/PanelEmpty.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ElOption, ElSelect, ElTable, ElTableColumn } from 'element-plus';
import 'element-plus/es/components/select/style/css';
import 'element-plus/es/components/table/style/css';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    groups: { type: Array, default: () => [] },
    selectedGroup: { type: Number, default: null },
    subjects: { type: Array, required: true },
    learnerName: { type: String, default: null },
    academicTerm: { type: String, default: null },
    backUrl: { type: String, default: null },
});

const loading = ref(false);
const allSubjects = 'all';
const selectedSubject = ref(allSubjects);
const visibleSubjects = computed(() => selectedSubject.value === allSubjects
    ? props.subjects
    : props.subjects.filter((subject) => subject.key === selectedSubject.value));
const rows = computed(() => visibleSubjects.value.flatMap((subject) =>
    subject.exams.map((exam) => ({ ...exam, subject: subject.title }))));
const title = computed(() => props.learnerName ? `گزارش عملکرد ${props.learnerName}` : 'ارزیابی عملکرد');
const scoreFormat = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 });
const dateFormat = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'Asia/Tehran' });
const sessionTimeFormat = new Intl.DateTimeFormat('fa-IR', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Tehran',
});

watch(() => props.selectedGroup, () => {
    selectedSubject.value = allSubjects;
});

function selectGroup(group) {
    router.get(route('exams.performance'), { group }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => { loading.value = true; },
        onFinish: () => { loading.value = false; },
    });
}
</script>

<template>
    <Head :title="title" />

    <AppLayout>
        <div class="grid min-w-0 gap-3 sm:gap-4">
            <Link v-if="backUrl" :href="backUrl" class="w-fit text-sm font-semibold text-brand-700 hover:underline">
                بازگشت به کلاس
            </Link>
            <UiPageHeader :title="title" :description="academicTerm" icon="document" />

            <PanelEmpty v-if="!learnerName && !groups.length" description="گروه آزمونی برای نمایش گزارش ندارید." />

            <PanelCard v-else body-class="grid gap-5 sm:gap-6 [--el-card-padding:0.875rem] sm:[--el-card-padding:1.25rem]">
                <div v-if="!learnerName" class="grid gap-3 sm:max-w-3xl sm:grid-cols-2">
                    <div class="grid min-w-0 gap-2">
                        <label for="performance-exam-group" class="text-sm font-semibold text-ui-ink">گروه آزمون</label>
                        <ElSelect
                            id="performance-exam-group"
                            :model-value="selectedGroup"
                            :disabled="loading"
                            append-to="#profile-overlays"
                            filterable
                            class="w-full"
                            @change="selectGroup"
                        >
                            <ElOption v-for="group in groups" :key="group.id" :label="group.title" :value="group.id" />
                        </ElSelect>
                    </div>
                    <div class="grid min-w-0 gap-2">
                        <label for="performance-subject" class="text-sm font-semibold text-ui-ink">درس</label>
                        <ElSelect
                            id="performance-subject"
                            v-model="selectedSubject"
                            :disabled="loading || !subjects.length"
                            append-to="#profile-overlays"
                            filterable
                            class="w-full"
                        >
                            <ElOption label="همهٔ درس‌ها" :value="allSubjects" />
                            <ElOption v-for="subject in subjects" :key="subject.key" :label="subject.title" :value="subject.key" />
                        </ElSelect>
                    </div>
                </div>

                <div :class="{ 'border-t border-ui-line': !learnerName }" aria-live="polite" :aria-busy="loading">
                    <PanelEmpty v-if="learnerName && !academicTerm" description="برای این کلاس دورهٔ آموزشی جاری ثبت نشده است." />
                    <PanelEmpty v-else-if="!subjects.length" :description="learnerName ? 'در این دوره نمره‌ای برای درس‌های واگذارشده به شما ثبت نشده است.' : 'هنوز نمره‌ای برای نمایش در این گروه ندارید.'" />

                    <ElTable v-else-if="!learnerName" :data="rows" row-key="id" aria-label="نتایج آزمون‌ها"
                        native-scrollbar :scrollbar-tabindex="0" flexible>
                        <ElTableColumn prop="subject" label="درس" min-width="125" align="right" />
                        <ElTableColumn label="آزمون" min-width="160" align="right">
                            <template #default="{ row }">
                                <Link :href="route('exams.show', row.id)" class="font-semibold text-ui-ink hover:underline">
                                    {{ row.title }}
                                </Link>
                            </template>
                        </ElTableColumn>
                        <ElTableColumn label="جلسه" min-width="240" align="right">
                            <template #default="{ row }">
                                <template v-if="row.session">
                                    <div class="font-semibold">{{ row.session.classroom }}</div>
                                    <div v-if="row.session.title">{{ row.session.title }}</div>
                                    <div class="text-xs text-ui-muted">
                                        {{ sessionTimeFormat.formatRange(new Date(row.session.starts_at), new Date(row.session.ends_at)) }}
                                    </div>
                                </template>
                                <span v-else class="text-ui-muted">—</span>
                            </template>
                        </ElTableColumn>
                        <ElTableColumn label="تاریخ شرکت" min-width="130" align="right">
                            <template #default="{ row }">
                                <time :datetime="row.started_at">{{ dateFormat.format(new Date(row.started_at)) }}</time>
                            </template>
                        </ElTableColumn>
                        <ElTableColumn label="نمره" min-width="90" align="right">
                            <template #default="{ row }">
                                <span class="whitespace-nowrap text-ui-muted">
                                    <strong class="font-bold text-ui-ink">{{ scoreFormat.format(row.score) }}</strong>
                                    از {{ scoreFormat.format(row.total_score) }}
                                </span>
                            </template>
                        </ElTableColumn>
                    </ElTable>

                    <ul v-else class="divide-y divide-ui-line">
                        <li v-for="row in rows" :key="row.id" class="flex items-baseline justify-between gap-3 py-4">
                            <span class="min-w-0 wrap-break-word text-sm text-ui-ink">
                                <span class="font-semibold">{{ row.subject }}</span>
                                <span class="ms-1 text-ui-muted">({{ row.title }})</span>
                            </span>
                            <span class="shrink-0 text-sm text-ui-muted">
                                <span class="sr-only">نمره </span>
                                <strong class="font-bold text-ui-ink">{{ scoreFormat.format(row.score) }}</strong>
                                از {{ scoreFormat.format(row.total_score) }}
                            </span>
                        </li>
                    </ul>
                </div>
            </PanelCard>
        </div>
    </AppLayout>
</template>
