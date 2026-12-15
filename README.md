# 公開路線圖 · Open Roadmap

一個**純 PHP、沒有資料庫**的公開路線圖看板：五個欄位、一張工單一個 JSON 檔、上傳就能跑。
靈感來自 [OmniGet](https://getomniget.com/zh/contact) 的公開路線圖頁面，重做成可以自架的版本。

![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)
![資料庫](https://img.shields.io/badge/database-none-30d158)
![依賴](https://img.shields.io/badge/dependencies-0-0a84ff)
![檔案](https://img.shields.io/badge/data-plain%20files-8e8e93)

---
- Demo示範： https://demo-roadmap.1337.edu.kg

---


## 目錄

- [這是什麼](#這是什麼)
- [畫面](#畫面)
- [功能](#功能)
- [快速開始](#快速開始)
- [目錄結構](#目錄結構)
- [一張工單長什麼樣](#一張工單長什麼樣)
- [設定](#設定)
- [部署](#部署)
- [權限模型](#權限模型)
- [安全設計](#安全設計)
- [自訂與擴充](#自訂與擴充)
- [常見問題](#常見問題)
- [授權](#授權)

---

## 這是什麼

把「接下來做什麼」公開出來，讓訪客一句話提出想法，站長拖一拖卡片就能推進度。

整個站只有幾支 PHP 檔加上一堆 JSON —— 沒有 MySQL、沒有 Composer、沒有 npm、沒有建置步驟。
丟進任何支援 PHP 7.4+ 的空間（含免費空間、NAS 的 Web Station）就能用。

- **訪客**：看全部工單、點卡片看細節、免帳號提出想法（可自選身分、貼引用連結）。
- **站長**：密碼登入後拖曳卡片換欄、新增／編輯／刪除工單、設定完成標準與相關成員。

---

## 畫面

<details>
  <summary>點擊查看詳情</summary>
  
**看板（深色）** —— 五欄、卡片顯示編號／優先級／一句說明／成員／範圍：

![看板](docs/screenshots/board.jpg)

**工單彈窗** —— 描述、可打勾的完成標準、右欄的狀態與成員分組（同一種身分合成一列）、引用連結：

![工單彈窗](docs/screenshots/ticket-dialog.jpg)

**提出想法** —— 一句話、詳細說明、系統、身分＋名稱、引用連結：

![提出想法](docs/screenshots/idea.jpg)

**後台編輯** —— 完成標準用 `[x]` 打勾、相關的人一行可以 tag 多人：

![後台編輯](docs/screenshots/admin-edit.jpg)

**來源與身分類型** —— 站長自己新增／刪除，清單存在 `data/options.json`：

![來源與身分](docs/screenshots/admin-options.jpg)

**手機** —— 五欄改成直向堆疊，不會出現橫向滑動：

![手機](docs/screenshots/mobile.jpg)
</details>

---

## 功能

### 看板

- 五欄：`待評估` → `待辦` → `進行中` → `已完成` → `不會做`
- 卡片：編號、優先級標籤、標題、一句說明、負責人、第一位相關成員（其餘收成 `+N`）、範圍、有連結時顯示 `↗`
- 點卡片彈出視窗；**沒有 JavaScript 也看得到**，卡片本身連到 `ticket.php?id=RD-3`
- 深連結：`index.php?card=RD-5` 直接開那一張
- 跟隨系統淺色／深色；`prefers-reduced-motion` 時關掉動畫

### 工單內容

| 欄位 | 說明 |
| --- | --- |
| 描述 | 純文字，保留換行 |
| 完成標準 | 逐條勾選，做完的顯示綠色實心圓、未做的空心圓 |
| 相關的人 | 依身分類型分組（Discord 用戶／玩家／GitHub／討論成員…），同一類排成一列 chips |
| 引用連結 | GitHub／Reddit／論壇／遊戲頁，自動從網址推出標籤與 `#399` 這種代號 |
| 狀態／類型／優先級／範圍／負責人／來源 | 右欄表格，來源與身分類型可自行增刪 |

### 提出想法（訪客，免帳號）

- 一句話（必填，2–120 字）＋ 詳細說明（2000 字）＋ 用在哪個系統
- 可選身分（Discord／玩家／GitHub／討論成員）＋ 自己的名稱 → 自動補 `@`
- 可貼最多 3 個引用連結（只收 http/https）
- 來源會跟著身分走：選 GitHub 就記「來自 GitHub」，沒選就是「網站提出」
- 防護：蜜罐欄位、簽章權杖、同來源 60 秒一張、每日 20 張上限

### 後台（站長）

- 密碼登入（bcrypt，存在 `data/passhash.txt`，程式碼裡沒有明文）
- **拖曳卡片換欄**，放開即存檔（HTML5 DnD + `api.php?action=move`）
- 新增／編輯／刪除工單；完成標準用 `[x]`／`[ ]` 控制打勾
- 相關的人一行可 tag 多人：`discord: @a @b @c`，存檔後自動按類型收成一行
- 引用連結一行一筆：`GitHub|https://…`（標籤與 `#399` 會自動推）
- 「來源與身分」頁（`admin.php?options=1`）自行增刪選項；還有工單在用的不給刪
- 統計：總張數、今天新增、最後更新日

---

## 快速開始

```bash
git clone <this-repo> roadmap
cd roadmap
php -S 127.0.0.1:8080
```

1. 打開 `http://127.0.0.1:8080/make-hash.php?pwd=你的密碼` 設定密碼
2. 到 `http://127.0.0.1:8080/admin.php` 登入
3. 按「＋ 新增工單」，或直接回看板按「提出想法」

需求：PHP **7.4 以上**（用到 `password_hash`、箭頭函式、`?:`），不需要任何擴充套件或資料庫。
`data/` 目錄要可寫（PHP 執行身分為主）；寫不進去時打開 `check.php` 看診斷。

---

## 目錄結構
<details>
  <summary>點擊查看詳情</summary>
  
```text
roadmap/
├── index.php            前台：路線圖看板 + 提出想法
├── ticket.php           單張工單的獨立頁（沒有 JS 或分享連結時用）
├── api.php              讀卡片 / 提出想法 / 拖曳換欄
├── admin.php            後台：登入、拖曳看板、工單編輯、來源與身分
├── make-hash.php        產生 bcrypt hash（設定／更換密碼）
├── check.php            站台自檢：檔案版本、資料欄位、data/ 寫入權限
├── .htaccess            擋掉 data/、lib/、*.json、*.txt
├── README.md
├── docs/screenshots/    README 用的截圖
├── assets/
│   ├── app.css          前台樣式（深淺色都在這裡）
│   ├── app.js           彈出視窗、提出想法
│   ├── admin.css        後台樣式（@import app.css）
│   └── admin.js         拖曳換欄
├── lib/
│   ├── config.php       ★ 只有這個檔案需要改
│   ├── core.php         路徑、登入、權杖、頻率限制、資源版本號
│   ├── tickets.php      工單讀寫、欄位定義、成員／連結／完成標準
│   ├── options.php      來源與身分類型的清單
│   └── .htaccess        禁止直接開 lib/
└── data/                ← 執行時自動補齊
    ├── .htaccess
    ├── tickets/         一張工單一個 JSON（RD-1.json、RD-2.json…）
    ├── options.json     來源／身分類型（第一次在後台改動時建立）
    ├── passhash.txt     密碼 hash
    ├── seq.txt          下一個編號
    ├── secret.txt       站台密鑰（自動產生）
    ├── rate.json        提出頻率
    └── login.json       登入失敗次數
```
</details>

---

## 一張工單長什麼樣
<details>
  <summary>點擊查看詳情</summary>
    
`data/tickets/RD-24.json`：

```json
{
  "id": "RD-24",
  "status": "inprogress",
  "priority": "normal",
  "type": "feature",
  "area": "Linux",
  "owner": "",
  "source": "discord",
  "title": "Flatpak 安裝包",
  "desc": "目前沒有官方 Flatpak，舊的 Flathub 連結也打不開。\n決定：做。",
  "criteria": [
    { "t": "寫下決定和理由", "done": true },
    { "t": "上架 Flathub，並在 Linux 頁面放上連結", "done": false }
  ],
  "members": [
    { "kind": "discord", "name": "@mail_08068" },
    { "kind": "discord", "name": "@0xcynj4x" },
    { "kind": "github",  "name": "@shivamsourav" }
  ],
  "links": [
    { "label": "GitHub", "ref": "#399", "url": "https://github.com/owner/repo/issues/399" }
  ],
  "order": 100,
  "created": 1746000000,
  "updated": 1793000000
}
```

- `status`：`triage` / `todo` / `inprogress` / `done` / `wontdo`
- `priority`：`urgent` / `high` / `normal` / `low`
- `type`：`feature` / `fix` / `docs` / `other`
- 舊資料相容：`criteria` 是純字串時一律當「已完成」；`members` 是純字串時當「討論成員」
- 要不要手改 JSON 都可以 —— 改完重新整理就是新的內容（壞一張不會拖垮整個看板）
</details>

---

## 設定
<details>
  <summary>點擊查看詳情</summary>
    
全部集中在 `lib/config.php`：

| 常數 | 預設 | 作用 |
| --- | --- | --- |
| `SITE_TITLE` / `SITE_BRAND` | 路線圖 / openroadmap | 分頁標題、左上角品牌 |
| `HERO_KICKER` / `HERO_TITLE` / `HERO_LEAD` | 公開路線圖 · 免帳號 / 接下來做什麼 / … | 首頁標題區 |
| `ADMIN_NAME` | 站長 | 後台署名 |
| `TICKET_PREFIX` | `RD` | 編號前綴，例如 `RD-12` |
| `APP_TZ` | `Asia/Hong_Kong` | 顯示用時區 |
| `IDLE_TIMEOUT` | `1800` | 閒置幾秒自動登出 |
| `SESSION_NAME` | `ROADMAP_SID` | Session cookie 名稱 |
| `MAX_TITLE` / `MAX_DESC` | 120 / 2000 | 標題與說明字數 |
| `MAX_CRITERIA` | `12` | 一張工單最多幾條完成標準 |
| `MAX_MEMBERS` | `24` | 一張工單最多幾個人 |
| `MAX_LINKS` | `3` | 一張工單最多幾個引用連結 |
| `POST_COOLDOWN` | `60` | 同一來源兩次提出之間的最短秒數 |
| `DAILY_LIMIT` | `20` | 同一來源每天最多幾張 |
| `AREA_SUGGESTIONS` | 全部系統 / Windows / macOS / Linux / 網站 / 文件 | 「範圍」的建議值（仍可自由填） |
| `TRUST_PROXY` | `false` | 在 Cloudflare／Nginx 後面才設 `true` |

要加欄位或改欄名，改 `lib/tickets.php` 的 `ticket_statuses()` / `ticket_types()`，
看板與下拉選單會跟著變。
</details>

---

## 部署

### 一般 Apache 空間

1. 把 `roadmap/` 內的東西上傳到 `htdocs`（或子目錄）
2. 確認 `data/` 可寫（755 + PHP 執行身分可寫）
3. 開 `make-hash.php?pwd=你的密碼` 設密碼 → `admin.php` 登入
4. `.htaccess` 已經擋掉 `data/`、`lib/`、`*.json`、`*.txt`，不用另外設

### Nginx（含群暉 Web Station）

Nginx **不吃 `.htaccess`**，要在 site 設定或「自訂」欄補規則（路徑換成你自己的）：

```nginx
location ^~ /roadmap/data/ { deny all; return 403; }
location ^~ /roadmap/lib/  { deny all; return 403; }
location ~* \.(json|txt|md)$ { deny all; return 403; }
```

### 免費 PHP 空間（InfinityFree 之類）

PHP 7.4+、上傳檔案、開 `make-hash.php`。若主機禁止 PHP 寫檔，勾「只顯示 hash，不寫檔」，
把畫面上的 `$2y$12$…` 自己貼進 `data/passhash.txt`。

### 群暉 NAS 權限常見坑

- ACL 要**套用到「此資料夾、子資料夾及檔案」**，否則 `data/tickets/` 寫不進去
- 權限要開給「實際跑 PHP 的身分」（Web Station 通常是 `http`），不是你的登入帳號
- 換密碼時要能刪 `data/passhash.txt` —— 那是「拒絕覆寫」機制，不是 bug
- 打不開就開 `check.php`：它會列出 PHP 執行身分、`data/` 權限與擁有者，
  並實測 `file_put_contents` → `rename` → `unlink` → 原子寫入，指出是哪一步被擋

---

## 權限模型

| 動作 | 訪客 | 站長（已登入） |
| --- | :---: | :---: |
| 看板、看工單內容 | ✅ | ✅ |
| 提出想法（進入「待評估」） | ✅ | ✅ |
| 填自己的身分與名稱、貼引用連結 | ✅ | ✅ |
| 拖曳換欄 | ❌ | ✅ |
| 改標題／描述／完成標準／優先級 | ❌ | ✅ |
| 追加其他成員、補連結、改來源 | ❌ | ✅ |
| 新增／刪除「來源」「身分類型」選項 | ❌ | ✅ |
| 刪除工單 | ❌ | ✅ |

訪客新增的工單固定是：`待評估`、優先級 `一般`、類型 `功能`、負責人未分配；
來源跟著身分走（沒選就是「網站提出」）。

---

## 安全設計

- 密碼只存 bcrypt hash（`data/passhash.txt`），程式碼裡沒有任何明文
- Session 記住 hash 指紋：**換掉 `passhash.txt`，所有舊登入下一個請求就失效**
- 閒置 `IDLE_TIMEOUT` 秒自動登出；Cookie 具 `HttpOnly`、`SameSite=Lax`，HTTPS 下加 `Secure`
- 登入連續錯 5 次鎖 15 分鐘
- 後台所有寫入都驗 CSRF（表單隱藏欄位或 `X-CSRF` 標頭），拖曳走同一套
- 提出想法：蜜罐 + 無狀態簽章權杖（擋機器人與跨站張貼）、頻率限制、長度限制
- **不保存 IP**：只把加鹽雜湊的前 16 碼記在 `data/rate.json`，用來算頻率
- 輸出全部跳脫；引用連結只接受 `http` / `https`（`javascript:` 之類直接丟掉）
- `data/`、`lib/`、`*.json`、`*.txt` 由 `.htaccess`（Apache）或上面的 Nginx 規則擋住
- `lib/*.php` 被直接用網址打開一律 403

---

## 自訂與擴充

- **改品牌**：`SITE_TITLE`、`SITE_BRAND`、`HERO_*` 四個常數
- **加欄位**：複製 `ticket_statuses()` 的一行，看板、下拉、統計自動長出來
- **改配色**：`assets/app.css` 最上面的 CSS 變數（`--ok`、`--danger`、`--line`…）
- **加成員身分**：後台「來源與身分」→ 新增→ 代號例如 `steam`
- **匯出備份**：整個 `data/` 就是全部內容

```bash
tar czf roadmap-backup-$(date +%F).tar.gz data/
```

---

## 常見問題

**看板空白、或設定密碼時說寫入失敗？**
開 `check.php`。它會顯示 PHP 執行身分、`data/` 權限與擁有者，並實測建立／改名／刪除，
直接指出被擋在哪一步。主機不給寫就改用「只顯示 hash」模式手貼 `passhash.txt`。

**彈出視窗沒有成員／連結／完成標準？**
先看 `check.php` 第一節「伺服器上的檔案是不是新版」：

- 有 ❌ → 伺服器上還是舊檔，整包覆蓋，再 `Ctrl+F5`
- 全部 ✅ 但「有填相關的人」是 0 張 → 資料沒存進去，用新後台再存一次
- 全部 ✅ 而且張數不是 0 → 瀏覽器／opcache 快取；`Ctrl+F5`，必要時重啟 PHP

**拖曳後卡片跳回原位？**
`api.php?action=move` 回 401 代表 Session 過期（閒置太久或換過 `passhash.txt`），重新登入即可。

**一直說「這個表單放太久了」？**
權杖兩小時過期，重新整理再填。

**後台說「還有 N 張工單在用這個選項」？**
先把那些工單的來源／成員改成別的，再回來刪 —— 這是刻意的，免得舊卡片顯示不存在的來源。

**可以不要「提出想法」嗎？**
可以，`index.php` 拿掉 `data-open-idea` 的按鈕與 `idea-dialog` 即可；其餘不受影響。


<details>
  <summary>MIT License</summary>

```
MIT License

Copyright (c) 2026 TManOxO

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

</details>

> （注：部分內容由 AI 生成）
