<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import CustomFieldInput from '@/Components/CustomFieldInput.vue';
import DocumentUploads from '@/Components/DocumentUploads.vue';
import JalaliDateInput from '@/Components/JalaliDateInput.vue';
import VerifiedMobileInput from '@/Components/VerifiedMobileInput.vue';
import PanelIcon from '@/Components/PanelIcon.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import UiNotice from '@/Components/Ui/UiNotice.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

// The public «همکاری با ما» form (ADR 0014); props from Modules\Employee\Http\Controllers\CareersController.
const props = defineProps({
    // Each with its `form`: {modes, fields} as the organization set it up for that position (ADR 0017).
    positions: { type: Array, required: true },
    // The form for all positions, until one is chosen.
    form: { type: Object, required: true },
    // Documents to upload until a position is chosen; each position has its own `documents` (ADR 0019).
    documents: { type: Array, default: () => [] },
    // Section key => heading; added fields go at the end of their section.
    sections: { type: Object, required: true },
    options: { type: Object, required: true },
    limits: { type: Object, required: true },
    honeypot: { type: String, required: true },
    // {verifiedMobile, codeLength, resendAfterSeconds}: the mobile is confirmed by SMS before saving.
    mobileVerification: { type: Object, required: true },
});

const status = computed(() => usePage().props.flash.status);

const emptyEducation = () => ({
    level: '', major: '', orientation: '', average: '', rank: '', graduation_date: '', university_type: '', university: '',
});
const emptyWork = () => ({
    company_name: '', job_position: '', start_date: '', end_date: '', termination_reason: '', company_phone: '',
});

const form = useForm({
    job_position_id: '',
    first_name: '',
    last_name: '',
    father_name: '',
    nationality: 'iranian',
    national_code: '',
    birth_date: '',
    gender: '',
    military_status: '',
    mobile: '',
    phone: '',
    email: '',
    postal_code: '',
    address: '',
    education: props.form.modes.education === 'required' ? [emptyEducation()] : [],
    work_history: props.form.modes.work_history === 'required' ? [emptyWork()] : [],
    resume: null,
    custom: {},
    documents: {},
    document_expiry: {},
    [props.honeypot]: '',
});

const isIranian = computed(() => form.nationality === 'iranian');
const asksMilitaryStatus = computed(() => isIranian.value && form.gender === 'male');
const universityLevels = computed(() => props.options.educationLevels.filter((level) => level.university).map((level) => level.value));
const selectedPosition = computed(() => props.positions.find((position) => position.id === Number(form.job_position_id)));

// Which built-in fields are asked, and the added fields, for the chosen position.
const currentForm = computed(() => selectedPosition.value?.form ?? props.form);
const currentDocuments = computed(() => selectedPosition.value?.documents ?? props.documents);
// Bumped after saving, to empty the file inputs.
const documentsKey = ref(0);
const asks = (key) => (currentForm.value.modes[key] ?? 'required') !== 'hidden';
const requires = (key) => (currentForm.value.modes[key] ?? 'required') === 'required';
const optional = (key) => (requires(key) ? '' : ' (اختیاری)');
const lastSection = Object.keys(props.sections).at(-1);
const fieldsIn = (section) =>
    currentForm.value.fields.filter((field) => field.section === section || (section === lastSection && !props.sections[field.section]));
const customError = (field) => form.errors[`custom.${field.key}`] ?? form.errors[`custom.${field.key}.0`];
const showsSection = (key, section) => asks(key) || fieldsIn(section).length > 0;

function prepareForm() {
    for (const field of currentForm.value.fields) {
        if (!(field.key in form.custom)) {
            form.custom[field.key] = field.type === 'multi_select' ? [] : field.type === 'checkbox' ? false : '';
        }
    }
    if (requires('education') && !form.education.length) form.education.push(emptyEducation());
    if (requires('work_history') && !form.work_history.length) form.work_history.push(emptyWork());
}

prepareForm();
watch(currentForm, prepareForm);

const resumeName = ref('');

