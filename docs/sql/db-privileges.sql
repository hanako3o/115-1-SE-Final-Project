-- 資料庫帳號權限分離（建議，需主整合者同意後由有管理權限的帳號執行）
--
-- 目的：
--   1. 網站平常用的帳號（se_app）只能讀寫資料，不能建表、刪表、改結構。
--      就算程式哪裡出了 SQL 注入，也沒辦法 DROP TABLE 或改權限。
--   2. 建表、改表只在跑 migration 時用另一個帳號（se_migrator）。
--   3. 稽核用的 reservation_logs、reservation_audit_logs 在資料庫層也只能新增、不能修改或刪除。
--
-- 使用方式：
--   - 把 se_final_project 換成實際資料庫名稱，兩個密碼換成各自的強密碼（不要 commit 真密碼）。
--   - 平常的 .env 用 se_app；要跑 `php spark migrate` 時，暫時把 .env 的帳號換成 se_migrator，跑完換回來。
--   - 其他模組新增資料表時，要在下面「網站帳號」區補上對應的 GRANT。
--
-- 注意：MySQL 的權限是「加總」的，給了整個資料庫的權限之後，沒辦法再針對單一表收回。
-- 所以網站帳號這裡一律逐表授權，不使用 se_final_project.* 。

CREATE USER IF NOT EXISTS 'se_migrator'@'localhost' IDENTIFIED BY 'CHANGE-ME-migrator';
CREATE USER IF NOT EXISTS 'se_app'@'localhost'      IDENTIFIED BY 'CHANGE-ME-app';

-- ---------- migration 帳號：可以建表、改表 ----------
GRANT ALL PRIVILEGES ON se_final_project.* TO 'se_migrator'@'localhost';

-- ---------- 網站帳號：只能讀寫資料 ----------
-- 共用：Shield 登入
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.users                  TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.auth_identities        TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.auth_logins            TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.auth_token_logins      TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.auth_remember_tokens   TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.auth_groups_users      TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.auth_permissions_users TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.settings               TO 'se_app'@'localhost';
GRANT SELECT                         ON se_final_project.migrations             TO 'se_app'@'localhost';

-- 模組二：預約借用
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.items             TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.reservations      TO 'se_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.reservation_items TO 'se_app'@'localhost';
GRANT SELECT, INSERT                 ON se_final_project.reservation_logs  TO 'se_app'@'localhost';  -- 只能新增
GRANT SELECT, INSERT                 ON se_final_project.reservation_audit_logs TO 'se_app'@'localhost';  -- 只能新增

-- 模組一、模組三：依各自的資料表補上，例如
-- GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.rooms     TO 'se_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON se_final_project.schedules TO 'se_app'@'localhost';

FLUSH PRIVILEGES;

-- 檢查
-- SHOW GRANTS FOR 'se_app'@'localhost';
-- 用 se_app 登入後執行，應該都被拒絕：
--   DROP TABLE se_final_project.reservations;
--   DELETE FROM se_final_project.reservation_logs;
