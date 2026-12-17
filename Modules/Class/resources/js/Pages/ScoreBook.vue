<script setup>
import { ElForm, ElInput, ElOption, ElSelect } from 'element-plus';
import 'element-plus/es/components/select/style/css';
import 'element-plus/es/components/form/style/css';
import 'element-plus/es/components/input/style/css';
import PanelIcon from '@/Components/PanelIcon.vue';
import PanelCard from '@/Components/Ui/PanelCard.vue';
import PanelEmpty from '@/Components/Ui/PanelEmpty.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import PanelNotice from '@/Components/Ui/PanelNotice.vue';
import PanelButton from '@/Components/Ui/PanelButton.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

// One subject's scores in a class for a score period (ADR 0032): a number
// out of 20 or a descriptive level, by the stage's scale, and a note. A
// period may take a continuous score beside the final one (ADR 0236).
const props = defineProps({
    classroom: { type: Object, required: true },
    subject: { type: Object, required: true },
    scale: { type: String, required: true },
    maxScore: { type: Number, required: true },
    periods: { type: Array, required: true },
    period: { type: Object, default: null },
    // The weights of the continuous and final scores, or null for one score.
    continuous: { type: Object, default: null },
    // Why the scores can't be changed now (closed, published, …), or null.
    refusal: { type: String, default: null },
    levels: { type: Array, required: true },
    rows: { type: Array, required: true },
});

const numeric = computed(() => props.scale === 'numeric');
const scoreLabel = computed(() => numeric.value ? 'نمره' : 'ارزشیابی');
const scoreFields = computed(() => props.continuous
    ? [{ name: 'continuous_score', label: 'مستمر' }, { name: 'score', label: 'پایانی' }]
    : [{ name: 'score', label: 'نمره' }]);
const form = useForm({ period_id: props.period?.id, rows: props.rows.map((row) => ({ ...row, continuous_score: row.continuous_score ?? '', score: row.score ?? '' })) });
const number = new Intl.NumberFormat('fa-IR');

function result(row) {
    const scores = [row.continuous_score, row.score];
    if (scores.some((score) => score === '' || score === null || !(Number(score) >= 0 && Number(score) <= props.maxScore))) return '—';

    const { weight, final_weight: finalWeight } = props.continuous;

    return number.format(Number(((scores[0] * weight + scores[1] * finalWeight) / (weight + finalWeight) + 1e-9).toFixed(2)));
}

function save() {
    if (!props.period || props.refusal || !form.rows.length || form.processing) return;

    form.post(route('class.scores.store', { classroom: props.classroom.id, subjectId: props.subject.id }), { preserveScroll: true });
}
</script>

