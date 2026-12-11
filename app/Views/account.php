<!doctype html>
<html lang="zh-Hant"><meta charset="utf-8"><title>會員頁</title>
<main><h1>會員頁</h1>
<p><?= esc(auth()->user()->username) ?>，您已通過審核。</p>
<p><a href="<?= esc(site_url('reservations'), 'attr') ?>">預約借用</a></p>
<?php if (auth()->user()->inGroup('teacher', 'admin')): ?>
<p><a href="<?= esc(url_to('schedules'), 'attr') ?>">志願排課</a></p>
<?php endif ?>
<?php if (auth()->user()->inGroup('admin')): ?>
<p><a href="<?= site_url('admin/accounts') ?>">帳號管理</a></p>
<p><a href="<?= esc(url_to('admin.spaces'), 'attr') ?>">教室管理</a></p>
<?php endif ?>
<a href="<?= url_to('logout') ?>">登出</a>
</main></html>
