<script data-admin-modal-account="{{ auth()->id() }}" data-navigate-once>
    (() => {
        const parameter = 'admin-modal';
        const modalSelector = '[data-admin-modal]';
        const componentSelector = '[wire\\:id]';
        const selectionFields = ['selectedTableRecords', 'deselectedTableRecords', 'isTrackingDeselectedTableRecords'];
        let page;

        function componentPath(element) {
            const path = [];
            for (let root = element; root; root = root.parentElement?.closest(componentSelector)) {
                const key = root.getAttribute('wire:key');
                path.unshift([root.getAttribute('wire:name'), key === 'null' ? null : key]);
            }
            return JSON.stringify(path);
        }

        function modalWindow(modal) {
            return modal.querySelector(':scope > .fi-modal-window-ctn > .fi-modal-window');
        }

        function staticModals() {
            return [...document.querySelectorAll(modalSelector)]
                .filter(modal => !modal.getAttribute('wire:partial')?.startsWith('action-modals.'));
        }

        function describe(modal) {
            const dialog = modalWindow(modal);
            const canFullscreen = !!dialog?.querySelector(':scope > .fi-modal-header > .fi-modal-fullscreen-btn');
            const partial = modal.getAttribute('wire:partial');

            if (!partial?.startsWith('action-modals.')) {
                return { id: modal.id, index: modal.id ? null : staticModals().indexOf(modal), canFullscreen };
            }

            const root = modal.closest(componentSelector);
            const wire = Livewire.find(root?.getAttribute('wire:id'));
            const index = Number(partial.slice('action-modals.'.length));
            const actions = wire?.$get('mountedActions')?.slice(0, index + 1)
                .map(({ name, arguments: args, context }) => ({ name, args, context }));
            if (!actions?.length || actions.length !== index + 1) return null;

            const selection = actions.some(({ context }) => context?.bulk)
                ? Object.fromEntries(selectionFields.map(field => [field, wire.$get(field)]))
                : null;
            const selectionScope = selection?.isTrackingDeselectedTableRecords ? bulkSelectionScope(wire) : null;
            return { component: componentPath(root), actions, selection, selectionScope, canFullscreen };
        }

        function signedInAccount() {
            return document.querySelector('[data-admin-modal-account]')?.dataset.adminModalAccount;
        }

        function sizePreferenceKey(modal) {
            const account = signedInAccount();
            if (!account || !modal) return null;

            const state = describe(modal);
            if (!state) return null;

            const identity = state.actions
                ? [state.component, state.actions.map(({ name, context }) => [
                    name, context?.schemaComponent ?? null, !!context?.table, !!context?.bulk,
                ])]
                : [modal.dataset.adminModal, state.id || state.index];
            return `admin-modal-size.${account}.${location.pathname}.${JSON.stringify(identity)}`;
        }

        function bulkSelectionScope(wire) {
            return JSON.stringify(['activeTab', 'tableFilters', 'tableSearch', 'tableColumnSearches']
                .map(field => wire.$get(field)));
        }

        function write(url, value) {
            if (value) url.searchParams.set(parameter, value);
            else url.searchParams.delete(parameter);
            if (url.href !== location.href) history.replaceState(history.state, '', url);
        }

        function update() {
            if (!page || page.pending || page.restoring || location.pathname !== page.path) return;

            page.open = page.open.filter(modal => modal.isConnected);
            const modal = page.open.at(-1);
            const url = new URL(location.href);
            if (!modal) {
                if (url.searchParams.has(parameter)) write(url, null);
                page.token = null;
                return;
            }

            const state = describe(modal);
            if (!state) return;
            page.token ??= Array.from(crypto.getRandomValues(new Uint32Array(2)), part => part.toString(16)).join('-');
            const mode = state.canFullscreen && Alpine.store('adminModal').isFullscreen ? 'fullscreen' : 'windowed';

            try {
                sessionStorage.setItem(page.key, JSON.stringify({ token: page.token, ...state }));
                write(url, `${page.token}.${mode}`);
            } catch {
                // The modal can still be used when browser storage is unavailable.
            }
        }

        function visibilityChanged(modal, isOpen) {
            if (!page) return;
            page.open = page.open.filter(open => open !== modal);
            if (isOpen) {
                page.open.push(modal);
                page.pending = null;
                clearTimeout(page.expiry);
            }
            queueMicrotask(update);
        }

        const afterRender = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));

        async function restore(current) {
            if (page !== current || !current.pending) return;
            const state = current.pending;
            const root = state.actions && [...document.querySelectorAll(componentSelector)]
                .find(element => componentPath(element) === state.component);
            const wire = root && Livewire.find(root.getAttribute('wire:id'));
            const modal = !state.actions && (state.id ? document.getElementById(state.id) : staticModals()[state.index]);
            if (state.actions ? !Array.isArray(wire?.$get('mountedActions')) : !modal?.matches(modalSelector)) return;

            current.pending = null;
            current.restoring = true;
            clearTimeout(current.expiry);

            try {
                if (state.selectionScope && state.selectionScope !== bulkSelectionScope(wire)) return;
                if (state.canFullscreen) Alpine.store('adminModal').isFullscreen = current.mode === 'fullscreen';
                if (wire) {
                    if (wire.$get('mountedActions').length && !current.open.length) {
                        // SPA history can supply a snapshot with mounted actions but no open window.
                        await wire.$call('unmountAction', true);
                    }
                    if (page !== current || !root.isConnected) return;
                    for (const [field, value] of Object.entries(state.selection ?? {})) {
                        wire.$set(field, value, false);
                    }
                    for (const [index, { name, args, context }] of state.actions.entries()) {
                        if (page !== current || !root.isConnected) return;
                        if (wire.$get('mountedActions')[index]?.name !== name) {
                            await wire.$call('mountAction', name, args, { ...context, mountedFromUrl: true });
                        }
                        if (wire.$get('mountedActions')[index]?.name !== name) break;
                    }
                } else {
                    modal.dispatchEvent(new CustomEvent(modal.dataset.adminModal, {
                        bubbles: !!modal.id,
                        detail: { id: modal.id },
                    }));
                }

                await afterRender();
                const restored = current.open.at(-1);
                if (page === current && state.size && restored) {
                    const dialog = modalWindow(restored);
                    if (dialog?.matches('[x-data="adminModalResize"]')) Alpine.$data(dialog).restoreSessionSize(state.size);
                }
            } finally {
                current.restoring = false;
                if (page === current) update();
            }
        }

        function startPage() {
            stopPage();
            const account = signedInAccount();
            if (!account) return;

            const path = location.pathname;
            const key = `admin-modal.${account}.${path}`;
            const url = new URL(location.href);
            const [token, mode] = (url.searchParams.get(parameter) ?? '').split('.');
            let pending = null;
            try {
                const state = JSON.parse(sessionStorage.getItem(key));
                if (token && state?.token === token && ['fullscreen', 'windowed'].includes(mode)) pending = state;
            } catch {
                // Ignore unavailable or stale browser storage.
            }

            const current = page = { path, key, open: [], token: pending?.token, mode, pending, restoring: false };
            current.observer = new MutationObserver(() => {
                if (current.pending) attemptRestore();
                else if (current.open.some(modal => !modal.isConnected)) update();
            });
            current.observer.observe(document.body, { childList: true, subtree: true });

            function attemptRestore() {
                restore(current).catch(() => {
                    // A removed record or an unavailable action can leave an obsolete URL.
                });
            }

            if (pending) {
                current.expiry = setTimeout(() => {
                    current.pending = null;
                    update();
                }, 10000);
                attemptRestore();
            } else if (url.searchParams.has(parameter)) {
                write(url, null);
            }
        }

        function stopPage() {
            page?.observer.disconnect();
            clearTimeout(page?.expiry);
            page = null;
        }

        window.adminModalUrl = { update, visibilityChanged, sizePreferenceKey };
        document.addEventListener('livewire:navigating', stopPage);
        document.addEventListener('livewire:navigated', startPage);
    })();
</script>
