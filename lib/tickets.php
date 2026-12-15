<?php
/**
 * 路線圖工單：一張工單一個 JSON 檔，放在 data/tickets/。
 *
 * 仿 DokuWiki 的做法 —— 沒有資料庫，也沒有索引檔；
 * 工單的 id 就是檔名，改一張就只動一個檔案，壞一張不會拖垮整個看板。
 *
 * 一張工單長這樣（後面幾欄是後加的，舊檔讀得進來）：
 *   id / status / priority / type / area / owner / source
 *   title / desc
 *   criteria  [{ t: 文字, done: true|false }]              完成標準（可逐條打勾）
 *   members   [{ kind: discord|player|github|member, name }]  相關的人
 *   links     [{ label: GitHub, ref: "#399", url }]          引用的連結
 *   order / created / updated
 */
declare(strict_types=1);

// 這個檔案只供其他 PHP include；被人直接用網址打開就回 403。
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/options.php';

/* ── 五個欄位的定義（順序就是看板由左到右的順序） ─────────── */

function ticket_statuses(): array
{
    return [
        'triage'     => ['label' => '待評估', 'en' => 'TRIAGE',      'color' => '#8e8e93'],
        'todo'       => ['label' => '待辦',   'en' => 'TO DO',       'color' => '#0a84ff'],
        'inprogress' => ['label' => '進行中', 'en' => 'IN PROGRESS', 'color' => '#ff9500'],
        'done'       => ['label' => '已完成', 'en' => 'DONE',        'color' => '#30d158'],
        'wontdo'     => ['label' => '不會做', 'en' => "WON'T DO",    'color' => '#8e8e93'],
    ];
}

function ticket_priorities(): array
{
    return [
        'urgent' => ['label' => '緊急', 'color' => '#ff375f', 'rank' => 0],
        'high'   => ['label' => '高',   'color' => '#ff9500', 'rank' => 1],
        'normal' => ['label' => '一般', 'color' => '#0a84ff', 'rank' => 2],
        'low'    => ['label' => '低',   'color' => '#8e8e93', 'rank' => 3],
    ];
}

function ticket_types(): array
{
    return [
        'feature' => ['label' => '功能'],
        'fix'     => ['label' => '修正'],
        'docs'    => ['label' => '文件'],
        'other'   => ['label' => '其他'],
    ];
}

/** 來源清單：由後台自己維護（data/options.json），這裡轉成 k => [label] */
function ticket_sources(): array
{
    $out = [];
    foreach (options_group('sources') as $item) {
        $k = (string) ($item['k'] ?? '');
        if ($k !== '') {
            $out[$k] = ['label' => (string) ($item['label'] ?? $k)];
        }
    }
    return $out ?: ['website' => ['label' => '網站提出'], 'admin' => ['label' => '站長新增']];
}

/** 身分類型：Discord／玩家／GitHub／討論成員（同樣可在後台增刪） */
function member_kinds(): array
{
    $out = [];
    foreach (options_group('kinds') as $item) {
        $k = (string) ($item['k'] ?? '');
        if ($k !== '') {
            $out[$k] = ['label' => (string) ($item['label'] ?? $k)];
        }
    }
    return $out ?: ['discord' => ['label' => 'Discord']];
}

/* ── 檔案 ───────────────────────────────────────────────── */

