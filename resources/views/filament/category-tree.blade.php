<div class="flex flex-col gap-3 ps-4 pt-4 sm:ps-6">
    <div class="w-full">
        <x-filament::input.wrapper>
            <x-filament::input
                type="search"
                wire:model.live.debounce.300ms="search"
                aria-label="جست‌وجوی دسته‌ها"
                placeholder="جست‌وجوی دسته‌ها"
            />
        </x-filament::input.wrapper>
    </div>

    <div wire:key="category-tree-{{ $canDrag ? 'sortable' : 'static' }}">
        @if ($tree->childrenOf(null, $visibleIds) !== [])
            @include('filament.category-tree-list', ['parentId' => null])
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">
                @if ($visibleIds !== null)
                    دسته‌ای مطابق جست‌وجو پیدا نشد.
                @elseif ($canCreate)
                    هنوز دسته‌ای وجود ندارد. با «افزودن دسته» شروع کنید.
                @else
                    هنوز دسته‌ای وجود ندارد.
                @endif
            </p>
        @endif
    </div>
</div>
