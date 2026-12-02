(function () {
  'use strict';
  // Keep the current value even when the domain changes; never select a new
  // value automatically. A stale request cannot update another row.
  function projection(options, selected, label) {
    const choices = [{key:'',value:'Select an option'}];
    const seen = new Set(['']);
    for (const entry of options) {
      if (!entry || typeof entry.key !== 'string' || !entry.key || seen.has(entry.key)) continue;
      seen.add(entry.key); choices.push({key:entry.key,value:String(entry.value ?? entry.key)});
    }
    const stale = selected !== '' && !seen.has(selected);
    if (stale) choices.push({key:selected,value:'Review saved value: '+(label || selected)});
    return {choices, selected, stale};
  }
  function multiProjection(options, selected, labels={}) {
    const choices=[], seen=new Set(), retained=[...new Set(selected.filter(v=>typeof v==='string'&&v!==''))];
    for(const entry of options){
      if(!entry||typeof entry.key!=='string'||!entry.key||seen.has(entry.key))continue;
      seen.add(entry.key);choices.push({key:entry.key,value:String(entry.value??entry.key)});
    }
    const stale=retained.filter(key=>!seen.has(key));
    for(const key of stale)choices.push({key,value:'Review saved value: '+(Object.hasOwn(labels,key)?labels[key]:key)});
    return {choices,selected:retained,stale:stale.length>0};
  }
  function valueOf(control){
    return control.multiple?[...control.selectedOptions].map(o=>o.value).filter(v=>v!=='').sort():control.value;
  }
  function equalValue(a,b){
    if(Array.isArray(a)&&Array.isArray(b)){const x=[...a].sort(),y=[...b].sort();return x.length===y.length&&x.every((v,i)=>v===y[i]);}
    return a===b;
  }
  function changedPair(source,value,initialSource,initialValue){return source!==initialSource||!equalValue(value,initialValue);}
  function rowToken(name,group,field,multiple){
    const suffix='['+field+']'+(multiple?'[]':'');
    if(typeof name!=='string'||!name.startsWith(group+'[')||!name.endsWith(suffix))return null;
    const token=name.slice(0,-suffix.length);
    return /^\[item-[^\[\]]+\]$/.test(token.slice(group.length))?token:null;
  }
  if (typeof module !== 'undefined' && module.exports) { module.exports={projection,multiProjection,changedPair,rowToken}; return; }
  const cfg=window.MAD4BReactiveRowOptions;
  if (!cfg || !Array.isArray(cfg.contracts)) return;
  const states=new WeakMap();
  function rowControl(row,name) {
    const matches=[...row.querySelectorAll('[data-repeater-control-name]')].filter(el=>el.getAttribute('data-repeater-control-name')===name && el.closest('.cx-ui-repeater-item')===row);
    return matches.length===1 ? matches[0].querySelector('select') : null;
  }
  function bind(row,contract) {
    const target=rowControl(row,contract.field), source=rowControl(row,contract.selector);
    if (!target || !source || source.multiple || !target.closest('.mad4b-reactive-row-target')) return;
    // CX generates group[item-N][field]; exact match avoids same-name fields elsewhere.
    const token=rowToken(target.name,contract.group,contract.field,target.multiple);
    if(!token||rowToken(source.name,contract.group,contract.selector,false)!==token||states.has(target))return;
    const note=document.createElement('span');note.setAttribute('role','status');note.className='mad4b-reactive-status';target.parentNode.append(note);
    const state={seq:0,initialSource:source.value,initialValue:valueOf(target),invalid:false,pending:false,source,target,note};states.set(target,state);
    async function refresh(){
      const seq=++state.seq, parent=source.value;
      state.pending=true;state.allowed=null;note.textContent='Loading choices…';
      try{
        const body=new URLSearchParams({action:cfg.action,nonce:cfg.nonce,owner:String(cfg.owner),contract:contract.key,selected:parent});
        const res=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body});
        const data=await res.json();
        if(seq!==state.seq||!row.isConnected||source.value!==parent)return;
        if(!res.ok||!data.success||!Array.isArray(data.data?.options))throw Error('unavailable');
        const selected=valueOf(target);
        const labels=Object.fromEntries([...target.selectedOptions].map(o=>[o.value,o.textContent]));
        const p=target.multiple?multiProjection(data.data.options,selected,labels):projection(data.data.options,selected,labels[selected]);
        const retained=new Set(target.multiple?p.selected:[p.selected]);
        target.replaceChildren(...p.choices.map(o=>new Option(o.value,o.key,false,retained.has(o.key))));
        if(!target.multiple)target.value=p.selected;
        if(window.jQuery)window.jQuery(target).trigger('change.select2');
        state.invalid=p.stale&&changedPair(parent,selected,state.initialSource,state.initialValue);state.lastParent=parent;state.allowed=new Set(data.data.options.map(o=>o.key));
        note.textContent=p.stale?(state.invalid?'Choose a valid option before saving.':'Legacy choice preserved; review before changing it.'):parent?'Choices updated.':'Select the parent first.';
      }catch(e){
        if(seq!==state.seq||!row.isConnected)return;
        state.allowed=null;state.invalid=changedPair(source.value,valueOf(target),state.initialSource,state.initialValue);
        note.textContent='Choices unavailable; existing selection preserved.';
      }finally{if(seq===state.seq)state.pending=false;}
    }
    const onChange=()=>{if(source.value!==state.lastRequested){state.lastRequested=source.value;refresh();}};
    source.addEventListener('change',onChange);
    if(window.jQuery)window.jQuery(source).on('change.mad4bRowOptions',onChange);
    const targetChange=()=>{
      const current=valueOf(target), values=Array.isArray(current)?current:[current];
      const changed=changedPair(source.value,current,state.initialSource,state.initialValue);
      state.invalid=state.allowed?values.some(v=>v!==''&&!state.allowed.has(v))&&changed:changed;
    };
    target.addEventListener('change',targetChange);
    if(window.jQuery)window.jQuery(target).on('change.mad4bRowOptions',targetChange);
    onChange();
  }
  function scan(){for(const row of document.querySelectorAll('.cx-ui-repeater-item'))for(const contract of cfg.contracts)bind(row,contract);}
  let scheduled=false;
  const observer=new MutationObserver(()=>{if(!scheduled){scheduled=true;requestAnimationFrame(()=>{scheduled=false;scan();});}});
  observer.observe(document.body,{childList:true,subtree:true});scan();
  document.addEventListener('submit',event=>{
    for(const target of event.target.querySelectorAll('select')){
      const s=states.get(target);
      if(s&&(s.invalid||(s.pending&&(changedPair(s.source.value,valueOf(s.target),s.initialSource,s.initialValue))))){
        event.preventDefault();s.note.textContent='Resolve the dependent choice before saving.';target.focus();return;
      }
    }
  },true);
})();