function ticket_dir(): string
{
    ensure_data_dir();
    $dir = data_path('tickets');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

/** 只接受 RD-12 這種形狀的編號，避免有人用 ../ 之類的路徑偷看檔案 */
function normalise_ticket_id(string $id): string
{
    $id = strtoupper(trim($id));
    return preg_match('/^[A-Z]{1,6}-\d{1,6}$/', $id) === 1 ? $id : '';
}

/** 取下一個編號（檔案鎖，避免兩個人同時提出拿到同一號） */
function next_ticket_id(): string
{
    ensure_data_dir();
    $file = data_path('seq.txt');
    $prefix = strtoupper(TICKET_PREFIX);

    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return $prefix . '-' . random_int(1000, 9999);
    }
    flock($fp, LOCK_EX);
    $raw = trim((string) stream_get_contents($fp));
    $n = (int) $raw;

    // 第一次執行（或檔案被手動清掉）：從現有檔名接續，不會撞號
    if ($n === 0) {
        foreach (glob(ticket_dir() . '/*.json') ?: [] as $f) {
            if (preg_match('/-(\d+)\.json$/', $f, $m)) {
                $n = max($n, (int) $m[1]);
            }
        }
    }
    $n++;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, (string) $n);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($file, 0664);

    return $prefix . '-' . $n;
}

/* ── 子欄位：完成標準／成員／連結 ─────────────────────────── */

/**
 * 完成標準。舊資料是純字串（視為已完成），新資料是 { t, done }。
 * 一律轉成 [['t' => 文字, 'done' => bool], …]。
 */
function normalise_criteria($raw): array
{
    $out = [];
    foreach ((array) $raw as $c) {
        if (is_string($c)) {
            $t = trim($c);
            if ($t !== '') {
                $out[] = ['t' => $t, 'done' => true];
            }
            continue;
        }
        if (is_array($c)) {
            $t = trim((string) ($c['t'] ?? $c['text'] ?? ''));
            if ($t !== '') {
                $out[] = ['t' => $t, 'done' => !empty($c['done'])];
            }
        }
        if (count($out) >= MAX_CRITERIA) {
            break;
        }
    }
    return $out;
}

/** 成員。舊資料可能是純字串，當成「討論成員」。 */
function normalise_members($raw): array
{
    $out = [];
    foreach ((array) $raw as $m) {
        if (is_string($m)) {
            $name = trim($m);
            if ($name !== '') {
                $out[] = ['kind' => 'member', 'name' => $name];
            }
            continue;
        }
        if (is_array($m)) {
            $name = trim((string) ($m['name'] ?? ''));
            $kind = trim((string) ($m['kind'] ?? 'member'));
            if ($name !== '') {
                $out[] = ['kind' => $kind !== '' ? $kind : 'member', 'name' => $name];
            }
        }
    }
    return array_slice($out, 0, MAX_MEMBERS);
}

/** 連結。只留 http/https；標籤與代號留空就由網址自動推。 */
function normalise_links($raw): array
{
    $out = [];
    foreach ((array) $raw as $l) {
        if (is_string($l)) {
            $l = ['url' => $l];
        }
        if (!is_array($l)) {
            continue;
        }
        $url = trim((string) ($l['url'] ?? ''));
        if (!preg_match('~^https?://~i', $url)) {
            continue;
        }
        $label = trim((string) ($l['label'] ?? ''));
        $ref = trim((string) ($l['ref'] ?? ''));
        [$autoLabel, $autoRef] = link_parts($url);
        $out[] = [
            'label' => $label !== '' ? $label : $autoLabel,
            'ref' => $ref !== '' ? $ref : $autoRef,
            'url' => $url,
        ];
        if (count($out) >= MAX_LINKS) {
            break;
        }
    }
    return $out;
}

/** 由網址猜「GitHub／Reddit／論壇」與「#399」這種短代號 */
function link_parts(string $url): array
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host) ?? $host;
    $path = (string) parse_url($url, PHP_URL_PATH);

    $map = [
        'github.com'       => 'GitHub',
        'gist.github.com'  => 'GitHub Gist',
        'reddit.com'       => 'Reddit',
        'discord.com'      => 'Discord',
        'discord.gg'       => 'Discord',
        'youtube.com'      => 'YouTube',
        'youtu.be'         => 'YouTube',
        'twitter.com'      => 'X',
        'x.com'            => 'X',
    ];
    $label = $map[$host] ?? ($host !== '' ? $host : '連結');

    $ref = '';
    if (preg_match('~/(?:issues|pull|discussions)/(\d+)~', $path, $m)) {
        $ref = '#' . $m[1];
    } elseif (preg_match('~/(?:comments|status|watch)/([^/]+)~', $path, $m)) {
        $ref = $m[1];
    } elseif ($path !== '' && $path !== '/') {
        $seg = trim($path, '/');
        $ref = strlen($seg) > 28 ? substr($seg, 0, 28) . '…' : $seg;
    }
    return [$label, $ref];
}

