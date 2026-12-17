@php
    $activities = $getActivities();
    $kinds = $getKinds();
    $id = $getId();
    $isDisabled = $isDisabled();
    $offered = collect($kinds)->map(fn (string $label, string $kind): array => collect($activities)->filter(fn (array $activity): bool => in_array($kind, $activity['kinds'], true))->pluck('value')->values()->all());
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:key="{{ $getLivewireKey() }}.{{ md5(serialize([$offered->all(), $isDisabled])) }}"
        x-data="{
            state: $wire.{{ $applyStateBindingModifiers('$entangle('.\Illuminate\Support\Js::from($getStatePath()).')') }},
            offered: @js($offered),
            granted(kind) {
                return this.offered[kind].filter(activity => (this.state?.[kind] ?? []).includes(activity)).length
            },
            has(kind, activity) {
                return (this.state?.[kind] ?? []).includes(activity)
            },
            set(kind, activities, checked) {
                const others = (this.state?.[kind] ?? []).filter(activity => ! activities.includes(activity))
                this.state = { ...this.state, [kind]: checked ? [...others, ...activities] : others }
            },
        }"
        role="group"
        aria-labelledby="{{ $id }}-label"
        class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10"
    >
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600 dark:bg-white/5 dark:text-gray-300">
                <tr>
                    <th scope="col" class="px-3 sm:px-4 py-2.5 text-start font-medium">فعالیت</th>
                    @foreach ($kinds as $label)
                        <th scope="col" class="w-16 px-1 py-2.5 sm:w-24 sm:px-2 text-center font-medium">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                <tr class="bg-gray-50/60 dark:bg-white/[0.03]">
                    <th scope="row" class="px-3 sm:px-4 py-2.5 text-start font-medium text-gray-700 dark:text-gray-200">همهٔ فعالیت‌ها</th>
                    @foreach ($kinds as $kind => $label)
                        <td class="p-0">
                            <label class="flex min-h-11 cursor-pointer items-center justify-center has-disabled:cursor-default">
                                <x-filament::input.checkbox
                                    :disabled="$isDisabled"
                                    :aria-label="'همهٔ فعالیت‌ها در '.$label"
                                    x-bind:checked="granted('{{ $kind }}') === offered['{{ $kind }}'].length"
                                    x-effect="$el.indeterminate = granted('{{ $kind }}') > 0 && granted('{{ $kind }}') < offered['{{ $kind }}'].length"
                                    x-on:change="set('{{ $kind }}', offered['{{ $kind }}'], $el.checked)"
                                />
                            </label>
                        </td>
                    @endforeach
                </tr>
                @foreach ($activities as $activity)
                    <tr>
                        <th scope="row" class="px-3 sm:px-4 py-2 text-start font-normal">
                            <span class="block font-medium text-gray-950 dark:text-white">{{ $activity['label'] }}</span>
                            <span class="block text-xs leading-5 text-gray-500 dark:text-gray-400">{{ $activity['description'] }}</span>
                        </th>
                        @foreach ($kinds as $kind => $label)
                            <td class="p-0 text-center">
                                @if (in_array($kind, $activity['kinds'], true))
                                    <label class="flex min-h-11 cursor-pointer items-center justify-center has-disabled:cursor-default">
                                        <x-filament::input.checkbox
                                            :disabled="$isDisabled"
                                            :aria-label="$activity['label'].' در '.$label"
                                            x-bind:checked="has('{{ $kind }}', '{{ $activity['value'] }}')"
                                            x-on:change="set('{{ $kind }}', ['{{ $activity['value'] }}'], $el.checked)"
                                        />
                                    </label>
                                @else
                                    <span class="text-gray-300 dark:text-gray-600" title="{{ $label }} این فعالیت را ندارد">—</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-dynamic-component>
