<?php

namespace App\Controllers;

use App\Libraries\RoomPhotos;
use App\Models\RoomModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\FloorPlans;
use Config\PanoramaExamples;

class Spaces extends BaseController
{
    public function index(): string
    {
        $plans = config(FloorPlans::class)->markers;
        $mapView = $this->request->getGet('view') === 'map';
        $rooms = $this->listedRooms();
        $roomsByFloor = array_fill_keys(array_keys($plans), []);
        foreach ($rooms as $room) {
            $roomsByFloor[$room['floor']][] = $room;
        }
        $floors = array_map('strval', array_keys($mapView ? $plans : $roomsByFloor));
        $floor = $this->selectedFloor($floors) ?? ($mapView ? '1F' : null);
        $cards = $floor === null ? $rooms : $roomsByFloor[$floor];
        $mapCards = $mapView ? array_values(array_filter($cards, static fn (array $room): bool => $room['registered'])) : $cards;

        $markers = [];
        if ($mapView && $floor !== null) {
            $markers = $plans[$floor] ?? [];
            foreach ($mapCards as $room) {
                if ($room['map_x'] !== null && $room['map_y'] !== null) {
                    $markers[$room['code']] = [(float) $room['map_x'], (float) $room['map_y']];
                }
            }
        }

        return view('spaces/index', [
            'mapView' => $mapView,
            'floors' => $floors,
            'floor' => $floor,
            'cards' => $mapCards,
            'markers' => $markers,
        ]);
    }

    public function show(string $id): string
    {
        $room = $this->findRoom($id);
        return $this->renderRoom($room);
    }

    public function catalogRoom(string $code): string|RedirectResponse
    {
        $gallery = (new RoomPhotos())->catalog()[$code] ?? null;
        if ($gallery === null) {
            throw PageNotFoundException::forPageNotFound('找不到這間教室。');
        }

        $room = model(RoomModel::class)->where('code', $code)->first();
        if ($room !== null) {
            return redirect()->to(url_to('spaces.show', $room['id']));
        }

        return $this->renderRoom([
            'code' => $code,
            'name' => $gallery['name'],
            'floor' => $gallery['floor'],
        ]);
    }

    public function photo(string $id, string $file): ResponseInterface
    {
        $image = (new RoomPhotos())->uploadedImage((int) $id, $file);
        $content = $image === null ? false : @file_get_contents($image['path']);
        if ($content === false) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->setHeader('Content-Type', $image['mime'])
            ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($content);
    }

    private function renderRoom(array $room): string
    {
        $media = new RoomPhotos();
        $photos = $media->forRoom($room);
        $panorama = $this->panoramaPath($room['code']);

        return view('spaces/show', [
            'room' => $room,
            'capacity' => $media->catalog()[$room['code']]['capacity'] ?? null,
            'photos' => array_values($photos['photos']),
            'cover' => $photos['cover'],
            'panoramaUrl' => $panorama === null ? null : base_url($panorama),
            'panoramaExample' => isset(config(PanoramaExamples::class)->rooms[$room['code']]),
        ]);
    }

    public function panorama(string $id): RedirectResponse
    {
        $room = $this->findRoom($id);
        $path = $this->panoramaPath($room['code']);
        if ($path === null) {
            throw PageNotFoundException::forPageNotFound('此教室尚未提供全景照片。');
        }

        return redirect()->route('spaces.show', [$id]);
    }

    public function panoramaCredits(): string
    {
        return view('spaces/panorama_credits', ['examples' => config(PanoramaExamples::class)->rooms]);
    }

    public function reserve(string $id): RedirectResponse
    {
        $room = $this->findRoom($id);

        return redirect()->to(site_url('reservations/new') . '?' . http_build_query(['room_id' => $room['id']]));
    }

    private function listedRooms(): array
    {
        $media = new RoomPhotos();
        $catalog = $media->catalog();
        $registeredRooms = array_column(model(RoomModel::class)->orderBy('code')->findAll(), null, 'code');
        $rooms = [];

        foreach ($catalog + $registeredRooms as $code => $entry) {
            $room = $registeredRooms[$code] ?? null;
            $photos = $media->forRoom($room ?? ['code' => $code]);
            $photoUrls = array_values(array_map(static fn (array $p): string => (string) $p['url'], $photos['photos']));
            $rooms[] = [
                'id' => $room !== null ? (int) $room['id'] : null,
                'name' => $room['name'] ?? $entry['name'],
                'code' => (string) $code,
                'floor' => $room['floor'] ?? $entry['floor'],
                'capacity' => $entry['capacity'] ?? null,
                'description' => trim((string) ($room['description'] ?? '')),
                'cover' => $photos['cover'],
                'photos' => array_slice($photoUrls, 0, 6),
                'hasPanorama' => $this->panoramaPath((string) $code) !== null,
                'map_x' => isset($room['map_x']) && $room['map_x'] !== null ? (float) $room['map_x'] : null,
                'map_y' => isset($room['map_y']) && $room['map_y'] !== null ? (float) $room['map_y'] : null,
                'registered' => $room !== null,
                'url' => $room === null ? url_to('spaces.catalog', $code) : url_to('spaces.show', $room['id']),
                'reserveUrl' => $room === null ? null : url_to('spaces.reserve', $room['id']),
            ];
        }

        return $rooms;
    }

    private function selectedFloor(array $floors): ?string
    {
        $floor = $this->request->getGet('floor');

        return is_string($floor) && in_array($floor, $floors, true) ? $floor : null;
    }

    private function findRoom(string $id): array
    {
        $room = model(RoomModel::class)->find($id);
        if ($room === null) {
            throw PageNotFoundException::forPageNotFound('找不到這間教室。');
        }

        return $room;
    }

    private function panoramaPath(string $code): ?string
    {
        if (! preg_match('/\A[A-Za-z0-9_-]+\z/', $code)) {
            return null;
        }

        $path = 'images/panoramas/' . $code . '.jpg';

        return is_file(FCPATH . $path) ? $path : null;
    }
}
