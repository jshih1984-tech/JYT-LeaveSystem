# Vue 3 + Laravel + MySQL 遷移計畫

目前根目錄的 `backend.py`、`index.html`、`app.js` 是可操作原型。

新增正式架構：

```text
laravel-api/    Laravel API + MySQL migration + Sanctum + Mail + Excel
vue-frontend/   Vue 3 + Vite frontend
```

## 遷移對照

| 原型功能 | Laravel/Vue 對應 |
|---|---|
| Python login API | `laravel-api/app/Http/Controllers/Api/AuthController.php` |
| SQLite employees/users | Laravel migrations + Eloquent models |
| 請假申請 | `LeaveRequestController@store` |
| 主管簽核 | `LeaveRequestController@update` |
| 假別餘額 | `employee_leave_balances` + `EmployeeLeaveBalance` |
| mail 通知 | `LeaveApprovalRequestedMail` + `mail_notifications` |
| Excel 匯出 | `LeaveSummaryExport` |
| 原生 JS 前端 | `vue-frontend/src/App.vue` |

## 建議執行順序

1. 安裝 PHP 8.2+、Composer、MySQL、Node.js。
2. 用 `composer create-project laravel/laravel laravel-api` 建立完整 Laravel 專案。
3. 將本次新增的 `laravel-api/app`、`database`、`routes` 等檔案合併到完整 Laravel 專案。
4. 執行 `composer require laravel/sanctum maatwebsite/excel`。
5. 建立 MySQL database：`leave_approval`。
6. 設定 `laravel-api/.env`。
7. 執行 `php artisan install:api` 與 `php artisan migrate --seed`。
8. 啟動 Laravel：`php artisan serve --host=127.0.0.1 --port=8000`。
9. 在 `vue-frontend` 執行 `npm install`。
10. 啟動 Vue：`npm run dev`。

## 目前環境限制

這台執行環境目前找不到 `php` 與 `composer`，所以本次無法直接安裝 Laravel vendor 或實際啟動 Laravel。已提供可搬移到正式 Laravel 環境的原始碼骨架與 migration。
