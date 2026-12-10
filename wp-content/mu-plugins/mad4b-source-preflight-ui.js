(function () {
    'use strict';
    const unavailable = 'Unavailable — refresh status';
    function componentText(review) {
        if (!review || review.state !== 'CURRENT_COMPONENT_REVIEW' || !review.components ||
            typeof review.components !== 'object') return 'Awaiting current component review';
        const rows = Object.entries(review.components);
        if (rows.length > 1000 || rows.some(([name, count]) => !name || !Number.isSafeInteger(count) || count < 1) ||
            !Number.isSafeInteger(review.total) || rows.reduce((sum, [, count]) => sum + count, 0) !== review.total)
            return 'Awaiting current component review';
        let text = rows.length ? rows.map(([name, count]) => name + ': ' + count).join(' | ') : 'No differences in this observation';
        const p = review.progress;
        if (p && p.review_only === true && p.authorizing === false &&
            ['unchanged','changed','new','no_longer_different','previous_total'].every(k => Number.isSafeInteger(p[k]) && p[k]>=0 && p[k]<=12000) &&
            p.unchanged+p.changed+p.new===review.total && p.unchanged+p.changed+p.no_longer_different===p.previous_total)
            text += ' | Since previous observation: unchanged '+p.unchanged+', changed '+p.changed+', new '+p.new+', no longer different '+p.no_longer_different+' (not approval)';
        return text;
    }
    function lastReport(row) {
        if (!row || row.authorizing !== false || row.observation_only !== true ||
            !/^[a-f0-9]{40}$/.test(row.source_sha) || !Number.isSafeInteger(row.conflicts) ||
            row.conflicts < 0 || !Number.isSafeInteger(row.processed_at) ||
            row.processed_at < 0 || row.processed_at > Math.floor(Date.now()/1000)+30)
            return 'No request-matched report recorded';
        const date = new Date(row.processed_at*1000).toISOString().slice(0,19).replace('T',' ');
        return row.source_sha.slice(0,12)+' · '+row.conflicts+' differences · '+date+' UTC (last report, not current verification)';
    }
    function commitSelection(view) {
        if (view.source_type !== 'local_integration') return {commit_mode:'Not applicable',selected_commit:'Not applicable',development_head:'Not applicable'};
        const ref = typeof view.source_reference === 'string' ? view.source_reference : '';
        const parts = ref.split('@');
        const pinned = parts.length === 2 && /^[a-f0-9]{40}$/.test(parts[1]);
        const match = branchChoices(view.branch_catalog).find(row => row.reference === parts[0]);
        return {commit_mode:pinned?'PINNED_COMPARISON':'FOLLOW_HEAD',
            selected_commit:pinned?parts[1]:(view.current_head||'Unavailable'),
            development_head:match?match.head:'Unavailable'};
    }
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
            ...commitSelection(view),
            selection: (view.source_type || 'UNSELECTED') + (view.source_reference ? ' / ' + view.source_reference : ''),
            current_head: view.current_head || 'Unavailable',
            report_source_sha: view.report_source_sha || 'Unavailable',
            last_report: lastReport(view.last_report),
            source_control_plane_version: view.release_versions?.source_versions?.control_plane || 'Unavailable',
            source_company_manager_version: view.release_versions?.source_versions?.company_manager || 'Unavailable',
            candidate_version: view.release_versions?.candidate?.state === 'VERIFIED_UNSIGNED_BUILD' &&
                view.release_versions.candidate.source_commit === view.current_head ?
                view.release_versions.candidate.version + ' · VERIFIED_UNSIGNED_BUILD' : 'No verified build for selected commit',
            local_update_state: view.local_update?.authorizing === false && view.local_update?.execution_dispatched === false &&
                ['NOT_REQUESTED','AWAITING_CURRENT_SOURCE_OBSERVATION','SOURCE_CHANGED_NEW_REQUEST_REQUIRED','AWAITING_EXACT_BUILD','AWAITING_TECHNICAL_QUALIFICATION'].includes(view.local_update.state) ? view.local_update.state : 'Unavailable',
            local_update_commit: view.local_update?.authorizing === false && /^[a-f0-9]{40}$/.test(view.local_update.target_commit) ? view.local_update.target_commit : 'Not requested',
            master_head: view.master_source?.observation_only === true && view.master_source?.authorizing === false &&
                /^[a-f0-9]{40}$/.test(view.master_source.master_head) ? view.master_source.master_head : 'Unavailable',
            master_source_state: view.master_source?.observation_only === true && view.master_source?.authorizing === false &&
                ['AWAITING_MASTER_OBSERVATION','LOCAL_MASTER_AVAILABLE_NOT_SELECTED','PINNED_COMPARISON_PRESERVED','AWAITING_SELECTED_HEAD','MASTER_CURRENT','MASTER_OBSERVATION_CHANGED','OTHER_REF_SAME_COMMIT','OTHER_REF_DIFFERENT_COMMIT'].includes(view.master_source.state) ?
                view.master_source.state : 'Unavailable',
            source_state: view.source_state,
            host_reconciliation: view.host_reconciliation,
            conflicts: current && Number.isSafeInteger(view.conflicts) && view.conflicts >= 0 ?
                String(view.conflicts) : 'Awaiting current report',
            signed_current_preflight: current && view.signed_current_preflight === true ?
                'QUALIFIED FOR RELEASE REVIEW' : 'NOT QUALIFIED',
            blockers: view.blockers.join(', ') || 'None reported',
            incremental_components: componentText(view.incremental_review),
            reconciliation_components: current ? componentText(view.component_review) : 'Awaiting current component review'
        };
    }
    function branchChoices(catalog) {
        if (!catalog || catalog.state !== 'CURRENT_BRANCH_CATALOG' ||
            !Array.isArray(catalog.branches) || catalog.branches.length > 1000) return [];
        const seen = new Set(), result = [];
        for (const item of catalog.branches) {
            if (!item || typeof item.reference !== 'string' || !/^[A-Za-z0-9_][A-Za-z0-9._/-]{0,119}$/.test(item.reference) ||
                item.reference.includes('..') || item.reference.includes('//') || item.reference.endsWith('/') ||
                item.reference.endsWith('.') || item.reference.endsWith('.lock') ||
                typeof item.head !== 'string' || !/^[a-f0-9]{40}$/.test(item.head) || seen.has(item.reference)) return [];
            seen.add(item.reference); result.push(item);
        }
        return result;
    }
    function mount(root) {
        const button = root.querySelector('[data-source-refresh]');
        const feedback = root.querySelector('[data-source-feedback]');
        if (!button || !feedback) return;
        const url = new URL(root.dataset.url, window.location.href);
        if (url.origin !== window.location.origin) return;
        let busy = false, timer = null, paused = false, lastFields = null;
        const section = root.closest('section');
        const kind = section && section.querySelector('[name="source_kind"]');
        const input = section && section.querySelector('[name="source_ref"]');
        const list = section && section.querySelector('#mad4b-source-local-branches');
        const branchFeedback = section && section.querySelector('[data-source-branch-feedback]');
        let lastBranches = null, discovered = [];
        const controls = section && section.querySelector('[data-source-commit-controls]');
        const mode = section && section.querySelector('[name="source_commit_mode"]');
        const commit = section && section.querySelector('[name="source_commit"]');
        const pin = section && section.querySelector('[data-source-pin-head]');
        function syncInput() {
            if (!kind || !input) return;
            if (kind.value === 'local_integration') input.setAttribute('list', 'mad4b-source-local-branches');
            else input.removeAttribute('list');
            if (controls) controls.hidden = kind.value !== 'local_integration';
            if (commit && mode) commit.disabled = kind.value !== 'local_integration' || mode.value !== 'pinned';
            if (pin) pin.disabled = kind.value !== 'local_integration' || !discovered.some(row=>row.reference===input.value);
        }
        function updateBranches(catalog) {
            if (!list || !branchFeedback) return;
            const rows = branchChoices(catalog), key = JSON.stringify(rows);
            discovered = rows;
            if (lastBranches !== key) {
                const frag = document.createDocumentFragment();
                for (const row of rows) {
                    const opt = document.createElement('option');
                    opt.value = row.reference; opt.dataset.head = row.head; opt.label = row.head.slice(0,10); frag.appendChild(opt);
                }
                list.replaceChildren(frag); lastBranches = key;
            }
            branchFeedback.textContent = rows.length ? rows.length+' local branches discovered.' :
                'Branch discovery unavailable; enter an exact branch manually.';
            syncInput();
        }
        if (kind) kind.addEventListener('change', syncInput);
        if (input) input.addEventListener('input', syncInput);
        if (mode) mode.addEventListener('change', syncInput);
        if (pin && mode && commit && input) pin.addEventListener('click', () => {
            const row = discovered.find(r => r.reference === input.value);
            if (row) {mode.value = 'pinned'; commit.value = row.head; syncInput();}
        });
        if (list) discovered = Array.from(list.options || []).map(o=>({reference:o.value,head:o.dataset.head||''})).filter(r=>/^[a-f0-9]{40}$/.test(r.head));
        syncInput();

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
                const view = await res.json();
                const next = fields(view);
                updateBranches(view.branch_catalog);
                const changed = !lastFields || JSON.stringify(next) !== JSON.stringify(lastFields);
                write(next); lastFields = next;
                if (changed) message('Status refreshed.');
            } catch (_) {
                lastFields = null;
                updateBranches(null);
                write({local_update_state: unavailable, local_update_commit: unavailable, development_head: unavailable, current_head: unavailable, report_source_sha: unavailable, last_report: unavailable, source_state: unavailable,
                    host_reconciliation: unavailable, conflicts: unavailable,
                    signed_current_preflight: 'NOT VERIFIED', blockers: unavailable, incremental_components: unavailable, reconciliation_components: unavailable});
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
    if (typeof module !== 'undefined' && module.exports) module.exports = {fields, branchChoices, mount};
    if (typeof document !== 'undefined') {
        const start = () => document.querySelectorAll('[data-mad4b-source-status]').forEach(mount);
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
        else start();
    }
}());