function onResumePicked(event) {
    form.resume = event.target.files[0] ?? null;
    resumeName.value = form.resume?.name ?? '';
}

// The first field with an error, after a failed submit, so people don't hunt for it.
function showFirstError() {
    nextTick(() => {
        const field = document.querySelector('[aria-invalid="true"], .ui-field-error');
        field?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (field?.matches('input, select, textarea')) field.focus({ preventScroll: true });
    });
}

function submit() {
    form.post(route('careers.store'), {
        preserveScroll: 'errors',
        onError: showFirstError,
        onSuccess: () => {
            form.reset();
            form.education = [];
            form.work_history = [];
            form.custom = {};
            form.documents = {};
            form.document_expiry = {};
            resumeName.value = '';
            documentsKey.value += 1;
            prepareForm();
            const resume = document.getElementById('resume');
            if (resume) resume.value = '';
        },
    });
}

// aria-invalid / aria-describedby for a built-in field; its error is shown in <p :id="`${key}-error`">.
const invalid = (key, id = key) => (form.errors[key] ? { 'aria-invalid': true, 'aria-describedby': `${id}-error` } : {});

const inputClass = 'ui-field';
const labelClass = 'ui-label';
const errorClass = 'ui-field-error';
const sectionClass = 'ui-surface p-5 sm:p-7';
// Sections are numbered in the order they show, since some are left out per position.
const headingClass =
    'mb-5 flex items-center gap-3 border-b border-ui-line pb-3 text-lg font-bold text-ui-ink [counter-increment:step] before:grid before:size-8 before:shrink-0 before:place-items-center before:rounded-full before:bg-brand-50 before:text-sm before:font-extrabold before:text-brand-700 before:content-[counter(step,persian)]';
const rowClass = 'rounded-ui border border-ui-line bg-ui-canvas/50 p-4';
const rowHeaderClass = 'mb-3 flex items-center justify-between gap-3 text-sm font-semibold text-ui-ink';
const removeClass = 'inline-flex items-center gap-1 rounded-ui px-2 py-1 text-sm text-rose-700 hover:bg-rose-50';
const addClass = 'mt-4 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-ui border border-dashed border-brand-300 text-sm font-semibold text-brand-700 hover:bg-brand-50';
</script>


