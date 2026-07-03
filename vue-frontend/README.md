# Vue 3 Frontend

這個目錄是請假簽核系統的 Vue 3 + Vite 前端。

## 安裝

```bash
npm install
cp .env.example .env
npm run dev
```

預設 API 位置：

```text
http://127.0.0.1:8000/api
```

如需修改，調整 `.env`：

```text
VITE_API_BASE_URL=http://127.0.0.1:8000/api
```

## 頁面功能

- 登入
- 儀表板
- 請假申請
- 主管簽核
- 員工假別資料管理
- 新增成員
- Excel 匯出
