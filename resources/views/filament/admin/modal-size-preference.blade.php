{{-- Whether this user's modals open full screen (ADR 0060), shared by every modal on the page. --}}
<script>
    document.addEventListener('alpine:init', () => {
        const storageKey = @json('admin-modal-fullscreen.'.auth()->id());

        window.Alpine.store('adminModal', {
            isFullscreen: localStorage.getItem(storageKey) === 'true',

            toggle() {
                this.isFullscreen = ! this.isFullscreen;
                localStorage.setItem(storageKey, this.isFullscreen);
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
                if (event.target.closest('.fi-modal-window') !== this.$el) {
                    return { horizontal: false, vertical: false };
                }

                const right = bounds.right - event.clientX;
                const bottom = bounds.bottom - event.clientY;

                return {
                    horizontal: right >= 0 && right <= 8,
                    vertical: bottom >= 0 && bottom <= 8,
                };
            },

            startResize(event) {
                if (!event.isPrimary || event.button !== 0 || event.pointerType !== 'mouse' || this.resizeDrag || this.$el.closest('.fi-modal-fullscreen')) {
                    return;
                }

                const bounds = this.$el.getBoundingClientRect();
                const { horizontal, vertical } = this.resizeEdges(event, bounds);
                if (!horizontal && !vertical) return;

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
                };
            },

            moveResize(event) {
                const drag = this.resizeDrag;
                if (!drag) {
                    const { horizontal, vertical } = this.resizeEdges(event, this.$el.getBoundingClientRect());
                    const edgeCursor = horizontal ? 'ew-resize' : (vertical ? 'ns-resize' : null);
                    this.resizeCursor = horizontal && vertical ? 'nwse-resize' : edgeCursor;
                    return;
                }

                if (event.pointerId !== drag.pointerId) return;

                // Each active edge moves the same distance as its opposite edge.
                const widthDelta = drag.horizontal ? 2 * (event.clientX - drag.x) : 0;
                const heightDelta = drag.vertical ? 2 * (event.clientY - drag.y) : 0;
                if (!this.modalSize && widthDelta === 0 && heightDelta === 0) return;

                this.modalSize = {
                    width: Math.max(Math.min(drag.width, 320), drag.width + widthDelta),
                    height: Math.max(Math.min(drag.height, 192), drag.height + heightDelta),
                };
            },

            finishResize() {
                this.resizeDrag = null;
                this.resizeCursor = null;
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
