<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>教室管理<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <div class="page-heading">
        <a class="back-link" href="<?= esc(site_url('account'), 'attr') ?>">返回<?= esc(App\Libraries\AccountHome::label()) ?></a>
        <h1>教室管理</h1>
    </div>

    <div class="manage-actions">
        <a class="action-button" href="<?= esc(url_to('admin.spaces.new'), 'attr') ?>">新增教室</a>
        <?php if (session('message')): ?>
            <p role="status"><?= esc(session('message')) ?></p>
        <?php endif ?>
    </div>

    <?php if ($rooms === []): ?>
        <p class="empty-state">目前沒有教室資料。</p>
    <?php else: ?>
        <table>
            <caption>管理學院教室（共 <?= count($rooms) ?> 間）</caption>
            <thead>
                <tr>
                    <th scope="col">教室</th>
                    <th scope="col">樓層</th>
                    <th scope="col">操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rooms as $room): ?>
                    <tr>
                        <th scope="row">
                            <?php if ($room['cover'] !== null): ?>
                                <img class="manage-thumb" src="<?= esc($room['cover']['url'], 'attr') ?>" alt="" loading="lazy">
                            <?php endif ?>
                            <span class="room-code"><?= esc($room['code']) ?></span>
                            <span><?= esc($room['name']) ?></span>
                        </th>
                        <td><?= esc($room['floor']) ?></td>
                        <td>
                            <a class="room-edit" href="<?= esc(url_to('admin.spaces.edit', $room['id']), 'attr') ?>"
                                aria-label="編輯 <?= esc($room['name'], 'attr') ?>">編輯</a>
                            <a class="room-edit" href="<?= esc(url_to('admin.spaces.edit', $room['id']) . '#room-photos', 'attr') ?>">管理照片</a>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
<?= $this->endSection() ?>
