<ul
    @if ($canReorder)
        x-sortable
        x-sortable-group="menu-items"
        data-sortable-animation-duration="150"
        {{-- "end" fires on the list the item left; $event.to is the list it went into. --}}
        x-on:end.stop="$wire.moveItem($event.item.getAttribute('x-sortable-item'), $event.to.dataset.parentId || null, $event.to.sortable.toArray())"
    @endif
    data-parent-id="{{ $parentId }}"
    @class([
        'flex flex-col gap-6',
        'pt-4 ps-4 sm:pt-6 sm:ps-6' => $parentId === null,
        'ms-1 sm:ms-2' => $parentId !== null,
        '-mb-4 min-h-4' => $canReorder && $items->isEmpty(),
    ])
>
    @foreach ($items as $item)
        <li
            x-sortable-item="{{ $item->id }}"
            wire:key="menu-item-{{ $item->id }}"
            @class([
                'fi-section min-w-0 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10' => $parentId === null,
                'relative ps-5 sm:ps-10' => $parentId !== null,
                'before:pointer-events-none before:absolute before:inset-s-0 before:-top-6 before:bottom-0 before:border-s before:border-gray-400 dark:before:border-gray-600 last:before:bottom-auto last:before:h-10' => $parentId !== null,
                'after:pointer-events-none after:absolute after:inset-s-0 after:top-4 after:w-4 after:border-t after:border-gray-400 dark:after:border-gray-600 sm:after:w-9' => $parentId !== null,
            ])
        >
            <div class="group relative flex min-h-8 min-w-0 flex-col justify-between gap-x-3 sm:flex-row sm:items-start">
                <div class="flex min-w-0 items-start gap-x-2">
                    @if ($canReorder)
                        <span x-sortable-handle aria-hidden="true" class="relative z-10 inline-flex h-8 shrink-0 cursor-grab items-center text-gray-400 active:cursor-grabbing dark:text-gray-500">
                            <x-filament::icon icon="heroicon-o-bars-3" class="size-4" />
                        </span>
                    @endif

                    <div class="flex min-w-0 flex-wrap items-center gap-x-2">
                        @if ($canEdit)
                            <button
                                type="button"
                                @class([
                                    'min-w-0 cursor-pointer wrap-anywhere text-start leading-8 font-medium after:absolute after:inset-0 after:rounded-md focus-visible:after:ring-2 focus-visible:after:ring-primary-500',
                                    'text-gray-950 dark:text-white' => $item->is_visible,
                                    'text-gray-500 line-through dark:text-gray-400' => ! $item->is_visible,
                                ])
                                wire:click="mountAction('editItem', { item: {{ $item->id }} })"
                            >
                                {{ $item->title }}
                            </button>
                        @else
                            <span @class([
                                'min-w-0 wrap-anywhere leading-8 font-medium',
                                'text-gray-950 dark:text-white' => $item->is_visible,
                                'text-gray-500 line-through dark:text-gray-400' => ! $item->is_visible,
                            ])>{{ $item->title }}</span>
                        @endif

                        @unless ($item->is_visible)
                            <x-filament::badge color="gray" size="sm">مخفی</x-filament::badge>
                        @endunless

                        @if ($item->link_type === \Modules\Site\Models\MenuItem::LINK_PAGE && $item->href() === null)
                            <x-filament::badge color="warning" size="sm">در سایت نمایش داده نمی‌شود</x-filament::badge>
                        @endif
                    </div>

                    @if ($canEdit)
                        <div class="relative z-10 flex min-h-8 shrink-0 items-center [@media(hover:hover)]:pointer-events-none [@media(hover:hover)]:opacity-0 group-focus-within:pointer-events-auto group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:opacity-100">
                            <x-filament::icon-button icon="heroicon-o-plus" color="gray" size="sm" label="افزودن زیرمنو" tooltip="افزودن زیرمنو"
                                wire:click="mountAction('addItem', { parent: {{ $item->id }} })" />
                            <x-filament::icon-button icon="heroicon-o-trash" color="danger" size="sm" label="حذف" tooltip="حذف"
                                wire:click="mountAction('deleteItem', { item: {{ $item->id }} })" />
                        </div>
                    @endif
                </div>

                @php($target = $item->targetLabel())

                <div class="flex min-w-0 items-start justify-between gap-x-3 sm:max-w-1/2 sm:justify-end">
                    <span class="min-w-0 truncate text-xs leading-8 text-gray-500 dark:text-gray-400" title="{{ $target }}">
                        <bdi>{{ $target }}</bdi>
                    </span>

                    @if ($canEdit)
                        @php($positionField = "itemPositions.{$item->id}")

                        <div class="relative z-10 w-24 shrink-0" wire:key="menu-item-position-{{ $item->id }}-{{ $positions[$item->id] }}">
                            <label for="menu-item-position-{{ $item->id }}" class="block text-xs text-gray-500 dark:text-gray-400">
                                اولویت قرارگیری
                            </label>
                            <x-filament::input.wrapper :valid="! $errors->has($positionField)">
                                <x-filament::input
                                    id="menu-item-position-{{ $item->id }}"
                                    type="number"
                                    min="1"
                                    step="1"
                                    value="{{ $positions[$item->id] }}"
                                    aria-label="اولویت قرارگیری {{ $item->title }}"
                                    aria-invalid="{{ $errors->has($positionField) ? 'true' : 'false' }}"
                                    x-on:change="$wire.setItemPosition({{ $item->id }}, $el.value).then(position => { if (position !== null) $el.value = position })"
                                    x-on:keydown.enter.prevent="$el.blur()"
                                    wire:loading.attr="disabled"
                                    wire:target="setItemPosition, moveItem"
                                />
                            </x-filament::input.wrapper>
                            @error($positionField)
                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                </div>
            </div>

            @if ($item->children->isNotEmpty() || $canReorder)
                <div @class(['mt-6' => $item->children->isNotEmpty()])>
                    @include('site::filament.menu-tree-list', ['items' => $item->children, 'parentId' => $item->id])
                </div>
            @endif
        </li>
    @endforeach
</ul>
