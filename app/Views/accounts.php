<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>帳號管理<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="page-heading">
    <a class="back-link" href="<?= esc(site_url('account'), 'attr') ?>">返回<?= esc(App\Libraries\AccountHome::label()) ?></a>
    <h1>帳號管理</h1>
</div>
<?php if (session('message')): ?><p class="account-notice" role="status"><?= esc(session('message')) ?></p><?php endif ?>
<div class="account-table-wrap">
<table class="account-table"><caption>會員帳號（共 <?= count($accounts) ?> 位）</caption><thead><tr><th scope="col">使用者</th><th scope="col">狀態</th><th scope="col">目前角色</th><th scope="col">審核與角色指派</th></tr></thead><tbody>
<?php foreach ($accounts as $account): ?>
<tr class="<?= in_array($account->status, ['approved', 'rejected', 'banned'], true) ? '' : 'review-pending' ?>"><td><?= esc($account->username) ?></td>
<td><?= esc(['approved' => '已核准', 'rejected' => '已退件', 'banned' => '已停用'][$account->status ?? ''] ?? '待審核') ?></td>
<td><?= esc(implode('、', array_map(static fn ($key) => $roles[$key]['title'] ?? $key, $account->getGroups()))) ?></td><td>
<?php if ((int) $account->id !== (int) auth()->id()): ?>
<form class="review-actions" method="post" action="<?= esc(site_url('admin/accounts/' . $account->id), 'attr') ?>">
<?= csrf_field() ?>
<select name="role" aria-label="指派角色">
<?php foreach ($roles as $key => $role): ?>
<option value="<?= esc($key) ?>" <?= $account->inGroup($key) ? 'selected' : '' ?>><?= esc($role['title']) ?></option>
<?php endforeach ?>
</select>
<button class="action-button" name="status" value="approved">核准並儲存角色</button>
<button class="review-reject" name="status" value="rejected">退件</button>
</form>
<?php else: ?>
目前登入帳號
<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table>
</div>
<?= $this->endSection() ?>
