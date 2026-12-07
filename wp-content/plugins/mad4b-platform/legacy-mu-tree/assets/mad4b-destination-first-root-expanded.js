/* MAD4B: Open typed continent branches once per rendered JetSmartFilters tree.
 * Keep native toggles, selections and lower levels untouched. */
(function () {
    'use strict';
    var config = window.mad4bDestinationExpansion;
    if (!config || !Array.isArray(config.continentIds) || window.mad4bDestinationExpansionBound) return;
    window.mad4bDestinationExpansionBound = true;
    var ids = new Set(config.continentIds.map(String));
    var selector = '.jet-checkboxes-list[data-query-var="destinations"][data-filter-id]';
    var handled = new WeakSet();
    var opening = new WeakSet();
    var pending = false;
    var nativeEvents = null;

    function eligible() {
        return !!document.body && document.body.classList.contains('post-type-archive-tours-and-activities');
    }
    function branches(filter) {
        var fieldset = filter.querySelector('.jet-checkboxes-list-wrapper');
        if (!fieldset) return [];
        var tree = Array.prototype.find.call(fieldset.children, function (child) {
            return child.classList.contains('jet-list-collapsible');
        });
        if (!tree) return [];
        return Array.prototype.reduce.call(tree.children, function (out, row) {
            if (!row.classList.contains('jet-list-tree__parent')) return out;
            var input = row.querySelector('input.jet-checkboxes-list__input[name="destinations"]');
            var content = row.nextElementSibling;
            if (input && ids.has(String(input.value)) && content && content.classList.contains('jet-list-tree__children')) {
                out.push({row: row, content: content});
            }
            return out;
        }, []);
    }
    function attach(filter) {
        branches(filter).forEach(function (branch) {
            var row = branch.row;
            if (handled.has(row)) return;
            // Native initialization closes the row and its following content.
            // Wait for both native classes; the observer catches deferred initialization.
            if (!row.classList.contains('jet-list-toggle-collapsed') ||
                !branch.content.classList.contains('jet-list-content-collapsed')) return;
            opening.add(row);
            try {
                row.click();
                if (!row.classList.contains('jet-list-toggle-collapsed')) handled.add(row);
            } finally {
                opening.delete(row);
            }
        });
    }
    function scan() {
        pending = false;
        if (!eligible()) return;
        document.querySelectorAll(selector).forEach(attach);
    }
    function schedule() {
        if (pending) return;
        pending = true;
        window.requestAnimationFrame(scan);
    }
    function subscribeNative() {
        var events = window.JetSmartFilters && window.JetSmartFilters.events;
        if (!events || events === nativeEvents || typeof events.subscribe !== 'function') return;
        nativeEvents = events;
        ['ajaxFilters/updated', 'ajaxFilters/end-loading', 'ajaxFilters/filters-updated'].forEach(function (name) {
            events.subscribe(name, schedule);
        });
    }
    function init() {
        if (!eligible()) return;
        subscribeNative();
        schedule();
    }
    function observeBody() {
        if (!eligible()) return;
        // Honor manual collapse, even if a selected descendant made the branch
        // open natively before the first scan. Do not intercept native events.
        document.addEventListener('click', function (event) {
            var target = event.target;
            if (!target || !target.closest || target.closest('label, input')) return;
            var row = target.closest('.jet-list-tree__parent');
            var filter = row && row.closest(selector);
            if (!filter || opening.has(row)) return;
            if (branches(filter).some(function (branch) { return branch.row === row; })) handled.add(row);
        }, true);
        new MutationObserver(function (records) {
            if (records.some(function (record) {
                var node = record.target;
                return record.type === 'childList'
                    ? !!(record.addedNodes.length || record.removedNodes.length)
                    : !!(node.classList && (node.classList.contains('jet-list-tree__parent') ||
                        node.classList.contains('jet-list-tree__children')));
            })) {
                subscribeNative();
                schedule();
            }
        }).observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
        init();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', observeBody, {once: true});
    else observeBody();
    window.addEventListener('load', init, {once: true});
    document.addEventListener('dfsb/ajax-presentation-updated', schedule);
    document.addEventListener('dfsb/ajax-presentation-reset', schedule);
}());
