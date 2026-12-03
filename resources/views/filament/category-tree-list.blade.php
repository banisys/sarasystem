<ul
    @if ($canDrag)
        x-sortable
        x-sortable-group="category-items"
        data-sortable-animation-duration="150"
        x-on:end.stop="$wire.moveCategory($event.item.getAttribute('x-sortable-item'), $event.to.dataset.parentId || null, $event.to.sortable.toArray())"
    @endif
    data-parent-id="{{ $parentId }}"
    @class([
        'flex flex-col gap-6',
        'ms-1 sm:ms-2' => $parentId !== null,
        '-mb-4 min-h-4' => $canDrag && $tree->childrenOf($parentId) === [],
    ])
>
    @foreach ($tree->childrenOf($parentId, $visibleIds) as $category)
        <li
            x-sortable-item="{{ $category->id }}"
            wire:key="category-{{ $category->id }}"
            @class([
                'fi-section min-w-0 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10' => $parentId === null,
                'relative ps-5 sm:ps-10' => $parentId !== null,
                'before:pointer-events-none before:absolute before:inset-s-0 before:-top-6 before:bottom-0 before:border-s before:border-gray-400 dark:before:border-gray-600 last:before:bottom-auto last:before:h-10' => $parentId !== null,
                'after:pointer-events-none after:absolute after:inset-s-0 after:top-4 after:w-4 after:border-t after:border-gray-400 dark:after:border-gray-600 sm:after:w-9' => $parentId !== null,
            ])
        >
            <div class="group relative flex min-h-8 min-w-0 items-start justify-between gap-x-3">
                <div class="flex min-w-0 items-center gap-x-2">
                    @if ($canDrag)
                        @can('update', $category)
                            <span x-sortable-handle aria-hidden="true" class="relative z-10 inline-flex h-8 shrink-0 self-start cursor-grab items-center text-gray-400 active:cursor-grabbing dark:text-gray-500">
                                <x-filament::icon icon="heroicon-o-bars-3" class="size-4" />
                            </span>
                        @endcan
                    @endif

                    @canany(['update', 'delete'], $category)
                        <button
                            type="button"
                            class="min-w-0 cursor-pointer wrap-anywhere text-start leading-8 font-medium text-gray-950 after:absolute after:inset-0 after:rounded-md focus-visible:after:ring-2 focus-visible:after:ring-primary-500 dark:text-white"
                            wire:click="mountAction('edit', { category: {{ $category->id }} })"
                        >
                            {{ $category->title }}
                        </button>
                    @else
                        <span class="min-w-0 wrap-anywhere leading-8 font-medium text-gray-950 dark:text-white">{{ $category->title }}</span>
                    @endcanany

                    @if ($details = $nodeDetails($category))
                        <span class="min-w-0 wrap-anywhere text-xs text-gray-500 dark:text-gray-400">{{ $details }}</span>
                    @endif

                    @if ($canCreate)
                        <x-filament::icon-button
                            icon="heroicon-o-plus"
                            color="gray"
                            size="sm"
                            label="افزودن زیردسته"
                            tooltip="افزودن زیردسته"
                            class="relative z-10 shrink-0 [@media(hover:hover)]:pointer-events-none [@media(hover:hover)]:opacity-0 group-focus-within:pointer-events-auto group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:opacity-100"
                            wire:click="mountAction('create', { parent: {{ $category->id }} })"
                        />
                    @endif
                </div>

                <span class="shrink-0 text-xs leading-8 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $nodeCaption($category) }}</span>
            </div>

            @php($hasChildren = $tree->childrenOf($category->id, $visibleIds) !== [])

            @if ($hasChildren || $canDrag)
                <div @class(['mt-6' => $hasChildren])>
                    @include('filament.category-tree-list', ['parentId' => $category->id])
                </div>
            @endif
        </li>
    @endforeach
</ul>
