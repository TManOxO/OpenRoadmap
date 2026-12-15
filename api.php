<?php
/**
 * 前端用的小 API：讀一張工單、提出一張新工單、拖曳換欄。
 *
 * 只有三個動作：
 *   GET  api.php?action=card&id=RD-3   讀一張工單（公開）
 *   POST api.php  action=add           提出想法（公開，有頻率限制）
 *   POST api.php  action=move          拖曳換欄（只有登入的站長）
 */
declare(strict_types=1);

require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/tickets.php';

/* ── 回應工具 ───────────────────────────────────────────── */

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 這個請求是不是前端 JS 發的（不是就退回整頁跳轉） */
function wants_json(): bool
{
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch'
        || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}

/** 讀請求內容：支援 JSON 與一般表單 */
function request_data(): array
{
    $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strpos($type, 'application/json') !== false) {
        $raw = (string) file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

$action = (string) ($_GET['action'] ?? ($_POST['action'] ?? ''));

/* ── 讀一張工單（公開） ─────────────────────────────────── */

if ($action === 'card') {
    $t = find_ticket((string) ($_GET['id'] ?? ''));
    if ($t === null) {
        json_out(['ok' => false, 'error' => '找不到這張工單。'], 404);
    }
    json_out(['ok' => true, 'ticket' => ticket_public($t)]);
}

/* ── 提出想法（公開） ───────────────────────────────────── */

if ($action === 'add') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_out(['ok' => false, 'error' => '請用 POST 提出想法。'], 405);
    }

    $data = request_data();
    $fail = static function (string $msg, int $code = 400) use ($data): void {
        if (wants_json()) {
            json_out(['ok' => false, 'error' => $msg], $code);
        }
        header('Location: index.php?error=' . rawurlencode($msg) . '#roadmap', true, 303);
        exit;
    };

    // 蜜罐：真人看不到這個欄位，填了就是機器人
    if (trim((string) ($data['website'] ?? '')) !== '') {
        $fail('送出失敗，請再試一次。');
    }
    if (!form_token_ok((string) ($data['token'] ?? ''))) {
        $fail('這個表單放太久了，請重新整理再填一次。', 419);
    }

    $title = clean_text((string) ($data['title'] ?? ''), MAX_TITLE);
    $desc = clean_text((string) ($data['desc'] ?? ''), MAX_DESC, true);
    $area = clean_text((string) ($data['area'] ?? ''), 40);

    // 身分：可以選「Discord／玩家／GitHub／討論成員」，再填自己的名字
    $kind = clean_text((string) ($data['kind'] ?? ''), 24);
    $kind = preg_match('/^[a-z][a-z0-9_-]{1,23}$/', $kind) === 1 && option_exists('kinds', $kind) ? $kind : '';
    $memberName = clean_text((string) ($data['member'] ?? ''), 60);
    $members = [];
    if ($memberName !== '') {
        if (mb_strpos($memberName, '@') !== 0) {
            $memberName = '@' . ltrim($memberName, '@');
        }
        $members[] = ['kind' => $kind !== '' ? $kind : 'member', 'name' => $memberName];
    }

    // 引用連結：一行一個，最多 MAX_LINKS 個，只收 http/https
    $links = normalise_links(links_from_lines((string) ($data['links'] ?? '')));

    if (mb_strlen($title, 'UTF-8') < 2) {
        $fail('用一句話說出你的想法（至少兩個字）。');
    }

    $allow = post_allowed();
    if (!$allow['ok']) {
        $fail($allow['reason'], 429);
    }

    $status = 'triage';
    $max = 0;
    foreach (load_tickets() as $t) {
        if ($t['status'] === $status) {
            $max = max($max, (int) $t['order']);
        }
    }

    $ticket = [
        'id' => next_ticket_id(),
        'status' => $status,
        'priority' => 'normal',
        'type' => 'feature',
        'area' => $area,
        'owner' => '',
        // 來源跟著身分走：Discord 的人提出的就顯示「來自 Discord」
        'source' => ($kind !== '' && option_exists('sources', $kind)) ? $kind : 'website',
        'title' => $title,
        'desc' => $desc,
        'criteria' => [],
        'members' => $members,
        'links' => $links,
        'order' => $max + 10,
    ];

    if (!save_ticket($ticket)) {
        $fail('寫入失敗，請確認 data/ 目錄可以寫入。', 500);
    }
    post_record();

    if (wants_json()) {
        json_out(['ok' => true, 'id' => $ticket['id']]);
    }
    header('Location: index.php?added=' . rawurlencode((string) $ticket['id']) . '#roadmap', true, 303);
    exit;
}

/* ── 拖曳換欄（站長） ───────────────────────────────────── */

if ($action === 'move') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_out(['ok' => false, 'error' => '請用 POST。'], 405);
    }
    if (!admin_check()) {
        json_out(['ok' => false, 'error' => '登入逾時，請重新登入。'], 401);
    }
    if (!csrf_ok((string) ($_SERVER['HTTP_X_CSRF'] ?? ($_POST['csrf'] ?? '')))) {
        json_out(['ok' => false, 'error' => '表單驗證失敗，請重新整理。'], 419);
    }

    $data = request_data();
    $id = (string) ($data['id'] ?? '');
    $status = (string) ($data['status'] ?? '');
    $order = isset($data['order']) ? (int) $data['order'] : null;

    if (!isset(ticket_statuses()[$status]) || normalise_ticket_id($id) === '') {
        json_out(['ok' => false, 'error' => '參數不正確。'], 400);
    }
    if (!move_ticket($id, $status, $order)) {
        json_out(['ok' => false, 'error' => '找不到這張工單。'], 404);
    }

    json_out([
        'ok' => true,
        'id' => normalise_ticket_id($id),
        'counts' => ticket_counts(),
        'updated' => fmt_date(roadmap_updated_at()),
    ]);
}

json_out(['ok' => false, 'error' => '不認識的動作。'], 400);
