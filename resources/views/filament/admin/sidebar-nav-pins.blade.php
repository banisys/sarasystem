<template data-nav-pin-storage="madreseyeto:admin:sidebar-pins:{{ filament()->auth()->id() }}">
    <button type="button" class="sara-nav-pin">
        <x-sara-pushpin aria-hidden="true" />
    </button>
</template>

<script data-navigate-once>
    (() => {
        const sessionPins = new Map();
        const standaloneItems = ':scope > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items';
        const groupedItems = ':scope > .fi-sidebar-group[data-group-label]:not([data-group-label=""]) .fi-sidebar-item[data-nav-pin-key]';

        function readPins(key) {
            if (sessionPins.has(key)) return sessionPins.get(key);

            try {
                const pins = JSON.parse(localStorage.getItem(key) ?? localStorage.getItem(key.replace('madreseyeto:', 'sarasystem:')));
                return Array.isArray(pins) ? pins : [];
            } catch {
                return [];
            }
        }

        function writePins(key, pins) {
            try {
                localStorage.setItem(key, JSON.stringify(pins));
                sessionPins.delete(key);
            } catch {
                sessionPins.set(key, pins);
            }
        }

        function renderPins() {
            const nav = document.querySelector('#fi-main-sidebar > .fi-sidebar-nav');
            const template = nav?.querySelector('template[data-nav-pin-storage]');
            const groups = nav?.querySelector('.fi-sidebar-nav-groups');
            const dashboardItems = groups?.querySelector(standaloneItems);

            if (!template || !dashboardItems) return;

            const pins = new Set(readPins(template.dataset.navPinStorage));
            const available = new Map();

            for (const row of groups.querySelectorAll(groupedItems)) {
                const link = row.querySelector(':scope > .fi-sidebar-item-btn[href]');
                if (!link) continue;

                const key = row.dataset.navPinKey;
                const label = link.querySelector('.fi-sidebar-item-label').textContent.trim();
                const button = row.querySelector(':scope > .sara-nav-pin')
                    ?? row.appendChild(template.content.firstElementChild.cloneNode(true));

                button.dataset.navPinToggle = key;
                button.setAttribute('aria-label', 'سنجاق کردن «' + label + '»');
                button.setAttribute('aria-pressed', String(pins.has(key)));
                button.title = pins.has(key) ? 'برداشتن سنجاق' : 'سنجاق کردن';
                available.set(key, { row, link, button, label });
            }

            dashboardItems.querySelectorAll(':scope > [data-nav-shortcut]').forEach((row) => row.remove());

            for (const key of pins) {
                const source = available.get(key);
                if (!source) continue;

                const row = document.createElement('li');
                row.className = 'fi-sidebar-item fi-sidebar-item-has-url';
                row.dataset.navShortcut = key;
                row.classList.toggle('fi-active', source.link.hasAttribute('aria-current'));

                const link = source.link.cloneNode(true);
                link.querySelector('.fi-sidebar-item-grouped-border, .fi-sidebar-item-icon')?.remove();
                const dropdownIcon = source.row.closest('[data-group-label]')
                    .querySelector('.fi-dropdown-list-item[data-nav-pin-key="' + key + '"] > .fi-icon');
                const icon = (dropdownIcon ?? source.button.firstElementChild).cloneNode(true);
                icon.classList.add('fi-icon', 'fi-size-lg');
                link.prepend(icon);

                const button = source.button.cloneNode(true);
                button.removeAttribute('aria-pressed');
                button.setAttribute('aria-label', 'برداشتن سنجاق «' + source.label + '»');
                row.append(link, button);
                dashboardItems.append(row);
            }

            nav.querySelector('#fi-nav-search-input')?.dispatchEvent(new Event('sara-navigation-pins-updated'));
        }

        document.addEventListener('click', (event) => {
            const button = event.target.closest('#fi-main-sidebar [data-nav-pin-toggle]');
            if (!button) return;

            const nav = button.closest('nav');
            const key = nav.querySelector('template[data-nav-pin-storage]').dataset.navPinStorage;
            const pins = new Set(readPins(key));
            const item = button.dataset.navPinToggle;

            if (pins.has(item)) pins.delete(item);
            else pins.add(item);

            writePins(key, [...pins]);

            const removedShortcut = button.closest('[data-nav-shortcut]');
            const nextKey = removedShortcut?.nextElementSibling?.dataset.navShortcut
                ?? removedShortcut?.previousElementSibling?.dataset.navShortcut;

            renderPins();

            if (removedShortcut) {
                const replacement = nextKey && nav.querySelector('[data-nav-shortcut="' + nextKey + '"] .sara-nav-pin');
                (replacement || nav.querySelector(standaloneItems + ' .fi-sidebar-item-btn'))?.focus();
            }
        });

        document.addEventListener('livewire:navigated', renderPins);
        document.addEventListener('livewire:init', () => {
            Livewire.hook('morphed', ({ el }) => {
                if (el.querySelector('template[data-nav-pin-storage]')) queueMicrotask(renderPins);
            });
        });
    })();
</script>
