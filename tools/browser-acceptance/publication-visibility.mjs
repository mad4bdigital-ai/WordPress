// Narrow diagnostic oracle: no arbitrary selectors, code, writes or publication authority.
export function validatePublicationOracle(oracle,url){
 const target=new URL(url);
 if(!oracle||oracle.contract!=='dfsb.browser-publication-oracle.v1'||oracle.authorizing!==false||
    oracle.url!==target.href||target.protocol!=='https:'||target.username||target.password||target.search||target.hash||
    !/\/jsf\/[a-z0-9_-]+:[a-z0-9_-]+\/tax\/[^/]+\/$/i.test(target.pathname)||
    typeof oracle.signature!=='string'||!oracle.signature||
    !/^[a-z0-9_-]+$/i.test(oracle.language||'')||
    !/^[a-f0-9]{64}$/.test(oracle.content_digest||'')||
    typeof oracle.heading!=='string'||!oracle.heading||oracle.heading.length>4096||
    !Array.isArray(oracle.segments)||!oracle.segments.length||oracle.segments.length>64||
    oracle.segments.some(x=>typeof x!=='string'||!x)||oracle.segments.join('').length>65536)
  throw Error('publication_oracle_invalid');
 return oracle;
}
// Browser-serializable: test actual text nodes after CSS/JS, including ancestor
// visibility and rendered text rectangles. This is not occlusion or dataset parity.
export function collectPublicationVisibility({heading,segments,language}){
 const normalize=s=>String(s||'').replace(/\s+/gu,' ').trim();
 const visible=el=>{
  for(let e=el;e;e=e.parentElement){
   if(e.matches('script,style,noscript,template,[hidden],[aria-hidden="true"]'))return false;
   const cs=getComputedStyle(e);
   if(cs.display==='none'||cs.visibility!=='visible'||Number(cs.opacity)===0||cs.contentVisibility==='hidden')return false;
  }
  return true;
 };
 const text=el=>{
  const walker=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);
  let n;const parts=[];
  while((n=walker.nextNode())){
   if(!n.parentElement||!visible(n.parentElement))continue;
   const range=document.createRange();range.selectNodeContents(n);
   if([...range.getClientRects()].some(r=>r.width>0&&r.height>0&&r.right>0&&r.left<document.documentElement.clientWidth))parts.push(n.nodeValue);
  }
  return normalize(parts.join(' '));
 };
 const heads=[...document.querySelectorAll('.elementor-widget h1')].filter(visible).map(text);
 const widgets=[...document.querySelectorAll('.elementor-widget')];
 if(widgets.length>2000)return {complete:false,heading_matches:false,segments_matched:0,language_matches:false};
 const texts=widgets.filter(visible).map(text);
 const actualLang=String(document.documentElement.lang||'').toLowerCase().replace(/_/g,'-');
 const expectedLang=language.toLowerCase().replace(/_/g,'-');
 return {complete:true,heading_matches:heads.filter(x=>x===normalize(heading)).length===1,
  segments_matched:segments.filter(s=>texts.some(v=>v.includes(normalize(s)))).length,
  language_matches:actualLang===expectedLang||actualLang.startsWith(expectedLang+'-')};
}
export async function observePublicationVisibility(page,oracle,url){
 const expected=validatePublicationOracle(oracle,url);
 if(page.url()!==expected.url)throw Error('publication_navigation_changed');
 const data=await page.evaluate(collectPublicationVisibility,expected);
 const passed=data.complete===true&&data.heading_matches===true&&data.language_matches===true&&data.segments_matched===expected.segments.length;
 return {contract:'dfsb.browser-publication-observation.v1',url:expected.url,signature:expected.signature,
  content_digest:expected.content_digest,viewport:page.viewportSize(),observed_at:new Date().toISOString(),...data,segments_expected:expected.segments.length,
  status:passed?'passed':data.complete?'failed':'unknown',authorizing:false,certifies_publication:false};
}