<template>
    <Head title="همکاری با ما" />

    <PublicLayout>
        <div class="mx-auto max-w-3xl space-y-5">
            <header class="relative overflow-hidden rounded-ui border border-ui-line bg-brand-50 px-5 py-7 sm:px-8 sm:py-10">
                <span class="pointer-events-none absolute -end-14 -top-24 size-72 rounded-full border-[28px] border-brand-100 opacity-60" aria-hidden="true" />
                <div class="relative">
                    <span class="mb-4 grid size-11 place-items-center rounded-ui bg-brand-600 text-brand-contrast">
                        <PanelIcon name="users" class="size-6" />
                    </span>
                    <h1 class="text-3xl font-extrabold text-ui-ink sm:text-4xl">همکاری با ما</h1>
                    <p class="mt-3 max-w-md text-sm leading-7 text-ui-muted">
                        موقعیت شغلی مورد نظرتان را انتخاب کنید و فرم را پر کنید. همکاران ما پس از بررسی با شما تماس می‌گیرند.
                    </p>
                </div>
            </header>

            <UiNotice v-if="status" tone="success">{{ status }}</UiNotice>

            <UiNotice v-if="!positions.length">در حال حاضر موقعیت شغلی خالی نداریم.</UiNotice>

            <form v-else class="public-application-form space-y-5 [counter-reset:step]" novalidate @submit.prevent="submit">
                <!-- Left empty by people; see CareersController::HONEYPOT. -->
                <div class="sr-only" aria-hidden="true">
                    <label :for="honeypot">وب‌سایت</label>
                    <input :id="honeypot" v-model="form[honeypot]" type="text" tabindex="-1" autocomplete="off" />
                </div>

                <section :class="sectionClass">
                    <h2 id="job_position_id-heading" :class="headingClass">موقعیت شغلی</h2>
                    <div
                        id="job_position_id"
                        role="radiogroup"
                        aria-labelledby="job_position_id-heading"
                        v-bind="invalid('job_position_id')"
                        class="grid gap-3 sm:grid-cols-2"
                    >
                        <label
                            v-for="position in positions"
                            :key="position.id"
                            class="relative flex cursor-pointer gap-3 rounded-ui border p-4 transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ui-field"
                            :class="Number(form.job_position_id) === position.id ? 'border-brand-600 bg-brand-50' : 'border-ui-line hover:border-brand-300 hover:bg-ui-canvas'"
                        >
                            <input v-model="form.job_position_id" type="radio" name="job_position_id" :value="position.id" class="sr-only" />
                            <span
                                class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border"
                                :class="Number(form.job_position_id) === position.id ? 'border-brand-600 bg-brand-600 text-brand-contrast' : 'border-ui-field'"
                                aria-hidden="true"
                            >
                                <PanelIcon v-if="Number(form.job_position_id) === position.id" name="check" class="size-3.5" />
                            </span>
                            <span class="min-w-0">
                                <span class="block font-bold text-ui-ink">{{ position.title }}</span>
                                <span v-if="position.description" class="mt-1 block whitespace-pre-line text-sm leading-6 text-ui-muted">{{ position.description }}</span>
                            </span>
                        </label>
                    </div>
                    <p v-if="form.errors.job_position_id" id="job_position_id-error" :class="errorClass">{{ form.errors.job_position_id }}</p>
                </section>

                <UiNotice v-if="!selectedPosition">برای دیدن فرم، اول موقعیت شغلی را انتخاب کنید؛ پرسش‌های فرم برای هر موقعیت فرق دارد.</UiNotice>

                <template v-else>
                    <section :class="sectionClass">
                        <h2 :class="headingClass">اطلاعات فردی</h2>
                        <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                            <div>
                                <label for="first_name" :class="labelClass">نام</label>
                                <input id="first_name" v-model="form.first_name" v-bind="invalid('first_name')" type="text" maxlength="50" autocomplete="given-name" :class="inputClass" />
                                <p v-if="form.errors.first_name" id="first_name-error" :class="errorClass">{{ form.errors.first_name }}</p>
                            </div>
                            <div>
                                <label for="last_name" :class="labelClass">نام خانوادگی</label>
                                <input id="last_name" v-model="form.last_name" v-bind="invalid('last_name')" type="text" maxlength="50" autocomplete="family-name" :class="inputClass" />
                                <p v-if="form.errors.last_name" id="last_name-error" :class="errorClass">{{ form.errors.last_name }}</p>
                            </div>
                            <div v-if="asks('father_name')">
                                <label for="father_name" :class="labelClass">نام پدر{{ optional('father_name') }}</label>
                                <input id="father_name" v-model="form.father_name" v-bind="invalid('father_name')" type="text" maxlength="50" :class="inputClass" />
                                <p v-if="form.errors.father_name" id="father_name-error" :class="errorClass">{{ form.errors.father_name }}</p>
                            </div>
                            <div>
                                <label for="gender" :class="labelClass">جنسیت</label>
                                <select id="gender" v-model="form.gender" v-bind="invalid('gender')" :class="inputClass">
                                    <option value="" disabled>انتخاب کنید</option>
                                    <option v-for="option in options.genders" :key="option.value" :value="option.value">{{ option.label }}</option>
                                </select>
                                <p v-if="form.errors.gender" id="gender-error" :class="errorClass">{{ form.errors.gender }}</p>
                            </div>
                            <div>
                                <label for="nationality" :class="labelClass">ملیت</label>
                                <select id="nationality" v-model="form.nationality" v-bind="invalid('nationality')" :class="inputClass">
                                    <option v-for="option in options.nationalities" :key="option.value" :value="option.value">{{ option.label }}</option>
                                </select>
                                <p v-if="form.errors.nationality" id="nationality-error" :class="errorClass">{{ form.errors.nationality }}</p>
                            </div>
                            <div>
                                <label for="national_code" :class="labelClass">{{ isIranian ? 'کد ملی' : 'کد اتباع' }}</label>
                                <input
                                    id="national_code"
                                    v-model="form.national_code"
                                    v-bind="invalid('national_code')"
                                    type="text"
                                    inputmode="numeric"
                                    dir="ltr"
                                    :maxlength="isIranian ? 10 : 12"
                                    :class="inputClass"
                                />
                                <p v-if="form.errors.national_code" id="national_code-error" :class="errorClass">{{ form.errors.national_code }}</p>
                            </div>
                            <div v-if="asks('birth_date')">
                                <label for="birth_date" :class="labelClass">تاریخ تولد{{ optional('birth_date') }}</label>
                                <JalaliDateInput
                                    id="birth_date"
                                    v-model="form.birth_date"
                                    v-bind="invalid('birth_date')"
                                    :min-year="limits.birthYears[0]"
                                    :max-year="limits.birthYears[1]"
                                    :input-class="inputClass"
                                />
                                <p v-if="form.errors.birth_date" id="birth_date-error" :class="errorClass">{{ form.errors.birth_date }}</p>
                            </div>
                            <div v-if="asksMilitaryStatus && asks('military_status')">
                                <label for="military_status" :class="labelClass">وضعیت نظام وظیفه{{ optional('military_status') }}</label>
                                <select id="military_status" v-model="form.military_status" v-bind="invalid('military_status')" :class="inputClass">
                                    <option value="" disabled>انتخاب کنید</option>
                                    <option v-for="option in options.militaryStatuses" :key="option.value" :value="option.value">{{ option.label }}</option>
                                </select>
                                <p v-if="form.errors.military_status" id="military_status-error" :class="errorClass">{{ form.errors.military_status }}</p>
                            </div>
                            <CustomFieldInput
                                v-for="field in fieldsIn('personal')"
                                :key="field.key"
                                v-model="form.custom[field.key]"
                                :field="field"
                                :error="customError(field)"
                                :input-class="inputClass"
                                :label-class="labelClass"
                                :error-class="errorClass"
                            />
                        </div>
                    </section>

                    <section :class="sectionClass">
                        <h2 :class="headingClass">اطلاعات تماس</h2>
                        <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                            <VerifiedMobileInput
                                v-model="form.mobile"
                                class="sm:col-span-2"
                                :verification="mobileVerification"
                                :send-url="route('careers.mobile.code')"
                                :verify-url="route('careers.mobile.verify')"
                                hint="برای ثبت درخواست، شماره موبایل باید با کد پیامکی تأیید شود."
                                :error="form.errors.mobile"
                                :input-class="inputClass"
                                :label-class="labelClass"
                                :error-class="errorClass"
                                @verified="form.clearErrors('mobile')"
                            />
                            <div v-if="asks('email')">
                                <label for="email" :class="labelClass">ایمیل{{ optional('email') }}</label>
                                <input id="email" v-model="form.email" v-bind="invalid('email')" type="email" dir="ltr" maxlength="100" autocomplete="email" :class="inputClass" />
                                <p v-if="form.errors.email" id="email-error" :class="errorClass">{{ form.errors.email }}</p>
                            </div>
                            <div v-if="asks('phone')">
                                <label for="phone" :class="labelClass">تلفن ثابت{{ optional('phone') }}</label>
                                <input id="phone" v-model="form.phone" v-bind="invalid('phone')" type="tel" dir="ltr" placeholder="02112345678" maxlength="11" :class="inputClass" />
                                <p v-if="form.errors.phone" id="phone-error" :class="errorClass">{{ form.errors.phone }}</p>
                            </div>
                            <div v-if="asks('postal_code')">
                                <label for="postal_code" :class="labelClass">کد پستی{{ optional('postal_code') }}</label>
                                <input id="postal_code" v-model="form.postal_code" v-bind="invalid('postal_code')" type="text" inputmode="numeric" dir="ltr" maxlength="10" autocomplete="postal-code" :class="inputClass" />
                                <p v-if="form.errors.postal_code" id="postal_code-error" :class="errorClass">{{ form.errors.postal_code }}</p>
                            </div>
                            <div v-if="asks('address')" class="sm:col-span-2">
                                <label for="address" :class="labelClass">نشانی{{ optional('address') }}</label>
                                <textarea id="address" v-model="form.address" v-bind="invalid('address')" rows="2" maxlength="300" autocomplete="street-address" :class="[inputClass, 'resize-y']" />
                                <p v-if="form.errors.address" id="address-error" :class="errorClass">{{ form.errors.address }}</p>
                            </div>
                            <CustomFieldInput
                                v-for="field in fieldsIn('contact')"
                                :key="field.key"
                                v-model="form.custom[field.key]"
                                :field="field"
                                :error="customError(field)"
                                :input-class="inputClass"
                                :label-class="labelClass"
                                :error-class="errorClass"
                            />
                        </div>
                    </section>

                    <section v-if="showsSection('education', 'education')" :class="sectionClass">
                        <h2 :class="headingClass">سوابق تحصیلی{{ asks('education') ? optional('education') : '' }}</h2>
                        <template v-if="asks('education')">
                            <p v-if="!requires('education') && !form.education.length" class="text-sm text-ui-muted">اگر مدرک تحصیلی دارید، اضافه کنید.</p>
                            <p v-if="form.errors.education" :class="errorClass">{{ form.errors.education }}</p>
                            <div class="space-y-4">
                                <div v-for="(row, index) in form.education" :key="index" :class="rowClass">
                                    <div :class="rowHeaderClass">
                                        <span>مدرک {{ (index + 1).toLocaleString('fa') }}</span>
                                        <button
                                            v-if="form.education.length > (requires('education') ? 1 : 0)"
                                            type="button"
                                            :class="removeClass"
                                            :aria-label="`حذف مدرک ${index + 1}`"
                                            @click="form.education.splice(index, 1)"
                                        >
                                            <PanelIcon name="close" class="size-4" />
                                            حذف
                                        </button>
                                    </div>
                                    <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                        <div>
                                            <label :for="`education-${index}-level`" :class="labelClass">مقطع</label>
                                            <select :id="`education-${index}-level`" v-model="row.level" v-bind="invalid(`education.${index}.level`, `education-${index}-level`)" :class="inputClass">
                                                <option value="" disabled>انتخاب کنید</option>
                                                <option v-for="option in options.educationLevels" :key="option.value" :value="option.value">{{ option.label }}</option>
                                            </select>
                                            <p v-if="form.errors[`education.${index}.level`]" :id="`education-${index}-level-error`" :class="errorClass">{{ form.errors[`education.${index}.level`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`education-${index}-major`" :class="labelClass">رشته</label>
                                            <input :id="`education-${index}-major`" v-model="row.major" v-bind="invalid(`education.${index}.major`, `education-${index}-major`)" type="text" maxlength="100" :class="inputClass" />
                                            <p v-if="form.errors[`education.${index}.major`]" :id="`education-${index}-major-error`" :class="errorClass">{{ form.errors[`education.${index}.major`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`education-${index}-orientation`" :class="labelClass">گرایش (اختیاری)</label>
                                            <input :id="`education-${index}-orientation`" v-model="row.orientation" v-bind="invalid(`education.${index}.orientation`, `education-${index}-orientation`)" type="text" maxlength="100" :class="inputClass" />
                                            <p v-if="form.errors[`education.${index}.orientation`]" :id="`education-${index}-orientation-error`" :class="errorClass">{{ form.errors[`education.${index}.orientation`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`education-${index}-average`" :class="labelClass">معدل</label>
                                            <input :id="`education-${index}-average`" v-model="row.average" v-bind="invalid(`education.${index}.average`, `education-${index}-average`)" type="text" inputmode="decimal" dir="ltr" placeholder="17.25" :class="inputClass" />
                                            <p v-if="form.errors[`education.${index}.average`]" :id="`education-${index}-average-error`" :class="errorClass">{{ form.errors[`education.${index}.average`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`education-${index}-graduation_date`" :class="labelClass">تاریخ اخذ مدرک</label>
                                            <JalaliDateInput :id="`education-${index}-graduation_date`" v-model="row.graduation_date" v-bind="invalid(`education.${index}.graduation_date`, `education-${index}-graduation_date`)" placeholder="1395/04/31" :input-class="inputClass" />
                                            <p v-if="form.errors[`education.${index}.graduation_date`]" :id="`education-${index}-graduation_date-error`" :class="errorClass">{{ form.errors[`education.${index}.graduation_date`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`education-${index}-rank`" :class="labelClass">رتبه کنکور (اختیاری)</label>
                                            <input :id="`education-${index}-rank`" v-model="row.rank" v-bind="invalid(`education.${index}.rank`, `education-${index}-rank`)" type="text" inputmode="numeric" dir="ltr" :class="inputClass" />
                                            <p v-if="form.errors[`education.${index}.rank`]" :id="`education-${index}-rank-error`" :class="errorClass">{{ form.errors[`education.${index}.rank`] }}</p>
                                        </div>
                                        <template v-if="universityLevels.includes(row.level)">
                                            <div>
                                                <label :for="`education-${index}-university_type`" :class="labelClass">نوع دانشگاه</label>
                                                <select :id="`education-${index}-university_type`" v-model="row.university_type" v-bind="invalid(`education.${index}.university_type`, `education-${index}-university_type`)" :class="inputClass">
                                                    <option value="" disabled>انتخاب کنید</option>
                                                    <option v-for="option in options.universityTypes" :key="option.value" :value="option.value">{{ option.label }}</option>
                                                </select>
                                                <p v-if="form.errors[`education.${index}.university_type`]" :id="`education-${index}-university_type-error`" :class="errorClass">{{ form.errors[`education.${index}.university_type`] }}</p>
                                            </div>
                                            <div>
                                                <label :for="`education-${index}-university`" :class="labelClass">نام دانشگاه</label>
                                                <input :id="`education-${index}-university`" v-model="row.university" v-bind="invalid(`education.${index}.university`, `education-${index}-university`)" type="text" maxlength="150" :class="inputClass" />
                                                <p v-if="form.errors[`education.${index}.university`]" :id="`education-${index}-university-error`" :class="errorClass">{{ form.errors[`education.${index}.university`] }}</p>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                            <button v-if="form.education.length < limits.educationRows" type="button" :class="addClass" @click="form.education.push(emptyEducation())">
                                <PanelIcon name="plus" class="size-4" />
                                افزودن مدرک{{ form.education.length ? ' دیگر' : '' }}
                            </button>
                        </template>
                        <div v-if="fieldsIn('education').length" class="mt-5 grid gap-x-5 gap-y-4 sm:grid-cols-2">
                            <CustomFieldInput
                                v-for="field in fieldsIn('education')"
                                :key="field.key"
                                v-model="form.custom[field.key]"
                                :field="field"
                                :error="customError(field)"
                                :input-class="inputClass"
                                :label-class="labelClass"
                                :error-class="errorClass"
                            />
                        </div>
                    </section>

                    <section v-if="showsSection('work_history', 'work')" :class="sectionClass">
                        <h2 :class="headingClass">سوابق کاری{{ asks('work_history') ? optional('work_history') : '' }}</h2>
                        <template v-if="asks('work_history')">
                            <p v-if="!form.work_history.length" class="text-sm text-ui-muted">اگر سابقه‌ی کار دارید، اضافه کنید.</p>
                            <p v-if="form.errors.work_history" :class="errorClass">{{ form.errors.work_history }}</p>
                            <div class="space-y-4">
                                <div v-for="(row, index) in form.work_history" :key="index" :class="rowClass">
                                    <div :class="rowHeaderClass">
                                        <span>سابقه‌ی {{ (index + 1).toLocaleString('fa') }}</span>
                                        <button
                                            v-if="form.work_history.length > (requires('work_history') ? 1 : 0)"
                                            type="button"
                                            :class="removeClass"
                                            :aria-label="`حذف سابقه‌ی ${index + 1}`"
                                            @click="form.work_history.splice(index, 1)"
                                        >
                                            <PanelIcon name="close" class="size-4" />
                                            حذف
                                        </button>
                                    </div>
                                    <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                        <div>
                                            <label :for="`work-${index}-company_name`" :class="labelClass">محل کار</label>
                                            <input :id="`work-${index}-company_name`" v-model="row.company_name" v-bind="invalid(`work_history.${index}.company_name`, `work-${index}-company_name`)" type="text" maxlength="150" :class="inputClass" />
                                            <p v-if="form.errors[`work_history.${index}.company_name`]" :id="`work-${index}-company_name-error`" :class="errorClass">{{ form.errors[`work_history.${index}.company_name`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`work-${index}-job_position`" :class="labelClass">سمت</label>
                                            <input :id="`work-${index}-job_position`" v-model="row.job_position" v-bind="invalid(`work_history.${index}.job_position`, `work-${index}-job_position`)" type="text" maxlength="150" :class="inputClass" />
                                            <p v-if="form.errors[`work_history.${index}.job_position`]" :id="`work-${index}-job_position-error`" :class="errorClass">{{ form.errors[`work_history.${index}.job_position`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`work-${index}-start_date`" :class="labelClass">تاریخ شروع همکاری</label>
                                            <JalaliDateInput :id="`work-${index}-start_date`" v-model="row.start_date" v-bind="invalid(`work_history.${index}.start_date`, `work-${index}-start_date`)" placeholder="1398/07/01" :input-class="inputClass" />
                                            <p v-if="form.errors[`work_history.${index}.start_date`]" :id="`work-${index}-start_date-error`" :class="errorClass">{{ form.errors[`work_history.${index}.start_date`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`work-${index}-end_date`" :class="labelClass">تاریخ پایان همکاری</label>
                                            <JalaliDateInput :id="`work-${index}-end_date`" v-model="row.end_date" v-bind="invalid(`work_history.${index}.end_date`, `work-${index}-end_date`)" placeholder="1402/06/31" :input-class="inputClass" />
                                            <p v-if="form.errors[`work_history.${index}.end_date`]" :id="`work-${index}-end_date-error`" :class="errorClass">{{ form.errors[`work_history.${index}.end_date`] }}</p>
                                            <p v-else class="mt-1.5 text-xs text-ui-muted">اگر هنوز آنجا کار می‌کنید، خالی بگذارید.</p>
                                        </div>
                                        <div>
                                            <label :for="`work-${index}-company_phone`" :class="labelClass">تلفن محل کار (اختیاری)</label>
                                            <input :id="`work-${index}-company_phone`" v-model="row.company_phone" v-bind="invalid(`work_history.${index}.company_phone`, `work-${index}-company_phone`)" type="tel" dir="ltr" maxlength="20" :class="inputClass" />
                                            <p v-if="form.errors[`work_history.${index}.company_phone`]" :id="`work-${index}-company_phone-error`" :class="errorClass">{{ form.errors[`work_history.${index}.company_phone`] }}</p>
                                        </div>
                                        <div>
                                            <label :for="`work-${index}-termination_reason`" :class="labelClass">علت پایان همکاری (اختیاری)</label>
                                            <input :id="`work-${index}-termination_reason`" v-model="row.termination_reason" v-bind="invalid(`work_history.${index}.termination_reason`, `work-${index}-termination_reason`)" type="text" maxlength="300" :class="inputClass" />
                                            <p v-if="form.errors[`work_history.${index}.termination_reason`]" :id="`work-${index}-termination_reason-error`" :class="errorClass">{{ form.errors[`work_history.${index}.termination_reason`] }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button v-if="form.work_history.length < limits.workRows" type="button" :class="addClass" @click="form.work_history.push(emptyWork())">
                                <PanelIcon name="plus" class="size-4" />
                                افزودن سابقه‌ی کاری
                            </button>
                        </template>
                        <div v-if="fieldsIn('work').length" class="mt-5 grid gap-x-5 gap-y-4 sm:grid-cols-2">
                            <CustomFieldInput
                                v-for="field in fieldsIn('work')"
                                :key="field.key"
                                v-model="form.custom[field.key]"
                                :field="field"
                                :error="customError(field)"
                                :input-class="inputClass"
                                :label-class="labelClass"
                                :error-class="errorClass"
                            />
                        </div>
                    </section>

                    <section v-if="showsSection('resume', 'resume')" :class="sectionClass">
                        <h2 :class="headingClass">{{ asks('resume') ? 'رزومه' : 'سایر اطلاعات' }}</h2>
                        <div v-if="asks('resume')">
                            <span :class="labelClass">فایل رزومه{{ optional('resume') }}</span>
                            <label
                                for="resume"
                                class="mt-1.5 flex cursor-pointer flex-col items-center justify-center gap-1 rounded-md border border-dashed px-4 py-6 text-center transition-colors hover:bg-brand-50 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ui-field"
                                :class="form.errors.resume ? 'border-rose-600' : 'border-brand-300'"
                            >
                                <input id="resume" type="file" accept="application/pdf,.pdf" class="sr-only" v-bind="invalid('resume')" @change="onResumePicked" />
                                <PanelIcon name="paperclip" class="size-6 text-brand-700" />
                                <span v-if="resumeName" class="max-w-full truncate font-semibold text-ui-ink" dir="auto">{{ resumeName }}</span>
                                <span v-else class="font-semibold text-brand-700">انتخاب فایل PDF</span>
                                <span class="text-xs text-ui-muted">{{ resumeName ? 'برای تغییر فایل کلیک کنید' : `حداکثر ${limits.resumeMegabytes.toLocaleString('fa')} مگابایت` }}</span>
                            </label>
                            <p v-if="form.errors.resume" id="resume-error" :class="errorClass">{{ form.errors.resume }}</p>
                        </div>
                        <div v-if="fieldsIn('resume').length" class="mt-5 grid gap-x-5 gap-y-4 sm:grid-cols-2">
                            <CustomFieldInput
                                v-for="field in fieldsIn('resume')"
                                :key="field.key"
                                v-model="form.custom[field.key]"
                                :field="field"
                                :error="customError(field)"
                                :input-class="inputClass"
                                :label-class="labelClass"
                                :error-class="errorClass"
                            />
                        </div>
                    </section>

                    <section v-if="currentDocuments.length" :class="sectionClass">
                        <h2 :class="headingClass">مدارک</h2>
                        <p class="-mt-2 mb-4 text-sm text-ui-muted">اگر درخواستتان را قبلاً فرستاده‌اید، مدارکی را که فرستاده‌اید لازم نیست دوباره بفرستید.</p>
                        <DocumentUploads
                            :key="documentsKey"
                            v-model:files="form.documents"
                            v-model:expiry="form.document_expiry"
                            :fields="currentDocuments"
                            :errors="form.errors"
                            :input-class="inputClass"
                            :label-class="labelClass"
                            :error-class="errorClass"
                        />
                    </section>

                    <div class="ui-surface flex flex-wrap items-center gap-3 p-4 sm:p-5">
                        <UiButton type="submit" :disabled="form.processing" class="w-full sm:w-auto">
                            {{ form.processing ? 'در حال ارسال…' : 'ثبت درخواست' }}
                        </UiButton>
                        <span v-if="form.progress" class="text-sm text-ui-muted">{{ form.progress.percentage.toLocaleString('fa') }}٪</span>
                        <p v-if="form.hasErrors" class="text-sm text-rose-700" role="alert">لطفاً خطاهای فرم را برطرف کنید.</p>
                    </div>
                </template>
            </form>
        </div>
    </PublicLayout>
</template>
