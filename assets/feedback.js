/**
 * PureWiki Extension - Page Feedback Script
 *
 * Loads counts and sends votes.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

(() => {
    // Last one, page content can contain the same class
    const widget = [...document.querySelectorAll('.pw-feedback[data-api]')].pop();
    if (!widget) return;

    const { api, path, mode, position, showCount, thanks, final, limit, error } = widget.dataset;
    const buttons = [...widget.querySelectorAll('.pw-feedback-btn')];
    const status = widget.querySelector('.pw-feedback-status');
    // Several wikis can run on one domain
    const storageKey = `pw-feedback:${api}:${mode}:${path}`;

    /** Reads own vote, null if there is none */
    function loadVote() {
        try {
            const saved = JSON.parse(localStorage.getItem(storageKey));
            return saved && saved.vote && saved.token ? saved : null;
        } catch {
            return null;
        }
    }

    /** Saves own vote, storage can be blocked by the browser */
    function storeVote() {
        try {
            if (ownVote) localStorage.setItem(storageKey, JSON.stringify(ownVote));
            else localStorage.removeItem(storageKey);
        } catch {}
    }

    /** Sends action to the API, core.js is not loaded in the frontend */
    async function send(action, params = {}) {
        const res = await fetch(api, {
            method: 'POST',
            headers: { 'X-PW-Feedback': '1' },
            body: new URLSearchParams({ action, path, ...params })
        });
        if (res.status === 429) throw new Error(limit);
        const result = await res.json();
        if (!result.success) throw new Error(error);
        return result;
    }

    function showVote() {
        buttons.forEach(btn => btn.setAttribute('aria-pressed', String(ownVote?.vote === btn.dataset.vote)));
    }

    /** Shows counts, zero too so the button keeps its size */
    function showCounts(counts) {
        if (!counts) return;
        buttons.forEach(btn => {
            const el = btn.querySelector('.pw-feedback-count');
            if (el) el.textContent = Number(counts[btn.dataset.vote]) || 0;
        });
    }

    async function vote(value) {
        const next = ownVote?.vote === value ? '' : value;
        buttons.forEach(btn => btn.disabled = true);
        status.textContent = '';
        try {
            const result = await send('page_feedback_vote', { vote: next, token: ownVote?.token || '' });
            if (result.final) {
                status.textContent = final;
                return;
            }
            ownVote = next ? { vote: next, token: result.token } : null;
            storeVote();
            showVote();
            showCounts(result.counts);
            if (next) status.textContent = thanks;
        } catch (err) {
            status.textContent = err.message === limit ? limit : error;
        } finally {
            buttons.forEach(btn => btn.disabled = false);
        }
    }

    let ownVote = loadVote();
    showVote();
    buttons.forEach(btn => btn.addEventListener('click', () => vote(btn.dataset.vote)));

    // Below H1 if set, otherwise above comments or at the end of the content
    const comments = document.getElementById('comments');
    const content = document.querySelector('.pw-main-content') || document.querySelector('main');
    const title = position === 'title' ? content?.querySelector('h1') : null;
    if (title) title.after(widget);
    else if (comments?.classList.contains('pw-comments-section')) comments.before(widget);
    else if (content) content.append(widget);
    widget.hidden = false;

    if (showCount === '1') {
        send('page_feedback_counts').then(result => showCounts(result.counts)).catch(() => {});
    }
})();
