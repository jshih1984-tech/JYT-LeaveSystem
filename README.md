# 請假簽核系統

這個專案目前保留原本的前端原型與 SQLite 後端資料庫，並新增 Vue 3 + Laravel + MySQL 正式化架構骨架。

正式化目錄：

- `laravel-api/`：Laravel API、MySQL migration、Sanctum 登入、Mail、Excel 匯出
- `vue-frontend/`：Vue 3 + Vite 前端
- `MIGRATION_PLAN.md`：從原型遷移到正式架構的對照與步驟

## 啟動方式

先初始化資料庫：

```powershell
python backend.py --init-db
```

啟動後端與前端靜態頁：

```powershell
python backend.py --host 127.0.0.1 --port 8093
```

若要在送出簽核時寄 mail 通知簽核主管，先設定 SMTP 環境變數：

```powershell
$env:LEAVE_SMTP_HOST="smtp.example.com"
$env:LEAVE_SMTP_PORT="587"
$env:LEAVE_SMTP_USER="your-account@example.com"
$env:LEAVE_SMTP_PASSWORD="your-password-or-app-password"
$env:LEAVE_SMTP_FROM="your-account@example.com"
$env:LEAVE_SMTP_TLS="true"
python backend.py --host 127.0.0.1 --port 8093
```

若 SMTP 尚未設定，請假申請仍會成立，系統會將 mail 通知紀錄為 skipped。

開啟：

```text
http://127.0.0.1:8093/index.html
```

## 資料庫

資料庫檔案：

```text
leave_system.db
```

主要資料表：

- `employees`：`name`、`department`、`email`、`role`、`manager_name`、`seniority_years`、`gender`
- `users`：`username`、`password_hash`、`employee_name`、`role`、`is_active`
- `sessions`：登入 session token 與到期時間
- `leave_types`：請假類別主檔
- `employee_leave_balances`：每位員工各假別總時數與已用時數
- `leave_requests`：請假申請主檔
- `approval_logs`：送出、核准、退回紀錄
- `mail_notifications`：送出簽核後的 mail 通知紀錄
- `employee_leave_summary`：成員假別摘要 view，包含員工、主管與系統管理員；欄位包含 `employee_name`、`email`、`seniority_years`、`gender`、`annual_leave_calculated_hours`、`personal_leave`、`marriage_leave`、`bereavement_leave`、`maternity_leave`、`prenatal_checkup_leave`、`paternity_prenatal_checkup_leave`、`menstrual_leave`、`family_care_leave`、`official_leave`、`annual_leave`

假別預設規則：

- 員工性別為 `M` 時，`產假` 與 `生理假` 預設總時數為 `0`
- `annual_leave_calculated_hours` 會依 `seniority_years` 計算特休建議時數，供管理者與實際 `annual_leave` 比對

## API

- `POST /api/login`：登入
- `POST /api/logout`：登出
- `GET /api/me`：取得目前登入者
- `GET /api/dashboard`：取得假別餘額與請假申請
- `GET /api/employees/leave-summary`：取得員工假別摘要
- `GET /api/exports/leave-summary.xls`：匯出員工假別摘要 Excel
- `GET /api/leave-requests`：取得請假申請清單
- `POST /api/leave-requests`：建立請假申請
- `PATCH /api/leave-requests/{id}`：核准或退回請假申請

## 測試帳號

- `stone / 1234`：員工小石
- `zhu / 1234`：員工小朱
- `jarvis / 1234`：主管 Jarvis