/** 後台表單：完成標準的多行文字 → 陣列（[x]／✅ 開頭＝已完成） */
function criteria_from_lines(string $raw): array
{
    $out = [];
    foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $done = false;
        if (preg_match('/^(\[x\]|\[X\]|✅|✔)\s*/u', $line, $m)) {
            $done = true;
            $line = trim(substr($line, strlen($m[0])));
        } elseif (preg_match('/^(\[ \]|\[-\]|☐)\s*/u', $line, $m)) {
            $line = trim(substr($line, strlen($m[0])));
        }
        if ($line !== '') {
            $out[] = ['t' => clean_text($line, 160), 'done' => $done];
        }
        if (count($out) >= MAX_CRITERIA) {
            break;
        }
    }
    return $out;
}

/** 陣列 → 後台表單用的多行文字 */
function criteria_lines(array $criteria): string
{
    $lines = [];
    foreach ($criteria as $c) {
        $lines[] = (!empty($c['done']) ? '[x] ' : '[ ] ') . (string) $c['t'];
    }
    return implode("\n", $lines);
}

/** 後台表單：成員的多行文字（每行「類型: 名稱」）→ 陣列 */
function members_from_lines(string $raw): array
{
    $out = [];
    $kinds = member_kinds();
    $seen = [];

    foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        // 一行可以 tag 多人：「discord: @a @b @c」／「discord: @a, @b」／「player: 小明、小華」
        $kind = 'member';
        $rest = $line;
        if (preg_match('/^([a-z][a-z0-9_-]{1,23})\s*[:：]\s*(.+)$/u', $line, $m)) {
            // 認得這個類型就用它；不認得（例如選項被改名）就留名字，歸到「討論成員」
            $kind = isset($kinds[$m[1]]) ? $m[1] : 'member';
            $rest = $m[2];
        }

        // 分隔符：空白、逗號、頓號、分號、斜線、直線；連續多個當一個
        foreach (preg_split('/[\s,，、;；\/|]+/u', $rest) ?: [] as $name) {
            $name = clean_text($name, 60);
            if ($name === '') {
                continue;
            }
            // 同一個人（同類型＋同名）不要重複記
            $key = $kind . '|' . $name;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = ['kind' => $kind, 'name' => $name];
            if (count($out) >= MAX_MEMBERS) {
                break 2;
            }
        }
    }
    return $out;
}

/** 陣列 → 後台表單用的多行文字 */
function members_lines(array $members): string
{
    // 同一種身分收成一行，方便「一行 tag 多人」的編輯方式
    $byKind = [];
    foreach ($members as $m) {
        $kind = (string) $m['kind'];
        $byKind[$kind][] = (string) $m['name'];
    }
    $lines = [];
    foreach ($byKind as $kind => $names) {
        $lines[] = $kind . ': ' . implode(' ', $names);
    }
    return implode("\n", $lines);
}

/** 後台表單：連結的多行文字（每行「標籤|網址」或只有網址）→ 陣列 */
function links_from_lines(string $raw): array
{
    $out = [];
    foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $label = '';
        if (strpos($line, '|') !== false) {
            [$label, $line] = array_map('trim', explode('|', $line, 2));
        }
        $url = trim($line);
        if ($url === '') {
            continue;
        }
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        $out[] = ['label' => clean_text($label, 40), 'url' => $url];
        if (count($out) >= MAX_LINKS) {
            break;
        }
    }
    return $out;
}

