{{-- Terms and grading periods on one chart (ADR 0170); data from TermTimeline. --}}
@php
    $ranges = [['key' => 'all', 'label' => 'همه'], ['key' => '2y', 'label' => '۲ سال اخیر'], ['key' => '1y', 'label' => '۱ سال اخیر']];
    $rows = [...$timeline['terms'], ...$timeline['score_periods']];
@endphp

<div
    wire:key="term-timeline-{{ md5(json_encode($timeline)) }}"
    x-data="{
        chart: null,
        range: 'all',
        failed: false,
        async init() {
            await this.$nextTick();

            if (! this.$refs.plot) {
                return;
            }

            try {
                const { mountTermTimeline } = await import(@js(\Illuminate\Support\Facades\Vite::asset('Modules/Class/resources/js/term-timeline.js')));

                this.chart = mountTermTimeline({
                    axis: this.$refs.axis,
                    plot: this.$refs.plot,
                    tooltip: this.$refs.tooltip,
                }, JSON.parse(this.$refs.plot.dataset.timeline));
            } catch (error) {
                console.error(error);
                this.failed = true;
            }
        },
        choose(key) {
            this.range = key;
            this.chart?.setRange(key);
        },
        destroy() {
            this.chart?.destroy();
        },
    }"
    class="term-timeline space-y-4 text-sm"
