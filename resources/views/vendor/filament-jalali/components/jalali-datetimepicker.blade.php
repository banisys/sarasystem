{{-- The package's view with a typeable text field (ADR 0233); compare it after upgrading ariaieboy/filament-jalali. --}}
@php
    $fieldWrapperView = $getFieldWrapperView();
    $datalistOptions = $getDatalistOptions();
    $disabledDates = $getDisabledDates();
    $extraAlpineAttributes = $getExtraAlpineAttributes();
    $extraAttributeBag = $getExtraAttributeBag();
    $extraInputAttributeBag = $getExtraInputAttributeBag();
    $hasTime = $hasTime();
    $id = $getId();
    $isDisabled = $isDisabled();
    $isAutofocused = $isAutofocused();
    $isPrefixInline = $isPrefixInline();
    $isSuffixInline = $isSuffixInline();
    $maxDate = $getMaxDate();
    $minDate = $getMinDate();
    $prefixActions = $getPrefixActions();
    $prefixIcon = $getPrefixIcon();
    $prefixIconColor = $getPrefixIconColor();
    $prefixLabel = $getPrefixLabel();
    $suffixActions = $getSuffixActions();
    $suffixIcon = $getSuffixIcon();
    $suffixIconColor = $getSuffixIconColor();
    $suffixLabel = $getSuffixLabel();
    $statePath = $getStatePath();
    $placeholder = $getPlaceholder();
    $isReadOnly = $isReadOnly();
    $isRequired = $isRequired();
    $isConcealed = $isConcealed();
    $step = $getStep();
    $type = $getType();
    $livewireKey = $getLivewireKey();
    $months = trans('filament-jalali::months');
    $dayLabels = trans('filament-jalali::days.long');
    $dayShortLabels = trans('filament-jalali::days.short');
    $displayFormat = $hasTime && ! $hasSeconds() ? str_replace(':s', '', $getDisplayFormat()) : $getDisplayFormat();
    $displayFormat = convert_date_format($displayFormat)->to('day.js');
    $isEditable = ! ($isDisabled || $isReadOnly);
@endphp

<x-dynamic-component
        :component="$fieldWrapperView"
        :field="$field"
        :inline-label-vertical-alignment="\Filament\Support\Enums\VerticalAlignment::Center"
>
    <x-filament::input.wrapper
            :disabled="$isDisabled"
            :inline-prefix="$isPrefixInline"
            :inline-suffix="$isSuffixInline"
            :prefix="$prefixLabel"
            :prefix-actions="$prefixActions"
            :prefix-icon="$prefixIcon"
            :prefix-icon-color="$prefixIconColor"
            :suffix="$suffixLabel"
            :suffix-actions="$suffixActions"
            :suffix-icon="$suffixIcon"
            :suffix-icon-color="$suffixIconColor"
            :valid="! $errors->has($statePath)"
            :attributes="\Filament\Support\prepare_inherited_attributes($extraAttributeBag)->class(['fi-fo-date-time-picker'])"
    >

        <div
                x-load
                x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('jalali-datetime-picker',package: "ariaieboy/jalali") }}"
                x-data="jalaliDateTimePickerFormComponent({
                            displayFormat:
                                '{{ $displayFormat }}',
                            firstDayOfWeek: {{ $getFirstDayOfWeek() }},
                            isAutofocused: @js($isAutofocused),
                            locale: @js($getLocale()),
                            shouldCloseOnDateSelection: @js($shouldCloseOnDateSelection()),
                            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
                            months:@js($months),
                            dayLabel:@js($dayLabels),
                            dayShortLabel:@js($dayShortLabels)
                        })"
                wire:ignore
                wire:key="{{ $livewireKey }}.{{
                    substr(md5(serialize([
                        $disabledDates,
                        $isDisabled,
                        $isReadOnly,
                        $maxDate,
                        $minDate,
                    ])), 0, 64)
                }}"
                x-on:keydown.esc="isOpen() && $event.stopPropagation()"
                x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) $refs.panel.close()"
                {{ $getExtraAlpineAttributeBag() }}
        >
            <input x-ref="maxDate" type="hidden" value="{{ $maxDate }}"/>

            <input x-ref="minDate" type="hidden" value="{{ $minDate }}"/>

            <input
                    x-ref="disabledDates"
                    type="hidden"
                    value="{{ json_encode($disabledDates) }}"
            />

            <div
                    x-ref="button"
                    {{
                        $getExtraTriggerAttributeBag()->class([
                            'fi-fo-date-time-picker-trigger',
                        ])
                    }}
            >
                <input
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        dir="ltr"
                        x-data="saraJalaliTyping({ displayFormat: @js($displayFormat) })"
                        x-model="displayText"
                        @if ($isEditable)
                            x-on:click="openPanel()"
                            x-on:input="typed($event)"
                            x-on:focusout="commit()"
                            x-on:keydown.enter.prevent.stop="confirm()"
                            x-on:keydown.arrow-up.prevent.stop="moveHighlight(-1, $event.shiftKey)"
                            x-on:keydown.arrow-down.prevent.stop="moveHighlight(1, $event.shiftKey)"
                        @endif
                        @disabled($isDisabled)
                        @readonly($isReadOnly)
                        placeholder="{{ $placeholder ?? ($hasTime ? '----/--/-- --:--' : '----/--/--') }}"
                        wire:key="{{ $livewireKey }}.display-text"
                        @if ($id = $getId()) id="{{ $id }}" @endif
                        @class([
                            'fi-fo-date-time-picker-display-text-input',
                        ])
                />
            </div>

            <div
                    x-ref="panel"
                    x-on:mousedown="if (! $event.target.closest('input, select, button')) $event.preventDefault()"
                    x-cloak
                    popover="manual"
                    x-sara-top-layer
                    x-float.placement.bottom-start.offset.flip.shift.teleport="{ offset: 8, flip: { boundary: [] }, shift: { boundary: [] } }"
                    wire:ignore
                    wire:key="{{ $livewireKey }}.panel"
                    @class([
                        'fi-fo-date-time-picker-panel',
                    ])
            >
                @if ($hasDate())
                    <div class="fi-fo-date-time-picker-panel-header">
                        <select
                                x-model="focusedMonth"
                                class="fi-fo-date-time-picker-month-select"
                        >
                            <template x-for="(month, index) in months">
                                <option
                                        x-bind:value="index"
                                        x-text="month"
                                ></option>
                            </template>
                        </select>

                        <input
                                type="number"
                                inputmode="numeric"
                                x-model.debounce="focusedYear"
                                class="fi-fo-date-time-picker-year-input"
                        />
                        @if($has_today??false)
                            <x-filament::button size="xs" x-on:click="today">
                                {{ trans('filament-jalali::days.today') }}
                            </x-filament::button>
                        @endif
                    </div>

                    <div
                            role="grid"
                            class="fi-fo-date-time-picker-calendar"
                    >
                        <div
                                role="row"
                                class="fi-fo-date-time-picker-calendar-header"
                        >
                            <template
                                    x-for="(day, index) in dayLabels"
                                    x-bind:key="index"
                            >
                                <div
                                        role="columnheader"
                                        x-text="day"
                                        class="fi-fo-date-time-picker-calendar-header-day"
                                ></div>
                            </template>
                        </div>

                        <template
                                x-for="(week, weekIndex) in weeksInFocusedMonth"
                                x-bind:key="weekIndex"
                        >
                            <div
                                    role="row"
                                    class="fi-fo-date-time-picker-calendar-week"
                            >
                                <template
                                        x-for="(day, dayIndex) in week"
                                        x-bind:key="day ?? ('empty-' + dayIndex)"
                                >
                                    <div
                                            role="gridcell"
                                            x-text="day"
                                            x-on:click="day && ! dayIsDisabled(day) && selectDate(day)"
                                            x-on:mouseenter="day && setFocusedDay(day)"
                                            x-bind:aria-selected="day ? dayIsSelected(day) : null"
                                            x-bind:class="{
                                                'fi-fo-date-time-picker-calendar-day': day,
                                                'fi-fo-date-time-picker-calendar-day-today': day && dayIsToday(day),
                                                'fi-focused': day && focusedDate.date() === day,
                                                'fi-selected': day && dayIsSelected(day),
                                                'fi-disabled': day && dayIsDisabled(day),
                                            }"
                                    ></div>
                                </template>
                            </div>
                        </template>
                    </div>
                @endif

                @if ($hasTime)
                    <div class="fi-fo-date-time-picker-time-inputs">
                        <input
                                max="23"
                                min="0"
                                step="{{ $getHoursStep() }}"
                                type="number"
                                inputmode="numeric"
                                x-model.debounce="hour"
                        />

                        <span
                                class="fi-fo-date-time-picker-time-input-separator"
                        >
                                :
                            </span>

                        <input
                                max="59"
                                min="0"
                                step="{{ $getMinutesStep() }}"
                                type="number"
                                inputmode="numeric"
                                x-model.debounce="minute"
                        />

                        @if ($hasSeconds())
                            <span
                                    class="fi-fo-date-time-picker-time-input-separator"
                            >
                                    :
                                </span>

                            <input
                                    max="59"
                                    min="0"
                                    step="{{ $getSecondsStep() }}"
                                    type="number"
                                    inputmode="numeric"
                                    x-model.debounce="second"
                            />
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </x-filament::input.wrapper>

    @if ($datalistOptions)
        <datalist id="{{ $id }}-list">
            @foreach ($datalistOptions as $option)
                <option value="{{ $option }}"/>
            @endforeach
        </datalist>
    @endif
</x-dynamic-component>
