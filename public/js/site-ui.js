(() => {
    const backToTop = document.querySelector('[data-back-to-top]');
    if (backToTop) {
        const threshold = 220;
        const syncVisibility = () => {
            const visible = window.scrollY > threshold;
            backToTop.hidden = !visible;
            backToTop.classList.toggle('is-visible', visible);
        };

        window.addEventListener('scroll', syncVisibility, { passive: true });
        syncVisibility();

        backToTop.addEventListener('click', () => {
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
        });
    }

    // 跨分頁登入狀態同步：在另一個分頁完成登入後，留在登入頁的分頁自動同步，不再卡住或重複送出。
    const authState = document.body?.dataset.authState || 'out';
    const syncKey = 'ncnu_spaces_auth_state';
    const isAuthPage = /^\/(login|register)\b/i.test(window.location.pathname);

    try {
        window.localStorage.setItem(syncKey, JSON.stringify({ state: authState, ts: Date.now() }));
    } catch {
        // 忽略隱私模式或禁用 storage 錯誤
    }

    window.addEventListener('storage', (event) => {
        if (event.key !== syncKey || !event.newValue) {
            return;
        }
        try {
            const payload = JSON.parse(event.newValue);
            if (payload.state === 'in' && authState === 'out' && isAuthPage) {
                window.location.reload();
            }
        } catch {
            // 忽略解析失敗
        }
    });
})();
