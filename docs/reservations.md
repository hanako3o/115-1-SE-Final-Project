# 模組二：空間／物品預約借用

負責：tenyeeming。路由 `/reservations`，路由檔 `app/Config/Routes/reservations.php`（由 `Config\Routing::$routeFiles` 載入，不動共用的 `Routes.php`）。

## 功能

| 路由 | 權限 | 功能 |
|---|---|---|
| `GET /reservations` | 登入 | 我的借用紀錄；待審的可以取消 |
| `GET /reservations/new` | 登入 | 預約表單，順序是 ① 日期和時段 → ② 教室（只標出那個時段能不能借）→ ③ 用途和器材。可帶 `?room_id=&date=&start_period=` 預先填好（舊的 `start_hour=` 也接受，會換成那個時間對應的節次） |
| `GET /reservations/availability?date=&start_period=&end_period=` | 登入 | 表單用的 JSON：每間教室 `free`／`booked`／`course` 與每項器材剩幾個。不含別人的身分和用途；時段不合法回 400 與原因代碼 |
| `POST /reservations` | 登入 | 送出預約 |
| `POST /reservations/{id}/cancel` | 登入（本人） | 取消自己的待審預約 |
| `GET /reservations/calendar` | 登入 | 教室週視圖（FullCalendar），可帶 `?room_id=`；點空白時段直接帶到預約表單 |
| `GET /reservations/events` | 登入 | 週視圖用的 JSON |
| `GET /reservations/admin` | admin | 借用管理：依狀態、教室、日期篩選 |
| `GET /reservations/admin/{id}` | admin | 單筆明細與處理歷程 |
| `GET /reservations/admin/logs` | admin | 操作紀錄：上方「目前待處理」，下方事件列表（等級、類別、操作人、日期篩選，每頁 50 筆） |
| `POST /reservations/admin/{id}/approve｜reject｜checkout｜return` | admin | 核准、退件（需填原因）、註記領用、註記歸還 |
| `GET/POST /reservations/items` | admin | 物品與庫存管理 |

狀態流程：`pending` 待審 → `approved` 核准 → `checked_out` 已領用 → `returned` 已歸還；待審也可能變成 `rejected` 退件或 `cancelled` 取消。

時段規則：以學校節次為單位（`TimeSlot::PERIODS`），可連續借好幾節，中間的下課時間算在內（借 b–c 節存成 09:10–11:00）。最多預約 90 天內，每人同時最多 5 筆待審。待審、核准、已領用的預約佔用教室和物品。

| 節次 | a | b | c | d | z | e | f | g | h | i | j | k | l | m |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| 時間 | 08:10–09:00 | 09:10–10:00 | 10:10–11:00 | 11:10–12:00 | 12:10–13:00 | 13:30–14:20 | 14:30–15:20 | 15:30–16:20 | 16:30–17:20 | 17:30–18:20 | 18:30–19:20 | 19:30–20:20 | 20:30–21:20 | 21:30–22:20 |

學校另有 x（06:10）、y（07:10）兩節，不開放借用。資料庫仍存起訖時間（`start_time`、`end_time`），所以和排課模組的課程照時間比對衝突；畫面上剛好對上節次的會顯示成「b–c 節 09:10–11:00」。

## 資料表（migration `2026-12-08-100000_CreateReservationTables`）

| 表 | 用途 |
|---|---|
| `items` | 可借用物品與庫存 |
| `reservations` | 預約；`user_id` 對應 Shield `users.id`，`room_id` 對應模組一 `rooms.id`（不設外鍵） |
| `reservation_items` | 每筆預約借的物品與數量 |
| `reservation_logs` | 處理歷程：誰、何時、從哪個狀態變成哪個狀態、意見、IP。只新增不修改 |
| `reservation_audit_logs` | 操作紀錄（migration `2026-12-13-100000_CreateReservationAuditLogs`，建表時把既有歷程搬進來）。只新增不修改 |

## 操作紀錄（`App\Libraries\Reservations\AuditLog`）

| 等級 | 記什麼 |
|---|---|
| 一般 | 送出、核准、領用、歸還、新增或修改器材 |
| 注意 | 退件、本人取消；申請被擋（原因代碼：`room_booked` 時段已被預約、`course_conflict` 撞課、`stock_short` 器材不足、`pending_limit` 待審超過上限、`past_time`、`too_far`、`invalid_*`）；處理被擋（`comment_required`、`stale` 畫面過期或重複送出、`race` 兩人同時處理、核准時才發現衝突）；`stock_below_booked` 庫存調得比之後已借出的還少 |
| 異常 | 非管理員打開或送出管理功能（`StaffAccessAudit` filter，掛在模組路由上、排在 group filter 前）；取消別人的預約（`not_owner`）；審自己的申請（`self_review`）；預約從來沒到過該狀態卻送出下一步（`never_in_state`，正常畫面做不到） |

