(() => {
  'use strict';
  const mount = (root) => {
    let config;
    try { config = JSON.parse(root.dataset.abkSimulator); } catch (_) { return; }
    const {capacity, perPlaceMinor, currency, labels} = config;
    if (!Number.isInteger(capacity) || capacity < 2 || capacity > 50 ||
        !Number.isSafeInteger(perPlaceMinor) || perPlaceMinor < 1 ||
        perPlaceMinor * capacity > 1000000000 || !/^[A-Z]{3}$/.test(currency)) return;
    const money = new Intl.NumberFormat(document.documentElement.lang || 'en', {
      style: 'currency', currency, minimumFractionDigits: 2, maximumFractionDigits: 2
    });
    const places = root.querySelector('[data-abk-places]');
    const set = (key, value) => {root.querySelector('[data-abk-value="'+key+'"]').textContent = value;};
    const render = (count) => {
      if (!Number.isInteger(count) || count < 1 || count > capacity) return;
      const vacant = capacity-count;
      const fragment = document.createDocumentFragment();
      for (let i=0;i<capacity;i++) {
        const tile=document.createElement('div');
        tile.className='abk-sim-place'+(i<count?' is-occupied':'');
        const icon=document.createElement('span');
        icon.className='dashicons '+(i<count?'dashicons-admin-users':'dashicons-plus-alt');
        const amount=document.createElement('strong');
        amount.textContent=i<count?money.format(perPlaceMinor/100):'—';
        const label=document.createElement('span');
        label.textContent=i<count?labels.traveler+' '+(i+1):labels.unoccupied;
        tile.append(icon,amount,label);fragment.append(tile);
      }
      places.replaceChildren(fragment);
      set('units','1');set('perPlace',money.format(perPlaceMinor/100));
      set('vacant',String(vacant));set('potential',money.format(vacant*perPlaceMinor/100));
      set('total',money.format(count*perPlaceMinor/100));
      root.querySelector('[data-abk-summary]').textContent=count+' / '+capacity+' '+labels.scenario;
    };
    root.addEventListener('change',e=>{
      if(e.target.matches('input[name="abk_sim_travelers"]'))render(Number(e.target.value));
    });
    render(Number(root.querySelector('input[name="abk_sim_travelers"]:checked').value));
  };
  document.querySelectorAll('[data-abk-simulator]').forEach(mount);
})();

(() => {
  'use strict';
  document.querySelectorAll('[data-abk-transfer]').forEach(root=>{
    let original;
    try {original=JSON.parse(root.dataset.abkTransfer);}catch(_){return;}
    if(!Array.isArray(original)||original.length<2||original.length>10)return;
    const seen=new Set(),refs=new Set();
    for(const g of original){
      if(!/^[a-f0-9]{12}$/.test(g.reference)||refs.has(g.reference)||!Number.isInteger(g.capacity)||g.capacity<2||g.capacity>50||!Array.isArray(g.requests))return;
      refs.add(g.reference);
      for(const r of g.requests){
        if(!/^[1-9][0-9]*$/.test(r.request_id)||seen.has(r.request_id)||!Number.isInteger(r.count)||r.count<1||typeof r.eligible!=='boolean')return;
        seen.add(r.request_id);
      }
      if(g.requests.reduce((sum,r)=>sum+r.count,0)!==g.occupied||g.occupied>g.capacity)return;
    }
    let state=structuredClone(original);
    const $=key=>root.querySelector('[data-transfer-'+key+']');
    const req=$('request'),target=$('target'),status=$('status'),move=$('move');
    const count=g=>g.requests.reduce((sum,r)=>sum+r.count,0);
    const text=(tag,value)=>{const el=document.createElement(tag);el.textContent=value;return el;};
    const updateTargets=()=>{
      target.replaceChildren();
      const from=state.find(g=>g.requests.some(r=>r.request_id===req.value&&r.eligible));
      const r=from?.requests.find(r=>r.request_id===req.value);
      if(r)for(const g of state){
        if(g===from)continue;
        const opt=new Option('Group '+g.reference+' ('+(g.capacity-count(g))+' remaining)',g.reference);
        opt.disabled=count(g)+r.count>g.capacity;target.add(opt);
      }
      move.disabled=!r||!Array.from(target.options).some(o=>!o.disabled);
      if(!move.disabled&&target.selectedOptions[0]?.disabled)target.value=Array.from(target.options).find(o=>!o.disabled).value;
    };
    const render=()=>{
      $('groups').replaceChildren();req.replaceChildren();
      for(const g of state){
        const card=document.createElement('article');card.className='abk-workspace-record';
        card.append(text('h4','Group '+g.reference),text('p',count(g)+' / '+g.capacity+' occupied · '+(g.capacity-count(g))+' remaining'));
        for(const r of g.requests){
          card.append(text('p','Request #'+r.request_id+' · '+r.count+' traveler(s)'+(r.eligible?'':' · roster review required')));
          if(r.eligible&&count(g)>r.count)req.add(new Option('Request #'+r.request_id+' ('+r.count+' travelers)',r.request_id));
        }
        $('groups').append(card);
      }
      updateTargets();
    };
    req.addEventListener('change',updateTargets);
    move.addEventListener('click',()=>{
      const from=state.find(g=>g.requests.some(r=>r.request_id===req.value&&r.eligible));
      const to=state.find(g=>g.reference===target.value);
      const r=from?.requests.find(r=>r.request_id===req.value);
      if(!r||!to||from===to||count(from)<=r.count||count(to)+r.count>to.capacity){
        status.textContent='Cannot preview this move: group capacity or source would be invalid.';return;
      }
      from.requests=from.requests.filter(v=>v!==r);to.requests.push(r);
      render();status.textContent='Preview only: request #'+r.request_id+' moved. No changes saved.';
    });
    $('reset').addEventListener('click',()=>{state=structuredClone(original);render();status.textContent='Original snapshot restored.';});
    render();
  });
})();
