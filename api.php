<?php
/**
 * PureWiki Extension - Page Feedback API
 *
 * Public vote and count actions, admin settings and results.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once __DIR__ . '/feedback.php';

// Other websites can't send this header without CORS permission
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || (in_array($action, ['page_feedback_vote', 'page_feedback_counts'], true) && ($_SERVER['HTTP_X_PW_FEEDBACK'] ?? '') !== '1')) {
    http_response_code(403);
    $response['message'] = 'Invalid request.';
    return;
}

$settings = getFeedbackSettings();

// Admin actions
if ($action === 'page_feedback_save' || $action === 'page_feedback_stats') {
    if (!hasRole('admin')) {
        http_response_code(403);
        $response['message'] = 'Admin role required.';
        return;
    }

    if ($action === 'page_feedback_stats') {
        $response['success'] = true;
        $response['data'] = getFeedbackStats();
        return;
    }

    $mode = $_POST['mode'] ?? '';
    if (!is_string($mode) || !isset(PAGE_FEEDBACK_MODES[$mode])) {
        $response['message'] = 'Invalid mode.';
        return;
    }
    $position = $_POST['position'] ?? '';
    if (!in_array($position, PAGE_FEEDBACK_POSITIONS, true)) {
        $response['message'] = 'Invalid position.';
        return;
    }
    saveExtensionSettings('page-feedback', [
        'mode'       => $mode,
        'position'   => $position,
        'show_count' => ($_POST['show_count'] ?? '') === '1',
    ]);
    clearCache();
    $response['success'] = true;
    return;
}

// Same message for missing and private pages
$page = resolveFeedbackPage($_POST['path'] ?? null);
if ($page === null) {
    $response['message'] = 'Page not found.';
    return;
}

if ($action === 'page_feedback_counts') {
    $response['success'] = true;
    $response['counts'] = $settings['show_count']
        ? getPublicFeedbackCounts(readFeedback($page['dir'], $page['created'])['counts'], $settings)
        : null;
    return;
}

$vote  = $_POST['vote'] ?? '';
$token = $_POST['token'] ?? '';
$validVote  = is_string($vote) && ($vote === '' || in_array($vote, PAGE_FEEDBACK_MODES[$settings['mode']], true));
$validToken = is_string($token) && ($token === '' || preg_match('/^[a-f0-9]{32}$/D', $token));
if (!$validVote || !$validToken || ($vote === '' && $token === '')) {
    $response['message'] = 'Invalid vote.';
    return;
}

$result = withFeedbackLock(fn() => checkFeedbackLimit() ? ['saved' => saveFeedbackVote($page, $vote, $token)] : null);
if ($result === null) {
    http_response_code(429);
    $response['message'] = 'Too many votes.';
    return;
}

$response['success'] = true;
if ($result['saved'] === null) {
    $response['final'] = true;
    return;
}
$response['token'] = $result['saved']['token'];
$response['counts'] = getPublicFeedbackCounts($result['saved']['counts'], $settings);
