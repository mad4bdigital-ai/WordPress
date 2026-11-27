(()=>{'use strict';
for(const root of document.querySelectorAll('[data-mad4b-geographic-line]')){
 const cfg=JSON.parse(root.dataset.mad4bGeographicLine);let rows=[],next=null,revision=0,expectedHash=null,writable=false,saving=false;
 const el=(tag,text)=>{const x=document.createElement(tag);if(text!==undefined)x.textContent=text;return x;};
 const button=(label,fn)=>{const b=el('button',label);b.type='button';b.className='button';b.addEventListener('click',fn);return b;};
 const call=async(action,params={})=>{const response=await fetch(cfg.endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.nonce},body:JSON.stringify({line_id:cfg.line_id,action,...params})});const data=await response.json();if(!response.ok||data.code)throw Error(data.message||data.code||'Request failed');return data;};
 const kind=el('select');for(const k of cfg.kinds){const opt=el('option',k.replaceAll('_',' '));opt.value=k;kind.append(opt);}
 const query=el('input');query.type='search';query.placeholder='Search geographic points';query.setAttribute('aria-label','Search geographic points');
 const scope=el('input');scope.type='number';scope.min='0';scope.placeholder='Optional destination ID';scope.setAttribute('aria-label','Destination scope ID');
 const results=el('div'),list=el('ol'),notice=el('p'),links=el('ul');notice.setAttribute('role','status');
 const invalidate=()=>{revision++;notice.textContent='Composition changed. Validate again.';};
 const render=()=>{list.replaceChildren();rows.forEach((p,i)=>{const li=el('li',`${i===0?'Origin':i===rows.length-1?'Destination':'Stop'}: ${p.name} (${p.kind}) — ${p.coordinate_status}`);const move=delta=>{const j=i+delta;if(j<0||j>=rows.length)return;[rows[i],rows[j]]=[rows[j],rows[i]];invalidate();render();};const up=button('↑',()=>move(-1)),down=button('↓',()=>move(1));up.disabled=i===0;down.disabled=i===rows.length-1;li.append(' ',up,' ',down,' ',button('Remove',()=>{rows.splice(i,1);invalidate();render();}));list.append(li);});};
 const search=async(page=1)=>{const seq=++revision;notice.textContent='Searching…';try{const data=await call('search',{kind:kind.value,query:query.value,page,scope:Number(scope.value||0)});if(seq!==revision)return;if(page===1)results.replaceChildren();for(const p of data.items){const item=el('p',`${p.name} (${p.coordinate_status}) `);item.append(button('Add',()=>{if(rows.some(x=>x.identity===p.identity)||rows.length>=100)return;rows.push(p);invalidate();render();}));results.append(item);}next=data.next_page;more.disabled=!next;notice.textContent=data.items.length?'Choose a point to add.':next?'No matches on this page; more pages available.':'No matches.';}catch(e){if(seq===revision)notice.textContent=e.message;}};
 const more=button('More results',()=>{if(next)search(next);});more.disabled=true;
 for(const input of [kind,query,scope])input.addEventListener('input',()=>{revision++;next=null;more.disabled=true;results.replaceChildren();});
 const validate=button('Validate composition',async()=>{const seq=++revision;try{const data=await call('preview',{points:rows.map(p=>({kind:p.kind,ref_id:p.id}))});if(seq===revision)notice.textContent=`${data.point_count} points; ${data.coordinates_missing} missing coordinates. ${data.legacy_compatibility_error||'Compatible with legacy endpoints'}. Preview only — not saved or priced.`;}catch(e){if(seq===revision)notice.textContent=e.message;}});
 const save=button('Save route points to Draft',async()=>{
  if(!writable||!expectedHash||saving)return;
  const seq=++revision;saving=true;save.disabled=true;
  try{const data=await call('save',{expected_hash:expectedHash,points:rows.map(p=>({kind:p.kind,ref_id:p.id}))});expectedHash=data.expected_hash;writable=data.writable;if(seq===revision){rows=data.points;render();notice.textContent='Draft route points saved and verified. Reload the WordPress editor before using its Update button.';}else notice.textContent='Earlier composition saved; current changes remain unsaved.';}
  catch(e){notice.textContent=e.message+' — reload to check current saved state before retrying.';writable=false;}
  finally{saving=false;save.disabled=!writable;}
 });save.disabled=true;
 const loadLinks=async(page=1)=>{const seq=revision;try{const data=await call('snapshot',{page});if(page===1){if(seq===revision){rows=data.points;expectedHash=data.expected_hash;writable=data.writable;save.disabled=!writable;render();notice.textContent=`Saved line: ${data.saved_state}. ${writable?'Draft save available.':data.save_blocker||'Read-only'}`;}links.replaceChildren();}for(const p of data.linked_services)links.append(el('li',`${p.name} (#${p.id}, ${p.status})`));linkNext=data.linked_services_next_page;linkMore.disabled=!linkNext;}catch(e){notice.textContent=e.message;}};
 let linkNext=null;const linkMore=button('More linked services',()=>{if(linkNext)loadLinks(linkNext);});linkMore.disabled=true;
 const toolbar=el('p');toolbar.append(kind,' ',query,' ',scope,' ',button('Search',()=>search()),' ',more);
 root.append(toolbar,results,el('h4','Ordered geographic points'),list,validate,save,notice,el('h4','Linked transportation services'),links,linkMore);loadLinks();
}
})();
