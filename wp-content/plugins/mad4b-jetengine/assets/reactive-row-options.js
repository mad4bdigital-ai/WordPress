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
  function changedPair(source,value,initialSource,initialValue){return source!==initialSource||value!==initialValue;}
  if (typeof module !== 'undefined' && module.exports) { module.exports={projection,changedPair}; return; }
  const cfg=window.MAD4BReactiveRowOptions;
  if (!cfg || !Array.isArray(cfg.contracts)) return;
  const states=new WeakMap();
  function rowControl(row,name) {
    const matches=[...row.querySelectorAll('[data-repeater-control-name]')].filter(el=>el.getAttribute('data-repeater-control-name')===name && el.closest('.cx-ui-repeater-item')===row);
    return matches.length===1 ? matches[0].querySelector('select') : null;
  }
  function bind(row,contract) {
    const target=rowControl(row,contract.field), source=rowControl(row,contract.selector);
    if (!target || !source || target.multiple || source.multiple || !target.closest('.mad4b-reactive-row-target')) return;
    // CX generates group[item-N][field]; exact match avoids same-name fields elsewhere.
    const prefix=contract.group+'[';
    if(!target.name.startsWith(prefix)||!source.name.startsWith(prefix)||states.has(target))return;
    const token=target.name.slice(0,target.name.lastIndexOf('['));
    if(source.name.slice(0,source.name.lastIndexOf('['))!==token)return;
    const note=document.createElement('span');note.setAttribute('role','status');note.className='mad4b-reactive-status';target.parentNode.append(note);
    const state={seq:0,initialSource:source.value,initialValue:target.value,invalid:false,pending:false,source,target,note};states.set(target,state);
    async function refresh(){
      const seq=++state.seq, parent=source.value;
      state.pending=true;state.allowed=null;note.textContent='Loading choices…';
      try{
        const body=new URLSearchParams({action:cfg.action,nonce:cfg.nonce,owner:String(cfg.owner),contract:contract.key,selected:parent});
        const res=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body});
        const data=await res.json();
        if(seq!==state.seq||!row.isConnected||source.value!==parent)return;
        if(!res.ok||!data.success||!Array.isArray(data.data?.options))throw Error('unavailable');
        const selected=target.value,label=target.selectedOptions[0]?.textContent;
        const p=projection(data.data.options,selected,label);
        target.replaceChildren(...p.choices.map(o=>new Option(o.value,o.key,false,o.key===p.selected)));
        target.value=p.selected;
        if(window.jQuery)window.jQuery(target).trigger('change.select2');
        state.invalid=p.stale&&changedPair(parent,selected,state.initialSource,state.initialValue);state.lastParent=parent;state.allowed=new Set(data.data.options.map(o=>o.key));
        note.textContent=p.stale?(state.invalid?'Choose a valid option before saving.':'Legacy choice preserved; review before changing it.'):parent?'Choices updated.':'Select the parent first.';
      }catch(e){
        if(seq!==state.seq||!row.isConnected)return;
        state.allowed=null;state.invalid=source.value!==state.initialSource||target.value!==state.initialValue;
        note.textContent='Choices unavailable; existing selection preserved.';
      }finally{if(seq===state.seq)state.pending=false;}
    }
    const onChange=()=>{if(source.value!==state.lastRequested){state.lastRequested=source.value;refresh();}};
    source.addEventListener('change',onChange);
    if(window.jQuery)window.jQuery(source).on('change.mad4bRowOptions',onChange);
    const targetChange=()=>{state.invalid=state.allowed?target.value!==''&&!state.allowed.has(target.value)&&changedPair(source.value,target.value,state.initialSource,state.initialValue):changedPair(source.value,target.value,state.initialSource,state.initialValue);};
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
      if(s&&(s.invalid||(s.pending&&(s.source.value!==s.initialSource||s.target.value!==s.initialValue)))){
        event.preventDefault();s.note.textContent='Resolve the dependent choice before saving.';target.focus();return;
      }
    }
  },true);
})();
