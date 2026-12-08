<x-filament-panels::page>
    @php($case = $this->getRecord())

    <x-filament::section heading="خلاصهٔ پرونده" :description="$case->title()" compact>
        <x-slot name="afterHeader">
            <x-filament::badge :color="$case->status->getColor()">
                {{ $case->status->getLabel() }}
            </x-filament::badge>
        </x-slot>
    </x-filament::section>

    <x-filament::section heading="نمودار مسیر پرونده">
        @include('filament.workflow.flowchart', ['chart' => $this->chart()])
    </x-filament::section>
</x-filament-panels::page>
