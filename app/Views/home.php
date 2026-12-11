<!doctype html>
<html lang="zh-Hant"><meta charset="utf-8"><title>管院空間服務</title>
<main><h1>管院空間服務</h1>
<p><a href="<?= url_to('spaces') ?>">查詢教室</a></p>
<nav aria-label="管院服務">
    <a href="<?= esc(site_url('reservations'), 'attr') ?>">預約借用</a>
    <a href="<?= esc(url_to('schedules'), 'attr') ?>">志願排課</a>
</nav>
<?php if (session('error')): ?><p role="alert"><?= esc(session('error')) ?></p><?php endif ?>
<?php if (auth()->loggedIn()): ?>
<a href="<?= site_url('account') ?>">會員頁</a> · <a href="<?= url_to('logout') ?>">登出</a>
<?php else: ?>
<a href="<?= url_to('login') ?>">登入</a> · <a href="<?= url_to('register') ?>">申請一般帳號</a>
<?php endif ?>
</main></html>
