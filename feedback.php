<?php
/**
 * PureWiki Extension - Page Feedback Functions
 *
 * Page lookup, vote storage, rate limit and widget.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once __DIR__ . '/../../purewiki/core/fs.php';
require_once __DIR__ . '/../../purewiki/core/json.php';
require_once __DIR__ . '/../../purewiki/core/config.php';
require_once __DIR__ . '/../../purewiki/core/auth.php';
require_once __DIR__ . '/../../purewiki/core/i18n.php';

const PAGE_FEEDBACK_HIDE_KEY = 'ext_page-feedback_hide';

// Votes per mode
const PAGE_FEEDBACK_MODES = [
    'heart'   => ['like'],
    'helpful' => ['yes', 'no'],
];

// Below first H1 or below content
const PAGE_FEEDBACK_POSITIONS = ['end', 'title'];

// Older votes still count, but can't be changed anymore
const PAGE_FEEDBACK_MAX_TOKENS = 1000;

// Votes per address and time window in seconds
const PAGE_FEEDBACK_LIMIT = 30;
const PAGE_FEEDBACK_WINDOW = 600;
const PAGE_FEEDBACK_MAX_ADDRESSES = 5000;

/** Returns extension settings with defaults. */
function getFeedbackSettings(): array {
    $settings = getExtensionSettings('page-feedback');
    $mode = $settings['mode'] ?? '';
    return [
        'mode'       => is_string($mode) && isset(PAGE_FEEDBACK_MODES[$mode]) ? $mode : 'heart',
        'position'   => in_array($settings['position'] ?? '', PAGE_FEEDBACK_POSITIONS, true) ? $settings['position'] : 'end',
        'show_count' => (bool) ($settings['show_count'] ?? true),
    ];
}

/** Returns page the visitor can vote on, null if it is missing, private or feedback is hidden. */
function resolveFeedbackPage(mixed $path): ?array {
    if (!is_string($path) || strlen($path) > 1000 || preg_match('/[\x00-\x1f]/', $path)) return null;

    $pagesDir = realpath(getPageDir());
    if ($pagesDir === false) return null;
    $requestedPath = sanitizeRelativePath($path);
    $dir = realpath($pagesDir . '/' . $requestedPath);
    if ($dir === false || !isPathInDir($dir, $pagesDir)) return null;

    // Exact path only, Windows also accepts wildcards like < and other spellings
    $relPath = trim(str_replace('\\', '/', substr($dir, strlen($pagesDir))), '/');
    if ($relPath !== $requestedPath) return null;

    // Block system folders like _trash
    if (preg_match('#(^|/)[_.]#', $relPath)) return null;

    $pageData = readJson($dir . '/page.json', null);
    if (!is_array($pageData)) return null;
    if (!empty($pageData['isPrivate']) && !isLoggedIn()) return null;
    if (!empty($pageData['Settings'][PAGE_FEEDBACK_HIDE_KEY])) return null;

    return [
        'dir'     => $dir,
        'path'    => '/' . $relPath,
        'created' => (string) ($pageData['DateCreated'] ?? ''),
    ];
}

/** Reads counts and votes of a page. Throws if file is broken, so it is not overwritten. */
function readFeedback(string $dir, string $created): array {
    $data = readJsonFileIfExists($dir . '/feedback.json');

    // Duplicated pages start with zero
    $savedCreated = $data['created'] ?? '';
    if ($savedCreated !== '' && $savedCreated !== $created) $data = [];

    $counts = [];
    foreach (array_merge(...array_values(PAGE_FEEDBACK_MODES)) as $vote) {
        $counts[$vote] = max(0, (int) ($data['counts'][$vote] ?? 0));
    }
    return [
        'created' => $created,
        'counts'  => $counts,
        'votes'   => is_array($data['votes'] ?? null) ? $data['votes'] : [],
    ];
}

