{{-- Fullscreen and window size preferences for admin modals (ADRs 0060 and 0176). --}}
<script>
    document.addEventListener('alpine:init', () => {
        const storageKey = @json('admin-modal-fullscreen.'.auth()->id());

        window.Alpine.store('adminModal', {
            isFullscreen: localStorage.getItem(storageKey) === 'true',

            toggle() {
                this.isFullscreen = ! this.isFullscreen;
                localStorage.setItem(storageKey, this.isFullscreen);
                window.adminModalUrl?.update();
            },
        });

        window.Alpine.data('adminModalResize', () => ({
            modalSize: null,
            sizePreferenceKey: null,
            resizeDrag: null,
            resizeCursor: null,

            init() {
                this.$watch('isWindowVisible', (visible) => {
                    if (visible) {
                        const modal = this.$el.closest('[data-admin-modal]');
                        this.sizePreferenceKey = window.adminModalUrl?.sizePreferenceKey(modal);
                        this.modalSize = this.readSavedSize();
                    } else {
                        this.finishResize();
                    }
                });
            },

            readSavedSize() {
                if (!this.sizePreferenceKey) return null;

                try {
                    const size = JSON.parse(localStorage.getItem(this.sizePreferenceKey));
                    return this.isValidSize(size) ? size : null;
                } catch {
                    return null;
                }
            },

            isValidSize(size) {
                return Number.isFinite(size?.width) && size.width > 0
                    && Number.isFinite(size.height) && size.height > 0;
            },

            saveSize() {
                if (!this.sizePreferenceKey || !this.modalSize) return;

                try {
                    localStorage.setItem(this.sizePreferenceKey, JSON.stringify(this.modalSize));
                } catch {
                    // Keep the new size for the current opening when storage is unavailable.
                }
            },

            restoreSessionSize(size) {
                if (this.modalSize || !this.isValidSize(size)) return;

                this.modalSize = size;
                this.saveSize();
            },

            resizeEdges(event, bounds) {
                const modalWindow = this.$el;
                const left = event.clientX - bounds.left - modalWindow.clientLeft;
                const top = event.clientY - bounds.top - modalWindow.clientTop;
                const right = modalWindow.clientWidth - left;
                const bottom = modalWindow.clientHeight - top;
                if (event.target.closest('.fi-modal-window') !== modalWindow || event.target.closest('[popover]') || Math.min(left, right, top, bottom) < 0) {
                    return { horizontal: 0, vertical: 0 };
                }

                return {
                    horizontal: Math.min(left, right) <= 8 ? (left < right ? -1 : 1) : 0,
                    vertical: Math.min(top, bottom) <= 8 ? (top < bottom ? -1 : 1) : 0,
                };
            },

            startResize(event) {
                if (!event.isPrimary || event.button !== 0 || event.pointerType !== 'mouse' || this.resizeDrag || this.$el.closest('.fi-modal-fullscreen')) {
                    return;
                }

                const bounds = this.$el.getBoundingClientRect();
                const { horizontal, vertical } = this.resizeEdges(event, bounds);
                if (!horizontal && !vertical) return;

                const container = this.$el.parentElement;
                const { paddingBlockStart, paddingBlockEnd } = getComputedStyle(container);
                const centeredHeight = container.clientHeight - parseFloat(paddingBlockStart) - parseFloat(paddingBlockEnd);

                event.preventDefault();
                event.stopPropagation();
                this.$el.setPointerCapture(event.pointerId);
                this.resizeDrag = {
                    pointerId: event.pointerId,
                    horizontal,
                    vertical,
                    x: event.clientX,
                    y: event.clientY,
                    width: bounds.width,
                    height: bounds.height,
                    centeredHeight,
                };
            },

            moveResize(event) {
                const drag = this.resizeDrag;
                if (!drag) {
                    const { horizontal, vertical } = this.resizeEdges(event, this.$el.getBoundingClientRect());
                    if (horizontal && vertical) {
                        this.resizeCursor = horizontal === vertical ? 'nwse-resize' : 'nesw-resize';
                    } else {
                        this.resizeCursor = horizontal ? 'ew-resize' : (vertical ? 'ns-resize' : null);
                    }
                    return;
                }

                if (event.pointerId !== drag.pointerId) return;

                const widthDelta = 2 * drag.horizontal * (event.clientX - drag.x);
                const pointerDeltaY = event.clientY - drag.y;
                if (!this.modalSize && widthDelta === 0 && (!drag.vertical || pointerDeltaY === 0)) return;

                let height = drag.height + 2 * drag.vertical * pointerDeltaY;
                if (drag.vertical === 1) {
                    // Follow the bottom edge at the same speed after the top reaches its margin.
                    const bottom = Math.max(drag.height, (drag.centeredHeight + drag.height) / 2) + pointerDeltaY;
                    height = Math.min(bottom, 2 * bottom - drag.centeredHeight);
                } else if (drag.vertical === -1) {
                    height = Math.min(height, Math.max(drag.height, drag.centeredHeight));
                }

                this.modalSize = {
                    width: Math.max(Math.min(drag.width, 320), drag.width + widthDelta),
                    height: Math.max(Math.min(drag.height, 192), height),
                };
            },

            finishResize() {
                const wasResizing = this.resizeDrag !== null;
                this.resizeDrag = null;
                this.resizeCursor = null;
                if (wasResizing) this.saveSize();
            },

            get resizeStyles() {
                return {
                    '--modal-resize-width': this.modalSize ? `${this.modalSize.width}px` : '',
                    '--modal-resize-height': this.modalSize ? `${this.modalSize.height}px` : '',
                    '--modal-resize-cursor': this.resizeCursor ?? '',
                };
            },
        }));
    });
</script>

@include('filament.admin.modal-url-state')