被擋下的申請只記原因、教室和時段，不記使用者填的用途。寫紀錄失敗不會讓使用者的操作失敗。

頻率限制（`ReservationThrottle`，每個帳號各自計）：送出預約 10 分鐘 10 次、查空位每分鐘 60 次、取消與管理操作每分鐘 30 次。超過時查空位回 429、表單導回並顯示等待秒數，操作紀錄記「異常」`rate_limited`（同一帳號同一類一分鐘只記一次）。表單送出後按鈕會鎖住（`forms.js`），防連點。

紀錄寫入前會把換行與控制字元換成空白，使用者輸入的教室名、器材名不能偽造出假的紀錄行。

保存期限：`php spark reservations:audit-prune`（預設清掉 180 天前紀錄的 IP，`--days` 改天數、`--delete` 整筆刪除）。網站帳號對紀錄只能新增，要用跑 migration 的帳號執行。

「目前待處理」由 `ReservationAlerts` 依現在的資料計算：逾期未歸還、核准後被課程撞到（異常）；時段開始仍未審核、逾期未領用（注意）。

示範資料：`php spark db:seed ReservationDemoSeeder`（物品；有教室和帳號時再加幾筆不同狀態的預約）。

## 和其他模組的對接

預約模組不直接 join 別人的表，讀別人的資料都集中在 `app/Libraries/Reservations/` 的介接類別。別的模組改表時，只需要改對應的一個檔案。

### 模組一：空間查詢（`rooms`）

- 預約模組讀 `RoomDirectory`，**只依賴 `rooms.id` 和 `rooms.name`**；有 `code` 欄位時顯示成「code name」（名稱已含編號就不重複）。
- 教室卡片的實拍縮圖與容納人數讀模組一的 `App\Libraries\RoomPhotos`（唯讀）；沒有這支或讀取失敗就只顯示文字。
- 教室卡片另外會讀 `floor`、`type`、`capacity`，欄位存在才顯示，沒有也不會壞。
- `rooms` 表還沒建立時，預約頁面會顯示「尚無教室資料」，不會壞掉。
- 請在教室詳情頁加上兩個連結：
  - 預約這間：`site_url('reservations/new?room_id=' . $room['id'])`
  - 看這間的週視圖：`site_url('reservations/calendar?room_id=' . $room['id'])`
- 刪除教室前，請先確認 `reservations` 裡沒有這間教室未結束的預約（待審、核准、已領用）。

### 模組三：志願排課（`schedules`）

- 預約模組讀 `ScheduleDirectory`，依賴欄位：`room_id`、`course_name`、`schedule_date`、`day_of_week`（1=週一…7=週日，與 `date('N')` 相同）、`start_time`、`end_time`、`status`。
  - `schedule_date` 有值：單次課程；為空：依 `day_of_week` 每週重複。
  - `status` 為 `rejected` 或 `cancelled` 的課程不佔用教室，其他狀態都算。
- 預約時會檢查課程，撞到就擋下並顯示課名；週視圖也會用紫色顯示課程。
- 排課新增、修改、拖拉課程時，可以呼叫預約模組檢查有沒有撞到借用：

  ```php
  $conflicts = (new \App\Libraries\Reservations\ReservationAvailability())
      ->conflictingReservations($roomId, $date, '09:00', '11:00');
  // 回傳仍佔用中的預約陣列，空陣列代表沒有衝突
  ```

- 目前 `feature/scheduling` 的 `room_id` 是手動輸入的數字。模組一的 `rooms` 上線後，建議改成下拉選單，才能和預約對到同一間教室。

### 共用帳號（Shield）

- 使用者名稱經過 `UserDirectory`（用 Shield 的 provider），不直接查 `users` 表。
- 時區：共用設定 `app/Config/App.php` 目前是 `UTC`。預約模組自己的時間一律用 `Asia/Taipei`（`TimeSlot::TIMEZONE`），共用設定改成台北時間後也不受影響。

## 畫面

