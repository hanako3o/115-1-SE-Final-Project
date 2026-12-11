<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>物品管理<?= $this->endSection() ?>
<?= $this->section('hero') ?>
<div>
    <p class="crumb">預約借用 ／ 管理</p>
    <h1>物品管理</h1>
    <p class="lead-text">庫存是總數。同一時段借出的數量合計不會超過庫存。</p>
</div>
<div class="stats">
    <div class="stat"><b><?= count($items) ?></b><span>種物品</span></div>
    <div class="stat"><b><?= array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items)) ?></b><span>件總庫存</span></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="rsv-panel">
            <?php if ($items === []): ?>
                <div class="rsv-empty"><p class="mb-0">還沒有物品，從右邊新增第一項。</p></div>
            <?php else: ?>
            <div class="table-responsive">
            <table class="table rsv-table align-middle">
                <caption class="visually-hidden">物品清單</caption>
                <thead><tr><th scope="col">物品名稱</th><th scope="col" style="width: 8rem">庫存</th><th scope="col"><span class="visually-hidden">操作</span></th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): $formId = 'item-' . (int) $item['id']; ?>
                    <tr>
                        <td><input class="form-control" form="<?= $formId ?>" name="name" maxlength="50" required value="<?= esc($item['name'], 'attr') ?>" aria-label="物品名稱"></td>
                        <td><input class="form-control" form="<?= $formId ?>" type="number" name="quantity" min="0" max="999" required value="<?= esc($item['quantity'], 'attr') ?>" aria-label="<?= esc($item['name'], 'attr') ?> 庫存"></td>
                        <td class="text-end">
                            <form id="<?= $formId ?>" method="post" action="<?= site_url('reservations/items/' . (int) $item['id']) ?>">
                                <?= csrf_field() ?><button class="btn btn-outline-primary btn-sm">儲存</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
            </div>
            <?php endif ?>
        </div>
    </div>
    <div class="col-lg-5">
        <form method="post" action="<?= site_url('reservations/items') ?>" class="rsv-panel p-4">
            <?= csrf_field() ?>
            <h2 class="rsv-section-title">新增物品</h2>
            <div class="mb-3">
                <label class="form-label" for="name">物品名稱</label>
                <input class="form-control" id="name" name="name" maxlength="50" required placeholder="例如：雷射筆" value="<?= esc(old('name', '', false), 'attr') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="quantity">庫存數量</label>
                <input class="form-control" type="number" id="quantity" name="quantity" min="0" max="999" required value="<?= esc(old('quantity', '1', false), 'attr') ?>">
            </div>
            <button class="btn btn-primary">新增物品</button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
