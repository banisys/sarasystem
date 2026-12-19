<script setup>
import PanelFormField from '@/Components/Ui/PanelFormField.vue';
import PanelDialog from '@/Components/Ui/PanelDialog.vue';
import PanelConfirm from '@/Components/Ui/PanelConfirm.vue';
import { ElCheckbox, ElCheckboxGroup, ElForm, ElInput, ElOption, ElRadio, ElRadioGroup, ElSelect, ElSwitch, ElTag } from 'element-plus';
import 'element-plus/es/components/checkbox/style/css';
import 'element-plus/es/components/checkbox-group/style/css';
import 'element-plus/es/components/select/style/css';
import 'element-plus/es/components/switch/style/css';
import PanelCard from '@/Components/Ui/PanelCard.vue';
import PanelPagination from '@/Components/Ui/PanelPagination.vue';
import 'element-plus/es/components/radio/style/css';
import 'element-plus/es/components/radio-group/style/css';
import 'element-plus/es/components/tag/style/css';
import 'element-plus/es/components/form/style/css';
import 'element-plus/es/components/input/style/css';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import PanelNotice from '@/Components/Ui/PanelNotice.vue';
import PanelEmpty from '@/Components/Ui/PanelEmpty.vue';
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PanelIcon from '@/Components/PanelIcon.vue';
import PanelButton from '@/Components/Ui/PanelButton.vue';

const props = defineProps({ questions: Object, ownBanks: Array, selectedBank: Object, types: Object });
const blankOptions = () => Array.from({ length: 4 }, (_, index) => ({ text: '', is_correct: index === 0 }));
const question = useForm({
    type: 'choice', body: '', score: 1, is_active: true, is_shared: false,
    bank_ids: [], options: blankOptions(), accepted_answers: [''], model_answer: '',
});
const deletion = useForm({});
const sharing = useForm({ bank_id: '' });
const questionEditorOpen = ref(false);
const questionBody = ref(null);
const removalOpen = ref(false);
const removingQuestion = ref(null);
const editingQuestion = ref(null);
const addingQuestion = ref(null);
const availableBanks = computed(() => editingQuestion.value || !props.selectedBank
    ? props.ownBanks
    : props.ownBanks.filter((bank) => bank.id !== props.selectedBank.id));
const correctIndex = computed({
    get: () => question.options.findIndex((option) => option.is_correct),
    set: (index) => question.options.forEach((option, optionIndex) => { option.is_correct = optionIndex === index; }),
});
const canAddQuestion = computed(() => !props.selectedBank || props.selectedBank.can_add_question);
const faNumber = (value) => Number(value).toLocaleString('fa-IR');
const questionNumber = (index) => faNumber((props.questions.from ?? 1) + index);
const returnBank = () => ({ return_bank: props.selectedBank?.id ?? null });

function openQuestion(record = null) {
    question.resetAndClearErrors();
    editingQuestion.value = record?.id ?? null;
    if (record) {
        Object.assign(question, {
            type: record.type, body: record.body, score: record.score, is_active: record.is_active,
            is_shared: record.is_shared, bank_ids: [...record.bank_ids],
            options: record.options?.map(({ text, is_correct }) => ({ text, is_correct })) ?? blankOptions(),
            accepted_answers: record.accepted_answers ? [...record.accepted_answers] : [''],
            model_answer: record.model_answer ?? '',
        });
    }
    questionEditorOpen.value = true;
}
function saveQuestion() {
    question.transform((data) => ({ ...data, ...returnBank() }));
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            question.resetAndClearErrors();
            question.defaults();
            questionEditorOpen.value = false;
        },
    };
    if (editingQuestion.value) question.patch(route('exams.library.questions.update', editingQuestion.value), options);
    else if (props.selectedBank) question.post(route('exams.library.banks.questions.store', props.selectedBank.id), options);
    else question.post(route('exams.library.questions.store'), options);
}
function confirmRemoval(id) {
    removingQuestion.value = id;
    deletion.clearErrors();
    removalOpen.value = true;
}

