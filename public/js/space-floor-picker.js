const floorSelect = document.getElementById('space-floor');

if (floorSelect) {
    const form = floorSelect.form;
    floorSelect.addEventListener('change', () => form.requestSubmit());
    form.querySelector('button[type="submit"]').hidden = true;
}