/** Runs callback with exclusive lock, so parallel votes are not lost. */
function withFeedbackLock(callable $callback): mixed {
    createDirectory(getCacheDir());
    $handle = fopen(getCacheDir() . '/page-feedback.lock', 'c');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        throw new PureWikiException('Failed to lock feedback.');
    }
    try {
        return $callback();
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/** Counts a vote for the visitor address, returns false if the limit is reached. Needs lock. */
function checkFeedbackLimit(): bool {
    $file = getCacheDir() . '/page-feedback-limits.json';
    $data = readJson($file, []);
    $now = time();
    $start = (int) ($data['start'] ?? 0);
    if ($start > $now || $now - $start >= PAGE_FEEDBACK_WINDOW || empty($data['salt']) || !is_array($data['hits'] ?? null)) {
        $data = ['start' => $now, 'salt' => bin2hex(random_bytes(16)), 'hits' => []];
    }

    // REMOTE_ADDR only, forwarded headers can be faked
    $address = (string) @inet_pton($_SERVER['REMOTE_ADDR'] ?? '');
    // One IPv6 visitor has a whole /64 network
    if (strlen($address) === 16 && !str_starts_with($address, str_repeat("\0", 10) . "\xff\xff")) {
        $address = substr($address, 0, 8);
    }
    $key = 'a' . substr(hash_hmac('sha256', $address, $data['salt']), 0, 16);

    $hits = (int) ($data['hits'][$key] ?? 0);
    if ($hits >= PAGE_FEEDBACK_LIMIT) return false;
    if ($hits === 0 && count($data['hits']) >= PAGE_FEEDBACK_MAX_ADDRESSES) return false;

    $data['hits'][$key] = $hits + 1;
    writeJsonFile($file, $data);
    return true;
}

/**
 * Saves, changes or removes a vote. Needs lock.
 * @param string $vote  New vote, empty to remove it
 * @param string $token Token of the previous vote, empty for first vote
 * @return array|null Counts and token, null if token is unknown
 */
function saveFeedbackVote(array $page, string $vote, string $token): ?array {
    $data = readFeedback($page['dir'], $page['created']);

    if ($token !== '') {
        $key = hash('sha256', $token);
        $oldVote = $data['votes'][$key] ?? null;
        if (!is_string($oldVote) || !isset($data['counts'][$oldVote])) return null;
        $data['counts'][$oldVote] = max(0, $data['counts'][$oldVote] - 1);
        unset($data['votes'][$key]);
    }

    if ($vote !== '') {
        if ($token === '') $token = bin2hex(random_bytes(16));
        $data['counts'][$vote]++;
        $data['votes'][hash('sha256', $token)] = $vote;
        $data['votes'] = array_slice($data['votes'], -PAGE_FEEDBACK_MAX_TOKENS, null, true);
    } else {
        $token = '';
    }

    writeJsonFile($page['dir'] . '/feedback.json', $data);
    return ['counts' => $data['counts'], 'token' => $token];
}

/** Returns counts for the visitor, null if they are hidden. */
function getPublicFeedbackCounts(array $counts, array $settings): ?array {
    if (!$settings['show_count']) return null;
    return array_intersect_key($counts, array_flip(PAGE_FEEDBACK_MODES[$settings['mode']]));
}

/** Returns all pages with votes, most votes first. */
function getFeedbackStats(int $limit = 100): array {
    $stats = [];
    $scanDir = function(string $dir, string $path) use (&$scanDir, &$stats) {
        if (file_exists($dir . '/feedback.json')) {
            $pageData = readJson($dir . '/page.json', null);
            try {
                $counts = is_array($pageData) ? readFeedback($dir, (string) ($pageData['DateCreated'] ?? ''))['counts'] : [];
            } catch (PureWikiException $e) {
                $counts = [];
            }
            if (array_sum($counts) > 0) {
                $stats[] = [
                    'path'   => $path === '' ? '/' : $path,
                    'title'  => (string) ($pageData['pagetitle'] ?? basename($dir)),
                    'counts' => $counts,
                ];
            }
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item[0] === '.' || $item[0] === '_') continue;
            $itemDir = $dir . '/' . $item;
            if (is_dir($itemDir) && !is_link($itemDir)) $scanDir($itemDir, $path . '/' . $item);
        }
    };
    $scanDir(getPageDir(), '');

    usort($stats, fn($a, $b) => array_sum($b['counts']) <=> array_sum($a['counts']));
    return array_slice($stats, 0, $limit);
}

/** Returns escaped text in page language, extension texts are only loaded in dashboard language. */
function getFeedbackText(string $key): string {
    static $texts = null;
    if ($texts === null) {
        $lang = getFrontendLanguage();
        $file = __DIR__ . '/lang/' . $lang . '.json';
        if (!preg_match('/^[a-z]{2}$/', $lang) || !file_exists($file)) $file = __DIR__ . '/lang/en.json';
        $texts = readJson($file, []);
    }
    return htmlspecialchars((string) ($texts[$key] ?? $key), ENT_QUOTES, 'UTF-8');
}

/** Returns widget HTML. It stays hidden until the script moves it to its position. */
function renderFeedbackWidget(string $path, array $settings): string {
    $icon = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 20.5 4.2 12.8a5 5 0 0 1 7.1-7.1l.7.7.7-.7a5 5 0 0 1 7.1 7.1z"/></svg>';
    $isHeart = $settings['mode'] === 'heart';

    $buttons = '';
    foreach (PAGE_FEEDBACK_MODES[$settings['mode']] as $vote) {
        $label = getFeedbackText('vote_' . $vote);
        $buttons .= '<button type="button" class="pw-feedback-btn" data-vote="' . $vote . '" aria-pressed="false"' . ($isHeart ? ' title="' . $label . '"' : '') . '>'
            . ($isHeart ? $icon . '<span class="pw-feedback-sr">' . $label . '</span>' : '<span>' . $label . '</span>')
            . ($settings['show_count'] ? '<span class="pw-feedback-count"></span>' : '') . '</button>';
    }

    return '<section class="pw-feedback pw-feedback-' . $settings['mode'] . '" hidden'
        . ' aria-label="' . getFeedbackText($isHeart ? 'vote_like' : 'question') . '"'
        . ' data-api="' . htmlspecialchars(BASE_PATH . '/purewiki/api.php', ENT_QUOTES, 'UTF-8') . '"'
        . ' data-path="' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-mode="' . $settings['mode'] . '"'
        . ' data-position="' . $settings['position'] . '"'
        . ' data-show-count="' . ($settings['show_count'] ? '1' : '0') . '"'
        . ' data-thanks="' . getFeedbackText('thanks') . '"'
        . ' data-final="' . getFeedbackText('final') . '"'
        . ' data-limit="' . getFeedbackText('limit') . '"'
        . ' data-error="' . getFeedbackText('error') . '">'
        . ($isHeart ? '' : '<span class="pw-feedback-question">' . getFeedbackText('question') . '</span>')
        . $buttons
        . '<span class="pw-feedback-status" role="status"></span></section>' . "\n";
}
