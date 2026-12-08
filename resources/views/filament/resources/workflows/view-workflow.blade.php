<x-filament-panels::page>
    @php
        $workflow = $this->getRecord();
        $chart = $this->chart();
        $steps = $chart['steps'];
    @endphp

    <x-filament::section heading="خلاصهٔ فرایند" compact>
        <x-slot name="afterHeader">
            <x-filament::badge :color="$workflow->is_active ? 'success' : 'gray'">
                {{ $workflow->is_active ? 'فعال' : 'غیرفعال' }}
            </x-filament::badge>
        </x-slot>

        <div class="@container space-y-3">
            <dl class="grid grid-cols-2 gap-2 @lg:grid-cols-3">
                <div class="col-span-2 min-w-0 rounded-lg bg-gray-50 px-3 py-2.5 @lg:col-span-1 dark:bg-white/5">
                    <dt class="text-xs text-gray-600 dark:text-gray-400">موضوع فرایند</dt>
                    <dd class="mt-1 text-base font-semibold wrap-break-word text-gray-950 dark:text-white">{{ $chart['subjectLabel'] }}</dd>
                </div>
                <div class="min-w-0 rounded-lg bg-gray-50 px-3 py-2.5 dark:bg-white/5">
                    <dt class="text-xs text-gray-600 dark:text-gray-400">تعداد مرحله‌ها</dt>
                    <dd class="mt-1 text-base font-semibold text-gray-950 tabular-nums dark:text-white">{{ count($steps) }}</dd>
                </div>
                <div class="min-w-0 rounded-lg bg-gray-50 px-3 py-2.5 dark:bg-white/5">
                    <dt class="text-xs text-gray-600 dark:text-gray-400">پرونده‌های در جریان</dt>
                    <dd class="mt-1 text-base font-semibold text-gray-950 tabular-nums dark:text-white">{{ collect($steps)->sum('openCases') }}</dd>
                </div>
            </dl>

            @if (filled($workflow->description))
                <p class="border-t border-gray-200 pt-3 text-sm text-gray-600 dark:border-white/10 dark:text-gray-300">{{ $workflow->description }}</p>
            @endif
        </div>
    </x-filament::section>

    <x-filament::section heading="نمودار فرایند">
        @include('filament.workflow.flowchart', ['chart' => $chart])
    </x-filament::section>
</x-filament-panels::page>
