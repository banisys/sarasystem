<script setup>
import PanelFormField from '@/Components/Ui/PanelFormField.vue';
import PanelDialog from '@/Components/Ui/PanelDialog.vue';
import PanelConfirm from '@/Components/Ui/PanelConfirm.vue';
import { ElCheckbox, ElCheckboxGroup, ElCollapse, ElCollapseItem, ElForm, ElInput, ElOption, ElRadio, ElRadioGroup, ElSelect, ElSwitch, ElTable, ElTableColumn, ElTag } from 'element-plus';
import 'element-plus/es/components/checkbox/style/css';
import 'element-plus/es/components/checkbox-group/style/css';
import 'element-plus/es/components/select/style/css';
import 'element-plus/es/components/switch/style/css';
import 'element-plus/es/components/collapse/style/css';
import PanelCard from '@/Components/Ui/PanelCard.vue';
import PanelPagination from '@/Components/Ui/PanelPagination.vue';
import 'element-plus/es/components/radio/style/css';
import 'element-plus/es/components/radio-group/style/css';
import 'element-plus/es/components/table/style/css';
import 'element-plus/es/components/tag/style/css';
import 'element-plus/es/components/form/style/css';
import 'element-plus/es/components/input/style/css';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import PanelNotice from '@/Components/Ui/PanelNotice.vue';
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
                icon="book"
                :back-href="route('exams.library')"
                back-label="بازگشت به بانک‌ها"
            />
            <PanelCard class="[--panel-card-overflow:hidden]" role="region" aria-label="سؤال‌ها">
                <div v-if="!selectedBank || selectedBank.can_add_question" class="flex justify-end border-b border-ui-line px-4 py-3">
                    <PanelButton variant="outline-brand" size="default" aria-haspopup="dialog" @click="openQuestion()">
                        <PanelIcon name="plus" class="size-4" />
                        افزودن سؤال
                    </PanelButton>
                </div>
                <ElTable :data="questions.data" row-key="id" empty-text="سؤالی برای نمایش وجود ندارد."
                    table-layout="auto" native-scrollbar :scrollbar-tabindex="0" flexible>
                    <ElTableColumn label="متن سؤال" min-width="230" align="right">
                        <template #default="{ row }">
                            <p class="min-w-52 whitespace-pre-wrap wrap-break-word font-medium">{{ row.body }}</p>
                            <ElCollapse v-if="row.options || row.accepted_answers || row.model_answer" class="mt-2">
                                <ElCollapseItem name="answers" title="پاسخ‌ها">
                                    <ul v-if="row.options" class="mt-2 list-disc space-y-1 ps-5">
                                        <li v-for="option in row.options" :key="option.key">{{ option.text }}{{ option.is_correct ? ' (درست)' : '' }}</li>
                                    </ul>
                                    <p v-else class="mt-2 whitespace-pre-wrap wrap-break-word">{{ row.accepted_answers?.join('، ') ?? row.model_answer }}</p>
                                </ElCollapseItem>
                            </ElCollapse>
                        </template>
                    </ElTableColumn>
                    <ElTableColumn label="نوع" width="110" align="right">
                        <template #default="{ row }">{{ types[row.type] }}</template>
                    </ElTableColumn>
                    <ElTableColumn label="بارم" prop="score" width="64" align="right" />
                    <ElTableColumn label="وضعیت" width="90" align="right">
                        <template #default="{ row }">
                            <ElTag :type="row.is_active ? 'success' : 'info'" size="small">{{ row.is_active ? 'فعال' : 'غیرفعال' }}</ElTag>
                        </template>
                    </ElTableColumn>
                    <ElTableColumn label="اشتراک" width="90" align="right">
                        <template #default="{ row }">
                            <ElTag :type="row.is_shared ? 'success' : 'info'" size="small">{{ row.is_shared ? 'عمومی' : 'خصوصی' }}</ElTag>
                        </template>
                    </ElTableColumn>
                    <ElTableColumn label="عملیات" width="210" align="right">
                        <template #default="{ row }">
                            <div v-if="row.is_mine" class="flex flex-wrap gap-3">
                                <PanelButton variant="link" aria-haspopup="dialog" @click="openQuestion(row)">ویرایش</PanelButton>
                                <PanelButton variant="danger-link" :disabled="deletion.processing" aria-haspopup="dialog" @click="confirmRemoval(row.id)">حذف</PanelButton>
                            </div>
                            <PanelButton v-else-if="ownBanks.length" variant="link" :aria-expanded="addingQuestion === row.id" @click="selectSharedQuestion(row.id)">افزودن به بانک من</PanelButton>
                            <ElForm v-if="addingQuestion === row.id" class="mt-1 space-y-2" novalidate @submit.prevent="addSharedQuestion(row.id)">
                                <PanelFormField label="بانک مقصد">
                                    <ElSelect v-model="sharing.bank_id" aria-label="بانک مقصد" placeholder="انتخاب کنید" append-to="#profile-overlays">
                                        <ElOption v-for="ownBank in ownBanks" :key="ownBank.id" :value="ownBank.id" :label="ownBank.title" />
                                    </ElSelect>
                                </PanelFormField>
                                <p v-for="(error, key) in sharing.errors" :key="key" class="ui-field-error" role="alert">{{ error }}</p>
                                <PanelButton type="submit" :loading="sharing.processing">افزودن سؤال</PanelButton>
                            </ElForm>
                        </template>
                    </ElTableColumn>
                </ElTable>
                <nav v-if="questions.last_page > 1" class="border-t border-ui-line px-4 py-2" aria-label="صفحه‌های سؤال">
                    <PanelPagination :current-page="questions.current_page" :page-size="questions.per_page" :total="questions.total"
                        @update:current-page="goToQuestionsPage" />
                </nav>
            </PanelCard>

            <PanelDialog v-model="questionEditorOpen" :title="editingQuestion ? 'ویرایش سؤال' : 'افزودن سؤال'"
                width="min(44rem, calc(100% - 2rem))" :busy="question.processing" @opened="questionBody?.focus()">
                <ElForm id="question-form" class="grid gap-6" novalidate @submit.prevent="saveQuestion">
                    <p v-if="selectedBank && !editingQuestion" class="flex min-w-0 items-center gap-2 text-sm text-ui-muted">
                        <PanelIcon name="book" class="size-4 shrink-0" />
                        <span class="min-w-0 wrap-break-word">بانک مقصد: <bdi class="font-semibold text-ui-ink">{{ selectedBank.title }}</bdi></span>
                    </p>

                    <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_9rem]">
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

                    <fieldset v-if="question.type === 'choice'" class="grid gap-3">
                        <legend class="mb-1 text-sm font-semibold">گزینه‌ها</legend>
                        <p class="-mt-2 text-sm text-ui-muted">گزینهٔ درست را با دایرهٔ کنار آن مشخص کنید.</p>
                        <ElRadioGroup v-model="correctIndex" aria-label="پاسخ درست" class="panel-option-stack">
                            <div v-for="(option, index) in question.options" :key="index"
                                class="flex w-full items-center gap-2 rounded-ui border p-1.5 ps-3 transition-colors"
                                :class="correctIndex === index ? 'border-brand-600 bg-brand-50' : 'border-transparent bg-ui-canvas'">
                                <ElRadio :value="index" :aria-label="`گزینهٔ درست ${index + 1}`" class="me-0!" />
                                <span class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold"
                                    :class="correctIndex === index ? 'bg-brand-600 text-brand-contrast' : 'bg-ui-surface text-ui-muted'"
                                    aria-hidden="true">{{ (index + 1).toLocaleString('fa-IR') }}</span>
                                <ElInput v-model="option.text" :aria-label="`متن گزینهٔ ${index + 1}`" :placeholder="`گزینهٔ ${(index + 1).toLocaleString('fa-IR')}`" />
                                <span v-if="correctIndex === index" class="hidden shrink-0 text-xs font-semibold text-brand-700 sm:inline">پاسخ درست</span>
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
                    <fieldset v-else-if="question.type === 'fill_in_the_blank'" class="grid gap-3">
                        <legend class="mb-1 text-sm font-semibold">پاسخ‌های پذیرفتنی</legend>
                        <p class="-mt-2 text-sm text-ui-muted">
                            جای پاسخ را در متن سؤال با سه زیرخط <bdi dir="ltr" class="rounded bg-ui-canvas px-1.5 font-mono text-ui-ink">___</bdi> مشخص کنید.
                        </p>
                        <div v-for="(_, index) in question.accepted_answers" :key="index" class="flex items-center gap-2">
                            <ElInput v-model="question.accepted_answers[index]" :aria-label="`پاسخ پذیرفتنی ${index + 1}`" :placeholder="`پاسخ ${(index + 1).toLocaleString('fa-IR')}`" />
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

                    <fieldset v-if="availableBanks.length" class="grid gap-2">
                        <legend class="mb-1 text-sm font-semibold">{{ selectedBank && !editingQuestion ? 'افزودن به بانک‌های دیگر من' : 'بانک‌های من' }}</legend>
                        <ElCheckboxGroup v-model="question.bank_ids" :aria-label="selectedBank && !editingQuestion ? 'بانک‌های دیگر من' : 'بانک‌های من'"
                            class="panel-option-stack max-h-40 overflow-y-auto rounded-ui border border-ui-line p-3">
                            <ElCheckbox v-for="record in availableBanks" :key="record.id" :value="record.id" class="panel-wrap-option">
                                {{ record.title }}
                            </ElCheckbox>
                        </ElCheckboxGroup>
                    </fieldset>

                    <div class="grid divide-y divide-ui-line rounded-ui border border-ui-line">
                        <label class="flex cursor-pointer items-center justify-between gap-4 px-4 py-3">
                            <span class="grid gap-0.5">
                                <span class="text-sm font-semibold">فعال برای ساخت آزمون</span>
                                <span class="text-xs text-ui-muted">فقط سؤال‌های فعال در ساخت آزمون به کار می‌روند.</span>
                            </span>
                            <ElSwitch v-model="question.is_active" />
                        </label>
                        <label class="flex cursor-pointer items-center justify-between gap-4 px-4 py-3">
                            <span class="grid gap-0.5">
                                <span class="text-sm font-semibold">عمومی در این شعبه</span>
                                <span class="text-xs text-ui-muted">کاربران دیگر این شعبه که به بانک سؤال دسترسی دارند هم آن را می‌بینند و می‌توانند به بانک خود اضافه کنند.</span>
                            </span>
                            <ElSwitch v-model="question.is_shared" />
                        </label>
                    </div>

                    <PanelNotice v-if="Object.keys(question.errors).length" tone="error">
                        <p v-for="(error, key) in question.errors" :key="key">{{ error }}</p>
                    </PanelNotice>
                </ElForm>
                <template #footer>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <PanelButton variant="outline" :disabled="question.processing" @click="questionEditorOpen = false">انصراف</PanelButton>
                        <PanelButton type="submit" form="question-form" :loading="question.processing">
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
