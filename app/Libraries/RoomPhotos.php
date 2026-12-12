<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use InvalidArgumentException;

class RoomPhotos
{
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private ?array $catalog = null;
    private ?array $savedSettings = null;

    public function catalog(): array
    {
        return $this->catalog ??= json_decode(
            file_get_contents(APPPATH . 'Config/room-photos.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        )['rooms'];
    }

    public function forRoom(array $room): array
    {
        $entry = $this->catalog()[$room['code']] ?? [];
        $id = (int) ($room['id'] ?? 0);
        $settings = $id > 0 ? $this->settings($id) : [];
        $defaults = array_column($entry['photos'] ?? [], null, 'file');
        $cover = $this->displayPhoto($settings['cover'] ?? null, $id)
            ?? $this->displayPhoto($entry['cover'] ?? null, $id);
        $photos = [];
        foreach (array_replace($defaults, $settings['gallery'] ?? []) as $key => $photo) {
            $visible = $this->displayPhoto($photo, $id);
            if ($visible !== null) {
                $photos[$key] = $visible;
            }
        }

        return ['cover' => $cover, 'photos' => $photos, 'customCover' => isset($settings['cover'])];
    }

    public function change(array $room, string $operation, string $key, ?UploadedFile $file): void
    {
        $id = (int) $room['id'];
        $saved = $this->settingRows()[$id] ?? null;
        $settings = $this->settings($id);
        $defaultPhotos = array_column($this->catalog()[$room['code']]['photos'] ?? [], null, 'file');
        $gallery = $settings['gallery'] ?? [];
        $current = array_replace($defaultPhotos, $gallery);
        if (! in_array($operation, ['cover', 'restore', 'add', 'replace', 'remove'], true)
            || (in_array($operation, ['replace', 'remove'], true) && ! isset($current[$key]))) {
            throw new InvalidArgumentException('找不到要變更的照片，請重新整理後再試。');
        }

        $upload = in_array($operation, ['cover', 'add', 'replace'], true) ? $this->store($file) : null;
        $old = null;
        if ($operation === 'cover' || $operation === 'restore') {
            $old = $settings['cover'] ?? null;
            $settings['cover'] = $upload;
        } elseif ($operation === 'add') {
            $settings['gallery'][$upload['upload']] = $upload;
        } else {
            $old = $gallery[$key] ?? null;
            if ($operation === 'remove' && ! isset($defaultPhotos[$key])) {
                unset($settings['gallery'][$key]);
            } else {
                $settings['gallery'][$key] = $upload;
            }
        }

        $db = db_connect();
        $table = $db->table('room_photo_settings');
        $revision = (int) ($saved['revision'] ?? 0);
        $row = ['revision' => $revision + 1, 'settings' => json_encode($settings, JSON_THROW_ON_ERROR)];
        $written = false;
        try {
            $written = $revision === 0
                ? $table->ignore()->insert($row + ['room_id' => $id])
                : $table->where('room_id', $id)->where('revision', $revision)->update($row);
            $written = $written && $db->affectedRows() === 1;
        } finally {
            $this->deleteUpload($written ? $old : $upload);
        }
        if (! $written) {
            throw new InvalidArgumentException('照片已由其他人更新，請重新整理後再試。');
        }
        $this->savedSettings = null;
    }

    public function uploadedImage(int $id, string $name): ?array
    {
        if (! preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $name)) {
            return null;
        }
        $settings = $this->settings($id);
        foreach ([$settings['cover'] ?? null, ...array_values($settings['gallery'] ?? [])] as $photo) {
            if (($photo['upload'] ?? null) === $name && is_file($this->directory() . $name)) {
                return ['path' => $this->directory() . $name, 'mime' => $photo['mime']];
            }
        }

        return null;
    }

    private function displayPhoto(?array $photo, int $id): ?array
    {
        if (isset($photo['upload']) && is_file($this->directory() . $photo['upload'])) {
            return $photo + ['url' => url_to('spaces.photo', $id, $photo['upload'])];
        }
        if (isset($photo['file']) && is_file(FCPATH . $photo['file'])) {
            return $photo + ['url' => base_url($photo['file'])];
        }

        return null;
    }

    private function settingRows(): array
    {
        return $this->savedSettings ??= array_column(db_connect()->table('room_photo_settings')->get()->getResultArray(), null, 'room_id');
    }

    private function settings(int $id): array
    {
        $json = $this->settingRows()[$id]['settings'] ?? '{}';

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    private function store(?UploadedFile $file): array
    {
        if ($file === null || ! $file->isValid() || $file->getSize() > 2 * 1024 * 1024) {
            throw new InvalidArgumentException('請選擇 2 MB 以內的照片。');
        }
        $size = @getimagesize($file->getTempName());
        $mime = $size['mime'] ?? '';
        if (! isset(self::TYPES[$mime]) || $size[0] * $size[1] > 25_000_000
            || (function_exists('finfo_open') && $file->getMimeType() !== $mime)) {
            throw new InvalidArgumentException('請上傳 2,500 萬像素以內的 JPG、PNG 或 WebP 照片。');
        }

        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        $file->move($this->directory(), $name);

        return ['upload' => $name, 'mime' => $mime, 'width' => $size[0], 'height' => $size[1]];
    }

    private function directory(): string
    {
        return WRITEPATH . 'uploads/room-photos/';
    }

    private function deleteUpload(?array $photo): void
    {
        if (isset($photo['upload']) && is_file($this->directory() . $photo['upload'])
            && ! @unlink($this->directory() . $photo['upload'])) {
            log_message('warning', 'Cannot remove superseded room photo: {name}', ['name' => $photo['upload']]);
        }
    }
}
