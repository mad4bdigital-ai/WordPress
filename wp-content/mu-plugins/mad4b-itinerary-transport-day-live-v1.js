/* MAD4B Itinerary Transportation — per-day synchronous route query. No server writes. */
(function (root, $) {
  'use strict';
  const config = root.MAD4BTransportDayLiveV1 || {};
  const list = Array.isArray(config.services) ? config.services : [];
  const termMap = config.terms || {};
  const words = config.i18n || {};
  const escape = (value) => String(value == null ? '' : value);
  function sameDestination(term, slug) {
    if (!term || !slug) return false;
    const record = termMap[String(term)] || {};
    return Array.isArray(record.slugs) && record.slugs.includes(slug);
  }
  function evaluate(service, from, to, mode, kind, need) {
    // JetEngine uses the string "0" as the empty destination placeholder.
    from = (from && String(from) !== '0') ? String(from) : '';
    to = (to && String(to) !== '0') ? String(to) : '';
    if (need === 'none') return null;
    if (mode === 'road' && service.transportMode !== 'road') return null;
    if (mode === 'train' && service.transportMode !== 'train') return null;
    if (mode === 'flight' && service.transportMode !== 'flight') return null;
    if (mode === 'boat' && service.transportMode !== 'boat') return null;
    if (kind && kind !== 'any' && service.serviceKind !== kind) return null;
    const shape = service.shape || 'unverified';
    const origin = service.origin || '';
    const targets = Array.isArray(service.destinations) ? service.destinations : [];
    // A common taxonomy destination does not prove direction.
    if (!origin || shape === 'unverified') return (!from && !to) ? {score:8, grade:'review'} : null;
    if (from && !sameDestination(from, origin)) return null;
    const target = Boolean(to && targets.some(slug => sameDestination(to, slug)));
    const local = Boolean(to && sameDestination(to, origin));
    const hardTarget = ['one_way_city', 'round_trip', 'sightseeing_target',
      'multi_day_target', 'ambiguous_alternatives', 'mixed_unpriced'].includes(shape);
    if (!from && !to) return {score:15, grade:'scope'};
    if (!from && to) {
      if (hardTarget && target) return {score:42, grade:'arrival'};
      if (!hardTarget && local) return {score:22, grade:'local'};
      return null;
    }
    if (from && !to) return {score:54, grade:'origin'};
    if (hardTarget) {
      if (!target) return null; // Includes one-way reverse-direction exclusions.
      if (shape === 'one_way_city') return {score:100, grade:'city_pair'};
      if (shape === 'round_trip') return {score:63, grade:'return_review'};
      return {score:48, grade:'route_review'};
    }
    if (!local) return null;
    return {score:34, grade:'local_review'};
  }
  function rankedCandidates(from, to, mode, kind, need) {
    return list.map((service) => {
      const grade = evaluate(service, from, to, mode, kind, need);
      return grade ? Object.assign({}, service, {score:grade.score, grade:grade.grade}) : null;
    }).filter(Boolean).sort((a,b) => (b.score - a.score) ||
      (Number(b.available) - Number(a.available)) ||
      escape(a.title).localeCompare(escape(b.title)));
  }
  // Unit-testable without DOM and without a browser session.
  if (typeof module === 'object' && module.exports) {
    module.exports = {sameDestination, evaluate, rankedCandidates};
  }
  if (!$ || !root.document || !list.length) return;
  const rowSelector = '.cx-ui-repeater-item';
  const fieldNames = {
    from:'mad4b_transport_from_term_v1',to:'mad4b_transport_to_term_v1',
    source:'mad4b_transport_sources_v1',mode:'mad4b_transport_mode_v1',
    kind:'mad4b_transport_service_v1',need:'mad4b_transport_need_v1'
  };
  function field($row, key) {
    return $row.find('[data-repeater-control-name="' + fieldNames[key] + '"] select.cx-ui-select').first();
  }
  const assignedCache = new WeakMap();
  function updateRow(row) {
    const $row = $(row), $target = field($row, 'source');
    if (!$target.length) return;
    const $from=field($row,'from'), $to=field($row,'to');
    if (!$from.length || !$to.length) return;
    const from=escape($from.val()==='0'?'':$from.val());
    const to=escape($to.val()==='0'?'':$to.val());
    const mode=escape(field($row,'mode').val()||'auto');
    const kind=escape(field($row,'kind').val()||'any');
    const need=escape(field($row,'need').val()||'review');
    const existing=$target.val();
    const savedIds=Array.isArray(existing)?existing.map(escape):
      (existing? [escape(existing)] : []);
    const savedLabels={};
    $target.find('option').each(function(){
      if(savedIds.includes(this.value)) savedLabels[this.value]=this.textContent || '';
    });
    const matches=rankedCandidates(from,to,mode,kind,need);
    const visible=new Set(), items=[];
    matches.forEach(service => {
      const id=escape(service.id);
      if(visible.has(id))return;
      visible.add(id);
      const flag=service.grade === 'city_pair' ? (words.cityPair||'city-pair candidate') :
        ((service.grade==='scope'||service.grade==='origin'||service.grade==='arrival') ?
        (words.partial||'route incomplete') : (words.review||'route review'));
      items.push({id, text:escape(service.title)+' · '+flag, chosen:savedIds.includes(id)});
    });
    let retained=0;
    savedIds.forEach(id => {
      if(visible.has(id)) return;
      retained++;
      items.push({id,text:escape(savedLabels[id] || (config.serviceNames||{})[id] || id) +
        ' · '+(words.old||'previous selection — review route'),chosen:true});
    });
    const freshSignature=JSON.stringify({
      from,to,mode,kind,need,ids:items.map(x=>[x.id,x.text,x.chosen])
    });
    if (assignedCache.get(row)===freshSignature) return;
    assignedCache.set(row,freshSignature);
    const fragment=root.document.createDocumentFragment();
    items.forEach(item=>{
      const option=new Option(item.text,item.id,false,item.chosen);
      fragment.appendChild(option);
    });
    $target.empty().append(fragment);
    // Refresh Select2 UI only. Do not trigger native change or modify saved selections.
    if ($target.data('select2')) $target.trigger('change.select2');
    const $wrap=$target.closest('[data-repeater-control-name="' + fieldNames.source + '"]');
    let $note=$wrap.find('.mad4b-transport-day-live-status').first();
    if (!$note.length) {
      $note=$('<div class="mad4b-transport-day-live-status" role="status" aria-live="polite"></div>');
      $wrap.append($note);
    }
    const state=(from && to)?(words.both||'Direction-aware matches'):
      ((from||to)?(words.one||'Partial route — select both destinations'):
      (words.empty||'Select From and To for directional matching'));
    const result=matches.length+' '+(words.matches||'services');
    const caution=retained?' · '+retained+' '+(words.retained||'saved choices need review'):'';
    $note.text(state+' · '+result+caution);
    $note.toggleClass('mad4b-transport-day-live-empty',matches.length===0);
  }
  function refreshRows() {
    $(rowSelector).filter(function(){
      return $(this).find('[data-repeater-control-name="' + fieldNames.source + '"]').length > 0;
    }).each(function(){ updateRow(this); });
  }
  function scheduleRefresh() {
    if (root.MAD4BTransportDayLiveV1RefreshQueued) return;
    root.MAD4BTransportDayLiveV1RefreshQueued=true;
    root.setTimeout(function(){root.MAD4BTransportDayLiveV1RefreshQueued=false;refreshRows();},0);
  }
  $(function(){
    const names=[fieldNames.from,fieldNames.to,fieldNames.mode,fieldNames.kind,fieldNames.need];
    const triggers=names.map(name=>'[data-repeater-control-name="' + name + '"] select.cx-ui-select').join(',');
    $(root.document).on('change.mad4bDayTransport',triggers,function(){
      const row=$(this).closest(rowSelector)[0];
      if(row)updateRow(row);
    });
    $(root).on('cx-repeater-change.mad4bDayTransport',function(event){
      if (event.action==='add'||event.action==='copy')scheduleRefresh();
    });
    refreshRows();
    // JS-created rows and copied rows have independent controls and unique selections.
    const observed=new WeakSet();
    function attachObservers() {
      $('.cx-ui-repeater-list').each(function(){
        if(observed.has(this))return;
        observed.add(this);
        const observer=new MutationObserver((events)=>{
          if(events.some(x=>Array.from(x.addedNodes).some(n=>n.nodeType===1 &&
             (n.matches?.(rowSelector)||n.querySelector?.(rowSelector)))))
            scheduleRefresh();
        });
        observer.observe(this,{childList:true});
      });
    }
    attachObservers();
    $(root).on('cx-repeater-change.mad4bDayTransport',attachObservers);
  });
})(typeof window!=='undefined' ? window : globalThis,
   typeof jQuery!=='undefined' ? jQuery : null);

