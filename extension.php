<?php
/**
 * PureWiki Extension - Page Feedback
 *
 * Registers all hooks of the extension.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once __DIR__ . '/feedback.php';


// Frontend assets
ExtensionLoader::addHook('frontend.head_css', function($context) {
    echo '<link rel="stylesheet" href="' . htmlspecialchars(getAssetUrl('/extensions/page-feedback/assets/feedback.css')) . '">' . "\n";
});
ExtensionLoader::addHook('frontend.footer_js', function($context) {
    echo '<script src="' . htmlspecialchars(getAssetUrl('/extensions/page-feedback/assets/feedback.js')) . '" defer></script>' . "\n";
});


// Counts are loaded by script, so votes don't need to clear the page cache
ExtensionLoader::addHook('renderer.html', function($html, $context) {
    // Can be hidden for a single language too
    if (!empty($context['page']['Settings'][PAGE_FEEDBACK_HIDE_KEY])) return $html;

    $page = resolveFeedbackPage($context['path'] ?? '');
    if ($page === null) return $html;

    $widget = renderFeedbackWidget($page['path'], getFeedbackSettings());
    $pos = strripos($html, '</body>');
    return $pos === false ? $html . $widget : substr_replace($html, $widget, $pos, 0);
});


// Page settings
ExtensionLoader::addHook('page_settings.fields', function($html, $context) {
    return $html . '
    <hr class="pw-separator">
    <h3 class="pw-settings-heading">' . htmlspecialchars(__('ext.page-feedback.tab_label')) . '</h3>
    <div class="pw-setting-field">
        <label class="pw-toggle-label">
            <input type="checkbox" name="' . PAGE_FEEDBACK_HIDE_KEY . '" class="pw-checkbox pw-ext-input">
            ' . htmlspecialchars(__('ext.page-feedback.hide_label')) . '
        </label>
    </div>';
});
ExtensionLoader::addHook('page_settings.save', function($pageData, $context) {
    $post = $context['post'] ?? [];
    if (isset($post[PAGE_FEEDBACK_HIDE_KEY])) {
        $pageData['Settings'][PAGE_FEEDBACK_HIDE_KEY] = $post[PAGE_FEEDBACK_HIDE_KEY] === '1';
    }
    return $pageData;
});


// Settings tab
ExtensionLoader::addHook('settings.tabs', function($tabs) {
    $tabs[] = [
        'id'    => 'page-feedback',
        'label' => __('ext.page-feedback.tab_label'),
        'icon'  => 'mdi:heart-outline',
        'file'  => __DIR__ . '/settings.php',
    ];
    return $tabs;
});


// API actions
ExtensionLoader::addHook('api.routes', function($routes) {
    foreach (['page_feedback_vote', 'page_feedback_counts', 'page_feedback_save', 'page_feedback_stats'] as $name) {
        $routes[$name] = __DIR__ . '/api.php';
    }
    return $routes;
});
ExtensionLoader::addHook('api.public_actions', function($actions) {
    array_push($actions, 'page_feedback_vote', 'page_feedback_counts');
    return $actions;
});
ExtensionLoader::addHook('api.admin_actions', function($actions) {
    array_push($actions, 'page_feedback_save', 'page_feedback_stats');
    return $actions;
});