/** 陣列 → 後台表單用的多行文字 */
function links_lines(array $links): string
{
    $lines = [];
    foreach ($links as $l) {
        $label = (string) ($l['label'] ?? '');
        $lines[] = ($label !== '' ? $label . '|' : '') . (string) ($l['url'] ?? '');
    }
    return implode("\n", $lines);
}

/* ── 讀寫 ───────────────────────────────────────────────── */

/** 把一張工單補齊欄位（舊檔、手改檔都吃得下） */
function normalise_ticket(array $t): array
{
    $statuses = ticket_statuses();
    $priorities = ticket_priorities();
    $types = ticket_types();
    $sources = ticket_sources();

    $t['id'] = normalise_ticket_id((string) ($t['id'] ?? ''));
    $t['title'] = (string) ($t['title'] ?? '');
    $t['desc'] = (string) ($t['desc'] ?? '');
    $t['area'] = (string) ($t['area'] ?? '');
    $t['owner'] = (string) ($t['owner'] ?? '');
    $t['status'] = isset($statuses[(string) ($t['status'] ?? '')]) ? (string) $t['status'] : 'triage';
    $t['priority'] = isset($priorities[(string) ($t['priority'] ?? '')]) ? (string) $t['priority'] : 'normal';
    $t['type'] = isset($types[(string) ($t['type'] ?? '')]) ? (string) $t['type'] : 'other';
    $t['source'] = isset($sources[(string) ($t['source'] ?? '')]) ? (string) $t['source'] : 'admin';
    $t['order'] = (int) ($t['order'] ?? 100);
    $t['created'] = (int) ($t['created'] ?? time());
    $t['updated'] = (int) ($t['updated'] ?? $t['created']);
    $t['criteria'] = normalise_criteria($t['criteria'] ?? []);
    $t['members'] = normalise_members($t['members'] ?? []);
    $t['links'] = normalise_links($t['links'] ?? []);
    return $t;
}

/** 讀出全部工單，依「欄位 → 排序 → 編號」排好 */
function load_tickets(): array
{
    $statuses = array_keys(ticket_statuses());
    $list = [];
    foreach (glob(ticket_dir() . '/*.json') ?: [] as $file) {
        $t = json_decode((string) @file_get_contents($file), true);
        if (!is_array($t) || empty($t['id'])) {
            continue;   // 壞檔就跳過，不讓整個看板掛掉
        }
        $list[] = normalise_ticket($t);
    }
    usort($list, static function (array $a, array $b) use ($statuses): int {
        $sa = array_search($a['status'], $statuses, true);
        $sb = array_search($b['status'], $statuses, true);
        if ($sa !== $sb) {
            return $sa <=> $sb;
        }
        if ($a['order'] !== $b['order']) {
            return $a['order'] <=> $b['order'];
        }
        return strnatcasecmp($a['id'], $b['id']);
    });
    return $list;
}

/** 依欄位分組 */
function tickets_by_status(): array
{
    $out = [];
    foreach (array_keys(ticket_statuses()) as $key) {
        $out[$key] = [];
    }
    foreach (load_tickets() as $t) {
        $out[$t['status']][] = $t;
    }
    return $out;
}

function find_ticket(string $id): ?array
{
    $id = normalise_ticket_id($id);
    if ($id === '') {
        return null;
    }
    $file = ticket_dir() . '/' . $id . '.json';
    if (!is_file($file)) {
        return null;
    }
    $t = json_decode((string) @file_get_contents($file), true);
    return is_array($t) ? normalise_ticket($t) : null;
}

