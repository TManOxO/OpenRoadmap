<?php
/**
 * 選項清單：「來源」與「身分類型」。
 *
 * 這些清單由站長在後台自己加、自己刪（admin.php?options=1），
 * 存在 data/options.json；檔案不存在時就用下面的預設值。
 *
 * 為什麼要獨立一個檔：工單只記 key（例如 discord），
 * 顯示文字集中在這裡，改一次全站生效，舊工單不會壞。
 */
declare(strict_types=1);

// 這個檔案只供其他 PHP include；被人直接用網址打開就回 403。
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/** 預設清單（第一次執行、或 options.json 被刪掉時用） */
function option_defaults(): array
{
    return [
        'sources' => [
            ['k' => 'website', 'label' => '網站提出'],
            ['k' => 'admin',   'label' => '站長新增'],
            ['k' => 'discord', 'label' => '來自 Discord'],
            ['k' => 'github',  'label' => '來自 GitHub'],
            ['k' => 'reddit',  'label' => '來自 Reddit'],
            ['k' => 'forum',   'label' => '來自論壇'],
            ['k' => 'game',    'label' => '來自遊戲'],
        ],
        'kinds' => [
            ['k' => 'discord', 'label' => 'Discord'],
            ['k' => 'player',  'label' => '玩家／用戶名稱'],
            ['k' => 'github',  'label' => 'GitHub'],
            ['k' => 'member',  'label' => '討論成員'],
        ],
    ];
}

/** data/options.json 的內容；沒有或壞掉就回預設 */
function options_all(): array
{
    $file = data_path('options.json');
    if (is_file($file)) {
        $d = json_decode((string) @file_get_contents($file), true);
        if (is_array($d) && !empty($d['sources']) && !empty($d['kinds'])) {
            return ['sources' => array_values((array) $d['sources']), 'kinds' => array_values((array) $d['kinds'])];
        }
    }
    return option_defaults();
}

/** 存回 data/options.json */
function options_save(array $options): bool
{
    ensure_data_dir();
    $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return is_string($json) && atomic_write(data_path('options.json'), $json . "\n");
}

function options_group(string $group): array
{
    $all = options_all();
    return $all[$group] ?? [];
}

/** key → 顯示文字；找不到就原樣顯示 key，不會出現空白 */
function option_label(string $group, string $key, string $fallback = ''): string
{
    foreach (options_group($group) as $item) {
        if ((string) ($item['k'] ?? '') === $key) {
            return (string) ($item['label'] ?? $key);
        }
    }
    return $fallback !== '' ? $fallback : $key;
}

/** 這個 key 是否存在 */
function option_exists(string $group, string $key): bool
{
    foreach (options_group($group) as $item) {
        if ((string) ($item['k'] ?? '') === $key) {
            return true;
        }
    }
    return false;
}

/**
 * 新增一個選項。key 留空就用 label 生一個安全的英數 key。
 * 回傳 [bool $ok, string $msg]
 */
function option_add(string $group, string $label, string $key = ''): array
{
    if (!in_array($group, ['sources', 'kinds'], true)) {
        return [false, '不認識的清單。'];
    }
    $label = trim($label);
    if ($label === '') {
        return [false, '顯示名稱不能空白。'];
    }
    $label = function_exists('mb_substr') ? mb_substr($label, 0, 40, 'UTF-8') : substr($label, 0, 40);

    $key = strtolower(trim($key));
    if ($key === '') {
        $key = 'k' . substr(bin2hex(random_bytes(3)), 0, 6);
    }
    if (!preg_match('/^[a-z][a-z0-9_-]{1,23}$/', $key)) {
        return [false, 'key 只用小寫英數、- 或 _，2–24 個字元。'];
    }

    $all = options_all();
    foreach ($all[$group] as $item) {
        if ((string) ($item['k'] ?? '') === $key) {
            return [false, '已經有同一個 key。'];
        }
        if ((string) ($item['label'] ?? '') === $label) {
            return [false, '已經有同一個名稱。'];
        }
    }
    $all[$group][] = ['k' => $key, 'label' => $label];
    return options_save($all) ? [true, '已新增「' . $label . '」。'] : [false, '寫入 data/options.json 失敗。'];
}

/**
 * 刪除一個選項。最後一個不能刪，正在被工單使用的也不能刪，
 * 免得看板上的工單突然顯示一個不存在的來源 / 類型。
 */
function option_delete(string $group, string $key): array
{
    if (!in_array($group, ['sources', 'kinds'], true)) {
        return [false, '不認識的清單。'];
    }
    $all = options_all();
    if (count($all[$group]) <= 1) {
        return [false, '至少要留一個，不能全部刪掉。'];
    }

    $used = 0;
    foreach (function_exists('load_tickets') ? load_tickets() : [] as $t) {
        if ($group === 'sources' && (string) $t['source'] === $key) {
            $used++;
        }
        if ($group === 'kinds') {
            foreach ($t['members'] as $m) {
                if ((string) $m['kind'] === $key) {
                    $used++;
                    break;
                }
            }
        }
    }
    if ($used > 0) {
        return [false, '還有 ' . $used . ' 張工單在用這個選項，先改掉那些工單再刪。'];
    }

    $out = [];
    $found = false;
    foreach ($all[$group] as $item) {
        if ((string) ($item['k'] ?? '') === $key) {
            $found = true;
            continue;
        }
        $out[] = $item;
    }
    if (!$found) {
        return [false, '找不到這個選項。'];
    }
    $all[$group] = $out;
    return options_save($all) ? [true, '已刪除。'] : [false, '寫入 data/options.json 失敗。'];
}
