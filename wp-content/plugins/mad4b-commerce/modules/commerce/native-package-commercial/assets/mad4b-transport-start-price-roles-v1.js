/* Reconstructed client for the existing native role endpoint. No price or supplier approval. */
(function () {
  'use strict';
  const panel = document.querySelector('.mad4b-transport-price-role-panel');
  const config = window.MAD4BTransportSourceRoleV1;
  if (!panel || !config) return;
  const select = panel.querySelector('#mad4b-transport-price-role-select');
  const button = panel.querySelector('#mad4b-transport-price-role-save');
  const result = panel.querySelector('#mad4b-transport-price-role-result');
  if (!select || !button || !result) return;
  const modes = new Set(['indicative_only', 'cost_reference_only', 'both']);
  let revision = Number(panel.dataset.revision);
  let pending = false;
  if (!Number.isSafeInteger(revision) || revision < 0 ||
      revision !== Number(config.revision) ||
      Number(panel.dataset.postId) !== Number(config.post_id)) {
    button.disabled = true;
    result.textContent = 'Editor context changed. Reload before saving.';
    return;
  }
  button.addEventListener('click', async () => {
    if (pending || !modes.has(select.value)) return;
    pending = true;
    button.disabled = true;
    select.disabled = true;
    result.textContent = 'Saving source role…';
    let reloadRequired = false;
    try {
      const body = new URLSearchParams({
        action: String(config.action), post_id: String(config.post_id),
        nonce: String(config.nonce), mode: select.value, revision: String(revision)
      });
      const response = await fetch(config.ajax_url, {
        method: 'POST', credentials: 'same-origin', body
      });
      const payload = await response.json();
      if (!response.ok || !payload.success) {
        const code = payload?.data?.code;
        reloadRequired = code === 'transport_price_role_stale_editor_reload' ||
          code === 'transport_price_role_readback_failed' || response.status === 403;
        result.textContent = reloadRequired
          ? 'Editor state or permission changed. Reload before saving.'
          : 'Source role not saved. Check the native amount, currency, unit and permissions.';
        return;
      }
      const data = payload.data;
      if (!data || !Number.isSafeInteger(data.revision) ||
          !modes.has(data.mode) || !['saved', 'unchanged'].includes(data.status) ||
          data.revision !== revision + (data.status === 'saved' ? 1 : 0) ||
          data.checkout_authorized !== false) {
        reloadRequired = true;
        result.textContent = 'Save could not be verified. Reload to inspect the stored role.';
        return;
      }
      revision = data.revision;
      panel.dataset.revision = String(revision);
      config.revision = revision;
      select.value = data.mode;
      result.textContent = 'Source role confirmed. Reload to refresh planning references. No supplier cost or checkout approval.';
    } catch (_) {
      reloadRequired = true;
      result.textContent = 'Save status unknown. Reload to inspect the stored role before retrying.';
    } finally {
      pending = false;
      button.disabled = reloadRequired;
      select.disabled = reloadRequired;
    }
  });
}());
