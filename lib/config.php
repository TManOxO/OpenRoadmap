<?php
/**
 * 全站設定檔 —— 只有這個檔案需要改，其餘檔案不必動。
 *
 * 改完直接重新整理網頁即可生效，不需要重啟服務。
 */
declare(strict_types=1);

// 這個檔案只供其他 PHP include；被人直接用網址打開就回 403。
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/* ── 站台資訊 ───────────────────────────────────────────── */

/** 瀏覽器分頁標題 */
define('SITE_TITLE', '路線圖');

/** 左上角品牌字 */
define('SITE_BRAND', 'openroadmap');

/** 大標題 */
define('HERO_TITLE', '接下來做什麼');

/** 大標題上方的小字 */
define('HERO_KICKER', '公開路線圖 · 免帳號');

/** 大標題下方的說明文字 */
define('HERO_LEAD', '每一張工單都來自一句話。點開看它是什麼、從哪裡來、什麼時候算完成；想到什麼，直接提出來，不用註冊。');

/** 管理員在畫面上顯示的名稱 */
define('ADMIN_NAME', '站長');

/** 工單編號的前綴，例如 RD-12 */
define('TICKET_PREFIX', 'RD');

/** 時區（影響時間顯示與「每日上限」的換日點） */
define('APP_TZ', 'Asia/Hong_Kong');

/* ── 登入安全 ───────────────────────────────────────────── */

/**
 * 閒置自動登出秒數。超過這段時間沒有任何操作，下一個請求就會被登出。
 * 預設 1800 秒（30 分鐘）。
 */
define('IDLE_TIMEOUT', 1800);

/** Session cookie 的名稱 */
define('SESSION_NAME', 'ROADMAP_SID');

/* ── 提出想法的規則 ─────────────────────────────────────── */

/** 一句話（標題）最多幾個字 */
define('MAX_TITLE', 120);

/** 詳細說明最多幾個字 */
define('MAX_DESC', 2000);

/** 完成標準最多幾條 */
define('MAX_CRITERIA', 12);

/** 一張工單最多記幾個相關的人（Discord／玩家／GitHub／討論成員） */
define('MAX_MEMBERS', 24);

/** 一張工單最多引用幾個連結 */
define('MAX_LINKS', 3);

/** 同一來源兩次提出之間的最短間隔（秒） */
define('POST_COOLDOWN', 60);

/** 同一來源每 24 小時最多幾張 */
define('DAILY_LIMIT', 20);

/** 範圍欄位的建議選項（前台用 datalist，仍可自由填寫） */
define('AREA_SUGGESTIONS', ['全部系統', 'Windows', 'macOS', 'Linux', '網站', '文件']);

/* ── 隱私 ───────────────────────────────────────────────── */

/**
 * 是否信任反向代理（Cloudflare、Nginx 等）帶來的真實 IP 標頭。
 * 只有在你的主機確實位於代理後面時才設為 true，
 * 否則客人可以偽造 IP 繞過頻率限制。
 */
define('TRUST_PROXY', false);
