<?php
$media = new \App\Libraries\RoomPhotos();
$rooms = array_column(model(\App\Models\RoomModel::class)->findAll(), null, 'code');
$slides = [];
foreach ($media->catalog() + $rooms as $code => $entry) {
    $room = $rooms[$code] ?? ['code' => $code, 'name' => $entry['name']];
    $images = $media->forRoom($room);
    $photo = $images['photos'] === [] ? $images['cover'] : $images['photos'][array_key_first($images['photos'])];
    if ($photo !== null) {
        $slides[] = ['url' => $photo['url'], 'name' => $room['name']];
    }
}
shuffle($slides);
$slides = array_slice($slides, 0, 8);
?>
<figure class="login-photo" data-slideshow>
    <?php foreach ($slides as $index => $slide): ?>
        <img <?= $index === 0 ? 'class="slide-current" src' : 'data-src' ?>="<?= esc($slide['url'], 'attr') ?>"
            data-room="<?= esc($slide['name'], 'attr') ?>" alt="">
    <?php endforeach ?>
    <?php if ($slides !== []): ?>
        <figcaption><span><?= esc($slides[0]['name']) ?></span></figcaption>
    <?php endif ?>
</figure>