/** 寫入一張工單（新建或更新）；created 只在第一次寫入時設定 */
function save_ticket(array $t): bool
{
    $id = normalise_ticket_id((string) ($t['id'] ?? ''));
    if ($id === '') {
        return false;
    }
    $t['id'] = $id;
    $old = find_ticket($id);
    $t['created'] = (int) ($old['created'] ?? $t['created'] ?? time());
    $t['updated'] = time();
    $t = normalise_ticket($t);

    $json = json_encode($t, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return is_string($json) && atomic_write(ticket_dir() . '/' . $id . '.json', $json . "\n");
}

function delete_ticket(string $id): bool
{
    $id = normalise_ticket_id($id);
    $file = ticket_dir() . '/' . $id . '.json';
    return is_file($file) ? @unlink($file) : false;
}

/**
 * 把工單移到另一個欄位（拖曳用）。
 * $order 沒給就排到該欄最下面。
 */
function move_ticket(string $id, string $status, ?int $order = null): bool
{
    $t = find_ticket($id);
    if ($t === null || !isset(ticket_statuses()[$status])) {
        return false;
    }
    if ($order === null) {
        $max = 0;
        foreach (load_tickets() as $other) {
            if ($other['status'] === $status) {
                $max = max($max, (int) $other['order']);
            }
        }
        $order = $max + 10;
    }
    $t['status'] = $status;
    $t['order'] = $order;
    return save_ticket($t);
}

/** 看板上「更新於 X 月 X 日」用 */
function roadmap_updated_at(): int
{
    $latest = 0;
    foreach (load_tickets() as $t) {
        $latest = max($latest, (int) $t['updated']);
    }
    return $latest;
}

/** 彈窗右欄的列名：Discord 用戶／GitHub 用戶／成員……（名稱本身已含「用戶」「名稱」就不再疊字） */
function member_row_label(string $kind, string $label = ''): string
{
    if ($label === '') {
        $label = member_kinds()[$kind]['label'] ?? $kind;
    }
    if ($kind === 'member' || $label === '討論成員') {
        return '成員';
    }
    foreach (['用戶', '成員', '名稱', '玩家'] as $word) {
        if (mb_strpos($label, $word, 0, 'UTF-8') !== false) {
            return $label;
        }
    }
    return $label . ' 用戶';
}

/** 一張工單轉成給前端（彈出視窗）用的資料 */
function ticket_public(array $t): array
{
    $statuses = ticket_statuses();
    $priorities = ticket_priorities();
    $types = ticket_types();
    $kinds = member_kinds();

    $members = [];
    foreach ($t['members'] as $m) {
        $kindLabel = $kinds[(string) $m['kind']]['label'] ?? (string) $m['kind'];
        $members[] = [
            'kind' => (string) $m['kind'],
            'kindLabel' => $kindLabel,
            'kindRow' => member_row_label((string) $m['kind'], $kindLabel),
            'name' => (string) $m['name'],
        ];
    }

    return [
        'id' => $t['id'],
        'title' => $t['title'],
        'desc' => $t['desc'],
        'criteria' => $t['criteria'],
        'members' => $members,
        'links' => $t['links'],
        'status' => $t['status'],
        'statusLabel' => $statuses[$t['status']]['label'],
        'statusEn' => $statuses[$t['status']]['en'],
        'statusColor' => $statuses[$t['status']]['color'],
        'priority' => $t['priority'],
        'priorityLabel' => $priorities[$t['priority']]['label'],
        'priorityColor' => $priorities[$t['priority']]['color'],
        'type' => $t['type'],
        'typeLabel' => $types[$t['type']]['label'],
        'area' => $t['area'] !== '' ? $t['area'] : '全部系統',
        'owner' => $t['owner'] !== '' ? $t['owner'] : '未分配',
        'source' => option_label('sources', $t['source']),
        'created' => fmt_date($t['created']),
        'updated' => fmt_date($t['updated']),
        'editUrl' => 'admin.php?edit=' . rawurlencode($t['id']),
    ];
}

/** 各欄統計 */
function ticket_counts(): array
{
    $out = [];
    foreach (tickets_by_status() as $key => $list) {
        $out[$key] = count($list);
    }
    return $out;
}
