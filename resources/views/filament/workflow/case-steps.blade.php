{{-- A case's steps, left to right, with where it is (App\Filament\Workflow\CaseSteps). --}}
@php
    use App\Workflow\CaseActionType;
    use App\Workflow\CaseStatus;

    $steps = $case?->stepList() ?? [];
    $inProgress = $case?->isInProgress() ?? false;
    $current = $inProgress ? $case->current_step : null;
    $completed = $case?->status === CaseStatus::Completed;
    $rejectedAt = $case?->status === CaseStatus::Rejected
        ? $case->actions->last(fn ($action): bool => $action->type === CaseActionType::Rejected)?->from_step
        : null;
@endphp

@if ($steps === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">مرحله‌ای برای این پرونده ثبت نشده است.</p>
@else
    <ol class="flex w-full items-stretch gap-1 overflow-x-auto pb-1">
        @foreach ($steps as $index => $step)
            @php
                $isCurrent = $inProgress && $index === $current;
                $isRejected = $rejectedAt === $index;
                $isDone = ! $isRejected && ($completed || ($current !== null && $index < $current));
                $isPending = ! $isCurrent && ! $isDone && ! $isRejected;
            @endphp

            <li class="flex min-w-44 flex-1 items-center gap-1.5">
                <div @class([
                    'flex min-w-0 flex-1 items-center gap-2.5 rounded-xl px-3 py-2.5 ring-1',
                    'bg-primary-50 ring-2 ring-primary-500 dark:bg-primary-400/10 dark:ring-primary-400' => $isCurrent,
                    'bg-success-50 ring-success-500/30 dark:bg-success-400/10 dark:ring-success-400/30' => $isDone,
                    'bg-danger-50 ring-danger-500/40 dark:bg-danger-400/10 dark:ring-danger-400/40' => $isRejected,
                    'bg-gray-50 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10' => $isPending,
                ])>
                    <span @class([
                        'grid h-8 w-8 shrink-0 place-items-center rounded-full text-sm font-bold',
                        'bg-primary-600 text-white' => $isCurrent,
                        'bg-success-600 text-white' => $isDone,
                        'bg-danger-600 text-white' => $isRejected,
                        'bg-gray-200 text-gray-600 dark:bg-white/10 dark:text-gray-300' => $isPending,
                    ])>
                        @if ($isDone)
                            <x-filament::icon icon="heroicon-m-check" class="h-5 w-5" />
                        @elseif ($isRejected)
                            <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5" />
                        @else
                            {{ $loop->iteration }}
                        @endif
                    </span>

                    <div class="min-w-0">
                        <p @class([
                            'truncate text-sm font-semibold',
                            'text-primary-700 dark:text-primary-300' => $isCurrent,
                            'text-gray-950 dark:text-white' => ! $isCurrent,
                        ])>
                            {{ $step->name }}
                        </p>
                        <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $step->assigneeLabel() }}</p>
                    </div>

                    @if ($isCurrent)
                        <x-filament::badge color="primary" size="sm" class="ms-auto shrink-0">فعلی</x-filament::badge>
                    @elseif ($isRejected)
                        <x-filament::badge color="danger" size="sm" class="ms-auto shrink-0">رد شد</x-filament::badge>
                    @endif
                </div>

                @unless ($loop->last)
                    <x-filament::icon
                        icon="heroicon-m-chevron-left"
                        class="h-4 w-4 shrink-0 text-gray-300 dark:text-gray-600"
                    />
                @endunless
            </li>
        @endforeach
    </ol>
@endif
