# 管院空間服務｜軟體工程期末專題

三個模組共用 CodeIgniter 4、MySQL 和 Shield 的使用者 ID。相依套件版本由 `composer.lock` 固定。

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
   app.baseURL = 'http://localhost:8080/'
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
   php spark serve
   ```

   開啟 [本機首頁](http://localhost:8080/)，點選「申請一般帳號」。網站入口依 `app.baseURL` 與 `app.indexPage` 產生。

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

執行 migration 後，可用 `php spark db:seed RoomSeeder` 匯入示範教室，再從首頁點「查詢教室」開啟公開清單。Seeder 依教室編號跳過既有資料。借用和排課模組使用 `rooms.id` 作為 `room_id`，教室編號顯示使用 `rooms.code`。

管理員可從會員頁進入「教室管理」。系統會拒絕刪除已有借用或排課紀錄的教室，包含歷史紀錄。

首頁可進入三個模組。教室詳細頁的「預約這間教室」會預先帶入教室，訪客可以先登入再接續操作。志願排課使用相同的教室清單，借用和排課都會檢查對方已使用的時段。

`/spaces/map` 可依樓層瀏覽教室。取得實際平面圖後，將圖片放在 `public/` 下，於 `app/Config/FloorPlans.php` 登記樓層、相對於 `public/` 的圖片路徑及各教室的位置。每個樓層使用 `['image' => 'images/floors/1f.webp', 'markers' => ...]`，標記以教室編號為鍵，`x` 和 `y` 分別表示從圖面左側和上側起算的百分比。

要加入教室全景，將 2:1 的等距柱狀投影 JPEG 依教室編號命名，例如 `public/images/panoramas/112.jpg`。支援英數字、連字號和底線的編號。檔案放入後，教室詳細頁會出現「查看 360° 全景」。瀏覽器開啟全景頁時會從 jsDelivr 載入 Pannellum，頁面也提供原始照片的連結。

- 公開查詢使用 `/spaces`。登入後功能的路由加上 `['filter' => 'session']`，即可在每次請求檢查登入與審核狀態。
- 限定角色的路由同時套用兩個 filter，例如 `['filter' => ['session', 'group:teacher,admin']]`。公開註冊一律建立 `member`，管理員可指派 `member`、`teacher`、`admin`。
- 審核狀態存於 Shield 的 `users.status`。尚無審核紀錄的既有帳號也需核准。借用（`/reservations`）與排課（`/scheduling`）以 `auth()->id()` 關聯使用者，以 `room_id` 關聯模組一維護的教室。
- 各組員從更新後的 `main` 開功能分支，透過 PR 整合。各模組維護自己的 migration。
