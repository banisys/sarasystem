<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
    @foreach ($blocks as $block)
        <button
            type="button"
            wire:click="replaceMountedAction(@js($afterItem === null ? 'add' : 'addBetween'), @js(array_filter(['block' => $block->getName(), 'afterItem' => $afterItem], fn ($value) => $value !== null)), @js(['schemaComponent' => $builderKey]))"
            class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-4 text-start text-sm font-medium text-gray-950 transition hover:border-primary-500 hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white dark:hover:border-primary-400 dark:hover:bg-primary-400/10"
        >
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300">
                <x-filament::icon :icon="$block->getIcon()" class="size-5" />
            </span>
            <bdi>{{ $block->getLabel() }}</bdi>
        </button>
    @endforeach
</div>