function removeQuestion() {
    if (deletion.processing) return;

    deletion.transform(returnBank).delete(route('exams.library.questions.destroy', removingQuestion.value), {
        preserveScroll: true,
        onSuccess: () => { removalOpen.value = false; },
    });
}
function selectSharedQuestion(id) {
    sharing.resetAndClearErrors();
    addingQuestion.value = addingQuestion.value === id ? null : id;
}
function addSharedQuestion(id) {
    sharing.transform((data) => ({ ...data, ...returnBank() })).post(route('exams.library.questions.banks.store', id), {
        preserveScroll: true, onSuccess: () => selectSharedQuestion(id),
    });
}
watch(() => props.selectedBank?.id, () => {
    questionEditorOpen.value = false;
    removalOpen.value = false;
    addingQuestion.value = null;
    sharing.resetAndClearErrors();
    deletion.clearErrors();
});

function goToQuestionsPage(number) {
    const url = props.selectedBank ? route('exams.library.banks.show', props.selectedBank.id) : route('exams.library.questions');
    router.get(url, { questions_page: number }, { preserveScroll: true });
}

function removeOption(index) {
    question.options.splice(index, 1);
    if (correctIndex.value < 0) correctIndex.value = 0;
}
</script>

<template>
    <AppLayout>
        <Head :title="selectedBank?.title ?? 'همهٔ سؤال‌ها'" />
        <div class="space-y-6">
            <UiPageHeader
                :title="selectedBank?.title ?? 'همهٔ سؤال‌ها'"
                :description="questions.total ? `${faNumber(questions.total)} سؤال` : null"
                icon="book"
                :back-href="route('exams.library')"
                back-label="بازگشت به بانک‌ها"
            >
                <template v-if="canAddQuestion" #actions>
                    <PanelButton aria-haspopup="dialog" @click="openQuestion()">
                        <PanelIcon name="plus" class="size-4" />
                        افزودن سؤال
                    </PanelButton>
                </template>
            </UiPageHeader>

            <section v-if="questions.data.length" class="grid gap-4" aria-label="سؤال‌ها">
                <PanelCard v-for="(row, index) in questions.data" :key="row.id" body-class="[--el-card-padding:1rem] sm:[--el-card-padding:1.25rem]" :class="{ 'opacity-75': !row.is_active }">
                    <article class="grid gap-4" :aria-labelledby="`question-${row.id}`">
                        <header class="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-50 text-sm font-bold text-brand-700"
                                aria-hidden="true">{{ questionNumber(index) }}</span>
                            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2 text-xs">
                                <ElTag size="small" effect="plain">{{ types[row.type] }}</ElTag>
                                <span class="text-ui-muted">بارم <bdi class="font-semibold text-ui-ink tabular-nums">{{ faNumber(row.score) }}</bdi></span>
                                <ElTag v-if="!row.is_active" type="info" size="small">غیرفعال</ElTag>
                                <ElTag v-if="row.is_shared" type="success" size="small">عمومی</ElTag>
                                <span v-if="!row.is_mine" class="text-ui-muted">سؤال همکار</span>
                            </div>
                            <div v-if="row.is_mine" class="flex shrink-0 items-center gap-1">
                                <PanelButton variant="ghost" class="px-2!" aria-haspopup="dialog" :aria-label="`ویرایش سؤال ${questionNumber(index)}`"
                                    :title="'ویرایش'" @click="openQuestion(row)">
                                    <PanelIcon name="pencil" class="size-4" />
                                </PanelButton>
                                <PanelButton variant="ghost" class="px-2! text-red-600! panel-dark:text-red-300!" :disabled="deletion.processing" aria-haspopup="dialog"
                                    :aria-label="`حذف سؤال ${questionNumber(index)}`" :title="'حذف'" @click="confirmRemoval(row.id)">
                                    <PanelIcon name="trash" class="size-4" />
                                </PanelButton>
                            </div>
                            <PanelButton v-else-if="ownBanks.length" variant="outline-brand" size="small" :aria-expanded="addingQuestion === row.id"
                                @click="selectSharedQuestion(row.id)">
                                <PanelIcon name="plus" class="size-4" />
                                افزودن به بانک من
                            </PanelButton>
                        </header>

                        <p :id="`question-${row.id}`" class="whitespace-pre-wrap wrap-break-word text-base/7 font-medium">{{ row.body }}</p>

                        <ol v-if="row.options?.length" class="grid gap-2 sm:grid-cols-2" aria-label="گزینه‌ها">
                            <li v-for="(option, optionIndex) in row.options" :key="optionIndex"
                                class="flex min-w-0 items-start gap-2 rounded-ui border px-3 py-2 text-sm"
                                :class="option.is_correct ? 'border-brand-600 bg-brand-50' : 'border-ui-line'">
                                <span class="grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold"
                                    :class="option.is_correct ? 'bg-brand-600 text-brand-contrast' : 'bg-ui-canvas text-ui-muted'" aria-hidden="true">
                                    <PanelIcon v-if="option.is_correct" name="check" class="size-3.5" />
                                    <template v-else>{{ faNumber(optionIndex + 1) }}</template>
                                </span>
                                <span class="min-w-0 flex-1 self-center wrap-break-word">{{ option.text }}</span>
                                <span v-if="option.is_correct" class="self-center text-xs font-semibold text-brand-700">پاسخ درست</span>
                            </li>
                        </ol>
                        <div v-else-if="row.accepted_answers?.length" class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="text-ui-muted">پاسخ‌های پذیرفتنی:</span>
                            <bdi v-for="(answer, answerIndex) in row.accepted_answers" :key="answerIndex"
                                class="rounded-ui border border-brand-600 bg-brand-50 px-2.5 py-0.5 font-semibold text-brand-700">{{ answer }}</bdi>
                        </div>
                        <div v-else-if="row.model_answer" class="rounded-ui bg-ui-canvas px-4 py-3 text-sm">
                            <p class="mb-1 text-xs font-semibold text-ui-muted">پاسخ نمونه</p>
                            <p class="whitespace-pre-wrap wrap-break-word">{{ row.model_answer }}</p>
                        </div>

                        <ElForm v-if="addingQuestion === row.id" class="flex flex-wrap items-end gap-3 border-t border-ui-line pt-4" novalidate
                            @submit.prevent="addSharedQuestion(row.id)">
                            <PanelFormField label="بانک مقصد" class="mb-0! min-w-56 flex-1 sm:max-w-80">
                                <ElSelect v-model="sharing.bank_id" aria-label="بانک مقصد" placeholder="انتخاب کنید" append-to="#profile-overlays">
                                    <ElOption v-for="ownBank in ownBanks" :key="ownBank.id" :value="ownBank.id" :label="ownBank.title" />
                                </ElSelect>
                            </PanelFormField>
                            <PanelButton type="submit" :loading="sharing.processing">افزودن سؤال</PanelButton>
                            <p v-for="(error, key) in sharing.errors" :key="key" class="ui-field-error basis-full" role="alert">{{ error }}</p>
                        </ElForm>
                    </article>
                </PanelCard>
            </section>
            <PanelCard v-else>
                <PanelEmpty :description="canAddQuestion ? 'هنوز سؤالی در این بانک نیست. اولین سؤال را با «افزودن سؤال» بسازید.' : 'سؤالی برای نمایش وجود ندارد.'" />
            </PanelCard>

            <nav v-if="questions.last_page > 1" class="flex justify-center" aria-label="صفحه‌های سؤال">
                <PanelPagination :current-page="questions.current_page" :page-size="questions.per_page" :total="questions.total"
                    @update:current-page="goToQuestionsPage" />
            </nav>

            <PanelDialog v-model="questionEditorOpen" :title="editingQuestion ? 'ویرایش سؤال' : 'افزودن سؤال'"
                class="question-editor-dialog" width="min(46rem, calc(100% - 2rem))" :busy="question.processing" @opened="questionBody?.focus()">
                <ElForm id="question-form" class="grid gap-8" novalidate @submit.prevent="saveQuestion">
                    <p v-if="selectedBank && !editingQuestion" class="flex min-w-0 items-center gap-2 text-ui-muted">
                        <PanelIcon name="book" class="size-4 shrink-0" />
                        <span class="min-w-0 wrap-break-word">بانک مقصد: <bdi class="font-semibold text-ui-ink">{{ selectedBank.title }}</bdi></span>
                    </p>

                    <div class="grid gap-5 sm:grid-cols-[minmax(0,1fr)_10rem]">
                        <PanelFormField label="نوع سؤال">
                            <ElSelect v-model="question.type" aria-label="نوع سؤال" append-to="#profile-overlays">
                                <ElOption v-for="(label, value) in types" :key="value" :value="value" :label="label" />
                            </ElSelect>
                        </PanelFormField>
                        <PanelFormField label="بارم" for="question-score">
                            <ElInput id="question-score" v-model.number="question.score" type="number" min="0.25" step="0.01" dir="ltr" />
                        </PanelFormField>
                    </div>

                    <PanelFormField label="متن سؤال" for="question-body">
                        <ElInput type="textarea" id="question-body" ref="questionBody" v-model="question.body" :rows="4"
                            :autosize="{ minRows: 4, maxRows: 10 }" placeholder="صورت سؤال را بنویسید…" />
                    </PanelFormField>

                    <fieldset v-if="question.type === 'choice'" class="grid gap-4">
                        <legend class="mb-1 font-semibold">گزینه‌ها</legend>
                        <p class="text-sm text-ui-muted">گزینهٔ درست را با دایرهٔ کنار آن مشخص کنید.</p>
                        <ElRadioGroup v-model="correctIndex" aria-label="پاسخ درست" class="panel-option-stack">
                            <div v-for="(option, index) in question.options" :key="index"
                                class="flex w-full items-center gap-2 rounded-ui border p-2 ps-3 transition-colors sm:gap-3 sm:p-2.5 sm:ps-4"
                                :class="correctIndex === index ? 'border-brand-600 bg-brand-50' : 'border-transparent bg-ui-canvas'">
                                <ElRadio :value="index" :aria-label="`گزینهٔ درست ${index + 1}`" class="me-0!" />
                                <span class="hidden size-8 shrink-0 place-items-center rounded-full text-sm font-bold sm:grid"
                                    :class="correctIndex === index ? 'bg-brand-600 text-brand-contrast' : 'bg-ui-surface text-ui-muted'"
                                    aria-hidden="true">{{ (index + 1).toLocaleString('fa-IR') }}</span>
                                <ElInput v-model="option.text" class="min-w-0 flex-1" :aria-label="`متن گزینهٔ ${index + 1}`" :placeholder="`گزینهٔ ${(index + 1).toLocaleString('fa-IR')}`" />
                                <span v-if="correctIndex === index" class="hidden shrink-0 text-sm font-semibold text-brand-700 sm:inline">پاسخ درست</span>
                                <PanelButton v-if="question.options.length > 2" variant="ghost" class="shrink-0 px-2!"
                                    :aria-label="`حذف گزینهٔ ${index + 1}`" :title="`حذف گزینهٔ ${index + 1}`" @click="removeOption(index)">
                                    <PanelIcon name="close" class="size-4" />
                                </PanelButton>
                            </div>
                        </ElRadioGroup>
                        <PanelButton v-if="question.options.length < 10" variant="outline-brand" class="justify-self-start"
                            @click="question.options.push({ text: '', is_correct: false })">
                            <PanelIcon name="plus" class="size-4" />
                            افزودن گزینه
                        </PanelButton>
                    </fieldset>
                    <fieldset v-else-if="question.type === 'fill_in_the_blank'" class="grid gap-4">
                        <legend class="mb-1 font-semibold">پاسخ‌های پذیرفتنی</legend>
                        <p class="text-sm text-ui-muted">
                            جای پاسخ را در متن سؤال با سه زیرخط <bdi dir="ltr" class="rounded bg-ui-canvas px-1.5 font-mono text-ui-ink">___</bdi> مشخص کنید.
                        </p>
                        <div v-for="(_, index) in question.accepted_answers" :key="index" class="flex items-center gap-3">
                            <ElInput v-model="question.accepted_answers[index]" class="min-w-0 flex-1" :aria-label="`پاسخ پذیرفتنی ${index + 1}`" :placeholder="`پاسخ ${(index + 1).toLocaleString('fa-IR')}`" />
                            <PanelButton v-if="question.accepted_answers.length > 1" variant="ghost" class="shrink-0 px-2!"
                                :aria-label="`حذف پاسخ ${index + 1}`" :title="`حذف پاسخ ${index + 1}`" @click="question.accepted_answers.splice(index, 1)">
                                <PanelIcon name="close" class="size-4" />
                            </PanelButton>
                        </div>
                        <PanelButton v-if="question.accepted_answers.length < 10" variant="outline-brand" class="justify-self-start" @click="question.accepted_answers.push('')">
                            <PanelIcon name="plus" class="size-4" />
                            افزودن پاسخ
                        </PanelButton>
                    </fieldset>
                    <PanelFormField v-else label="پاسخ نمونه (اختیاری)" for="question-model-answer">
                        <ElInput id="question-model-answer" type="textarea" v-model="question.model_answer" :autosize="{ minRows: 2, maxRows: 8 }" />
                    </PanelFormField>

                    <fieldset v-if="availableBanks.length" class="grid gap-3">
                        <legend class="mb-1 font-semibold">{{ selectedBank && !editingQuestion ? 'افزودن به بانک‌های دیگر من' : 'بانک‌های من' }}</legend>
                        <ElCheckboxGroup v-model="question.bank_ids" :aria-label="selectedBank && !editingQuestion ? 'بانک‌های دیگر من' : 'بانک‌های من'"
                            class="panel-option-stack max-h-44 overflow-y-auto rounded-ui border border-ui-line px-4 py-3">
                            <ElCheckbox v-for="record in availableBanks" :key="record.id" :value="record.id" class="panel-wrap-option">
                                {{ record.title }}
                            </ElCheckbox>
                        </ElCheckboxGroup>
                    </fieldset>

                    <div class="grid divide-y divide-ui-line rounded-ui border border-ui-line">
                        <label class="flex cursor-pointer items-center justify-between gap-6 px-5 py-4">
                            <span class="grid gap-1">
                                <span class="font-semibold">فعال برای ساخت آزمون</span>
                                <span class="text-sm text-ui-muted">فقط سؤال‌های فعال در ساخت آزمون به کار می‌روند.</span>
                            </span>
                            <ElSwitch v-model="question.is_active" />
                        </label>
                        <label class="flex cursor-pointer items-center justify-between gap-6 px-5 py-4">
                            <span class="grid gap-1">
                                <span class="font-semibold">عمومی در این شعبه</span>
                                <span class="text-sm text-ui-muted">کاربران دیگر این شعبه که به بانک سؤال دسترسی دارند هم آن را می‌بینند و می‌توانند به بانک خود اضافه کنند.</span>
                            </span>
                            <ElSwitch v-model="question.is_shared" />
                        </label>
                    </div>

                    <PanelNotice v-if="Object.keys(question.errors).length" tone="error">
                        <p v-for="(error, key) in question.errors" :key="key">{{ error }}</p>
                    </PanelNotice>
                </ElForm>
                <template #footer>
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <PanelButton variant="outline" size="large" :disabled="question.processing" @click="questionEditorOpen = false">انصراف</PanelButton>
                        <PanelButton type="submit" form="question-form" size="large" :loading="question.processing">
                            <PanelIcon name="check" class="size-4" />
                            ذخیرهٔ سؤال
                        </PanelButton>
                    </div>
                </template>
            </PanelDialog>
            <PanelConfirm v-model="removalOpen" title="حذف سؤال" confirm-label="حذف سؤال" danger
                :busy="deletion.processing" @confirm="removeQuestion">
                <p>سؤال حذف شود؟</p>
                <PanelNotice v-for="(error, key) in deletion.errors" :key="key" class="mt-2" tone="error">{{ error }}</PanelNotice>
            </PanelConfirm>
        </div>
    </AppLayout>
</template>
