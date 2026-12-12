<?php $photoAction = esc(url_to('admin.spaces.photos', $room['id']), 'attr'); ?>
<section id="room-photos" class="photo-manager" aria-labelledby="room-photos-title">
    <h2 id="room-photos-title">教室照片</h2>
    <p>可上傳 JPG、PNG 或 WebP，每張最多 2 MB。</p>
    <?php if (session('photoError')): ?>
        <p class="form-error" role="alert"><?= esc(session('photoError')) ?></p>
    <?php endif ?>
    <?php if (session('photoMessage')): ?>
        <p class="account-notice" role="status"><?= esc(session('photoMessage')) ?></p>
    <?php endif ?>

    <h3>封面</h3>
    <?php if ($media['cover'] !== null): ?>
        <img class="edit-cover" src="<?= esc($media['cover']['url'], 'attr') ?>" alt="目前的教室封面">
    <?php else: ?>
        <p>目前沒有封面。</p>
    <?php endif ?>
    <form class="photo-actions" method="post" enctype="multipart/form-data" action="<?= $photoAction ?>">
        <?= csrf_field() ?>
        <label>選擇新封面 <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        <button class="action-button" name="operation" value="cover">上傳封面</button>
        <?php if ($media['customCover']): ?>
            <button class="review-reject" name="operation" value="restore">還原預設封面</button>
        <?php endif ?>
    </form>

    <h3>相簿</h3>
    <form class="photo-actions" method="post" enctype="multipart/form-data" action="<?= $photoAction ?>">
        <?= csrf_field() ?>
        <label>選擇照片 <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>
        <button class="action-button" name="operation" value="add">新增相片</button>
    </form>
    <ul class="photo-editor-list">
        <?php $number = 0 ?>
        <?php foreach ($media['photos'] as $key => $photo): ?>
            <?php ++$number ?>
            <li>
                <img src="<?= esc($photo['url'], 'attr') ?>" alt="相片 <?= $number ?>" loading="lazy">
                <form class="photo-actions" method="post" enctype="multipart/form-data" action="<?= $photoAction ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="photo_key" value="<?= esc($key, 'attr') ?>">
                    <label>替換相片 <?= $number ?> <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                    <button class="action-button" name="operation" value="replace">上傳替換</button>
                    <button class="review-reject" name="operation" value="remove" aria-label="移除相片 <?= $number ?>">移除</button>
                </form>
            </li>
        <?php endforeach ?>
    </ul>
</section>
