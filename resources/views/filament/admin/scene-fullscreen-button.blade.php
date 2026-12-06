<div
    x-data="{
        active: false,
        failed: false,
        get view() { return this.$el.closest('[data-scene-fullscreen]'); },
        get supported() { return document.fullscreenEnabled && typeof this.view?.requestFullscreen === 'function'; },
        async toggle() {
            this.failed = false;

            try {
                if (document.fullscreenElement === this.view) {
                    await document.exitFullscreen();
                } else {
                    await this.view.requestFullscreen();
                }
            } catch {
                this.failed = true;
            }
        },
    }"
    x-cloak
    x-show="supported"
    x-on:fullscreenchange.document="active = document.fullscreenElement === view; failed = false"
    class="flex flex-wrap items-center gap-2"
>
    <x-filament::button x-on:click="toggle()" x-bind:disabled="! scene" color="gray" size="xs">
        <span class="inline-flex items-center gap-1">
            <x-filament::icon x-show="! active" icon="heroicon-o-arrows-pointing-out" class="size-4" />
            <x-filament::icon x-cloak x-show="active" icon="heroicon-o-arrows-pointing-in" class="size-4" />
            <span x-text="active ? 'خروج از تمام‌صفحه' : 'تمام‌صفحه'">تمام‌صفحه</span>
        </span>
    </x-filament::button>

    <span x-cloak x-show="failed" role="status" class="text-xs text-warning-600 dark:text-warning-400">
        تغییر حالت تمام‌صفحه ممکن نشد.
    </span>
</div>
