<script setup>
import PanelIcon from '@/Components/PanelIcon.vue';
import PanelButton from '@/Components/Ui/PanelButton.vue';
import PanelCard from '@/Components/Ui/PanelCard.vue';
import PanelEmpty from '@/Components/Ui/PanelEmpty.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import { Head } from '@inertiajs/vue3';
import { Search } from '@element-plus/icons-vue';
import { ElInput, ElSelect } from 'element-plus';
import 'element-plus/es/components/input/style/css';
import 'element-plus/es/components/select/style/css';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

// «دفتر نمره» (ADR 0032): the subjects the teacher teaches in classes with a grade.
const props = defineProps({
    assignments: { type: Array, required: true },
});

const search = ref('');
const selectedClassroom = ref('all');

const classroomOptions = computed(() => {
    const titlesById = new Map(props.assignments.map(({ classroom_id, classroom }) => [classroom_id, classroom]));

    return [
        { value: 'all', label: 'همهٔ کلاس‌ها' },
        ...Array.from(titlesById, ([value, label]) => ({ value, label })),
    ];
});

function normalizeSearch(value) {
    return value.toLowerCase().replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/\u200c/g, ' ');
}

const classrooms = computed(() => {
    const terms = normalizeSearch(search.value).trim().split(/\s+/).filter(Boolean);
    const groups = new Map();

    for (const assignment of props.assignments) {
        if (selectedClassroom.value !== 'all' && assignment.classroom_id !== selectedClassroom.value) continue;

        const label = normalizeSearch(`${assignment.classroom} ${assignment.subject}`);
        if (!terms.every((term) => label.includes(term))) continue;

        if (!groups.has(assignment.classroom_id)) {
            groups.set(assignment.classroom_id, { id: assignment.classroom_id, title: assignment.classroom, assignments: [] });
        }

        groups.get(assignment.classroom_id).assignments.push(assignment);
    }

    return [...groups.values()];
});
</script>

<template>
    <Head title="دفتر نمره" />

    <AppLayout>
        <div class="@container grid min-w-0 gap-4 sm:gap-5">
            <UiPageHeader title="دفتر نمره" description="درس و دورهٔ نمره‌دهی را انتخاب کنید." icon="book" />

            <div
                v-if="assignments.length > 1"
                role="search"
                class="grid w-full gap-2"
                :class="classroomOptions.length > 2 ? 'max-w-xl @lg:grid-cols-[minmax(0,1fr)_minmax(0,12rem)]' : '@xl:max-w-md'"
            >
                <ElInput
                    v-model="search"
                    placeholder="جست‌وجوی کلاس یا درس"
                    aria-label="جست‌وجوی کلاس یا درس"
                    inputmode="search"
                    clearable
                    @keydown.esc="search = ''"
                >
                    <template #prefix>
                        <Search class="me-2 size-4" aria-hidden="true" />
                    </template>
                </ElInput>
                <ElSelect
                    v-if="classroomOptions.length > 2"
                    v-model="selectedClassroom"
                    :options="classroomOptions"
                    aria-label="فیلتر کلاس"
                    append-to="#profile-overlays"
                    class="min-w-0"
                />
            </div>

            <PanelCard v-if="!assignments.length">
                <PanelEmpty description="درسی برای نمره‌دادن ندارید." />
            </PanelCard>
            <PanelCard v-else-if="!classrooms.length">
                <div role="status">
                    <PanelEmpty description="کلاس یا درسی با این عبارت پیدا نشد." />
                </div>
            </PanelCard>

            <PanelCard v-for="classroom in classrooms" :key="classroom.id" class="min-w-0">
                <section :aria-labelledby="`score-class-${classroom.id}`">
                    <header class="flex items-center gap-3 rounded-t-ui border-b border-ui-line bg-ui-canvas px-3 py-3 @lg:px-4">
                        <PanelIcon name="building" class="size-5 shrink-0 text-ui-muted" />
                        <h2 :id="`score-class-${classroom.id}`" class="min-w-0 text-base font-bold wrap-anywhere text-ui-ink">{{ classroom.title }}</h2>
                    </header>

                    <ul class="divide-y divide-ui-line">
                        <li
                            v-for="assignment in classroom.assignments"
                            :key="assignment.subject_id"
                            class="grid items-center gap-2.5 px-3 py-3 @lg:px-4 @2xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] @2xl:gap-4"
                        >
                            <h3 class="text-sm font-semibold wrap-anywhere text-ui-ink">{{ assignment.subject }}</h3>
                            <ul v-if="assignment.periods.length" class="flex min-w-0 flex-wrap gap-2">
                                <li v-for="period in assignment.periods" :key="period.id" class="min-w-0 max-w-full">
                                    <PanelButton
                                        :href="route('school.scores.show', { classroom: classroom.id, subjectId: assignment.subject_id, period: period.id })"
                                        :variant="period.is_open ? 'outline-brand' : 'outline'"
                                        :aria-label="`${period.title}${period.is_open ? '' : ' (بسته)'}، ${assignment.subject}، ${classroom.title}`"
                                        class="panel-wrap-button px-3! py-1.5! text-sm!"
                                    >
                                        <span dir="auto" class="min-w-0 text-start leading-snug wrap-anywhere">{{ period.title }}</span>
                                        <span v-if="!period.is_open" class="shrink-0 rounded bg-ui-canvas px-1.5 py-0.5 text-xs text-ui-muted">بسته</span>
                                    </PanelButton>
                                </li>
                            </ul>
                            <p v-else class="text-sm text-ui-muted">دورهٔ نمره‌دهی تعریف نشده است.</p>
                        </li>
                    </ul>
                </section>
            </PanelCard>
        </div>
    </AppLayout>
</template>
