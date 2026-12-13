<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>物品管理<?= $this->endSection() ?>
<?= $this->section('heading') ?>
    <h1>物品管理</h1>
    <p>共 <?= count($items) ?> 種物品、<?= array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items)) ?> 件庫存。庫存是總數，同一時段借出的數量合計不會超過庫存。</p>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="rsv-split">
    <section class="rsv-card rsv-table-card" aria-labelledby="itemListTitle">
        <h2 class="rsv-section-title rsv-card-head" id="itemListTitle">物品清單</h2>
        <?php if ($items === []): ?>
            <div class="rsv-empty is-flat"><p>還沒有物品，從「新增物品」建立第一項。</p></div>
        <?php else: ?>
        <table class="rsv-table rsv-item-table">
            <caption class="rsv-sr">物品清單，可直接修改名稱與庫存後儲存</caption>
            <thead><tr><th scope="col">物品名稱</th><th scope="col">庫存</th><th scope="col"><span class="rsv-sr">操作</span></th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): $formId = 'item-' . (int) $item['id']; ?>
                <tr>
                    <td><input class="rsv-input" form="<?= $formId ?>" name="name" maxlength="50" required value="<?= esc($item['name'], 'attr') ?>" aria-label="物品名稱"></td>
                    <td class="rsv-qty"><input class="rsv-input" form="<?= $formId ?>" type="number" name="quantity" min="0" max="999" required value="<?= esc($item['quantity'], 'attr') ?>" aria-label="<?= esc($item['name'], 'attr') ?> 庫存"></td>
                    <td class="rsv-cell-action">
                        <form id="<?= $formId ?>" method="post" action="<?= esc(site_url('reservations/items/' . (int) $item['id']), 'attr') ?>">
                            <?= csrf_field() ?><button class="rsv-btn is-secondary is-small">儲存</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <?php endif ?>
    </section>

    <form method="post" action="<?= esc(site_url('reservations/items'), 'attr') ?>" class="rsv-card rsv-card-pad" aria-labelledby="itemNewTitle">
        <?= csrf_field() ?>
        <h2 class="rsv-section-title" id="itemNewTitle">新增物品</h2>
        <div class="rsv-field">
            <label class="rsv-label" for="name">物品名稱</label>
            <input class="rsv-input" id="name" name="name" maxlength="50" required placeholder="例如：雷射筆" value="<?= esc(is_scalar($v = old('name', '', false)) ? (string) $v : '', 'attr') ?>">
        </div>
        <div class="rsv-field">
            <label class="rsv-label" for="quantity">庫存數量</label>
            <input class="rsv-input" type="number" id="quantity" name="quantity" min="0" max="999" required value="<?= esc(is_scalar($v = old('quantity', '1', false)) ? (string) $v : '1', 'attr') ?>">
        </div>
        <button class="rsv-btn">新增物品</button>
    </form>
</div>
<?= $this->endSection() ?>
