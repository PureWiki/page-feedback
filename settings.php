<?php
/**
 * PureWiki Extension - Page Feedback Settings
 *
 * Settings tab with mode, count option and results.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

$feedbackSettings = getFeedbackSettings();
$feedbackText = fn(string $key): string => htmlspecialchars(__('ext.page-feedback.' . $key));
?>
<h2><?php echo $feedbackText('tab_label'); ?></h2>
<div class="pw-settings-panel">
    <div class="pw-setting-field">
        <label for="pw-feedback-mode" class="pw-setting-label"><?php echo $feedbackText('mode_label'); ?></label>
        <select id="pw-feedback-mode" class="pw-input pw-w-md">
            <?php foreach (array_keys(PAGE_FEEDBACK_MODES) as $feedbackMode): ?>
                <option value="<?php echo $feedbackMode; ?>"<?php echo $feedbackMode === $feedbackSettings['mode'] ? ' selected' : ''; ?>><?php echo $feedbackText('mode_' . $feedbackMode); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="pw-setting-field">
        <label for="pw-feedback-position" class="pw-setting-label"><?php echo $feedbackText('position_label'); ?></label>
        <p class="pw-hint"><?php echo $feedbackText('position_desc'); ?></p>
        <select id="pw-feedback-position" class="pw-input pw-w-md">
            <?php foreach (PAGE_FEEDBACK_POSITIONS as $feedbackPosition): ?>
                <option value="<?php echo $feedbackPosition; ?>"<?php echo $feedbackPosition === $feedbackSettings['position'] ? ' selected' : ''; ?>><?php echo $feedbackText('position_' . $feedbackPosition); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="pw-setting-field">
        <label class="pw-toggle-label">
            <input type="checkbox" id="pw-feedback-show-count" class="pw-checkbox"<?php echo $feedbackSettings['show_count'] ? ' checked' : ''; ?>>
            <?php echo $feedbackText('show_count'); ?>
        </label>
        <p class="pw-hint"><?php echo $feedbackText('show_count_desc'); ?></p>
    </div>
    <div>
        <button type="button" class="pw-btn pw-btn-primary" onclick="saveFeedbackSettings()">
            <iconify-icon icon="mdi:content-save"></iconify-icon> <?php echo $feedbackText('save'); ?>
        </button>
    </div>
</div>

<div class="pw-settings-panel">
    <h3 class="pw-settings-heading"><?php echo $feedbackText('results'); ?></h3>
    <p class="pw-hint"><?php echo $feedbackText('results_desc'); ?></p>
    <div>
        <button type="button" class="pw-btn" onclick="loadFeedbackStats()">
            <iconify-icon icon="mdi:chart-bar"></iconify-icon> <?php echo $feedbackText('load_results'); ?>
        </button>
    </div>
    <div id="pw-feedback-stats"></div>
</div>

<script>
async function saveFeedbackSettings() {
    const res = await apiSafe('page_feedback_save', {
        mode: document.getElementById('pw-feedback-mode').value,
        position: document.getElementById('pw-feedback-position').value,
        show_count: document.getElementById('pw-feedback-show-count').checked ? '1' : '0'
    });
    if (res) notify(__('ext.page-feedback.saved'), 'success');
}

async function loadFeedbackStats() {
    const res = await apiSafe('page_feedback_stats');
    if (!res) return;

    const list = document.getElementById('pw-feedback-stats');
    if (!res.data.length) {
        list.innerHTML = `<p class="pw-hint">${escapeHtml(__('ext.page-feedback.no_results'))}</p>`;
        return;
    }
    list.innerHTML = '<ul>' + res.data.map(page => `
        <li>
            <a href="${escapeHtml((window.PW_BASE_PATH || '') + page.path)}" target="_blank" rel="noopener">${escapeHtml(page.title)}</a>:
            ${['like', 'yes', 'no'].filter(vote => page.counts[vote] > 0)
                .map(vote => `${escapeHtml(__('ext.page-feedback.stat_' + vote))} ${Number(page.counts[vote])}`).join(', ')}
        </li>`).join('') + '</ul>';
}
</script>
