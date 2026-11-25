/* WordPress admin metabox: safe detached actions, no nested order-edit forms. */
(function () {
  'use strict';
  var config = window.mad4bTripUI || {};
  var root = document.getElementById('mad4b-trip-ui');
  if (!root) return;

  function feedback(message) {
    var node = document.getElementById('mad4b-trip-ui-feedback');
    if (node) node.textContent = message;
  }

  function activeFields(action) {
    return Array.prototype.slice.call(action.querySelectorAll('input[name],select[name],textarea[name]'));
  }

  function validate(action) {
    var inputs = activeFields(action);
    for (var i = 0; i < inputs.length; i++) {
      var input = inputs[i];
      if (input.disabled) continue;
      if (typeof input.checkValidity === 'function' && !input.checkValidity()) {
        if (typeof input.reportValidity === 'function') input.reportValidity();
        input.focus();
        return false;
      }
    }
    var op = action.querySelector('input[name=operation]');
    var mode = action.querySelector('select[name=kind]');
    var source = action.querySelector('select[name=source_id]');
    if (op && op.value === 'add' && mode && mode.value !== 'custom' && (!source || !source.value)) {
      feedback('Choose a published service before adding it.');
      if (source) source.focus();
      return false;
    }
    return true;
  }

  function confirmAction(operation, button) {
    if (operation === 'remove') {
      return window.confirm('Remove this service? The final price will require agreement again.');
    }
    if (operation === 'issue_invoice') {
      var container = button.closest('.mad4b-issue-ready');
      var summary = container ? container.innerText.trim().replace(/\s+/g, ' ') : '';
      return window.confirm('Create a separate unpaid balance invoice? No email or card charge will be sent. ' + summary);
    }
    if (operation === 'send_invoice') {
      return window.confirm('Send the verified balance invoice link to the traveler now? This sends an email but does not charge the card.');
    }
    return true;
  }

  document.addEventListener('click', function (event) {
    var copy = event.target.closest('#mad4b-trip-ui button[data-copy-url]');
    if (copy) {
      event.preventDefault();
      var url = copy.getAttribute('data-copy-url');
      if (!url) return;
      if (!navigator.clipboard || !navigator.clipboard.writeText) {
        feedback('Clipboard is unavailable; use the invoice page to review the private payment link.');
        return;
      }
      navigator.clipboard.writeText(url).then(function () {
        feedback('Private payment link copied. Share only with the correct traveler.');
        var original = copy.textContent;
        copy.textContent = 'Copied';
        window.setTimeout(function () { copy.textContent = original; }, 1800);
      }).catch(function () {
        feedback('Clipboard access denied. Open the linked invoice instead.');
      });
      return;
    }

    var button = event.target.closest('#mad4b-trip-ui .mad4b-amend-action button[data-financial-submit]');
    if (!button || button.disabled) return;
    var action = button.closest('.mad4b-amend-action');
    if (!action) return;
    event.preventDefault();
    event.stopPropagation();
    if (!validate(action)) return;
    var operation = action.querySelector('input[name=operation]');
    if (!operation || !confirmAction(operation.value, button)) return;

    var form = document.createElement('form');
    form.method = 'POST';
    form.action = action.getAttribute('data-endpoint');
    form.style.display = 'none';
    activeFields(action).forEach(function (input) {
      if (input.disabled) return;
      if ((input.type === 'checkbox' || input.type === 'radio') && !input.checked) return;
      var hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = input.name;
      hidden.value = input.value;
      form.appendChild(hidden);
    });
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    feedback('Submitting ' + operation.value.replace(/_/g, ' ') + '…');
    document.body.appendChild(form);
    form.submit();
  }, true);


  // Native WordPress/JetEngine catalogue adapter. No copied terms or prices.
  var kind = root.querySelector('#mad4b-kind');
  var lookup = root.querySelector('.mad4b-service-lookup');
  var typeSelect = root.querySelector('#mad4b-catalog-post-type');
  var qInput = root.querySelector('#mad4b-search');
  var serviceSelect = root.querySelector('#mad4b-source-id');
  var resultStatus = root.querySelector('#mad4b-search-status');
  var moreResults = root.querySelector('#mad4b-catalog-more');
  var facetAdd = root.querySelector('#mad4b-catalog-add-facet');
  var clearFilters = root.querySelector('#mad4b-catalog-clear');
  var sourceSelection = root.querySelector('#mad4b-source-selection');
  var labelInput = root.querySelector('#mad4b-service-label');
  var rows = Array.prototype.slice.call(root.querySelectorAll('.mad4b-catalog-facet-row'));
  var timers = {};
  var active = {};
  var generation = {};
  var facets = [];
  var page = 1;
  var lastAutoTitle = '';
  var displayedResults = new Map();
  var preview = root.querySelector('#mad4b-trip-source-preview');
  var previewImage = root.querySelector('#mad4b-preview-image');
  var draftPrice = root.querySelector('#mad4b-preview-draft-net');
  var quantityInput = root.querySelector('#mad4b-service-qty');
  var unitPriceInput = root.querySelector('#mad4b-service-unit');
  var selectedPreviewId = '';


  function status(text) {
    if (resultStatus) resultStatus.textContent = text;
    feedback(text);
  }
  function replaceOptions(select, title, options, append) {
    if (!select) return;
    var previous = append ? select.value : '';
    if (!append) select.replaceChildren(new Option(title, ''));
    (options || []).forEach(function (item) {
      var option = new Option(item.text, String(item.id));
      if (!Array.prototype.some.call(select.options, function (x) { return x.value === option.value; })) {
        select.add(option);
      }
    });
    if (append) select.value = previous;
  }
  function request(mode, values, group) {
    var key = group || mode;
    if (active[key]) active[key].abort();
    var controller = new AbortController();
    active[key] = controller;
    var ticket = (generation[key] || 0) + 1;
    generation[key] = ticket;
    var params = new URLSearchParams(Object.assign({
      action: 'mad4b_trip_search_service_v1',
      nonce: String(config.nonce || ''),
      mode: mode,
      kind: kind ? kind.value : '',
      type: typeSelect ? typeSelect.value : ''
    }, values || {}));
    return fetch(String(config.ajax || '') + '?' + params.toString(), {
      credentials: 'same-origin',
      signal: controller.signal,
      headers: {'Accept': 'application/json'}
    }).then(function (res) {
      if (!res.ok) throw new Error('Catalog request failed (' + res.status + ')');
      return res.json();
    }).then(function (reply) {
      if (controller.signal.aborted || generation[key] !== ticket) return null;
      if (!reply.success || !reply.data) throw new Error('The catalogue query was rejected');
      return reply.data;
    }).catch(function (err) {
      if (err.name === 'AbortError') return null;
      if (generation[key] === ticket) status('Catalogue unavailable. Retry, or enter an authorized custom line.');
      return null;
    });
  }

  function currentType() {
    return typeSelect ? typeSelect.value : '';
  }
  function facetRows() {
    return rows.filter(function (r) { return !r.hidden; });
  }
  function cleanState() {
    rows.forEach(function (r, index) {
      r.hidden = index > 0;
      r.querySelector('.mad4b-catalog-taxonomy').value = '';
      r.querySelector('.mad4b-catalog-term').replaceChildren(new Option('Any category', ''));
      r.querySelector('.mad4b-catalog-term').disabled = true;
      r.querySelector('.mad4b-catalog-term-search').value = '';
      r.querySelector('.mad4b-catalog-term-search').disabled = true;
      r.querySelector('.mad4b-catalog-more-terms').hidden = true;
    });
    if (facetAdd) facetAdd.hidden = rows.length < 2;
  }
  function selectedFilters() {
    return facetRows().map(function (r) {
      var tax = r.querySelector('.mad4b-catalog-taxonomy').value;
      var term = Number(r.querySelector('.mad4b-catalog-term').value);
      return tax && term ? {taxonomy: tax, term: term} : null;
    }).filter(Boolean);
  }
  // Visual card uses the original Pricing Workspace tour preview provider
  // via the authenticated, one-item AJAX adapter. It never sets unit price.
  function previewText(id, text) {
    var element = root.querySelector('#' + id);
    if (element) element.textContent = text || '';
  }
  function formatCurrency(amount, currency) {
    if (!Number.isFinite(amount) || !/^[A-Z]{3}$/.test(currency || '')) return '';
    try {
      return new Intl.NumberFormat('en-US', {style:'currency',currency:currency})
        .format(amount);
    } catch (_) { return amount.toFixed(2) + ' ' + currency; }
  }
  function updateDraftPreview() {
    if (!draftPrice || !quantityInput || !unitPriceInput) return;
    if (unitPriceInput.value.trim() === '') {
      draftPrice.textContent = 'Enter qty and agreed unit price';
      return;
    }
    var qty = Number(quantityInput.value), unit = Number(unitPriceInput.value);
    if (!Number.isFinite(qty) || qty <= 0 || !Number.isInteger(qty) ||
        !Number.isFinite(unit)) {
      draftPrice.textContent = 'Check quantity and agreed price';
      return;
    }
    var currency = (root.getAttribute('data-currency') || '').toUpperCase();
    draftPrice.textContent = formatCurrency(qty * unit, currency) || (qty * unit).toFixed(2);
  }
  function resetPreview() {
    if (active.preview) active.preview.abort();
    selectedPreviewId = '';
    if (!preview) return;
    preview.hidden = true;
    preview.open = false;
    if (previewImage) {
      previewImage.hidden = true;
      previewImage.removeAttribute('src');
      previewImage.alt = '';
    }
    var empty = root.querySelector('#mad4b-preview-image-empty');
    if (empty) empty.hidden = false;
    previewText('mad4b-preview-title','');
    previewText('mad4b-preview-description','');
    previewText('mad4b-preview-identity','');
    var tags = root.querySelector('#mad4b-preview-tags');
    if (tags) tags.replaceChildren();
    var reference = root.querySelector('#mad4b-preview-reference');
    if (reference) { reference.hidden = true; reference.replaceChildren(); }
    var rates = root.querySelector('#mad4b-preview-rates');
    if (rates) { rates.hidden = true; rates.open = false; }
    var list = root.querySelector('#mad4b-preview-rate-list');
    if (list) list.replaceChildren();
    var sourceLink = root.querySelector('#mad4b-preview-edit-source');
    if (sourceLink) { sourceLink.hidden = true; sourceLink.removeAttribute('href'); }
    updateDraftPreview();
  }
  function setPreview(data) {
    if (!preview || !data || String(data.id) !== selectedPreviewId ||
        !serviceSelect || serviceSelect.value !== selectedPreviewId) return;
    preview.hidden = false;
    previewText('mad4b-preview-title',String(data.title || 'Published service'));
    previewText('mad4b-preview-identity',
      (data.type || 'Service') +
      (data.language ? ' · ' + data.language.toUpperCase() : '') +
      ' · #' + data.id);
    previewText('mad4b-preview-description',String(data.summary || 'No summary supplied for this source.'));
    if (previewImage) {
      var photo = data.image ? String(data.image) : '';
      var empty = root.querySelector('#mad4b-preview-image-empty');
      var safe = false;
      if (photo) {
        try {
          var u = new URL(photo,location.href);
          safe = u.protocol === 'https:' && u.origin === location.origin;
        } catch (_) { safe = false; }
      }
      if (safe) {
        previewImage.src = photo;
        previewImage.alt = 'Source photo: ' + String(data.title || 'service');
        previewImage.hidden = false;
        if (empty) empty.hidden = true;
      } else {
        previewImage.removeAttribute('src');
        previewImage.hidden = true;
        if (empty) empty.hidden = false;
      }
    }
    var tags = root.querySelector('#mad4b-preview-tags');
    if (tags) {
      tags.replaceChildren();
      (data.tags || []).slice(0,8).forEach(function (name) {
        var badge = document.createElement('span');
        badge.textContent = String(name);
        tags.appendChild(badge);
      });
    }
    var reference = root.querySelector('#mad4b-preview-reference');
    if (reference) {
      reference.replaceChildren();
      var ref = data.price_reference || {};
      if (ref.amount != null && ref.currency) {
        var title = document.createElement('span');
        title.textContent = 'Published starting price (reference only)';
        var value = document.createElement('strong');
        value.textContent = formatCurrency(Number(ref.amount),String(ref.currency));
        reference.append(title,value);
        reference.hidden = false;
      } else reference.hidden = true;
    }
    var rateDetails = root.querySelector('#mad4b-preview-rates');
    var rateList = root.querySelector('#mad4b-preview-rate-list');
    if (rateDetails && rateList) {
      rateList.replaceChildren();
      var rates = Array.isArray(data.rate_references) ? data.rate_references.slice(0,3) : [];
      rateDetails.hidden = rates.length === 0;
      rates.forEach(function (rate) {
        var item = document.createElement('li');
        var title = document.createElement('strong');
        title.textContent = String(rate.title || ('Rate #' + rate.id));
        item.appendChild(title);
        var facts = document.createElement('small');
        var parts = [
          rate.season ? String(rate.season) : '',
          rate.amount != null && rate.currency ? formatCurrency(Number(rate.amount),String(rate.currency)) : '',
          rate.end ? 'Through ' + String(rate.end) : ''
        ].filter(Boolean);
        facts.textContent = parts.join(' · ') || 'Published Rate source only';
        item.appendChild(facts);
        rateList.appendChild(item);
      });
    }
    var sourceLink = root.querySelector('#mad4b-preview-edit-source');
    if (sourceLink) {
      sourceLink.hidden = true;
      if (data.edit_url) {
        try {
          var url = new URL(String(data.edit_url),location.href);
          if (url.origin === location.origin && url.protocol === 'https:') {
            sourceLink.href = url.toString();
            sourceLink.hidden = false;
          }
        } catch (_) {}
      }
    }
    updateDraftPreview();
    feedback('Visual preview loaded for ' + String(data.title || 'selected service') +
      '. Published price references do not change agreed invoice price.');
  }
  function loadVisualPreview(item) {
    if (!item || !preview) return;
    selectedPreviewId = String(item.id);
    preview.hidden = false;
    preview.open = true;
    previewText('mad4b-preview-title','Loading source preview…');
    previewText('mad4b-preview-description','Loading the published image and original pricing preview details.');
    request('preview',{id:String(item.id)},'preview').then(function (data) {
      if (!data) {
        if (serviceSelect && serviceSelect.value === selectedPreviewId)
          previewText('mad4b-preview-description','Preview temporarily unavailable; source selection is unchanged.');
        return;
      }
      setPreview(data);
    });
  }

  function resetSourceSelection() {
    if (!serviceSelect) return;
    serviceSelect.replaceChildren(new Option('Choose a published service', ''));
    serviceSelect.value = '';
    displayedResults.clear();
    resetPreview();
    if (sourceSelection) { sourceSelection.hidden = true; sourceSelection.replaceChildren(); }
  }
  function renderSelectedSource() {
    var value = serviceSelect ? serviceSelect.value : '';
    if (!sourceSelection || !value) {
      if (sourceSelection) sourceSelection.hidden = true;
      return;
    }
    var item = displayedResults.get(value);
    if (!item) return;
    sourceSelection.hidden = false;
    sourceSelection.replaceChildren();
    var title = document.createElement('strong');
    title.textContent = item.text + ' · #' + item.id;
    sourceSelection.appendChild(title);
    var meta = document.createElement('span');
    meta.textContent = item.source_label || item.type || 'Published service';
    if (item.language) meta.textContent += ' · ' + item.language.toUpperCase();
    if (Array.isArray(item.facet_labels) && item.facet_labels.length) {
      meta.textContent += ' · ' + item.facet_labels.join(', ');
    }
    sourceSelection.appendChild(meta);
    if (item.edit_url) {
      try {
        var destination = new URL(item.edit_url, location.href);
        if (destination.origin === location.origin) {
          var link = document.createElement('a');
          link.href = destination.toString();
          link.target = '_blank';
          link.rel = 'noopener noreferrer';
          link.textContent = 'Inspect source';
          sourceSelection.appendChild(link);
        }
      } catch (_) { /* Non-URL source metadata is never an actionable link. */ }
    }
    if (labelInput && (!labelInput.value.trim() || labelInput.value === lastAutoTitle)) {
      labelInput.value = item.text;
      lastAutoTitle = item.text;
    }
    feedback('Selected published service ' + item.text + '. Enter the agreed unit price.');
    loadVisualPreview(item);
  }
  function queryResults(nextPage) {
    if (!serviceSelect || !kind || kind.value === 'custom' || !currentType()) return;
    var requested = nextPage ? page + 1 : 1;
    if (!nextPage) {
      resetSourceSelection();
      page = 1;
    }
    serviceSelect.disabled = true;
    status('Searching published services…');
    if (moreResults) moreResults.hidden = true;
    var rawText = qInput ? qInput.value.trim() : '';
    var params = {
      q: rawText,
      page: String(requested),
      filters: JSON.stringify(selectedFilters())
    };
    request('search', params, 'results').then(function (data) {
      if (!data) return;
      page = requested;
      var count = 0;
      (data.results || []).forEach(function (item) {
        var key = String(item.id);
        if (displayedResults.has(key)) return;
        displayedResults.set(key, item);
        serviceSelect.add(new Option(item.text + ' · ' + (item.source_label || item.type) + (item.language ? ' [' + item.language.toUpperCase() + ']' : '') + ' #' + item.id, key));
        count++;
      });
      serviceSelect.disabled = false;
      serviceSelect.value = '';
      if (moreResults) moreResults.hidden = !data.more;
      var total = displayedResults.size;
      status(total ? (total + ' published services loaded. Choose an item.') :
        'No matching published services. Change filters or use a custom line.');
    });
  }
  function refreshFacetOptions() {
    var visible = facetRows();
    rows.forEach(function (row) {
      var current = row.querySelector('.mad4b-catalog-taxonomy').value;
      var select = row.querySelector('.mad4b-catalog-taxonomy');
      var others = visible.filter(function (r) { return r !== row; })
        .map(function (r) { return r.querySelector('.mad4b-catalog-taxonomy').value; });
      replaceOptions(select, 'All classifications', facets.filter(function (f) {
        return !others.includes(f.id) || f.id === current;
      }), false);
      if (current && Array.prototype.some.call(select.options, function (x) { return x.value === current; })) {
        select.value = current;
      }
    });
  }
  function queryTerms(row, nextPage) {
    var taxonomy = row.querySelector('.mad4b-catalog-taxonomy').value;
    var select = row.querySelector('.mad4b-catalog-term');
    var searchTerm = row.querySelector('.mad4b-catalog-term-search');
    var more = row.querySelector('.mad4b-catalog-more-terms');
    var index = rows.indexOf(row) + 1;
    if (!taxonomy) {
      replaceOptions(select, 'Any category', [], false);
      select.disabled = true;
      searchTerm.disabled = true;
      searchTerm.value = '';
      more.hidden = true;
      return;
    }
    select.disabled = true;
    searchTerm.disabled = false;
    var requested = nextPage ? Number(row.dataset.page || '1') + 1 : 1;
    if (!nextPage) replaceOptions(select, 'Any category', [], false);
    more.hidden = true;
    var q = searchTerm.value.trim();
    request('terms', {taxonomy:taxonomy,q:q,page:String(requested)}, 'terms-' + index)
      .then(function (data) {
        if (!data) return;
        row.dataset.page = String(requested);
        var current = nextPage ? select.value : '';
        (data.results || []).forEach(function (item) {
          if (!Array.prototype.some.call(select.options,function (x) { return x.value === String(item.id); })) {
            select.add(new Option(item.text, String(item.id)));
          }
        });
        select.disabled = false;
        if (current) select.value = current;
        more.hidden = !data.more;
      });
  }
  function loadFacets() {
    facets = [];
    cleanState();
    refreshFacetOptions();
    if (!currentType()) { resetSourceSelection(); return; }
    request('facets', {}, 'facets').then(function (data) {
      if (!data) return;
      facets = data.facets || [];
      refreshFacetOptions();
      queryResults(false);
    });
  }
  function loadTypes() {
    if (!typeSelect || !kind || kind.value === 'custom') return;
    typeSelect.disabled = true;
    replaceOptions(typeSelect, 'Loading collections…', [], false);
    request('types', {type:''}, 'types').then(function (data) {
      if (!data) return;
      var types = data.types || [];
      replaceOptions(typeSelect, 'Choose a collection', types, false);
      typeSelect.disabled = !types.length;
      if (types.length) {
        typeSelect.value = types[0].id;
        loadFacets();
      } else {
        resetSourceSelection();
        status('No published service collections are registered for this source.');
      }
    });
  }
  function updateKind() {
    if (!kind || !lookup || !serviceSelect) return;
    var isCustom = kind.value === 'custom';
    lookup.hidden = isCustom;
    serviceSelect.disabled = isCustom;
    Object.keys(active).forEach(function (key) { if (active[key]) active[key].abort(); });
    Object.keys(timers).forEach(function (key) { clearTimeout(timers[key]); });
    resetSourceSelection();
    cleanState();
    if (qInput) qInput.value = '';
    if (isCustom) return;
    loadTypes();
  }
  if (kind) kind.addEventListener('change', updateKind);
  if (typeSelect) typeSelect.addEventListener('change', loadFacets);
  if (facetAdd) facetAdd.addEventListener('click', function () {
    var next = rows.find(function (row) { return row.hidden; });
    if (!next) return;
    next.hidden = false;
    if (facetAdd) facetAdd.hidden = !rows.some(function (row) { return row.hidden; });
    refreshFacetOptions();
  });
  if (clearFilters) clearFilters.addEventListener('click', function () {
    cleanState();
    refreshFacetOptions();
    if (qInput) qInput.value = '';
    queryResults(false);
  });
  rows.forEach(function (row,index) {
    var taxonomy = row.querySelector('.mad4b-catalog-taxonomy');
    var term = row.querySelector('.mad4b-catalog-term');
    var searchTerm = row.querySelector('.mad4b-catalog-term-search');
    var moreTerms = row.querySelector('.mad4b-catalog-more-terms');
    taxonomy.addEventListener('change', function () {
      queryTerms(row,false);
      refreshFacetOptions();
      queryResults(false);
    });
    term.addEventListener('change', function () { queryResults(false); });
    searchTerm.addEventListener('input', function () {
      clearTimeout(timers['term-' + index]);
      timers['term-' + index] = setTimeout(function () { queryTerms(row,false); }, 260);
    });
    moreTerms.addEventListener('click', function () { queryTerms(row,true); });
  });
  if (qInput) qInput.addEventListener('input', function () {
    clearTimeout(timers.query);
    timers.query = setTimeout(function () { queryResults(false); }, 290);
  });
  if (moreResults) moreResults.addEventListener('click', function () {
    if (!moreResults.hidden) queryResults(true);
  });
  if (serviceSelect) serviceSelect.addEventListener('change', function () {
    resetPreview();
    renderSelectedSource();
  });
  if (unitPriceInput) unitPriceInput.addEventListener('input', updateDraftPreview);
  if (quantityInput) quantityInput.addEventListener('input', updateDraftPreview);
  if (kind) updateKind();
})();
