/* Form #6 dynamic package-tier attribute sync for stay stage cards.
 * Kept outside pinned presentation-fluent-quote-v1.js to preserve
 * ops/site-runtime/form6-native-rate-stay-20261118 source SHA contract.
 */
(function(){
  'use strict';
  const pickTier=(val)=>{
    const s=String(val||'').toLowerCase();
    if(/\bdiamond\b|diamond-package|ماسي|دايموند|diamant|diamante/.test(s))return 'diamond';
    if(/\bplatinum\b|platinum-package|بلاتين|platine|platino/.test(s))return 'platinum';
    if(/\bgold\b|gold-package|ذهبي|جولد|\bor\b/.test(s))return 'gold';
    if(/\bsilver\b|silver-package|فضي|سيلفر|argent|argento|silber|plata/.test(s))return 'silver';
    return '';
  };
  const readSelectedRate=(form)=>{
    const broker=window.SharedPresentationSelectionV1;
    if(broker&&typeof broker.getSnapshot==='function'){
      const snap=broker.getSnapshot();
      const id=Number(snap?.selectedRateId||0);
      if(id>0)return id;
    }
    const input=form.querySelector('input[name="rate_id"],input[data-name="rate_id"],select[name="rate_id"]');
    const fromInput=Number(input?.value||0);
    if(fromInput>0)return fromInput;
    const activeCard=document.querySelector('[data-post-id].is-selected,[data-post-id][aria-pressed="true"],[data-post-id][data-selected="1"]');
    const fromCard=Number(activeCard?.dataset?.postId||0);
    return fromCard>0?fromCard:0;
  };
  const detectPackageTierSlug=(rateId)=>{
    if(!rateId)return '';
    const cfg=window.SharedPresentationFluentQuoteV1||window.sharedPresentationFluentQuoteConfig||null;
    const choices=Array.isArray(cfg?.rateChoices)?cfg.rateChoices:[];
    const match=choices.find(x=>Number(x?.id)===Number(rateId));
    if(match){
      const hit=pickTier(match.package_level||match.tier||match.tier_slug||match.slug||match.label||'');
      if(hit)return hit;
    }
    const card=document.querySelector('[data-post-id="'+rateId+'"]');
    if(card){
      const badge=card.querySelector('[class*="package"],[class*="tier"],[class*="level"],[data-package-level]');
      const hit=pickTier((badge?.dataset?.packageLevel||'')+' '+(badge?.textContent||'')+' '+card.className);
      if(hit)return hit;
    }
    return '';
  };
  const applyTier=(form)=>{
    if(!form)return;
    const rows=form.querySelectorAll('.shared-stay-source-selection');
    if(!rows.length)return;
    const tier=detectPackageTierSlug(readSelectedRate(form));
    for(const row of rows){
      if(tier){
        if(row.dataset.packageTier!==tier)row.dataset.packageTier=tier;
      }else if(row.dataset.packageTier){
        delete row.dataset.packageTier;
      }
    }
  };
  const init=()=>{
    const form=document.querySelector('body.single-tours-and-activities form.fluent_form_6');
    if(!form)return;
    let queued=false;
    const schedule=()=>{
      if(queued)return;
      queued=true;
      const run=()=>{queued=false;applyTier(form);};
      if(typeof window.requestAnimationFrame==='function'){window.requestAnimationFrame(run);}else{setTimeout(run,16);}
    };
    schedule();
    document.addEventListener('rate-selection-request',schedule);
    document.addEventListener('change',e=>{if(form.contains(e.target))schedule();},true);
    if(typeof window.MutationObserver==='function'){
      new MutationObserver(schedule).observe(form,{childList:true,subtree:true});
    }
  };
  if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded',init,{once:true});
  }else{
    init();
  }
})();
