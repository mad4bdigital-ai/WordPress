/* Generic read-only context authorization bridge for AJAX filter providers. */
(function (window, document, $) {
  'use strict';
  const config = window.BookingContextSettings || {};
  if (!$ || typeof $.ajaxPrefilter !== 'function' || !config.endpoint) return;
  const bindings = new Map();
  const contracts = Array.isArray(config.contracts) ? config.contracts : [];

  function recordFor(root) {
    if (!bindings.has(root)) bindings.set(root, { slots: new Map(), requested: new Map(), versions: new Map(), epoch: 0 });
    return bindings.get(root);
  }
  function validRoot(root) {
    return root && root.nodeType === 1 && root.hasAttribute('data-booking-context-root');
  }
  function clear(root, slot, all) {
    if (!validRoot(root)) return;
    const record = recordFor(root);
    if (all) { record.epoch += 1; record.slots.clear(); record.requested.clear(); record.versions.clear(); }
    else {
      const id = String(slot || 'default');
      record.versions.set(id, (record.versions.get(id) || 0) + 1);
      record.slots.delete(id);
      record.requested.delete(id);
    }
    root.dispatchEvent(new CustomEvent('booking-context:cleared', { bubbles: true, detail: { slot: slot || '' } }));
  }
  async function select(root, provider, selection, slot) {
    if (!validRoot(root) || typeof provider !== 'string' || !selection || typeof selection !== 'object') return;
    const record = recordFor(root);
    const id = String(slot || 'default');
    const current = (record.versions.get(id) || 0) + 1;
    const epoch = record.epoch;
    record.versions.set(id, current);
    record.slots.delete(id);
    record.requested.set(id, provider);
    root.dispatchEvent(new CustomEvent('booking-context:pending', { bubbles: true, detail: { provider, slot: id } }));
    try {
      const response = await fetch(config.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ provider, selection })
      });
      if (!response.ok) throw new Error('context_denied');
      const data = await response.json();
      if (current !== record.versions.get(id) || epoch !== record.epoch) return;
      if (!data || typeof data.token !== 'string' || !(data.expires_in > 0)) throw new Error('context_invalid');
      record.slots.set(id, { provider, token: data.token, expires: Date.now() + data.expires_in * 1000 });
      root.dispatchEvent(new CustomEvent('booking-context:ready', {
        bubbles: true,
        detail: { provider, slot: id, resources: Array.isArray(data.resources) ? data.resources : [] }
      }));
    } catch (error) {
      if (current !== record.versions.get(id) || epoch !== record.epoch) return;
      record.slots.delete(id);
      root.dispatchEvent(new CustomEvent('booking-context:denied', { bubbles: true, detail: { provider, slot: id } }));
    }
  }
  function activeFor(provider, requestedSlot) {
    // Each selected slot is a separate resource identity, even when several
    // stages live in a single root. Never choose the last selected stage.
    const requested = [];
    bindings.forEach((record, root) => {
      if (!root.isConnected) return;
      record.requested.forEach((candidateProvider, slot) => {
        if (candidateProvider === provider && (requestedSlot == null || slot === String(requestedSlot))) {
          requested.push({ record, slot });
        }
      });
    });
    if (requested.length !== 1) return null;
    const { record, slot } = requested[0];
    const item = record.slots.get(slot);
    return item && item.provider === provider && item.expires > Date.now() + 2000 ? item : null;
  }
  document.addEventListener('booking-context:selection', function (event) {
    const root = event.target.closest('[data-booking-context-root]');
    const d = event.detail || {};
    select(root, d.provider, d.selection, d.slot);
  });
  document.addEventListener('booking-context:clear', function (event) {
    const d = event.detail || {};
    clear(event.target.closest('[data-booking-context-root]'), d.slot, d.all);
  });
  $.ajaxPrefilter(function (options) {
    if (!options || !options.data || typeof options.data !== 'string') return;
    if (String(options.type || 'GET').toUpperCase() !== 'POST') return;
    let fields;
    try { fields = new URLSearchParams(options.data); } catch (_) { return; }
    if (fields.get('action') !== 'jet_smart_filters') return;
    const matches = contracts.filter(c => c.provider === fields.get('provider'));
    if (matches.length !== 1) return;
    // Components that represent one stage can explicitly bind their AJAX
    // request to that slot. Without an explicit slot, an ambiguous package
    // has no implicit default and therefore fails closed.
    const requestSlot = fields.has('booking_context_slot') ? fields.get('booking_context_slot') : null;
    const context = requestSlot === '' ? null : activeFor(matches[0].context_provider, requestSlot);
    if (!context) return; // server will reject an unscoped protected query
    fields.set('context_token', context.token);
    if (requestSlot !== null) fields.delete('booking_context_slot');
    options.data = fields.toString();
  });
  window.BookingContextBridge = Object.freeze({ select, clear, current: activeFor });
  const pending = window.BookingContextPendingSelections;
  if (Array.isArray(pending)) {
    for (const event of pending) {
      if (!validRoot(event.root) || !event.root.isConnected) continue;
      if (event.name === 'booking-context:selection') {
        const data = event.detail || {};
        select(event.root, data.provider, data.selection, data.slot);
      } else if (event.name === 'booking-context:clear') {
        const data = event.detail || {};
        clear(event.root, data.slot, data.all);
      }
    }
    pending.length = 0;
  }

})(window, document, window.jQuery);
