// 預約模組所有 POST 表單：送出後把整頁的送出按鈕都鎖住，避免連點送出兩次，
// 也避免列表上一列還在處理、又按了另一列（例如連續按好幾個「註記已領用」）：
// 第一個請求處理完 CSRF token 就換新了，同一頁其他按鈕帶的還是舊 token，會被擋成 403。
// 伺服器端另外有擋（同時段重複申請會被判定衝突、狀態已變更的操作會被擋下），這裡是讓使用者別白點。
(function () {
    'use strict';
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (event.defaultPrevented || !form.matches || !form.matches('.rsv-page form[method="post"]')) {
            return;
        }
        if (form.dataset.sending === '1') {
            event.preventDefault();
            return;
        }
        form.dataset.sending = '1';
        form.setAttribute('aria-busy', 'true');
        // 等瀏覽器收集完表單資料再鎖按鈕，免得被按的按鈕值沒送出去
        setTimeout(function () {
            document.querySelectorAll('.rsv-page form[method="post"]').forEach(function (other) {
                other.dataset.sending = '1';
            });
            document.querySelectorAll('.rsv-page form[method="post"] button[type="submit"], .rsv-page form[method="post"] button:not([type]), .rsv-page form[method="post"] input[type="submit"]').forEach(function (button) {
                button.disabled = true;
                if (button.tagName === 'BUTTON') {
                    button.dataset.label = button.textContent;
                    button.textContent = '處理中…';
                }
            });
        }, 0);
    });
    // 從上一頁快取回來時恢復按鈕（Safari／Firefox 的 bfcache）
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) {
            return;
        }
        document.querySelectorAll('.rsv-page form[data-sending="1"]').forEach(function (form) {
            delete form.dataset.sending;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('button[disabled][data-label]').forEach(function (button) {
                button.disabled = false;
                button.textContent = button.dataset.label;
            });
        });
    });
}());
