{{-- A class's score book (ADR 0234): period and subject beside the roster; data from ClassScoreBook. --}}
@php
    $total = $learners->count();
    $editable = $refusal === null;
    $isOpen = $period?->isOpenForTeachers();
    $scoreFields = $continuous
        ? ['continuous_score' => 'نمرهٔ مستمر', 'score' => 'نمرهٔ پایانی']
        : ['score' => 'نمرهٔ'];
    $grid = $continuous
        ? 'md:grid-cols-[2rem_minmax(0,1fr)_6.5rem_6.5rem_4.5rem_minmax(0,1.1fr)]'
        : 'md:grid-cols-[2rem_minmax(0,1fr)_11rem_minmax(0,1.3fr)]';
    $compactGrid = match (true) {
        $continuous => 'grid-cols-[minmax(0,1fr)_minmax(0,1fr)_4rem]',
        $numeric => 'grid-cols-[7rem_minmax(0,1fr)]',
        default => 'grid-cols-[10rem_minmax(0,1fr)]',
    };
@endphp

@if ($period === null)
    <x-filament::empty-state
        icon="heroicon-o-calendar-days"
        heading="دورهٔ نمره‌دهی تعریف نشده است"
        description="برای ثبت نمره، ابتدا باید در «دوره‌های نمره‌دهی» برای ترم این کلاس دوره تعریف شود."
    />
@else
    <div
        x-data="{
            numeric: @js($numeric),
            max: @js($maxScore),
            editable: @js($editable),
            fields: @js($numeric ? array_keys($scoreFields) : []),
            weights: @js($continuous ? ['continuous_score' => (float) $period->continuous_weight, 'score' => (float) $period->final_weight] : ['score' => 1.0]),
            discardQuestion: 'تغییرات ذخیره‌نشده از بین می‌رود. ادامه می‌دهید؟',
            latin(value) {
                return String(value ?? '').trim()
                    .replace(/[۰-۹]/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
                    .replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit))
                    .replace(/[٫\/,،]/g, '.')
            },
            invalid(id, field) {
                const score = this.latin($wire.rows[id]?.[field])
                return score !== '' && (! /^\d+(\.\d{1,2})?$/.test(score) || Number(score) > this.max)
            },
            result(id) {
                const scores = this.fields.map((field) => this.latin($wire.rows[id]?.[field]))
                if (scores.includes('') || this.fields.some((field) => this.invalid(id, field))) return null
                const total = this.fields.reduce((sum, field) => sum + this.weights[field], 0)
                const sum = this.fields.reduce((sum, field, index) => sum + Number(scores[index]) * this.weights[field], 0)
                return Number((sum / total + 1e-9).toFixed(2))
            },
            changed(id) {
                const row = $wire.rows[id], loaded = $wire.loadedRows[id]
                if (! row || ! loaded) return false
                const scoreChanged = (field) => {
                    const score = this.latin(row[field])
                    return score === '' || loaded[field] === '' ? score !== loaded[field] : Number(score) !== Number(loaded[field])
                }
                return this.fields.some(scoreChanged)
                    || (row.level ?? '') !== loaded.level
                    || (row.note ?? '').trim() !== loaded.note
            },
            get changes() { return Object.keys($wire.rows).filter((id) => this.changed(id)).length },
            get entered() {
                return Object.keys($wire.rows).filter((id) => this.numeric ? this.result(id) !== null : $wire.rows[id].level).length
            },
            get average() {
                const scores = Object.keys($wire.rows).map((id) => this.result(id)).filter((score) => score !== null)
                return scores.length ? Number((scores.reduce((sum, score) => sum + score, 0) / scores.length).toFixed(2)) : '—'
            },
            mayLeave() { return this.changes === 0 || confirm(this.discardQuestion) },
            openPage(period, subject) {
                if (! this.mayLeave()) return false
                $wire.open(Number(period), Number(subject))
                return true
            },
            move(event, step) {
                const inputs = [...this.$root.querySelectorAll(`[data-score-column=${event.target.dataset.scoreColumn}]`)]
                const next = inputs[inputs.indexOf(event.target) + step]
                next?.focus()
                next?.select()
            },
            save() {
                for (const id of Object.keys($wire.rows)) {
                    const wrong = this.fields.find((field) => this.invalid(id, field))
                    if (wrong) return document.getElementById(`${wrong}-${id}`)?.focus()
                }
                if (this.changes) $wire.save()
            },
        }"
        x-on:beforeunload.window="if (changes) $event.preventDefault()"
        x-on:livewire:navigate.document="if (! mayLeave()) $event.preventDefault()"
        class="grid items-start gap-4 text-sm lg:grid-cols-[16rem_minmax(0,1fr)]"
    >
        <aside class="grid min-w-0 gap-4 lg:sticky lg:top-20">
            <x-filament::section compact>
                <div class="grid gap-2">
                    <label for="score-period" class="font-semibold text-gray-950 dark:text-white">دورهٔ نمره‌دهی</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select
                            id="score-period"
                            x-on:change="if (! openPage($event.target.value, {{ $subject['id'] }})) $event.target.value = '{{ $period->id }}'"
                        >
                            @foreach ($periods as $item)
                                <option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->title }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                    <div class="flex flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-400">
                        <x-filament::badge :color="$period->is_published ? 'info' : ($isOpen ? 'success' : 'gray')">
                            {{ $period->is_published ? 'کارنامه منتشر شده' : ($isOpen ? 'باز برای ثبت نمره' : 'مهلت تمام شده') }}
                        </x-filament::badge>
                        @if ($isOpen && $period->entry_closes_on)
                            <span>تا {{ \Ariaieboy\Jalali\CalendarUtils::strftime('Y/m/d', $period->entry_closes_on->toMutable()) }}</span>
                        @endif
                    </div>
                </div>
            </x-filament::section>

            <nav aria-labelledby="score-subjects-title" class="min-w-0">
                <h2 id="score-subjects-title" class="mb-2 px-1 font-semibold text-gray-950 dark:text-white">درس‌ها</h2>
                <ul class="flex gap-1.5 overflow-x-auto p-1 lg:max-h-[calc(100dvh-20rem)] lg:flex-col lg:overflow-y-auto">
                    @foreach ($subjects as $item)
                        @php
                            $current = $item['id'] === $subject['id'];
                            $entered = $enteredCounts->get($item['id'], 0);
                        @endphp
                        <li wire:key="subject-{{ $item['id'] }}" class="shrink-0">
                            <button
                                type="button"
                                x-on:click="openPage({{ $period->id }}, {{ $item['id'] }})"
                                @disabled($current)
                                @if ($current) aria-current="true" @endif
                                @class([
                                    'flex min-h-10 w-full items-center justify-between gap-3 rounded-md px-3 py-2 text-start outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                    'bg-primary-50 font-semibold text-primary-700 ring-1 ring-primary-500/30 dark:bg-primary-400/10 dark:text-primary-300' => $current,
                                    'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/5' => ! $current,
                                ])
                            >
                                <span class="min-w-0 wrap-anywhere">{{ $item['title'] }}</span>
                                <span class="inline-flex shrink-0 items-center gap-1 text-xs tabular-nums" title="نمره‌های ثبت‌شده">
                                    @if ($total > 0 && $entered >= $total)
                                        <x-filament::icon icon="heroicon-m-check-circle" class="size-4 text-success-600 dark:text-success-400" />
                                    @endif
                                    <span class="sr-only">ثبت‌شده:</span>
                                    {{ $entered }} از {{ $total }}
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </aside>

        <form
            novalidate
            x-on:submit.prevent="save()"
            wire:key="roster-{{ $period->id }}-{{ $subject['id'] }}"
            wire:loading.class="opacity-60"
            wire:target="open"
            aria-labelledby="score-roster-title"
            class="fi-section min-w-0 rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
        >
            <header class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-3">
                <h2 id="score-roster-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ $subject['title'] }}</h2>
                @if ($total > 0)
                    <dl class="flex flex-wrap gap-x-5 gap-y-1 text-gray-600 dark:text-gray-400">
                        <div class="flex gap-1.5">
                            <dt>ثبت‌شده:</dt>
                            <dd class="font-semibold text-gray-950 tabular-nums dark:text-white"><span x-text="entered"></span> از {{ $total }}</dd>
                        </div>
                        @if ($numeric)
                            <div class="flex gap-1.5">
                                <dt>میانگین:</dt>
                                <dd class="font-semibold text-gray-950 tabular-nums dark:text-white" x-text="average"></dd>
                            </div>
                        @endif
                    </dl>
                @endif
            </header>

            @if (! $editable || ! $isOpen)
                <p class="flex items-start gap-2 border-t border-gray-200 bg-warning-50 px-4 py-2.5 text-warning-800 dark:border-white/10 dark:bg-warning-400/10 dark:text-warning-300">
                    <x-filament::icon icon="heroicon-m-information-circle" class="mt-0.5 size-4 shrink-0" />
                    <span>
                        @if (! $editable)
                            {{ $refusal }}
                        @elseif ($period->is_published)
                            کارنامهٔ این دوره منتشر شده است؛ اصلاح نمره‌ها بلافاصله در کارنامه دیده می‌شود.
                        @else
                            مهلت ثبت نمره برای مدرس‌ها تمام شده است، ولی شما می‌توانید نمره‌ها را اصلاح کنید.
                        @endif
                    </span>
                </p>
            @endif

            @if ($continuous && $total > 0)
                <p class="border-t border-gray-200 px-4 py-2 text-xs text-gray-600 dark:border-white/10 dark:text-gray-400">
                    نمرهٔ درس: میانگین مستمر با ضریب {{ (float) $period->continuous_weight }} و پایانی با ضریب {{ (float) $period->final_weight }}، پس از ثبت هر دو نمره.
                </p>
            @endif

            @if ($total === 0)
                <p class="border-t border-gray-200 px-4 py-10 text-center text-gray-600 dark:border-white/10 dark:text-gray-400">این کلاس شرکت‌کنندهٔ فعلی ندارد.</p>
            @else
                <div aria-hidden="true" class="hidden gap-4 border-y border-gray-200 bg-gray-50 px-4 py-2 text-xs font-semibold text-gray-600 md:grid {{ $grid }} dark:border-white/10 dark:bg-white/5 dark:text-gray-400">
                    <span>#</span>
                    <span>نام</span>
                    @if ($continuous)
                        <span class="text-center">مستمر از {{ $maxScore }}</span>
                        <span class="text-center">پایانی از {{ $maxScore }}</span>
                        <span class="text-center">نمرهٔ درس</span>
                    @else
                        <span>{{ $numeric ? "نمره از {$maxScore}" : 'ارزشیابی' }}</span>
                    @endif
                    <span>توضیح</span>
                </div>

                <ul class="divide-y divide-gray-100 border-t border-gray-200 md:border-t-0 dark:divide-white/5 dark:border-white/10">
                    @foreach ($learners as $learner)
                        @php
                            $id = $learner->id;
                        @endphp
                        <li
                            wire:key="learner-{{ $id }}"
                            x-bind:class="changed({{ $id }}) && 'bg-primary-50/60 dark:bg-primary-400/5'"
                            class="grid items-start gap-x-3 gap-y-2 px-4 py-3 md:gap-4 md:py-1.5 {{ $compactGrid }} {{ $grid }}"
                        >
                            <span class="hidden py-2 text-xs text-gray-500 tabular-nums md:block dark:text-gray-400">{{ $loop->iteration }}</span>
                            <span class="col-span-full min-w-0 font-semibold wrap-anywhere text-gray-950 md:col-span-1 md:py-2 dark:text-white">{{ $learner->name }}</span>

                            @if ($numeric)
                                @foreach ($scoreFields as $field => $label)
                                    <div class="min-w-0">
                                        @if ($continuous)
                                            <label for="{{ $field }}-{{ $id }}" class="mb-1 block text-xs text-gray-600 md:hidden dark:text-gray-400">{{ $label }}</label>
                                        @endif
                                        <x-filament::input.wrapper
                                            :disabled="! $editable"
                                            :valid="! $errors->has('rows.'.$id.'.'.$field)"
                                            x-bind:class="invalid({{ $id }}, '{{ $field }}') && 'ring-2! ring-danger-600! dark:ring-danger-500!'"
                                        >
                                            <x-filament::input
                                                id="{{ $field }}-{{ $id }}"
                                                type="text"
                                                inputmode="decimal"
                                                autocomplete="off"
                                                dir="ltr"
                                                class="text-center tabular-nums"
                                                data-score-column="{{ $field }}"
                                                wire:model="rows.{{ $id }}.{{ $field }}"
                                                x-on:focus="$el.select()"
                                                x-on:blur="$wire.rows[{{ $id }}].{{ $field }} = latin($el.value)"
                                                x-on:keydown.enter.prevent="move($event, 1)"
                                                x-on:keydown.down.prevent="move($event, 1)"
                                                x-on:keydown.up.prevent="move($event, -1)"
                                                x-bind:aria-invalid="invalid({{ $id }}, '{{ $field }}')"
                                                aria-label="{{ $label }} {{ $learner->name }} از {{ $maxScore }}"
                                                placeholder="—"
                                                :disabled="! $editable"
                                            />
                                        </x-filament::input.wrapper>
                                        <p x-cloak x-show="invalid({{ $id }}, '{{ $field }}')" class="mt-1 text-xs text-danger-600 dark:text-danger-400">عددی از ۰ تا {{ $maxScore }}، تا دو رقم اعشار</p>
                                        @error("rows.{$id}.{$field}")
                                            <p x-show="! invalid({{ $id }}, '{{ $field }}')" role="alert" class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endforeach
                                @if ($continuous)
                                    <p class="min-w-0 text-center">
                                        <span class="mb-1 block text-xs text-gray-600 md:hidden dark:text-gray-400">نمرهٔ درس</span>
                                        <span class="sr-only max-md:hidden">نمرهٔ درس:</span>
                                        <span x-text="result({{ $id }}) ?? '—'" class="block py-2 font-semibold text-gray-950 tabular-nums dark:text-white"></span>
                                    </p>
                                @endif
                            @else
                                <div class="min-w-0">
                                    <x-filament::input.wrapper :disabled="! $editable" :valid="! $errors->has('rows.'.$id.'.level')">
                                        <x-filament::input.select
                                            id="level-{{ $id }}"
                                            wire:model="rows.{{ $id }}.level"
                                            aria-label="ارزشیابی {{ $learner->name }}"
                                            :disabled="! $editable"
                                        >
                                            <option value="">ثبت نشده</option>
                                            @foreach ($levels as $level)
                                                <option value="{{ $level->value }}">{{ $level->getLabel() }}</option>
                                            @endforeach
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                    @error("rows.{$id}.level")
                                        <p role="alert" class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endif

                            <div @class(['min-w-0', 'max-md:col-span-full' => $continuous])>
                                <x-filament::input.wrapper :disabled="! $editable" :valid="! $errors->has('rows.'.$id.'.note')">
                                    <x-filament::input
                                        type="text"
                                        maxlength="255"
                                        autocomplete="off"
                                        data-score-column="note"
                                        wire:model="rows.{{ $id }}.note"
                                        x-on:keydown.enter.prevent="move($event, 1)"
                                        x-on:keydown.down.prevent="move($event, 1)"
                                        x-on:keydown.up.prevent="move($event, -1)"
                                        aria-label="توضیح برای {{ $learner->name }}"
                                        placeholder="{{ $continuous ? 'توضیح' : 'توضیح (اختیاری)' }}"
                                        :disabled="! $editable"
                                    />
                                </x-filament::input.wrapper>
                                @error("rows.{$id}.note")
                                    <p role="alert" class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                            </div>
                        </li>
                    @endforeach
                </ul>

                @if ($editable)
                    <footer class="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-b-xl border-t border-gray-200 bg-white px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-white/10 dark:bg-gray-900">
                        <p role="status" class="text-gray-600 dark:text-gray-400">
                            <span x-show="changes" x-cloak><span x-text="changes" class="tabular-nums"></span> ردیف تغییر کرده و ذخیره نشده است.</span>
                            <span x-show="! changes" @class(['hidden md:inline' => $numeric, 'hidden' => ! $numeric])>با Enter یا کلیدهای بالا و پایین بین ردیف‌ها جابه‌جا شوید.</span>
                        </p>
                        <div class="ms-auto flex gap-2">
                            <x-filament::button color="gray" x-cloak x-show="changes" x-on:click="if (mayLeave()) $wire.loadRows()">لغو تغییرات</x-filament::button>
                            <x-filament::button type="submit" wire:target="save" x-bind:disabled="! changes">ذخیرهٔ نمره‌ها</x-filament::button>
                        </div>
                    </footer>
                @endif
            @endif
        </form>
    </div>
@endif
