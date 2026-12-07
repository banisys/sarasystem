{{-- A case's history as a timeline (App\Filament\Workflow\CaseHistory). --}}
@php
    use Ariaieboy\Jalali\Jalali;
    use Illuminate\Support\Carbon;

    $dotColor = fn (string $color): string => match ($color) {
        'success' => 'bg-success-500',
        'danger' => 'bg-danger-500',
        'warning' => 'bg-warning-500',
        'info' => 'bg-info-500',
        default => 'bg-gray-400 dark:bg-gray-500',
    };
@endphp

@if ($entries->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">هنوز اقدامی در این پرونده ثبت نشده است.</p>
@else
    <ol class="relative space-y-4 border-s border-gray-200 ps-5 dark:border-white/10">
        @foreach ($entries as $action)
            @php
                $at = $action->created_at === null
                    ? null
                    : Jalali::fromCarbon(Carbon::instance($action->created_at)->setTimezone(config('app.timezone')))->format('Y/m/d H:i');
                $stepName = $action->from_step === null
                    ? null
                    : ($case?->step($action->from_step)?->name ?? $action->stepName());
            @endphp

            <li class="relative">
                <span @class([
                    'absolute -start-[1.55rem] top-1.5 h-2.5 w-2.5 rounded-full ring-4 ring-white dark:ring-gray-900',
                    $dotColor($action->type->getColor()),
                ])></span>

                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <x-filament::badge :color="$action->type->getColor()" size="sm">{{ $action->type->getLabel() }}</x-filament::badge>
                    <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $action->user?->name ?? 'سامانه / متقاضی' }}</span>

                    @if (filled($stepName))
                        <span class="text-xs text-gray-500 dark:text-gray-400">در مرحله‌ی «{{ $stepName }}»</span>
                    @endif

                    @if ($at !== null)
                        <span class="ms-auto text-xs text-gray-500 dark:text-gray-400" dir="ltr">{{ $at }}</span>
                    @endif
                </div>

                @if (filled($action->comment))
                    <p class="mt-2 whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700 dark:bg-white/5 dark:text-gray-200">
                        {{ $action->comment }}
                    </p>
                @endif

                @if (filled($action->changes))
                    <ul class="mt-2 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                        @foreach ($action->changes as $change)
                            <li class="flex items-start gap-1.5">
                                <x-filament::icon icon="heroicon-m-pencil-square" class="mt-0.5 h-4 w-4 shrink-0 text-gray-400" />
                                <span>
                                    <span class="font-medium text-gray-950 dark:text-white">{{ $change['label'] }}:</span>
                                    «{{ $change['old'] ?? '—' }}» ← «{{ $change['new'] ?? '—' }}»
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ol>
@endif
