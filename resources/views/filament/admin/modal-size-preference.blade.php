{{-- Whether this user's modals open full screen (ADR 0060), shared by every modal on the page. --}}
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
            resizeDrag: null,
            resizeCursor: null,

            init() {
                this.$watch('isWindowVisible', (visible) => {
                    if (visible) this.modalSize = null;
                    else this.finishResize();
                });
            },

            resizeEdges(event, bounds) {
                const modalWindow = this.$el;
                const left = event.clientX - bounds.left - modalWindow.clientLeft;
                const top = event.clientY - bounds.top - modalWindow.clientTop;
                const right = modalWindow.clientWidth - left;
                const bottom = modalWindow.clientHeight - top;
                if (event.target.closest('.fi-modal-window') !== modalWindow || Math.min(left, right, top, bottom) < 0) {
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
                if (wasResizing) window.adminModalUrl?.update();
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
