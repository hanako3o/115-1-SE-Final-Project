const photoDialog = document.querySelector('[data-room-lightbox]');
const photoLinks = Array.from(document.querySelectorAll('[data-room-photo]'));

if (photoLinks.length && typeof photoDialog?.showModal === 'function') {
    const photoImage = photoDialog.querySelector('[data-lightbox-image]');
    const photoCaption = photoDialog.querySelector('[data-photo-caption]');
    const previous = photoDialog.querySelector('[data-photo-step="-1"]');
    const next = photoDialog.querySelector('[data-photo-step="1"]');
    let currentPhoto = 0;
    let opener;

    function showPhoto(index) {
        currentPhoto = (index + photoLinks.length) % photoLinks.length;
        const link = photoLinks[currentPhoto];
        photoImage.alt = link.querySelector('img').alt;
        photoImage.src = link.href;
        photoCaption.textContent = photoImage.alt + ' · ' + (currentPhoto + 1) + ' / ' + photoLinks.length;
    }

    for (const [index, link] of photoLinks.entries()) {
        link.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = link;
            showPhoto(index);
            photoDialog.showModal();
        });
    }

    previous.hidden = next.hidden = photoLinks.length === 1;
    previous.addEventListener('click', () => showPhoto(currentPhoto - 1));
    next.addEventListener('click', () => showPhoto(currentPhoto + 1));
    photoDialog.querySelector('[data-photo-close]').addEventListener('click', () => photoDialog.close());

    photoDialog.addEventListener('keydown', event => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        showPhoto(currentPhoto + (event.key === 'ArrowLeft' ? -1 : 1));
    });
    photoDialog.addEventListener('close', () => {
        photoImage.removeAttribute('src');
        opener?.focus({ preventScroll: true });
    });
}
