@use(Modules\Class\Services\SessionCalendar)

<x-filament-panels::header :breadcrumbs="filament()->hasBreadcrumbs() ? $this->getBreadcrumbs() : []">
    <x-slot name="heading">
        {{ $this->getHeading() }}
        @if (filled($classroomTitle = $this->getSubheading()))
            <x-filament::badge color="gray" class="ms-2 align-middle">
                <bdi>{{ $classroomTitle }}</bdi>
            </x-filament::badge>
        @endif
        @if (SessionCalendar::tone($this->getRecord()) === 'live')
            <span class="ms-2 inline-flex align-middle">
                @include('class::filament.session-calendar-live-indicator', ['session' => ['tone' => 'live']])
            </span>
        @endif
    </x-slot>
</x-filament-panels::header>
