<!doctype html>
<html lang="zh-Hant"><meta charset="utf-8"><title>帳號管理</title>
<main><h1>帳號管理</h1>
<p><a href="<?= site_url('account') ?>">返回會員頁</a></p>
<?php if (session('message')): ?><p role="status"><?= esc(session('message')) ?></p><?php endif ?>
<table><thead><tr><th>使用者</th><th>狀態</th><th>目前角色</th><th>審核與角色指派</th></tr></thead><tbody>
<?php foreach ($accounts as $account): ?>
<tr><td><?= esc($account->username) ?></td>
<td><?= esc(['approved' => '已核准', 'rejected' => '已退件', 'banned' => '已停用'][$account->status ?? ''] ?? '待審核') ?></td>
<td><?= esc(implode(', ', $account->getGroups())) ?></td><td>
<?php if ((int) $account->id !== (int) auth()->id()): ?>
<form method="post" action="<?= site_url('admin/accounts/' . $account->id) ?>">
<?= csrf_field() ?>
<select name="role" aria-label="指派角色">
<?php foreach ($roles as $key => $role): ?>
<option value="<?= esc($key) ?>" <?= $account->inGroup($key) ? 'selected' : '' ?>><?= esc($role['title']) ?></option>
<?php endforeach ?>
</select>
<button name="status" value="approved">核准並儲存角色</button>
<button name="status" value="rejected">退件</button>
</form>
<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table></main></html>
