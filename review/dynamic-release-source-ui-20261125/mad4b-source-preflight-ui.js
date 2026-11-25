(function () {
    'use strict';
    const unavailable = 'Unavailable — refresh status';
    function fields(view) {
        if (!view || view.contract !== 'mad4b.release-source-presentation.v1' ||
            view.authorizing !== false || view.observation_only !== true ||
            typeof view.source_state !== 'string' || typeof view.host_reconciliation !== 'string' ||
            !Array.isArray(view.blockers) || !view.blockers.every(x => typeof x === 'string')) {
            throw new Error('Invalid status response');
        }
        const local = view.source_type === 'local_integration';
        const current = !local || (view.source_state === 'CURRENT_SOURCE_REPORT' &&
            /^[a-f0-9]{40}$/.test(view.current_head) && view.current_head === view.report_source_sha);
        return {
            selection: (view.source_type || 'UNSELECTED') + (view.source_reference ? ' / ' + view.source_reference : ''),
            current_head: view.current_head || 'Unavailable',
            report_source_sha: view.report_source_sha || 'Unavailable',
            source_state: view.source_state,
            host_reconciliation: view.host_reconciliation,
            conflicts: current && Number.isSafeInteger(view.conflicts) && view.conflicts >= 0 ?
                String(view.conflicts) : 'Awaiting current report',
            signed_current_preflight: current && view.signed_current_preflight === true ?
                'QUALIFIED FOR RELEASE REVIEW' : 'NOT QUALIFIED',
            blockers: view.blockers.join(', ') || 'None reported'
        };
    }
    function mount(root) {
        const button = root.querySelector('[data-source-refresh]');
        const feedback = root.querySelector('[data-source-feedback]');
        if (!button || !feedback) return;
        const url = new URL(root.dataset.url, window.location.href);
        if (url.origin !== window.location.origin) return;
        let busy = false, timer = null, paused = false, lastFields = null;
        function write(values) {
            Object.keys(values).forEach(key => {
                const el = root.querySelector('[data-source-field="' + key + '"]');
                if (el && el.textContent !== values[key]) el.textContent = values[key];
            });
        }
        function message(s) { if (feedback.textContent !== s) feedback.textContent = s; }
        function schedule() {
            clearTimeout(timer);
            if (!document.hidden && !paused) timer = setTimeout(refresh, 60000);
        }
        async function refresh() {
            if (busy || document.hidden) return;
            busy = true; button.disabled = true;
            root.setAttribute('aria-busy', 'true');
            const controller = new AbortController();
            const limit = setTimeout(() => controller.abort(), 10000);
            try {
                const res = await fetch(url.href, {
                    method: 'GET', credentials: 'same-origin', cache: 'no-store',
                    headers: {'X-WP-Nonce': root.dataset.nonce, 'Accept': 'application/json'},
                    signal: controller.signal
                });
                if (!res.ok) {
                    if (res.status === 401 || res.status === 403) paused = true;
                    throw new Error('Status read failed');
                }
                const next = fields(await res.json());
                const changed = !lastFields || JSON.stringify(next) !== JSON.stringify(lastFields);
                write(next); lastFields = next;
                if (changed) message('Status refreshed.');
            } catch (_) {
                lastFields = null;
                write({current_head: unavailable, report_source_sha: unavailable, source_state: unavailable,
                    host_reconciliation: unavailable, conflicts: unavailable,
                    signed_current_preflight: 'NOT VERIFIED', blockers: unavailable});
                message(paused ? 'Access expired. Reload the page to restore access.' : 'Status unavailable. Refresh or wait for the next check.');
            } finally {
                clearTimeout(limit); busy = false; button.disabled = false;
                root.removeAttribute('aria-busy'); schedule();
            }
        }
        button.addEventListener('click', () => { paused = false; refresh(); });
        document.addEventListener('visibilitychange', () => {
            clearTimeout(timer);
            if (!document.hidden && !paused) refresh();
        });
        schedule();
    }
    if (typeof module !== 'undefined' && module.exports) module.exports = {fields, mount};
    if (typeof document !== 'undefined') {
        const start = () => document.querySelectorAll('[data-mad4b-source-status]').forEach(mount);
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
        else start();
    }
}());
