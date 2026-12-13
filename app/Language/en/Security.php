<?php

/**
 * 覆蓋框架的安全訊息（網站語系是 en，但介面是中文）。
 * CSRF 驗證失敗時，Config\Security::$redirect 會導回原頁並以 session('error') 顯示這句。
 */
return [
    'disallowedAction' => '這個頁面已經過期，請重新整理後再試一次。',
];