<template>
    <Head :title="`ثبت نمرات · ${classroom.title}`" />

    <AppLayout>
        <div class="@container grid min-w-0 gap-4">
            <UiPageHeader :title="subject.title" :description="classroom.title" icon="book" :back-href="route('class.scores.index')" back-label="ثبت نمرات" />

            <PanelCard v-if="periods.length">
                <nav aria-labelledby="score-periods-title" class="grid items-center gap-2.5 p-3 @lg:grid-cols-[auto_minmax(0,1fr)] @lg:gap-4 @lg:p-4">
                    <h2 id="score-periods-title" class="text-sm font-semibold text-ui-ink">دورهٔ نمره‌دهی</h2>
                    <div class="flex min-w-0 flex-wrap gap-2">
                        <PanelButton
                            v-for="item in periods"
                            :key="item.id"
                            :href="route('class.scores.show', { classroom: classroom.id, subjectId: subject.id, period: item.id })"
                            :variant="item.id === period?.id ? 'primary' : 'outline'"
                            :aria-current="item.id === period?.id ? 'page' : undefined"
                            class="panel-wrap-button px-3! py-1.5! text-sm!"
                        >
                            <span class="min-w-0 text-start leading-snug wrap-anywhere">{{ item.title }}</span>
                            <span v-if="!item.is_open" class="shrink-0 text-xs">(بسته)</span>
                        </PanelButton>
                    </div>
                </nav>
            </PanelCard>

            <PanelNotice v-if="refusal">{{ refusal }}</PanelNotice>

            <PanelCard v-if="period && !form.rows.length">
                <PanelEmpty description="کسی در این کلاس نیست." />
            </PanelCard>
            <ElForm
                v-else-if="period"
                aria-labelledby="score-roster-title"
                :disabled="!!refusal || form.processing"
                class="ui-surface min-w-0"
                :class="continuous ? '[--score-columns:minmax(0,1fr)_6rem_6rem_4rem_minmax(0,1fr)]' : '[--score-columns:minmax(0,1fr)_minmax(9rem,0.8fr)_minmax(0,1.4fr)]'"
                @submit.prevent="save"
            >
                <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-3 py-3 @lg:px-4">
                    <h2 id="score-roster-title" class="text-base font-bold text-ui-ink">فهرست کلاس</h2>
                    <p class="text-sm text-ui-muted">{{ number.format(form.rows.length) }} نفر</p>
                </header>
                <p v-if="continuous" class="border-t border-ui-line px-3 py-2 text-xs text-ui-muted @lg:px-4">
                    نمرهٔ درس: میانگین مستمر با ضریب {{ number.format(continuous.weight) }} و پایانی با ضریب {{ number.format(continuous.final_weight) }}، پس از ثبت هر دو نمره.
                </p>
                <div aria-hidden="true" class="hidden grid-cols-(--score-columns) gap-4 border-y border-ui-line bg-ui-canvas px-4 py-2 text-sm font-semibold text-ui-muted @2xl:grid">
                    <span>نام</span>
                    <template v-if="continuous">
                        <span v-for="field in scoreFields" :key="field.name" class="text-center">{{ field.label }} از {{ number.format(maxScore) }}</span>
                        <span class="text-center">نمرهٔ درس</span>
                    </template>
                    <span v-else>{{ numeric ? `نمره از ${number.format(maxScore)}` : scoreLabel }}</span>
                    <span>توضیح</span>
                </div>

                <ul class="divide-y divide-ui-line border-t border-ui-line @2xl:border-t-0">
                    <li
                        v-for="(row, index) in form.rows"
                        :key="row.user_id"
                        class="grid min-w-0 items-start gap-2.5 px-3 py-3 text-sm @lg:px-4 @2xl:grid-cols-(--score-columns) @2xl:gap-4 @2xl:py-2"
                        :class="continuous ? 'grid-cols-[minmax(0,1fr)_minmax(0,1fr)_4rem]' : numeric ? 'grid-cols-[minmax(5.5rem,1fr)_minmax(0,2fr)]' : '@sm:grid-cols-2'"
                    >
                        <p class="col-span-full min-w-0 font-semibold wrap-anywhere text-ui-ink @2xl:col-span-1 @2xl:py-2.5">{{ row.name }}</p>

                        <template v-if="numeric">
                            <div v-for="field in scoreFields" :key="field.name" class="grid min-w-0 gap-1.5">
                                <label :for="`${field.name}-${row.user_id}`" class="text-xs font-medium text-ui-muted @2xl:hidden">{{ field.label }}</label>
                                <ElInput
                                    :id="`${field.name}-${row.user_id}`"
                                    v-model.number="row[field.name]"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    :max="maxScore"
                                    step="0.25"
                                    :placeholder="`از ${number.format(maxScore)}`"
                                    :aria-label="continuous ? `نمرهٔ ${field.label} ${row.name}` : `نمرهٔ ${row.name}`"
                                    :aria-invalid="!!form.errors[`rows.${index}.${field.name}`]"
                                    dir="ltr"
                                />
                                <p v-if="form.errors[`rows.${index}.${field.name}`]" class="ui-field-error" role="alert">{{ form.errors[`rows.${index}.${field.name}`] }}</p>
                            </div>
                            <div v-if="continuous" class="grid min-w-0 gap-1.5 text-center">
                                <span class="text-xs font-medium text-ui-muted @2xl:sr-only">نمرهٔ درس</span>
                                <output class="py-1.5 font-semibold text-ui-ink tabular-nums @2xl:py-2.5">{{ result(row) }}</output>
                            </div>
                        </template>
                        <div v-else class="grid min-w-0 gap-1.5">
                            <label :for="`level-${row.user_id}`" class="text-xs font-medium text-ui-muted @2xl:hidden">{{ scoreLabel }}</label>
                            <ElSelect
                                :id="`level-${row.user_id}`"
                                v-model="row.level"
                                :aria-label="`ارزشیابی ${row.name}`"
                                :aria-invalid="!!form.errors[`rows.${index}.level`]"
                                placeholder="انتخاب ارزشیابی"
                                append-to="#profile-overlays"
                                clearable
                                :value-on-clear="''"
                            >
                                <ElOption v-for="level in levels" :key="level.value" :value="level.value" :label="level.label" />
                            </ElSelect>
                            <p v-if="form.errors[`rows.${index}.level`]" class="ui-field-error" role="alert">{{ form.errors[`rows.${index}.level`] }}</p>
                        </div>

                        <div class="grid min-w-0 gap-1.5" :class="{ 'col-span-full @2xl:col-span-1': continuous }">
                            <label :for="`score-note-${row.user_id}`" class="text-xs font-medium text-ui-muted @2xl:hidden">توضیح</label>
                            <ElInput
                                :id="`score-note-${row.user_id}`"
                                v-model="row.note"
                                type="text"
                                maxlength="255"
                                placeholder="اختیاری"
                                :aria-label="`توضیح برای ${row.name}`"
                                :aria-invalid="!!form.errors[`rows.${index}.note`]"
                            />
                            <p v-if="form.errors[`rows.${index}.note`]" class="ui-field-error" role="alert">{{ form.errors[`rows.${index}.note`] }}</p>
                        </div>
                    </li>
                </ul>

                <div v-if="!refusal" class="sticky bottom-0 z-10 grid gap-2.5 rounded-b-ui border-t border-ui-line bg-ui-surface px-3 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] @lg:px-4">
                    <PanelNotice v-if="form.errors.form" tone="error">{{ form.errors.form }}</PanelNotice>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 @sm:justify-end">
                        <p role="status" class="text-xs text-ui-muted">{{ form.isDirty && !form.processing ? 'تغییرات ذخیره نشده‌اند.' : '' }}</p>
                        <PanelButton type="submit" :disabled="form.processing" class="w-full @sm:w-auto">
                            <PanelIcon name="check" class="size-4" />
                            {{ form.processing ? 'در حال ذخیره…' : 'ذخیرهٔ نمره‌ها' }}
                        </PanelButton>
                    </div>
                </div>
            </ElForm>
        </div>
    </AppLayout>
</template>
