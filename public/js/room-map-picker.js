(() => {
    const picker = document.querySelector('[data-map-picker]');
    if (!picker) return;

    const floorSelect = document.querySelector('[data-room-floor-select]');
    const stage = picker.querySelector('[data-map-stage]');
    const img = picker.querySelector('[data-map-img]');
    const pin = picker.querySelector('[data-map-pin]');
    const inputX = picker.querySelector('[data-map-x]');
    const inputY = picker.querySelector('[data-map-y]');
    const coordsEl = picker.querySelector('[data-map-coords]');
    const clearBtn = picker.querySelector('[data-map-clear]');
    const floorBase = picker.dataset.floorBase || '';
    const officialFloors = new Set(['B1', '1F', '2F', '3F', '4F', '5F']);

    function renderCoords(x, y) {
        if (x === null || y === null) {
            inputX.value = '';
            inputY.value = '';
            pin.hidden = true;
            coordsEl.textContent = '尚未設定快捷點座標';
            return;
        }
        const fx = Math.max(0, Math.min(100, x)).toFixed(2);
        const fy = Math.max(0, Math.min(100, y)).toFixed(2);
        inputX.value = fx;
        inputY.value = fy;
        pin.style.left = `${fx}%`;
        pin.style.top = `${fy}%`;
        pin.hidden = false;
        coordsEl.textContent = `目前座標：X ${fx}% · Y ${fy}%`;
    }

    if (floorSelect && img) {
        floorSelect.addEventListener('change', () => {
            const fl = floorSelect.value;
            if (officialFloors.has(fl)) {
                img.src = `${floorBase}/${fl}.png`;
                img.alt = `${fl} 平面圖定位預覽`;
            }
        });
    }

    if (stage && img) {
        stage.addEventListener('click', (event) => {
            const rect = img.getBoundingClientRect();
            if (rect.width <= 0 || rect.height <= 0) return;
            const x = ((event.clientX - rect.left) / rect.width) * 100;
            const y = ((event.clientY - rect.top) / rect.height) * 100;
            renderCoords(x, y);
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', () => renderCoords(null, null));
    }
})();
