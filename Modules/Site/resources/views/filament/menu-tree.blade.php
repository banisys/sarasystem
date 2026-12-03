<div class="flex flex-col gap-3 ps-4 pt-4 sm:ps-6">
    <div class="w-full">
        <x-filament::input.wrapper>
            <x-filament::input
                type="search"
                wire:model.live.debounce.300ms="search"
                aria-label="جست‌وجوی آیتم‌های منو"
                placeholder="جست‌وجوی آیتم‌های منو"
            />
        </x-filament::input.wrapper>
    </div>

    {{-- Reinitialize the sortable lists when entering or leaving filtered results. --}}
    <div wire:key="menu-tree-{{ $canReorder ? 'sortable' : 'static' }}">
        @if ($items->isNotEmpty())
            @include('site::filament.menu-tree-list', ['parentId' => null])
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">
                @if ($isSearching)
                    آیتمی مطابق جست‌وجو پیدا نشد.
                @elseif ($canEdit)
                    هنوز آیتمی وجود ندارد. با «افزودن آیتم» شروع کنید.
                @else
                    هنوز آیتمی وجود ندارد.
                @endif
            </p>
        @endif
    </div>
</div>
