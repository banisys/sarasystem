<script setup>
import PanelCard from '@/Components/Ui/PanelCard.vue';
import PanelEmpty from '@/Components/Ui/PanelEmpty.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ElOption, ElSelect } from 'element-plus';
import 'element-plus/es/components/select/style/css';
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
const title = computed(() => props.learnerName ? `گزارش عملکرد ${props.learnerName}` : 'ارزیابی عملکرد');
const scoreFormat = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 });
const dateFormat = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'Asia/Tehran' });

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

                    <ul v-if="visibleSubjects.length" class="divide-y divide-ui-line">
                        <template v-for="subject in visibleSubjects" :key="subject.key">
                            <li v-for="exam in subject.exams" :key="exam.id" class="flex items-baseline justify-between gap-3 py-4">
                                <div class="min-w-0">
                                    <component
                                        :is="learnerName ? 'span' : Link"
                                        :href="learnerName ? undefined : route('exams.show', exam.id)"
                                        class="wrap-break-word text-sm text-ui-ink"
                                        :class="{ 'hover:underline': !learnerName }"
                                    >
                                        <span class="font-semibold">{{ subject.title }}</span>
                                        <span class="ms-1 text-ui-muted">({{ exam.title }})</span>
                                    </component>
                                    <p v-if="!learnerName" class="mt-1 text-xs text-ui-muted">
                                        تاریخ شرکت در آزمون
                                        <time class="ms-1" :datetime="exam.started_at">{{ dateFormat.format(new Date(exam.started_at)) }}</time>
                                    </p>
                                </div>
                                <span class="shrink-0 text-sm text-ui-muted">
                                    <span class="sr-only">نمره </span>
                                    <strong class="font-bold text-ui-ink">{{ scoreFormat.format(exam.score) }}</strong>
                                    از {{ scoreFormat.format(exam.total_score) }}
                                </span>
                            </li>
                        </template>
                    </ul>
                </div>
            </PanelCard>
        </div>
    </AppLayout>
</template>
