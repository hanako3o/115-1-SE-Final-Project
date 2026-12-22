<?php

namespace App\Controllers;

use App\Libraries\Reservations\RoomDirectory;
use App\Libraries\Reservations\RoomUsageGrid;
use App\Libraries\Reservations\TimeSlot;
use App\Libraries\RoomPhotos;
use App\Models\RoomModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\FloorPlans;
use Config\PanoramaExamples;

class Spaces extends BaseController
{
    /** 首頁 /：預設先看「借用情況」。帶 view=list、view=map 或舊網址 /?floor=… 時照舊顯示清單、平面圖。 */
    public function home(): string
    {
        // 首頁預設是教室清單；?view=usage、帶 room_id 或 date 時是借用情況
        $request = $this->request;
        if ($request->getGet('view') === 'usage' || $request->getGet('room_id') !== null || $request->getGet('date') !== null) {
            return $this->usage();
        }

        return $this->index();
    }

    /** /spaces：預設是教室清單 */
    public function index(): string
    {
        if ($this->request->getGet('view') === 'usage') {
            return $this->usage();
        }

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
            'usageView' => false,
            'weekMode' => false,
            'mapView' => $mapView,
            'floors' => $floors,
            'floor' => $floor,
            'cards' => $mapCards,
            'markers' => $markers,
        ]);
    }

    /** 首頁「借用情況」：不用登入就能看每間教室一週的借用與上課時段（別人的借用只顯示狀態）。 */
    /**
     * 借用情況：預設是「全部教室總覽」（一天 × 每一節）；帶 room_id 時改看單間教室整週的週曆。
     */
    private function usage(): string
    {
        $rooms = (new RoomDirectory())->details();
        $requestedRoom = TimeSlot::positiveInt($this->request->getGet('room_id'));
        $weekMode = $requestedRoom > 0;
        $roomId = array_key_exists($requestedRoom, $rooms) ? $requestedRoom : (int) (array_key_first($rooms) ?? 0);

        // 總覽的日期：預設今天；格式不對或超出可查範圍（前 30 天到可預約的最後一天）就回到今天
        $today = TimeSlot::now()->toDateString();
        $date = $this->request->getGet('date');
        $earliest = TimeSlot::now()->subDays(30)->toDateString();
        $latest = TimeSlot::now()->addDays(TimeSlot::MAX_DAYS_AHEAD)->toDateString();
        if (! is_string($date) || ! TimeSlot::isValidDate($date) || $date < $earliest || $date > $latest) {
            $date = $today;
        }

        return view('spaces/index', [
            'mapView' => false,
            'usageView' => true,
            'weekMode' => $weekMode,
            'floors' => [],
            'floor' => null,
            'cards' => [],
            'markers' => [],
            'rooms' => $rooms,
            'roomId' => $roomId,
            'calendarAction' => base_url(),
            'grid' => $weekMode ? [] : (new RoomUsageGrid())->forDate($date),
            'gridDate' => $date,
            'gridToday' => $today,
            'gridEarliest' => $earliest,
            'gridLatest' => $latest,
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