- 配色參考暨大校網（深藍 `#1d3776`、金黃 `#f3af3d`）和資管系網（藍 `#145e9d`、深藍科技感橫幅）。頁首工具列的「空間查詢」「志願排課」連結，要等對方的路由合併進來才會出現。
- 版型 `app/Views/reservations/layout.php`；樣式 `public/assets/reservations/reservations.css`（全部掛在 `body.rsv` 底下，不影響其他模組）；預約表單的互動在 `public/assets/reservations/booking.js`。
- 外部資源：Bootstrap 5.3.0、FullCalendar 6.1.11（與排課分支同版）、Google Fonts 的 Noto Sans TC。demo 現場若沒有網路，字體會退回微軟正黑體，Bootstrap 和 FullCalendar 則需要改成本機檔案。
- 預約表單的時段條讀 `/reservations/events`，即時標出已預約與上課中的時段；JS 沒載入時，開始和結束的下拉選單仍可使用。

## 權限分離

權限表集中在 `app/Libraries/Reservations/ReservationPolicy.php`：

| 動作 | member | teacher | admin |
|---|---|---|---|
| 預約、看自己的紀錄、取消自己的待審 | ✓ | ✓ | ✓ |
| 週視圖看到別人的用途 | | | ✓ |
| 審核（核准、退件） | | | ✓，但不能審自己的申請 |
| 註記領用、歸還；物品管理 | | | ✓ |

- **帳號審核**：沿用共用登入。`users.status` 不是 `approved` 的帳號（待審、退件），`session` filter 每次請求都會把它登出。
- **三層檢查**：路由用 `group:` filter 先擋 → 控制器 `initController` 再檢查一次 → 服務層檢查本人與職責分離。路由設定出錯時也不會直接開放。
- **職責分離**：申請人不能審核自己的申請；管理員自己借用，要由另一位管理員審。畫面上也不會出現審核按鈕。
- **資料庫帳號**（建議，需主整合者同意）：`docs/sql/db-privileges.sql`。網站帳號只能讀寫資料、不能建表刪表；`reservation_logs`、`reservation_audit_logs` 只能新增；migration 用另一個帳號跑。

## 資料安全

| 面向 | 做法 |
|---|---|
| SQL 注入 | 只用 Query Builder，使用者輸入一律當「值」綁進查詢，欄位名稱都寫死或白名單；沒有拼字串的 SQL |
| 網址參數 | ID 用 `TimeSlot::positiveInt()` 嚴格驗證（不用 `(int)`，因為 `(int) '1 OR 1=1'` 會變成 1）；日期整串格式都要對；狀態只接受白名單 |
| 越權存取 | `user_id` 一律取 `auth()->id()`；取消別人的預約回 404 |
| 狀態竄改、重複操作 | 狀態更新帶 `WHERE status = 原狀態`，同時操作只有一個成功；不合法的轉換擋下 |
| 欄位竄改 | 寫入欄位由程式組出，不直接存整包表單 |
| 輸入驗證 | 日期、整點時段、用途長度、物品存在且數量 0–20、90 天內、每人最多 5 筆待審 |
| 不合法字元 | `invalidchars` filter，非 UTF-8 或控制字元直接回 400 |
| XSS | View 一律 `esc()`；前端只用 `textContent` |
| CSRF | 全站 CSRF；會改資料的動作只接受 POST |
| 安全標頭 | `secureheaders` filter：`X-Frame-Options: SAMEORIGIN`（防點擊劫持）、`X-Content-Type-Options: nosniff`、`Referrer-Policy: same-origin` |
| 自動路由 | 共用設定已關閉（`$autoRoute = false`），控制器只能經過有 filter 的路由進入 |
| 隱私 | 週視圖上別人的預約只顯示「已預約」，不顯示是誰、用途 |
| 稽核 | `reservation_logs` 記下每次狀態變更（誰、何時、IP）；`reservation_audit_logs` 另外記被擋下的申請與越權嘗試，管理員在「操作紀錄」頁查看 |
| 上線設定 | `.env` 的 `CI_ENVIRONMENT` 要設成 `production`，錯誤訊息才不會把 SQL 和檔案路徑顯示給使用者 |

已知限制：送出時的衝突檢查沒有鎖資料列，兩個人在同一瞬間送出同一時段，理論上都可能成功；管理員核准時會再檢查一次衝突，可以攔下這種情況。

## 測試

```powershell
php -d extension=sqlite3 vendor/bin/phpunit --no-coverage tests/feature/ReservationsTest.php
```

測試會在測試資料庫自建最小欄位版本的 `rooms` 和 `schedules`。