>
    <style>
        .term-timeline {
            --tt-score-period: #2563eb;
        }

        .term-timeline .tt-scroll {
            overflow-x: hidden;
            overflow-y: auto;
        }

        .term-timeline .tt-scroll--pannable .tt-svg,
        .term-timeline .tt-scroll--pannable .tt-row {
            cursor: grab;
            touch-action: pan-y pinch-zoom;
            user-select: none;
        }

        .term-timeline .tt-scroll--dragging .tt-svg,
        .term-timeline .tt-scroll--dragging .tt-row {
            cursor: grabbing;
        }

        .term-timeline .tt-svg {
            display: block;
            direction: ltr;
            font-family: inherit;
        }

        .term-timeline .tt-tick {
            font-size: 14px;
            fill: #6b7280;
        }

        .dark .term-timeline .tt-tick {
            fill: #9ca3af;
        }

        .term-timeline .tt-tick--major {
            font-size: 15px;
            font-weight: 600;
            fill: #374151;
        }

        .dark .term-timeline .tt-tick--major {
            fill: #e5e7eb;
        }

        .term-timeline .tt-grid {
            stroke: #e5e7eb;
            stroke-width: 1;
        }

        .dark .term-timeline .tt-grid {
            stroke: rgb(255 255 255 / 0.08);
        }

        .term-timeline .tt-grid--major {
            stroke: #d1d5db;
        }

        .dark .term-timeline .tt-grid--major {
            stroke: rgb(255 255 255 / 0.16);
        }

        .term-timeline .tt-today {
            stroke: #f43f5e;
            stroke-width: 1.5;
            stroke-dasharray: 4 4;
        }

        .term-timeline .tt-today-pill {
            fill: #f43f5e;
        }

        .term-timeline .tt-today-text {
            font-size: 14px;
            fill: #fff;
        }

        .term-timeline .tt-bar {
            transition: opacity 0.15s;
        }

        .term-timeline .tt-bar--active {
            fill: #10b981;
        }

        .term-timeline .tt-bar--inactive {
            fill: #a1a1aa;
        }

        .dark .term-timeline .tt-bar--inactive {
            fill: #52525b;
        }

        .term-timeline .tt-bar--score-period {
            fill: var(--tt-score-period);
        }

        .term-timeline .tt-score-period-dot {
            background-color: var(--tt-score-period);
        }

        .term-timeline .tt-bar--current {
            stroke: #065f46;
            stroke-width: 2;
        }

        .dark .term-timeline .tt-bar--current {
            stroke: #a7f3d0;
        }

        .term-timeline .tt-bar-label {
            font-size: 16px;
            fill: #fff;
        }

        .term-timeline .tt-row {
            cursor: default;
            outline: none;
        }

        .term-timeline .tt-row:hover .tt-bar,
        .term-timeline .tt-row--on .tt-bar {
            opacity: 0.82;
        }

        .term-timeline .tt-row:focus-visible .tt-bar {
            stroke: #0f172a;
            stroke-width: 2;
        }

        .dark .term-timeline .tt-row:focus-visible .tt-bar {
            stroke: #fff;
        }
    </style>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-lg bg-gray-100 p-0.5 dark:bg-white/10" role="group" aria-label="بازه‌ی نمودار">
            <template x-for="option in {{ json_encode($ranges, JSON_UNESCAPED_UNICODE) }}" :key="option.key">
                <button
                    type="button"
                    x-on:click="choose(option.key)"
                    x-text="option.label"
                    class="rounded-md px-2.5 py-1 text-xs font-medium text-gray-600 transition hover:text-gray-900 dark:text-gray-300 dark:hover:text-white"
                    x-bind:class="range === option.key ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-700 dark:text-white' : ''"
                ></button>
            </template>
        </div>

        <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
            @if ($timeline['terms'] !== [])
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-emerald-500"></span> ترم جاری</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-emerald-400"></span> ترم فعال</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-zinc-400"></span> ترم غیرفعال</span>
            @endif
            @if ($timeline['score_periods'] !== [])
                <span class="inline-flex items-center gap-1.5"><span class="tt-score-period-dot size-2.5 rounded-full"></span> دوره‌ی نمره‌دهی</span>
            @endif
            <span class="inline-flex items-center gap-1.5"><span class="h-3 border-s border-dashed border-rose-500"></span> امروز</span>
        </div>
    </div>

    @if ($rows === [])
        <p class="rounded-xl border border-dashed border-gray-300 p-6 text-center text-gray-500 dark:border-white/15 dark:text-gray-400">بازه‌ای برای نمایش وجود ندارد.</p>
    @else
        <div wire:ignore class="relative">
            <div
                class="tt-scroll rounded-xl border border-gray-200 dark:border-white/10"
                style="max-height: 66vh"
                dir="rtl"
                role="region"
                aria-label="محور زمان"
            >
                <div x-ref="axis" class="tt-axis sticky top-0 z-10 border-b border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900"></div>
                <div x-ref="plot" aria-label="بازه‌های زمانی" data-timeline="{{ json_encode($timeline, JSON_UNESCAPED_UNICODE) }}"></div>
            </div>

            <div
                x-ref="tooltip"
                dir="rtl"
                class="pointer-events-none absolute z-20 hidden max-w-64 rounded-lg border border-gray-200 bg-white p-2.5 text-sm shadow-lg dark:border-white/10 dark:bg-gray-800"
            ></div>
        </div>

        <p x-cloak x-show="failed" class="rounded-lg bg-danger-50 p-3 text-xs text-danger-700 dark:bg-danger-500/15 dark:text-danger-300">
            نمودار بارگذاری نشد؛ صفحه را دوباره باز کنید.
        </p>

        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($rows as $row)
                @php($isScorePeriod = isset($row['term_id']))
                <div class="flex items-start gap-2 rounded-lg border border-gray-200 p-2.5 dark:border-white/10">
                    <span @class([
                        'mt-1.5 size-2.5 shrink-0 rounded-full',
                        'tt-score-period-dot' => $isScorePeriod,
                        'bg-emerald-500' => $row['is_current'] ?? false,
                        'bg-emerald-400' => ($row['is_active'] ?? false) && ! $row['is_current'],
                        'bg-zinc-400' => ! $isScorePeriod && ! $row['is_active'],
                    ])></span>
                    <div class="min-w-0">
                        <div class="truncate font-medium text-gray-900 dark:text-white">{{ $row['title'] }}</div>
                        <div class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ $row['starts_label'] }} تا {{ $row['ends_label'] }}
                            @if ($isScorePeriod)
                                · دوره‌ی نمره‌دهی
                            @else
                                · {{ $row['weeks'] }} هفته · {{ $row['classrooms'] }} کلاس
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
