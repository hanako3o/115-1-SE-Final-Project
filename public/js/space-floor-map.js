const viewport = document.querySelector('[data-floor-viewport]');
const zoomControls = document.querySelector('[data-floor-zoom]');

if (viewport && zoomControls) {
    const canvas = viewport.querySelector('[data-floor-canvas]');
    const zoomLevel = zoomControls.querySelector('[data-zoom-level]');
    const zoomOut = zoomControls.querySelector('[data-zoom-step="-1"]');
    const zoomIn = zoomControls.querySelector('[data-zoom-step="1"]');
    const minScale = 1;
    const maxScale = 4;
    const pointers = new Map();
    let scale = minScale;
    let dragged = false;

    function localPoint(x, y) {
        const bounds = viewport.getBoundingClientRect();
        return { x: x - bounds.left - viewport.clientLeft, y: y - bounds.top - viewport.clientTop };
    }

    function zoomAt(value, from, to = from) {
        const before = canvas.getBoundingClientRect();
        if (before.width === 0 || before.height === 0) return;

        const x = (viewport.scrollLeft + from.x) / before.width;
        const y = (viewport.scrollTop + from.y) / before.height;
        scale = Math.min(maxScale, Math.max(minScale, value));
        canvas.style.width = scale * 100 + '%';
        const after = canvas.getBoundingClientRect();
        viewport.scrollLeft = x * after.width - to.x;
        viewport.scrollTop = y * after.height - to.y;
        zoomLevel.value = Math.round(scale * 100) + '%';
        zoomOut.disabled = scale === minScale;
        zoomIn.disabled = scale === maxScale;
    }

    function zoomFromCenter(value) {
        zoomAt(value, { x: viewport.clientWidth / 2, y: viewport.clientHeight / 2 });
    }

    function pinch() {
        const [first, second] = pointers.values();
        return {
            distance: Math.hypot(first.x - second.x, first.y - second.y),
            center: localPoint((first.x + second.x) / 2, (first.y + second.y) / 2),
        };
    }

    viewport.addEventListener('wheel', event => {
        if (event.deltaY === 0 || (event.deltaY < 0 ? scale === maxScale : scale === minScale)) return;
        event.preventDefault();
        const multiplier = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? viewport.clientHeight : 1;
        zoomAt(scale * Math.exp(-event.deltaY * multiplier * .002), localPoint(event.clientX, event.clientY));
    }, { passive: false });

    viewport.addEventListener('pointerdown', event => {
        if ((event.pointerType === 'mouse' && event.button !== 0) || pointers.size >= 2) return;
        if (pointers.size === 0) dragged = false;
        pointers.set(event.pointerId, {
            x: event.clientX, y: event.clientY, startX: event.clientX, startY: event.clientY,
        });
        if (pointers.size === 2) {
            dragged = true;
            for (const id of pointers.keys()) viewport.setPointerCapture(id);
        }
    });

    viewport.addEventListener('pointermove', event => {
        const pointer = pointers.get(event.pointerId);
        if (!pointer) return;
        const before = pointers.size === 2 ? pinch() : null;
        const dx = event.clientX - pointer.x;
        const dy = event.clientY - pointer.y;
        pointer.x = event.clientX;
        pointer.y = event.clientY;
        if (!dragged && Math.hypot(pointer.x - pointer.startX, pointer.y - pointer.startY) < 5) return;

        dragged = true;
        if (!viewport.hasPointerCapture(event.pointerId)) viewport.setPointerCapture(event.pointerId);
        viewport.classList.add('floor-map-dragging');
        if (before) {
            const after = pinch();
            if (before.distance > 0 && after.distance > 0) zoomAt(scale * after.distance / before.distance, before.center, after.center);
        } else {
            viewport.scrollLeft -= dx;
            viewport.scrollTop -= dy;
        }
    });

    function release(event) {
        if (pointers.delete(event.pointerId) && pointers.size === 0) viewport.classList.remove('floor-map-dragging');
    }

    window.addEventListener('pointerup', release);
    window.addEventListener('pointercancel', release);
    viewport.addEventListener('click', event => {
        if (dragged && event.detail > 0) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);

    zoomOut.disabled = true;
    zoomOut.addEventListener('click', () => zoomFromCenter(scale - .5));
    zoomIn.addEventListener('click', () => zoomFromCenter(scale + .5));
    zoomControls.hidden = false;

    const mapDialog = document.querySelector('[data-floor-dialog]');
    if (typeof mapDialog?.showModal === 'function') {
        const dock = document.querySelector('[data-floor-map-dock]');
        const panel = dock.querySelector('.floor-map-panel');
        const expand = zoomControls.querySelector('[data-floor-expand]');
        const close = zoomControls.querySelector('[data-floor-close]');

        function mapCenter() {
            return {
                x: (viewport.scrollLeft + viewport.clientWidth / 2) / canvas.clientWidth,
                y: (viewport.scrollTop + viewport.clientHeight / 2) / canvas.clientHeight,
            };
        }

        function restoreCenter(point) {
            viewport.scrollLeft = point.x * canvas.clientWidth - viewport.clientWidth / 2;
            viewport.scrollTop = point.y * canvas.clientHeight - viewport.clientHeight / 2;
        }

        expand.hidden = false;
        expand.addEventListener('click', () => {
            const center = mapCenter();
            dock.style.minHeight = panel.offsetHeight + 'px';
            expand.hidden = true;
            close.hidden = false;
            mapDialog.append(panel);
            mapDialog.showModal();
            restoreCenter(center);
            close.focus();
        });

        function closeMap() {
            const center = mapCenter();
            mapDialog.close();
            dock.append(panel);
            dock.style.removeProperty('min-height');
            expand.hidden = false;
            close.hidden = true;
            restoreCenter(center);
            expand.focus({ preventScroll: true });
        }

        close.addEventListener('click', closeMap);
        mapDialog.addEventListener('cancel', event => {
            event.preventDefault();
            closeMap();
        });
    }
}
