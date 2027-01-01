<?php
defined('ABSPATH') || exit;
final class MAD4B_Grid_Shapes {
    private static array $plans=[];
    public static function plan($widget):void {
        if($widget->get_name()!=='jet-listing-grid')return;
        $doc=\Elementor\Plugin::$instance->documents->get_current();
        if(!$doc)return;
        $settings=(array)$widget->get_data('settings');
        $id=absint($settings['lisitng_id']??$settings['listing_id']??0);
        $key=$doc->get_main_id().':'.$widget->get_id();
        $map=get_option(self::OPTION,[]);
        $style=is_callable(['MAD4B_SCP_Grid_Policy','style'])?MAD4B_SCP_Grid_Policy::style($id):'inherit';
        $kind=$map[$id]['shape']??'text';
        if(in_array($style,['accordion','text','list','card','price','choice'],true))$kind=$style;
        self::$plans[$key]=[$kind,absint($settings['custom_query_id']??0),(int)($settings['posts_num']??0),$style];
    }
    private const OPTION='mad4b_grid_shapes_v1';
    private static ?array $pending=null;

    public static function compile():array {
        global $wpdb;
        $cursor=0;$nodes=[];$refs=[];$listings=[];$grids=[];
        $walk=function($tree,$doc)use(&$walk,&$nodes,&$refs,&$listings,&$grids){
            foreach((array)$tree as $n){
                if(!is_array($n))continue;
                $s=(array)($n['settings']??[]);$type=$n['widgetType']??'';
                if($type)$nodes[$doc][$type]=1;
                if(!empty($s['background_image']['url'])||!empty($s['__dynamic__']['background_image']))$nodes[$doc]['image']=1;
                foreach((array)($s['toggles']??[]) as $toggle)if(!empty($toggle['item_template_id']))$refs[$doc][(int)$toggle['item_template_id']]=1;
                if($type==='template' && !empty($s['template_id']))$refs[$doc][(int)$s['template_id']]=1;
                if($type==='jet-listing-grid'){
                    $id=absint($s['lisitng_id']??$s['listing_id']??0);
                    if($id){$listings[$id]=1;$grids[$doc][$id]=1;}
                }
                if(!empty($n['elements']))$walk($n['elements'],$doc);
            }
        };
        do{
            $rows=$wpdb->get_results($wpdb->prepare("SELECT m.meta_id,m.post_id,m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='_elementor_data' AND p.post_status='publish' AND p.post_type<>'revision' AND m.meta_id>%d ORDER BY m.meta_id LIMIT 50",$cursor));
            if($wpdb->last_error)throw new RuntimeException('Grid shape scan failed');
            foreach($rows as $row){$cursor=(int)$row->meta_id;$walk(json_decode($row->meta_value,true),(int)$row->post_id);}
        }while($rows);
        $map=[];
        foreach($listings as $id=>$_){
            $todo=[$id];$visited=[];$types=[];$children=[];
            while($todo){
                $d=array_pop($todo);if(isset($visited[$d]))continue;$visited[$d]=true;
                $types+=($nodes[$d]??[]);$children+=($grids[$d]??[]);
                foreach(($refs[$d]??[]) as $to=>$unused)$todo[]=$to;
            }
            $kind='text';
            if(isset($types['image'])||isset($types['jet-listing-dynamic-image'])||isset($types['theme-post-featured-image']))$kind='card';
            if(isset($types['icon-list']))$kind='list';
            if(isset($types['tour-rate-term-details'])||isset($types['tour-rate-original-price-icon']))$kind='price';
            if(isset($types['jet-accordion'])||isset($types['nested-accordion'])||isset($types['accordion']))$kind='accordion';
            $map[$id]=['shape'=>$kind,'children'=>array_keys($children),'stages'=>isset($types['mad4b_composite_product_configurator'])];
        }
        ksort($map);$old=get_option(self::OPTION,[]);
        if($map && $old!==$map){
            update_option(self::OPTION,$map,false);
            if($old && is_callable(['MAD4B_Page_Dependency_Cache','invalidate'])){
                $deps=[];foreach(array_unique(array_merge(array_keys($old),array_keys($map))) as $k)if(($old[$k]??null)!==($map[$k]??null))$deps[]='listing:'.$k;
                if($deps)MAD4B_Page_Dependency_Cache::invalidate($deps,'grid_shape');
            }
        }
        return $map;
    }
    public static function remember($options,$s){
        self::$pending=null;
        if(!is_array($s)||!is_array($options)||!class_exists('MAD4B_Below_Fold_Lazy_Grids_V1')||!MAD4B_Below_Fold_Lazy_Grids_V1::config()['enabled'])return $options;
        if(!wp_doing_ajax() && (is_preview() || is_customize_preview() || is_search() || is_404()))return $options;
        $mode=get_option('mad4b_grid_skeleton_mode','progressive');
        if($mode==='native'||(is_admin()&&!wp_doing_ajax()))return $options;
        $id=absint($s['lisitng_id']??$s['listing_id']??0);
        $map=get_option(self::OPTION,[]);
        $kind=$map[$id]['shape']??'text';
        $name=(string)($s['_element_id']??'');
        if($name==='tour_rates_accordion')$kind='accordion';
        elseif($name==='tour_rates')$kind='price';
        elseif(str_contains((string)($s['_css_classes']??''),'booking-choice-list'))$kind='choice';
        $style=is_callable(['MAD4B_SCP_Grid_Policy','style'])?MAD4B_SCP_Grid_Policy::style($id):'inherit';
        if($style==='off')return $options;
        if(in_array($style,['accordion','text','list','card','price','choice'],true))$kind=$style;
        $col=max(1,absint($s['columns']??1));
        $tablet=absint($s['columns_tablet']??0)?:min(2,$col);
        $phone=absint($s['columns_mobile']??0)?:1;
        if($kind==='accordion'||$kind==='list')$col=$tablet=$phone=1;
        $query=absint($options['query']['query_id']??$s['custom_query_id']??0);
        $max=(int)($s['posts_num']??0);
        // Only a native published rate accordion has already resolved its total.
        // Other providers may be intentionally deferred or depend on a parent.
        $initial=0;
        if($name==='tour_rates_accordion' && $kind==='accordion' && $query
            && !wp_doing_ajax() && class_exists('\Jet_Engine\Query_Builder\Manager')){
            $initial=absint(\Jet_Engine\Query_Builder\Manager::instance()->get_query_count($query,'total'));
        }
        self::$pending=compact('initial','kind','col','tablet','phone','query','max','mode','style');
        return $options;
    }
    public static function format($original){
        $p=self::$pending;self::$pending=null;
        if(!$p)return $original;
        extract($p,EXTR_SKIP);
        $count=$kind==='accordion'?($max>0?min($max,$initial):$initial):($max>0?min($max,$col):$col);
        $count=min(12,max(1,$count));
        $quiet=$mode==='calm'||$style==='calm'?' m4-quiet':'';
        $part='<span class="m4-part"><i></i><b></b><em></em></span>';
        if($kind==='price')$part='<span class="m4-part"><b></b><em></em><span class="m4-occupancy"><i></i><i></i><i></i></span></span>';
        return '<div class="jet-listing-grid__loader m4-parts'.$quiet.'" aria-hidden="true" data-shape="'.esc_attr($kind).'" data-count-query="'.$query.'" data-page-size="'.$max.'" style="--m4-d:'.$col.';--m4-t:'.$tablet.';--m4-m:'.$phone.'">'.str_repeat($part,$count).'</div>';
    }
    public static function css():void {
        if(get_option('mad4b_grid_skeleton_mode','progressive')==='native'||!class_exists('MAD4B_Below_Fold_Lazy_Grids_V1')||!MAD4B_Below_Fold_Lazy_Grids_V1::config()['enabled'])return;
        ?>
<style id="mad4b-grid-parts">
.jet-listing-grid.jet-listing-grid-loading:has(> .m4-parts){min-height:0!important;height:auto;position:relative}
.jet-listing-grid.jet-listing-grid-loading:has(> .m4-parts)::before,.jet-listing-grid.jet-listing-grid-loading:has(> .m4-parts)::after{content:none!important;display:none!important}
.jet-listing-grid.jet-listing-grid-loading>.jet-listing-grid__loader.m4-parts{--m4-c:var(--m4-d);--ink:color-mix(in srgb,currentColor 10%,transparent);display:grid!important;grid-template-columns:repeat(var(--m4-c),minmax(0,1fr));gap:12px;opacity:1!important;visibility:visible;position:static!important;transform:none!important;inset:auto;width:100%;height:auto!important;padding:0;margin:0;pointer-events:none;background:none;direction:inherit}
.jet-listing-grid.jet-listing-grid-loading>.jet-listing-grid__loader.m4-parts[hidden],.jet-listing-grid:not(.jet-listing-grid-loading)>.m4-parts,.jet-listing-grid:has(>.jet-listing-grid__items)>.m4-parts{display:none!important}
.m4-parts>.m4-part{display:flex;box-sizing:border-box;min-width:0;flex-direction:column;gap:10px;padding:10px 6px}
.m4-parts .m4-part :is(i,b,em){display:block;background:var(--ink);border-radius:5px;height:.65rem;width:72%}
.m4-parts .m4-part em{width:44%;height:.5rem}
.m4-parts .m4-part>i{display:none}
.m4-parts[data-shape=card] .m4-part>i{display:block;aspect-ratio:1.65;width:100%;height:auto;border-radius:12px}
.jet-listing-grid.jet-listing-grid-loading>.m4-parts:is([data-shape=accordion],[data-shape=list]){gap:0}
.m4-parts:is([data-shape=accordion],[data-shape=list],[data-shape=choice])>.m4-part{display:flex;flex-direction:row;align-items:center;gap:.75rem;min-height:clamp(42px,3.1rem,64px);padding:.6rem .5rem;border-block-end:1px solid var(--ink)}
.m4-parts[data-shape=accordion] .m4-part b{width:65%;height:.75rem}
.m4-parts[data-shape=accordion] .m4-part em{margin-inline-start:auto;width:1.2rem;height:1.2rem;border-radius:50%}
.m4-parts:is([data-shape=list],[data-shape=choice]) .m4-part i{display:block;width:.85rem;height:.85rem;border-radius:50%}
.m4-parts[data-shape=list] .m4-part em{display:none}
.m4-parts[data-shape=choice] .m4-part i{width:3.2rem;height:3.2rem;flex:none}
.m4-parts[data-shape=price] .m4-occupancy{border:1px solid var(--ink);border-radius:14px;padding:1rem;display:grid;gap:1.5rem}
.m4-parts[data-shape=price] .m4-occupancy i{display:block;width:40%;height:.9rem}
@media(max-width:1024px){.jet-listing-grid.jet-listing-grid-loading>.jet-listing-grid__loader.m4-parts{--m4-c:var(--m4-t)}}
@media(max-width:767px){.jet-listing-grid.jet-listing-grid-loading>.jet-listing-grid__loader.m4-parts{--m4-c:var(--m4-m)}}
@media(prefers-reduced-motion:no-preference){.m4-parts:not(.m4-quiet)>.m4-part{animation:m4PartsPulse 1.65s ease-in-out alternate infinite}@keyframes m4PartsPulse{from{opacity:.58}to{opacity:1}}}
.m4-parts[data-shape=accordion]>.m4-part{min-height:3.74rem}
.mad4b-tl-v4 img.m4-media-wait,.jet-listing-grid__item img.m4-media-wait{background-color:color-mix(in srgb,currentColor 9%,transparent);border-radius:inherit}
.mad4b-tl-v2-gal img.m4-media-wait{object-fit:cover;min-height:100%}
@media(prefers-reduced-motion:no-preference){.m4-media-wait{animation:m4PartsPulse 1.8s ease-in-out alternate infinite}}
@media(max-width:767px){
[id="tour_rates_accordion"] .m4-parts[data-shape=accordion]>.m4-part{min-height:calc(30px + 3.33rem)}
[id="tour_rates_accordion"] .m4-parts[data-shape=accordion]>.m4-part b{width:78%;height:1.95rem;background:linear-gradient(var(--ink),var(--ink)) left top/100% .64rem no-repeat,linear-gradient(var(--ink),var(--ink)) left bottom/58% .64rem no-repeat}
[dir=rtl] [id="tour_rates_accordion"] .m4-parts[data-shape=accordion]>.m4-part b{background-position:right top,right bottom}
}
.m4-parts>.m4-part[hidden]{display:none!important}
:is(.jet-listing-grid,.elementor-widget-container)>.m4-retry{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;width:auto;min-height:2.25rem;margin:.75rem 0;padding:.45rem 1rem;border:1px solid currentColor;border-radius:8px;background:transparent;color:inherit;font:inherit;font-size:.9rem;font-weight:600;line-height:1.2;cursor:pointer;opacity:.88;transition:opacity .15s ease}
:is(.jet-listing-grid,.elementor-widget-container)>.m4-retry:hover,:is(.jet-listing-grid,.elementor-widget-container)>.m4-retry:focus,:is(.jet-listing-grid,.elementor-widget-container)>.m4-retry:focus-visible{opacity:1;background:transparent!important;color:inherit!important;outline:2px solid currentColor;outline-offset:2px}
:is(.jet-listing-grid,.elementor-widget-container)>.m4-retry[hidden]{display:none!important}
</style>
<?php
    }
    public static function script():void {
        if(get_option('mad4b_grid_skeleton_mode','progressive')==='native'||!class_exists('MAD4B_Below_Fold_Lazy_Grids_V1')||!MAD4B_Below_Fold_Lazy_Grids_V1::config()['enabled'])return;
?>
<script id="mad4b-grid-parts-init">
(()=>{
const plans=<?php echo wp_json_encode(self::$plans,JSON_HEX_TAG|JSON_HEX_AMP); ?>;
const quiet=<?php echo get_option('mad4b_grid_skeleton_mode')==='calm'?'true':'false'; ?>;
const sel='.m4-parts[data-count-query]';
function sync(el){
 if(el.dataset.shape==='card'&&el.closest('.mad4b-extra-cards-carousel')){
   const columns=Math.max(1,parseInt(getComputedStyle(el).getPropertyValue('--m4-c'),10)||1);
   Array.from(el.children).forEach((child,i)=>{child.hidden=i>=columns;});
   return;
 }
 const q=el.dataset.countQuery;
 if(!q||q==='0'||!el.firstElementChild)return;
 let root=el.closest('[data-elementor-id]')||el.parentElement;
 const match=root.querySelectorAll('.jet-engine-query-count[data-query="'+q+'"]');
 if(match.length!==1)return;
 let str=match[0].textContent.trim().replace(/[٠-٩]/g,n=>String(n.charCodeAt(0)-1632));
 if(!/^\d+$/.test(str))return;
 const total=Number(str),per=Number(el.dataset.pageSize);
 if(!total){el.hidden=true;return;}el.hidden=false;
 const n=Math.min(total,per>0?per:total,Math.max(el.children.length,Math.ceil(innerHeight/42)));
 while(el.children.length<n)el.append(el.firstElementChild.cloneNode(true));
 while(el.children.length>n)el.lastElementChild.remove();
}

const mediaSelector='.mad4b-tl-v11-addon-media img,.mad4b-tl-v13-uthumb img,.mad4b-tl-v2-gal img,.jet-listing-grid__item img[loading=lazy]';
function media(img){
 if(img.matches('.emoji,.ic img'))return;
 img.classList.toggle('m4-media-wait',!img.complete);
}
for(const type of ['load','error'])document.addEventListener(type,e=>{
 if(e.target.tagName==='IMG')e.target.classList.remove('m4-media-wait');
},true);
function hydrate(el){
 if(!el.parentElement?.classList.contains('jet-listing-grid--lazy-load'))return;
 const w=el.closest('.elementor-widget-jet-listing-grid');
 if(!w||w.dataset.mad4bLoader==='off')return;
 const doc=w.closest('[data-elementor-id]');
 const key=doc?.dataset.elementorId+':'+w.dataset.id;
 const info=plans[key];if(!info)return;
 let cols={};try{cols=JSON.parse(w.dataset.settings||'{}')}catch{}
 const [shape,q,limit,style]=info;
 if(style==='off')return;
 const count=Math.max(1,parseInt(cols.columns,10)||1);
 el.classList.add('m4-parts');
 if(style==='calm'||quiet)el.classList.add('m4-quiet');
 el.setAttribute('aria-hidden','true');
 el.dataset.shape=shape;el.dataset.countQuery=String(q);el.dataset.pageSize=String(limit);
 for(const [k,v] of Object.entries({d:count,t:cols.columns_tablet||Math.min(2,count),m:cols.columns_mobile||1}))el.style.setProperty('--m4-'+k,shape==='accordion'||shape==='list'?1:Math.max(1,parseInt(v,10)||1));
 const part=document.createElement('span');part.className='m4-part';
 for(const tag of ['i','b','em'])part.append(document.createElement(tag));
 if(shape==='price'){
  const prices=document.createElement('span');prices.className='m4-occupancy';
  for(let i=0;i<3;i++)prices.append(document.createElement('i'));
  part.append(prices);
 }
 el.replaceChildren(part);
 if(!['accordion','list'].includes(shape))for(let i=1;i<Math.min(count,limit>0?limit:count);i++)el.append(part.cloneNode(true));
 sync(el);
}

// A network failure removes the loading class but leaves the native loader in place.
const watched=new WeakSet(),autoRetried=new WeakSet(),inFlight=new WeakSet();
function observeGrid(grid){
 if(watched.has(grid)||!grid.matches('.jet-listing-grid--lazy-load[data-lazy-load]'))return;
 const widget=grid.closest('.elementor-widget-jet-listing-grid');
 if(!widget||widget.querySelector('.jet-listing-grid')!==grid)return;
 watched.add(grid);
 let sawLoading=grid.classList.contains('jet-listing-grid-loading');
 let safetyTimer=0;
 function clearTimer(){if(safetyTimer){clearTimeout(safetyTimer);safetyTimer=0;}}
 function hasContent(){
  return !!grid.querySelector('.jet-listing-grid__items,.jet-listing-not-found');
 }
 function failed(){
  return sawLoading && grid.isConnected && grid.classList.contains('jet-listing-grid--lazy-load') &&
   !grid.classList.contains('jet-listing-grid-loading') &&
   !!grid.querySelector(':scope > .jet-listing-grid__loader') &&
   !hasContent();
 }
 function parseJson(raw){
  if(!raw)return {};
  if(typeof raw==='object')return raw;
  try{return JSON.parse(raw);}catch{return {};}
 }
 function failCleanup(){
  clearTimer();
  inFlight.delete(grid);
  if(window.JetEngine)window.JetEngine.lazyLoading=false;
  grid.classList.remove('jet-listing-grid-loading');
  offer();
 }
 function doneCleanup($container,opts,res){
  clearTimer();
  inFlight.delete(grid);
  const $=window.jQuery;
  const je=window.JetEngine;
  grid.classList.remove('jet-listing-grid-loading');
  grid.querySelector(':scope > .m4-retry')?.remove();
  const containerEl=$container[0]||widget;
  const renderedContent=hasContent()||!!(containerEl&&containerEl.querySelector('.jet-listing-grid__items,.jet-listing-not-found'));
  if(!res||res.success===false||!renderedContent){
   if(je)je.lazyLoading=false;
   if(grid.isConnected){
    offer();
   }else if(containerEl&&!containerEl.querySelector(':scope > .m4-retry')){
    const button=document.createElement('button');button.type='button';button.className='m4-retry';
    button.textContent=({ar:'إعادة تحميل هذا القسم',fr:'Recharger cette section',es:'Volver a cargar esta sección',it:'Ricarica questa sezione',de:'Abschnitt erneut laden'})[document.documentElement.lang.split('-')[0]]||'Reload this section';
    button.addEventListener('click',()=>retry(true));
    containerEl.append(button);
   }
   return;
  }
  let $scope=$container.closest('.elementor-widget');
  if(!$scope.length)$scope=$container.closest('.jet-listing-grid--blocks');
  if(!$scope.length)$scope=$container;
  $scope.find('.jet-listing-grid').first().removeClass('jet-listing-grid--lazy-load').addClass('jet-listing-grid--lazy-load-completed');
  if(je?.widgetListingGrid)je.widgetListingGrid($scope);
  if(je)je.lazyLoading=false;
  let reinit=false;
  if(je?.isFrontend?.()&&window.JetSmartFilterSettings&&res.data){
   if(res.data.filters_data){
    $.each(res.data.filters_data,function(k,v){
     if(k==='extra_props')window.JetSmartFilterSettings[k]=$.extend({},window.JetSmartFilterSettings[k],v);
     else if(window.JetSmartFilterSettings[k]){
      window.JetSmartFilterSettings[k]['jet-engine']=window.JetSmartFilterSettings[k]['jet-engine']
       ?$.extend({},window.JetSmartFilterSettings[k]['jet-engine'],v):v;
     }
    });
    reinit=true;
   }
   if(res.data.indexer_data&&window.JetSmartFilters?.setIndexedData){
    const {provider=false,query={}}=res.data.indexer_data;
    window.JetSmartFilters.setIndexedData(provider,query);
   }
  }
  if(reinit&&window.JetSmartFilters?.reinitFilters)window.JetSmartFilters.reinitFilters();
  $(document).trigger('jet-engine/listing-grid/after-lazy-load',[Object.assign({},opts,{container:$container}),res,$scope]);
  monitor.disconnect();
 }
 function retry(isManual){
  if(inFlight.has(grid))return;
  if(!isManual && !failed())return;
  if((!isManual&&!grid.isConnected)||!widget.isConnected||hasContent()){clearTimer();monitor.disconnect();return;}
  const $=window.jQuery;
  const je=window.JetEngine;
  if(!$||(!je?.ajaxGetListing&&!je?.widgetListingGrid)){offer();return;}
  sawLoading=true;
  inFlight.add(grid);
  grid.querySelector(':scope > .m4-retry')?.remove();
  grid.classList.add('jet-listing-grid-loading');
  clearTimer();
  safetyTimer=setTimeout(()=>{
   if(inFlight.has(grid)&&!hasContent())failCleanup();
  },25000);
  try{
   if(je.ajaxGetListing){
    const $w=$(widget);
    const $g=$(grid);
    let $container=$w.find('> .elementor-widget-container');
    if(!$container.length)$container=$w;
    const opts=parseJson(grid.getAttribute('data-lazy-load'));
    let widgetSettings=parseJson(grid.getAttribute('data-widget-settings')||$w.attr('data-widget-settings')||$g.data('widget-settings')||$w.data('widget-settings'));
    if(opts.settings_signature){
     widgetSettings=Object.assign({},widgetSettings,{_jet_engine_settings_signature:opts.settings_signature});
    }
    const listingType=grid.getAttribute('data-listing-type')||$g.data('listing-type')||$w.data('listing-type')||opts.listing_type||false;
    const elementID=$w.attr('data-id')||$w.data('id')||false;
    je.lazyLoading=true;
    je.ajaxGetListing({
     handler:'get_listing',
     container:$container,
     masonry:false,
     slider:false,
     append:false,
     elementID:elementID,
     postID:opts.post_id||false,
     queriedID:opts.queried_id||false,
     query:opts.query||{},
     widgetSettings:widgetSettings,
     listingType:listingType,
     preventCSS:true,
     extraProps:opts.extra_props||false
    },function(res){doneCleanup($container,opts,res);},failCleanup);
   }else{
    je.widgetListingGrid($(widget));
    clearTimer();
    inFlight.delete(grid);
    grid.classList.remove('jet-listing-grid-loading');
   }
  }catch(e){failCleanup();}
 }
 function offer(){
  if(!grid.isConnected||hasContent()||!grid.classList.contains('jet-listing-grid--lazy-load'))return;
  if(grid.querySelector(':scope > .m4-retry'))return;
  const button=document.createElement('button');button.type='button';button.className='m4-retry';
  button.textContent=({ar:'إعادة تحميل هذا القسم',fr:'Recharger cette section',es:'Volver a cargar esta sección',it:'Ricarica questa sezione',de:'Abschnitt erneut laden'})[document.documentElement.lang.split('-')[0]]||'Reload this section';
  button.addEventListener('click',()=>retry(true));
  grid.append(button);
 }
 const monitor=new MutationObserver(check);
 function check(){
  if(!grid.isConnected||hasContent()){
   clearTimer();
   grid.querySelector(':scope > .m4-retry')?.remove();
   monitor.disconnect();
   return;
  }
  if(grid.classList.contains('jet-listing-grid-loading')){
   sawLoading=true;
   grid.querySelector(':scope > .m4-retry')?.remove();
   return;
  }
  if(!grid.classList.contains('jet-listing-grid--lazy-load')){
   if(sawLoading && grid.classList.contains('jet-listing-grid--lazy-load-completed') && !!grid.querySelector(':scope > .jet-listing-grid__loader')){
    grid.classList.remove('jet-listing-grid--lazy-load-completed');
    grid.classList.add('jet-listing-grid--lazy-load');
   }else{
    clearTimer();
    grid.querySelector(':scope > .m4-retry')?.remove();
    monitor.disconnect();
    return;
   }
  }
  if(inFlight.has(grid)||!failed())return;
  if(autoRetried.has(grid)||!navigator.onLine){offer();return;}
  autoRetried.add(grid);
  setTimeout(()=>retry(false),800+Math.random()*700);
 }
 monitor.observe(grid,{attributes:true,attributeFilter:['class']});
 check();
}

function scan(node){
 if(node.nodeType!==1)return;
 const lazy='.jet-listing-grid--lazy-load[data-lazy-load]';
 if(node.matches(lazy))observeGrid(node);
 node.querySelectorAll(lazy).forEach(observeGrid);
 if(node.matches(mediaSelector))media(node);
 node.querySelectorAll(mediaSelector).forEach(media);
 const old='.jet-listing-grid--lazy-load > .jet-listing-grid__loader:not(.m4-parts)';
 if(node.matches(old))hydrate(node);
 node.querySelectorAll(old).forEach(hydrate);
 if(node.matches(sel))sync(node);
 node.querySelectorAll(sel).forEach(sync);
}
scan(document.body);
for(const width of [767,1024]){
 const mq=matchMedia('(max-width:'+width+'px)');
 mq.addEventListener?.('change',()=>document.querySelectorAll('.mad4b-extra-cards-carousel .m4-parts').forEach(sync));
}
new MutationObserver(changes=>{
 for(const c of changes){
  if(c.target.nodeType===1&&c.target.matches(sel))continue;
  for(const n of c.addedNodes)if(n.nodeType===1&&!n.matches('.m4-part'))scan(n);
  if(c.target.nodeType===1&&c.target.matches('.jet-engine-query-count'))scan(c.target.closest('[data-elementor-id]')||c.target);
 }
}).observe(document.body,{childList:true,subtree:true});
})();
</script>
<?php
    }
}
add_filter('jet-engine/listing/grid/lazy-load/options',['MAD4B_Grid_Shapes','remember'],PHP_INT_MAX,2);
add_filter('jet-engine/listing/grid/loader/format',['MAD4B_Grid_Shapes','format'],PHP_INT_MAX);
add_action('elementor/frontend/widget/before_render',['MAD4B_Grid_Shapes','plan'],2);
add_action('wp_head',['MAD4B_Grid_Shapes','css'],12);
add_action('wp_footer',['MAD4B_Grid_Shapes','script'],80);
add_action('mad4b_scp_perf_parity_audit_cron',['MAD4B_Grid_Shapes','compile'],21);
