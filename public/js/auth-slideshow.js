const slideshow = document.querySelector('[data-slideshow]');
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

if (slideshow) {
    const slides = Array.from(slideshow.querySelectorAll('img'));
    const caption = slideshow.querySelector('figcaption span');
    let current = 0;
    let timer;

    function play() {
        window.clearInterval(timer);
        if (slides.length < 2 || reduceMotion.matches || document.hidden) return;

        const preload = () => {
            const next = slides[(current + 1) % slides.length];
            if (!next.hasAttribute('src')) next.src = next.dataset.src;
            return next;
        };
        preload();
        timer = window.setInterval(() => {
            const next = preload();
            if (!next.complete) return;
            if (!next.naturalWidth) {
                slides.splice((current + 1) % slides.length, 1);
                current = slides.findIndex(slide => slide.classList.contains('slide-current'));
                if (slides.length === 1) {
                    window.clearInterval(timer);
                }
                return;
            }
            slides[current].classList.remove('slide-current');
            next.classList.add('slide-current');
            caption.textContent = next.dataset.room;
            current = (current + 1) % slides.length;
            preload();
        }, 3000);
    }

    reduceMotion.addEventListener('change', play);
    document.addEventListener('visibilitychange', play);
    play();
}
