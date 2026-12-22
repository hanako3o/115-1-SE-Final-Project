# 管院空間服務｜軟體工程期末專題

三個模組共用 CodeIgniter 4、MySQL 和 Shield 的使用者 ID。相依套件版本由 `composer.lock` 固定。

## 組員與分工

| 姓名 | GitHub | 負責模組 |
|---|---|---|
| 陳龍華 | [hanako3o](https://github.com/hanako3o) | 模組一：空間查詢與帳號 |
| 鄧俞明 | [tenyeeming](https://github.com/tenyeeming) | 模組二：預約借用 |
| 蘇資晉 | [s113213069-maker](https://github.com/s113213069-maker) | 模組三：志願排課 |

**陳龍華**

- 建立 CodeIgniter 4 專案、共用開發規範與 UI 風格規範
- 帳號：註冊、登入、管理員審核、角色管理、密碼顯示切換
- 教室清單、詳細頁、相簿、全景瀏覽、樓層平面圖
- 管理員的教室管理

**鄧俞明**

- 預約流程：先選時段再選教室、器材借用、時段衝突與庫存檢查
- 借用管理（核准、退件、領用、歸還）、物品管理、週曆
- 操作紀錄與異常分級、公開的借用情況總覽
- 登入與註冊次數限制、安全標頭、依身分顯示的會員首頁
- 預約與排課共用鎖，避免同時搶到同一時段

**蘇資晉**

- 志願排課的新增、修改、刪除，每週固定與單次日期兩種模式
- 週日曆檢視、拖曳調整、節次快選、衝堂提示
- 志願序、備註、管理員審核與退件原因、核准後鎖定、CSV 匯出
- 平面圖教室標記的位置設定、固定導覽列、回到最上面按鈕

## 直接匯入 SQL 檔（含示範資料）

`docs/sql/se_final_project.sql` 是 MySQL 格式的完整資料庫：全部資料表、18 間教室和示範用的帳號、預約、排課。完成下一節的步驟 1～3 後，用它代替 `php spark db:seed`。檔案會重建同名資料表，請匯入空的資料庫。

```powershell
mysql -u 你的帳號 -p --default-character-set=utf8mb4 se_final_project -e "source docs/sql/se_final_project.sql"
php spark migrate --all
```

示範帳號的密碼都是 `Spaces-Demo-8842`，只供本機示範，正式環境請勿使用。

| 身分 | 電子郵件 |
|---|---|
| 管理員 | admin1@example.test |
| 教師 | teacher1@example.test、teacher2@example.test |
| 會員 | member1@example.test、member2@example.test |
| 待審核 | student01@example.test |

## 從 clone 啟動網站

1. 準備 PHP 8.2 以上（開啟 intl、mbstring、mysqli）、Composer 2 與 MySQL。以下指令使用 PowerShell，在同一個專案目錄執行。

   ```powershell
   git clone https://github.com/hanako3o/115-1-SE-Final-Project.git
   cd 115-1-SE-Final-Project
   composer install
   if (!(Test-Path .env)) { Copy-Item env .env }
   ```

2. 在自己的 MySQL 建立資料庫，並準備有該資料庫建表及讀寫權限的帳號。已有資料庫可直接沿用。

   ```sql
   CREATE DATABASE IF NOT EXISTS se_final_project CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
   ```

3. 在本機 `.env` 取消註解並設定下列項目，替換帳號與密碼。每位組員各自保存這份檔案。

   ```ini
   CI_ENVIRONMENT = development
   app.baseURL = 'http://localhost/'
   app.indexPage = ''
   database.default.hostname = localhost
   database.default.database = se_final_project
   database.default.username = '你的 MySQL 帳號'
   database.default.password = '你的 MySQL 密碼'
   database.default.DBDriver = MySQLi
   database.default.port = 3306
   ```

4. 執行所有命名空間的 migration，再啟動網站。`migrate --all` 只套用尚未執行的 migration。

   ```powershell
   php spark migrate --all
   php spark migrate:status --all
   php spark serve --port 80
   ```

   開啟 [本機首頁](http://localhost/)，點選「申請一般帳號」。網址不帶 port、也不帶 `index.php`；網站入口依 `app.baseURL` 與 `app.indexPage` 產生。
   80 埠被別的程式（IIS、XAMPP 的 Apache 等）占用時，先關掉那個程式；真的要用別的 port，`--port` 和 `app.baseURL` 要一起改。

## Demo 或上線前

- `.env` 改成 `CI_ENVIRONMENT = production`：出錯時不會顯示程式碼、也不會出現除錯工具列。
- 有 HTTPS 時，`.env` 再加 `cookie.secure = true` 和 `app.forceGlobalSecureRequests = true`，登入的 cookie 只走加密連線。
- `composer audit` 檢查套件有沒有已知漏洞。
- 已經內建、不用另外設定：登入同一個 IP 5 分鐘 10 次、同一個 email 5 分鐘 5 次，註冊同一個 IP 1 小時 5 次（`App\Filters\AuthThrottle`）；全站安全標頭（`secureheaders`、`App\Filters\SecurityPolicy`）；密碼至少 10 個字元。

## 建立第一位管理員

在專案目錄另開終端機。先用 Shield 建立自己的帳號，依提示輸入密碼，看到建立成功後，再用相同使用者名稱核准並指派管理員。若剛透過網站建立自己的帳號，可直接執行第二行，並將名稱換成該帳號。

```powershell
php spark shield:user create -n teamadmin -e teamadmin@example.com
php spark accounts:approve-admin teamadmin
```

## 驗證註冊、審核與登入

1. 用管理員的電子郵件與密碼登入，從會員頁進入「帳號管理」。
2. 在另一個瀏覽器或無痕視窗註冊一般會員。嘗試登入會看到待審核訊息，直接開啟 `/index.php/account` 也會回到登入頁。
3. 在管理頁選取該帳號的角色後按「核准並儲存角色」。會員再次登入可看到會員頁。一般會員直接開啟 `/index.php/admin/accounts` 會回到首頁。
4. 管理員按「退件」後，會員重新整理會員頁會被登出，再次登入會看到退件訊息。設定空白 `app.indexPage` 時，以上網址可省略 `/index.php`。

PowerShell 7 可在專案根目錄執行下列回歸測試。PHPUnit 使用 SQLite3。Windows HTTP 測試會啟動獨立的暫存 SQLite 資料庫與本機伺服器，並在結束後清理。

```powershell
php -d extension=sqlite3 vendor/bin/phpunit --no-coverage
pwsh -File tests/shared-auth.ps1
```

## 模組接入方式

執行 migration 後，使用 `php spark db:seed RoomSeeder` 將管院相簿中的 18 個場地建檔。公開教室清單在 `/spaces`，可用「按樓層選」篩選場地。Seeder 依教室編號跳過既有資料。借用和排課模組使用 `rooms.id` 作為 `room_id`，教室編號顯示使用 `rooms.code`。

首頁 `/` 預設顯示「教室清單」，分頁依序是教室清單、借用情況、樓層平面圖。「借用情況」（`/?view=usage`）不用登入就能看：預設是「全部教室（一天）」總覽，每間教室每一節標成可借、已借、待審或上課，點可借的格子直接帶到預約表單（`/?date=YYYY-MM-DD` 換日期）；切到「單間教室（整週）」（`/?room_id=N`）是單間教室的週曆，和 `/reservations/calendar` 同一份。訪客只看到狀態和課程名稱，看不到借用人與用途。平面圖用下拉選單瀏覽 B1 至 5F。官方 PNG 位於 `public/images/floors/`，房號標記依原圖核對，位置設定存於 `app/Config/FloorPlans.php`。

管理員可從會員頁進入「教室管理」，預覽與更換封面，並新增、替換或移除相簿照片。上傳接受 2 MB 以內的 JPG、PNG、WebP，圖片存在 `writable/uploads/room-photos/`，部署備份時請和資料庫一併保存。系統會拒絕刪除已有借用或排課紀錄的教室，包含歷史紀錄。

首頁右上角的導覽列依身分顯示：訪客看到「借用情況」、申請帳號與登入；會員多了「預約借用」與會員頁；教師與管理員再多「志願排課」。教室詳細頁的「預約這間教室」會預先帶入教室，訪客可以先登入再接續操作。志願排課使用相同的教室清單，借用和排課都會檢查對方已使用的時段。

管院官網的教室封面和相簿照片放在 `public/images/rooms/`，依場地編號分資料夾。`app/Config/room-photos.json` 記錄圖片路徑、尺寸和官網來源。教室詳細頁依 `rooms.code` 顯示對應的相簿。

要加入教室全景，將 2:1 的等距柱狀投影 JPEG 依教室編號命名，例如 `public/images/panoramas/112.jpg`。支援英數字、連字號和底線的編號。檔案放入後，教室詳細頁上方就會顯示全景，從 jsDelivr 載入 Pannellum。

示意圖的來源及作者記錄在 `app/Config/PanoramaExamples.php`，公開授權資訊集中於 `/spaces/panorama-credits`。改用教室實拍照時，請移除對應的示意圖設定。

- 首頁 `/` 和 `/spaces` 都是公開教室清單；借用情況是 `/?view=usage`（帶 `room_id` 或 `date` 也會顯示借用情況）。登入後功能的路由加上 `['filter' => 'session']`，即可在每次請求檢查登入與審核狀態。
- 限定角色的路由同時套用兩個 filter，例如 `['filter' => ['session', 'group:teacher,admin']]`。公開註冊一律建立 `member`，管理員可指派 `member`、`teacher`、`admin`。
- 審核狀態存於 Shield 的 `users.status`。尚無審核紀錄的既有帳號也需核准。借用（`/reservations`）與排課（`/scheduling`）以 `auth()->id()` 關聯使用者，以 `room_id` 關聯模組一維護的教室。
- 各組員從更新後的 `main` 開功能分支，透過 PR 整合。各模組維護自己的 migration。
