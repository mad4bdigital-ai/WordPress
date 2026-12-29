<?php
namespace DynamicFilterSEOBridge\Presentation;

require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';
require_once dirname( __DIR__ ) . '/Identifiers/FieldKey.php';
require_once dirname( __DIR__ ) . '/Identifiers/PresentationToken.php';
require_once __DIR__ . '/MediaAssetValidator.php';

use DynamicFilterSEOBridge\Content\ContentComposer;
use DynamicFilterSEOBridge\Content\GalleryComposer;
use DynamicFilterSEOBridge\Identifiers\FieldKey;
use DynamicFilterSEOBridge\Identifiers\PresentationToken;
use DynamicFilterSEOBridge\Identifiers\QueryId;

final class PresentationResolver {
    private $contextProvider; private $evidenceProvider; private $content; private $gallery; private $slots; private $sources; private $activeSlots=array();
    public function __construct(callable $contextProvider,ContentComposer $content,GalleryComposer $gallery,ContentSlotRegistry $slots,?callable $evidenceProvider=null,?ContentSourceResolver $sources=null){$this->contextProvider=$contextProvider;$this->content=$content;$this->gallery=$gallery;$this->slots=$slots;$this->evidenceProvider=$evidenceProvider;$this->sources=$sources;}
    public function context():array{$c=call_user_func($this->contextProvider);$c=is_array($c)?$c:array();if($this->renderable($c)||$this->dateCountRenderable($c)){return$c;}if('disabled'!==(string)($c['scope']['reason']??'')||!$this->evidenceProvider){return$c;}$e=call_user_func($this->evidenceProvider);$e=is_array($e)?$e:array();if(empty($e['evidence_only'])||empty($e['dark_presentation_allowed'])){return$c;}return($this->renderable($e)||$this->dateCountRenderable($e))?$e:$c;}
    public function value(string $token,?array $context=null){$token=PresentationToken::normalize($token);$c=null===$context?$this->context():$context;if(''===$token||(!$this->renderable($c)&&!(in_array($token,array('result_count','result_summary'),true)&&$this->dateCountRenderable($c)))){return'';}if('editorial_cards'===$token){return$this->editorialCards($c);}if('title'===$token){return$this->content->title($c);}if('intro'===$token){return$this->content->intro($c);}if('keyword'===$token){return$this->content->keyword($c);}if('result_count'===$token){return is_numeric($c['result_count']??null)?(string)(int)$c['result_count']:'';}if('result_summary'===$token){$count=$c['result_count']??null;return is_numeric($count)?sprintf(_n('%d result','%d results',(int)$count,'etg-dynamic-filter-seo-bridge'),(int)$count):'';}if('breadcrumb'===$token){return implode(' › ',$this->content->breadcrumbLabels($c));}if('gallery_ids'===$token){$media=$this->mediaArray($this->gallery->ids($c,'combined'));return implode(',',array_map(function($item){return(int)($item['id']??0);},$media));}if('image_id'===$token){$image=$this->image('priority',$c);return !empty($image['id'])?(int)$image['id']:0;}if('image_url'===$token){$image=$this->image('priority',$c);return(string)($image['url']??'');}if(0===strpos($token,'context:')){$key=sanitize_key(substr($token,8));if('query_builder_query_id'===$key){return(string)($c['post_type_binding']['sources']['query_builder']['query_builder_query_id']??'');}return is_scalar($c[$key]??null)?(string)$c[$key]:'';}if(0===strpos($token,'url:')){return$this->url($c,sanitize_key(substr($token,4)));}if(0===strpos($token,'term:')){$parts=explode(':',$token,3);return 3===count($parts)?$this->termValue($c,sanitize_key($parts[1]),sanitize_key($parts[2])):'';}if(0===strpos($token,'terms:')){$parts=explode(':',$token,3);return 3===count($parts)?$this->termSetValue($c,sanitize_key($parts[1]),sanitize_key($parts[2])):'';}if(0===strpos($token,'termmeta:')){$parts=explode(':',$token,3);return 3===count($parts)?$this->termMeta($c,sanitize_key($parts[1]),FieldKey::normalize($parts[2])):'';}if(0===strpos($token,'topology:')){$parts=explode(':',$token,3);if(3!==count($parts)||'query_builder_query_id'!==$parts[2]){return'';}$observed=QueryId::normalize($c['query_id']??'');if(''===$observed||$parts[1]!==QueryId::tokenKey($observed)){return'';}return(string)($c['post_type_binding']['sources']['query_builder']['query_builder_query_id']??'');}return function_exists('apply_filters')?apply_filters('etg_dfsb_presentation_value','',$token,$c):'';}
    public function image(string $mode='priority',?array $context=null):array{$c=null===$context?$this->context():$context;if(!$this->renderable($c)){return array('id'=>0,'url'=>'');}$mode=sanitize_key($mode);if(''===$mode){$mode='priority';}$ids=$this->gallery->ids($c,$mode);if(!$ids){return array('id'=>0,'url'=>'');}$media=$this->mediaArray(array((int)reset($ids)));return$media?(array)$media[0]:array('id'=>0,'url'=>'');}
    public function gallery(string $mode='combined',?array $context=null,int $limit=30):array{$c=null===$context?$this->context():$context;if(!$this->renderable($c)){return array();}$mode=sanitize_key($mode);if(''===$mode){$mode='combined';}$limit=max(1,min(30,$limit));return$this->mediaArray(array_slice($this->gallery->ids($c,$mode),0,$limit));}
    /** Null means the selected-term evidence is not usable; empty means no matching gallery. */
    public function configuredTermGallery(array $settings,?array $context=null,int $limit=8):?array {
        $c=null===$context?$this->context():$context;
        if(!$this->renderable($c))return null;
        return PortableMediaGallery::fromSelectedTerms($c,$settings,$limit);
    }
    public function mediaTrace(string $mode='combined',?array $context=null,int $limit=30):array{$c=null===$context?$this->context():$context;if(!$this->renderable($c)){return array('contract'=>'etg.dfsb.media-trace.v1', 'canonical_contract' => 'dfsb.media-trace.v1','authorizing'=>false,'mode'=>sanitize_key($mode),'count'=>0,'items'=>array());}return$this->gallery->trace($c,$mode,$limit);}
    public function mediaModeOptions(?array $context=null):array{$c=null===$context?$this->context():$context;return$this->gallery->modeOptions(is_array($c)?$c:array());}
    public function slot(string $id,?array $context=null):string{$id=sanitize_key($id);if(''===$id||!empty($this->activeSlots[$id])){return'';}$slot=$this->slots->get($id);if(!$slot||empty($slot['enabled'])){return'';}$c=null===$context?$this->context():$context;if(!$this->renderable($c)){return'';}if(!empty($slot['term_gallery'])){return implode(',',array_filter(array_column($this->slotGallery($id,$c),'id')));}$this->activeSlots[$id]=true;try{$template=(string)($slot['template']??'');$rendered=preg_replace_callback('/\{\{\s*([A-Za-z0-9_:\-.]+)\s*\}\}/',function($m)use($c,$slot){$token=(string)$m[1];if('resolved'===strtolower($token)){return$this->resolvedSourceValue($slot,$c);}if(0===strpos(strtolower($token),'source:')){$alias=sanitize_key(substr($token,7));return$this->sourceValue($slot,$alias,$c);} $v=$this->value($token,$c);if(is_array($v)){return implode(',',array_map('strval',$v));}return is_scalar($v)?(string)$v:'';},$template);$rendered=is_string($rendered)?$rendered:'';if(''===trim(wp_strip_all_tags($rendered))){$rendered=(string)($slot['fallback']??'');}$rendered=(string)($slot['prefix']??'').$rendered.(string)($slot['suffix']??'');$max=(int)($slot['max_length']??0);if($max>0&&function_exists('mb_substr')){$rendered=mb_substr($rendered,0,$max);}elseif($max>0){$rendered=substr($rendered,0,$max);}return$this->sanitizeByType($rendered,(string)($slot['type']??'text'));}catch(\Throwable$e){return'';}finally{unset($this->activeSlots[$id]);}}
    public function slotImage(string $id,?array $context=null):array{$slot=$this->slots->get($id);$c=null===$context?$this->context():$context;if(!$slot||empty($slot['enabled'])||!$this->renderable($c)){return array('id'=>0,'url'=>'');}$ids=$this->slotMediaIds($slot,$c,1);if($ids){$media=$this->mediaArray($ids);return$media?(array)$media[0]:array('id'=>0,'url'=>'');}$value=$this->slot($id,$c);$attachment=absint($value);if($attachment){$media=$this->mediaArray(array($attachment));return$media?(array)$media[0]:array('id'=>$attachment,'url'=>'');}return filter_var($value,FILTER_VALIDATE_URL)?array('id'=>0,'url'=>$value):array('id'=>0,'url'=>'');}
    public function slotGallery(string $id,?array $context=null,int $limit=30):array{$slot=$this->slots->get($id);$c=null===$context?$this->context():$context;if(!$slot||empty($slot['enabled'])||!$this->renderable($c)){return array();}$limit=max(1,min(30,$limit));if(!empty($slot['term_gallery'])){return $this->configuredTermGallery($slot['term_gallery'],$c,$limit)??array();}$ids=$this->slotMediaIds($slot,$c,$limit);if(!$ids){$ids=array_filter(array_map('absint',preg_split('/[,\s]+/',$this->slot($id,$c))));}return$this->mediaArray(array_slice(array_values(array_unique($ids)),0,$limit));}
    public function slotRows(string $id,string $alias,?array $context=null):array{$slot=$this->slots->get($id);$c=null===$context?$this->context():$context;$alias=sanitize_key($alias);if(!$slot||!$this->sources||!$this->renderable($c)||!isset($slot['sources'][$alias])){return array();}return$this->sources->rows((array)$slot['sources'][$alias],$c);}
    public function sourceCatalog():array{return$this->sources?$this->sources->catalog():array();} public function slotType(string $id):string{$slot=$this->slots->get($id);return(string)($slot['type']??'text');} public function slotMediaMode(string $id):string{$slot=$this->slots->get($id);return(string)($slot['media_mode']??('image'===(string)($slot['type']??'')?'priority':'combined'));}
    private function sourceValue(array $slot,string $alias,array $c):string{if(!$this->sources||!isset($slot['sources'][$alias])){return'';}return$this->sources->value((array)$slot['sources'][$alias],$c);}
    private function resolvedSourceValue(array $slot,array $c):string{$mediaMode=sanitize_key((string)($slot['media_mode']??('image'===(string)($slot['type']??'')?'priority':'combined')));if(!$this->sources){if('image'===(string)($slot['type']??'')){return(string)($this->image($mediaMode,$c)['id']??0);}if('gallery'===(string)($slot['type']??'')){$media=$this->gallery($mediaMode,$c,30);return implode(',',array_map(function($item){return(int)($item['id']??0);},$media));}return'';}foreach((array)($slot['fallback_chain']??array_keys((array)($slot['sources']??array()))) as$alias){$alias=sanitize_key((string)$alias);if(!isset($slot['sources'][$alias])){continue;}if(in_array((string)($slot['type']??''),array('image','gallery'),true)){$ids=$this->sources->mediaIds((array)$slot['sources'][$alias],$c);if($ids){return'image'===(string)$slot['type']?(string)$ids[0]:implode(',',$ids);}}else{$value=$this->sources->value((array)$slot['sources'][$alias],$c);if(''!==trim($value)){return$value;}}}if('image'===(string)($slot['type']??'')){return(string)($this->image($mediaMode,$c)['id']??0);}if('gallery'===(string)($slot['type']??'')){$media=$this->gallery($mediaMode,$c,30);return implode(',',array_map(function($item){return(int)($item['id']??0);},$media));}return'';}
    private function slotMediaIds(array $slot,array$c,int$limit):array{if($this->sources){foreach((array)($slot['fallback_chain']??array_keys((array)($slot['sources']??array())))as$alias){$alias=sanitize_key((string)$alias);if(!isset($slot['sources'][$alias])){continue;}$ids=$this->sources->mediaIds((array)$slot['sources'][$alias],$c);if($ids){return array_slice($ids,0,$limit);}}}$mode=sanitize_key((string)($slot['media_mode']??('image'===(string)($slot['type']??'')?'priority':'combined')));if(''===$mode){$mode='image'===(string)($slot['type']??'')?'priority':'combined';}return array_slice($this->gallery->ids($c,$mode),0,$limit);}
    private function mediaArray(array $ids):array{$out=array();foreach($ids as$id){$id=absint($id);if(!$id){continue;}$health=MediaAssetValidator::inspect($id);if(empty($health['valid'])){continue;}$url=isset($health['url'])&&is_scalar($health['url'])?trim((string)$health['url']):'';if(''===$url&&function_exists('wp_get_attachment_image_url')){$url=(string)(wp_get_attachment_image_url($id,'full')?:'');}if(''===$url){continue;}$width=max(0,(int)($health['width']??0));$height=max(0,(int)($health['height']??0));$ratio=isset($health['aspect_ratio'])&&is_numeric($health['aspect_ratio'])?(float)$health['aspect_ratio']:($height>0?round($width/$height,4):0.0);$out[]=array('id'=>$id,'url'=>$url,'width'=>$width,'height'=>$height,'aspect_ratio'=>$ratio,'dimensions_source'=>(string)($health['dimensions_source']??'unknown'));}return$out;}
    private function termValue(array $c,string $role,string $field){$term=(array)($c['terms'][$role]??array());if(!$term){return'';}if(in_array($field,array('image_id','image_url'),true)){$id=(int)($term['image_id']??0);if(!$id){return'image_id'===$field?0:'';}$media=$this->mediaArray(array($id));if(!$media){return'image_id'===$field?0:'';}return'image_id'===$field?(int)($media[0]['id']??0):(string)($media[0]['url']??'');}if(!array_key_exists($field,$term)){return'';}$v=$term[$field];return is_scalar($v)?$v:'';}
    /** Reuse the live selected-term component, scoped by the existing profile. */
    private function editorialRoles(array $context):array {
        $roles=array();
        foreach((array)($context['profile']['taxonomy_rules']??array()) as $taxonomy=>$rule){
            $role=sanitize_key((string)(is_array($rule)?($rule['role']??$taxonomy):$taxonomy));
            if($role!==''){$roles[$role]=true;}
        }
        return $roles;
    }
    private function editorialCards(array $context):string {
        $roles=$this->editorialRoles($context);$sections=array();$count=0;
        foreach((array)($context['term_sets']??array()) as $role=>$set){
            $role=sanitize_key((string)$role);
            if(!isset($roles[$role])||!is_array($set)||!$set)continue;
            $set=array_slice($set,0,max(0,16-$count));$count+=count($set);
            $html=$this->termSetSections($set,$role);
            if($html!=='')$sections[]='<section class="dfsb-editorial-group" data-dfsb-role="'.esc_attr($role).'">'.$html.'</section>';
            if($count>=16)break;
        }
        return $sections?'<div class="dfsb-editorial-cards">'.implode('',$sections).'</div>':'';
    }
    public const META_MAPPING_OPTION = 'dfsb_term_meta_mapping_v1';

    public static function defaultTermMetaMapping():array {
        return array('max_items'=>8,'fields'=>array(
            array('meta_key'=>'highlights','label'=>'Highlights','type'=>'auto','role'=>'*','order'=>10,'enabled'=>1),
            array('meta_key'=>'why_visit','label'=>'Why Visit','type'=>'text','role'=>'*','order'=>20,'enabled'=>1),
            array('meta_key'=>'best_time_to_visit','label'=>'Best Time to Visit','type'=>'text','role'=>'*','order'=>30,'enabled'=>1),
            array('meta_key'=>'travel_tips','label'=>'Travel Tips','type'=>'auto','role'=>'*','order'=>40,'enabled'=>1),
            array('meta_key'=>'characteristics','label'=>'Key Characteristics','type'=>'auto','role'=>'*','order'=>50,'enabled'=>1),
            array('meta_key'=>'benefits','label'=>'Benefits','type'=>'auto','role'=>'*','order'=>60,'enabled'=>1),
            array('meta_key'=>'selling_points','label'=>'Key Selling Points','type'=>'auto','role'=>'*','order'=>70,'enabled'=>1),
            array('meta_key'=>'intro','label'=>'Overview','type'=>'text','role'=>'*','order'=>80,'enabled'=>1),
            array('meta_key'=>'excerpt','label'=>'Summary','type'=>'text','role'=>'*','order'=>90,'enabled'=>1),
            array('meta_key'=>'exerpt','label'=>'Summary','type'=>'text','role'=>'*','order'=>95,'enabled'=>1),
            array('meta_key'=>'mad4b_term_faq_items','label'=>'FAQs','type'=>'faq','role'=>'*','order'=>100,'enabled'=>1),
            array('meta_key'=>'faq','label'=>'FAQs','type'=>'faq','role'=>'*','order'=>110,'enabled'=>1),
            array('meta_key'=>'faqs','label'=>'FAQs','type'=>'faq','role'=>'*','order'=>120,'enabled'=>1),
        ));
    }

    public static function sanitizeTermMetaMapping($raw):array {
        $types=array('auto','text','list','faq');
        $max=isset($raw['max_items'])&&is_numeric($raw['max_items'])?max(1,min(25,(int)$raw['max_items'])):8;
        $in=isset($raw['fields'])&&is_array($raw['fields'])?$raw['fields']:array();
        $fields=array();$seen=array();
        foreach($in as $idx=>$row){
            if(!is_array($row)){continue;}
            $key=FieldKey::normalize((string)($row['meta_key']??''));
            $label=trim(wp_strip_all_tags((string)($row['label']??'')));
            if($key===''||$label===''){continue;}
            $t=strtolower(trim((string)($row['type']??'auto')));
            if(!in_array($t,$types,true)){$t='auto';}
            $r=trim((string)($row['role']??'*'));
            $r=($r===''||$r==='*')?'*':sanitize_key($r);
            if($r===''){$r='*';}
            $o=isset($row['order'])&&is_numeric($row['order'])?(int)$row['order']:(((int)$idx+1)*10);
            $en=empty($row['enabled'])?0:1;
            $dd=$key.'|'.$r.'|'.$t;
            if(isset($seen[$dd])){continue;}
            $seen[$dd]=true;
            $fields[]=array('meta_key'=>$key,'label'=>$label,'type'=>$t,'role'=>$r,'order'=>$o,'enabled'=>$en);
        }
        usort($fields,function($a,$b){return ((int)$a['order']<=>(int)$b['order'])?:strcmp($a['meta_key'],$b['meta_key']);});
        return array('max_items'=>$max,'fields'=>$fields);
    }

    public static function termMetaMapping():array {
        if(function_exists('get_option')){
            $stored=get_option(self::META_MAPPING_OPTION,null);
            if(is_array($stored)&&isset($stored['fields'])&&is_array($stored['fields'])){
                return self::sanitizeTermMetaMapping($stored);
            }
        }
        return self::defaultTermMetaMapping();
    }

    private function termDescriptiveMetaSections(int $termId,array $term,string $role,string $primaryBody):string {
        $mapping=self::termMetaMapping();
        $maxItems=(int)($mapping['max_items']??8);
        $catalog=array();$typeMap=array();$faqKeys=array();$nr=sanitize_key($role);
        foreach((array)($mapping['fields']??array()) as $row){
            if(empty($row['enabled'])){continue;}
            $rr=(string)($row['role']??'*');
            if($rr!=='*'&&$rr!==$nr){continue;}
            $k=(string)($row['meta_key']??'');$t=(string)($row['type']??'auto');
            if($t==='faq'){$faqKeys[]=$k;continue;}
            $catalog[$k]=(string)($row['label']??'');
            $typeMap[FieldKey::normalize($k)]=$t;
        }
        if(function_exists('apply_filters')){$f=apply_filters('dfsb_term_descriptive_meta_sections',$catalog,$termId,$role,$term);if(is_array($f)){$catalog=$f;}}
        $inlineMeta=isset($term['meta'])&&is_array($term['meta'])?$term['meta']:array();
        $hasWpMeta=function_exists('get_term_meta')&&!(class_exists('\DynamicFilterSEOBridge\Runtime\BootGuard')&&\DynamicFilterSEOBridge\Runtime\BootGuard::shouldHold());
        $normPrimary=strtolower(preg_replace('/\s+/',' ',trim($primaryBody)));
        $items=array();$seenLabels=array();
        foreach($catalog as $metaKey=>$sectionLabel){
            if(count($items)>=$maxItems){break;}
            $key=FieldKey::normalize((string)$metaKey);
            $label=is_scalar($sectionLabel)?trim(wp_strip_all_tags((string)$sectionLabel)):'';
            if($key===''||$label===''||isset($seenLabels[strtolower($label)])){continue;}
            $et=$typeMap[$key]??'auto';$raw=null;
            if(array_key_exists($key,$inlineMeta)){$raw=$inlineMeta[$key];}
            elseif(array_key_exists($key,$term)){$raw=$term[$key];}
            elseif($hasWpMeta){$raw=get_term_meta($termId,$key,true);}
            if(is_string($raw)&&function_exists('maybe_unserialize')){$un=maybe_unserialize($raw);if($un!==$raw){$raw=$un;}}
            if(is_string($raw)&&$raw!==''&&($raw[0]==='['||$raw[0]==='{')){$dec=json_decode($raw,true);if(JSON_ERROR_NONE===json_last_error()){$raw=$dec;}}
            if($et==='list'&&is_string($raw)&&trim($raw)!==''){$ln=array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',$raw)),'strlen'));if($ln){$raw=$ln;}}
            $valueHtml='';
            if(is_array($raw)&&$et!=='text'){
                $bullets=array();
                foreach(array_slice($raw,0,8) as $entry){
                    if(is_array($entry)){$pts=array();foreach($entry as $sub){if(is_scalar($sub)&&''!==trim((string)$sub)){$pts[]=trim(wp_strip_all_tags((string)$sub));}}$entry=implode(' — ',$pts);}
                    if(!is_scalar($entry)){continue;}
                    $clean=trim(wp_strip_all_tags((string)$entry));if($clean===''){continue;}
                    $clean=function_exists('mb_substr')?mb_substr($clean,0,220):substr($clean,0,220);
                    $bullets[]='<li>'.esc_html($clean).'</li>';
                }
                if($bullets){$valueHtml='<ul class="dfsb-term-detail__meta-list">'.implode('',$bullets).'</ul>';}
            }elseif(is_scalar($raw)||(is_array($raw)&&$et==='text')){
                $s=is_array($raw)?implode('; ',array_filter(array_map(function($v){return is_scalar($v)?trim(wp_strip_all_tags((string)$v)):'';},$raw))):trim(wp_strip_all_tags((string)$raw));
                if($s===''){continue;}
                $nc=strtolower(preg_replace('/\s+/',' ',$s));
                if($normPrimary!==''&&($nc===$normPrimary||0===strpos($normPrimary,$nc))){continue;}
                $s=function_exists('mb_substr')?mb_substr($s,0,420):substr($s,0,420);
                $valueHtml='<p>'.esc_html($s).'</p>';
            }
            if($valueHtml===''){continue;}
            $seenLabels[strtolower($label)]=true;
            $items[]='<div class="dfsb-term-detail__meta-item" data-meta-key="'.esc_attr($key).'"><strong class="dfsb-term-detail__meta-label">'.esc_html($label).'</strong><div class="dfsb-term-detail__meta-value">'.$valueHtml.'</div></div>';
        }
        $faqHtml=$this->termFaqSection($termId,$term,$inlineMeta,$hasWpMeta,$faqKeys);
        if($faqHtml!==''){$items[]=$faqHtml;}
        return $items?'<div class="dfsb-term-detail__meta">'.implode('',$items).'</div>':'';
    }
    private function termFaqSection(int $termId,array $term,array $inlineMeta,bool $hasWpMeta,array $faqKeys=array()):string {
        if(!$faqKeys){return'';}$raw=null;
        foreach($faqKeys as $k){
            if(array_key_exists($k,$inlineMeta)&&!empty($inlineMeta[$k])){$raw=$inlineMeta[$k];break;}
            if(array_key_exists($k,$term)&&!empty($term[$k])){$raw=$term[$k];break;}
            if($hasWpMeta){$val=get_term_meta($termId,$k,true);if(!empty($val)){$raw=$val;break;}}
        }
        if(is_string($raw)&&function_exists('maybe_unserialize')){$un=maybe_unserialize($raw);if($un!==$raw){$raw=$un;}}
        if(is_string($raw)&&$raw!==''&&($raw[0]==='['||$raw[0]==='{')){$dec=json_decode($raw,true);if(JSON_ERROR_NONE===json_last_error()){$raw=$dec;}}
        if(!is_array($raw)||!$raw){return'';}
        $rows=array();$seen=array();
        foreach($raw as $idx=>$entry){
            if(!is_array($entry)){continue;}
            if(array_key_exists('faq_enabled',$entry)&&(string)$entry['faq_enabled']==='0'){continue;}
            if(array_key_exists('faq_review',$entry)&&''!==trim((string)$entry['faq_review'])&&strtolower(trim((string)$entry['faq_review']))!=='approved'){continue;}
            $q='';foreach(array('faq_question','faq_title','question','title') as $qk){if(!empty($entry[$qk])&&is_scalar($entry[$qk])){$q=trim(wp_strip_all_tags((string)$entry[$qk]));break;}}
            $a='';foreach(array('faq_answer','answer','content','description') as $ak){if(!empty($entry[$ak])&&is_scalar($entry[$ak])){$a=trim(wp_strip_all_tags((string)$entry[$ak]));break;}}
            if($q===''||$a===''){continue;}$nq=strtolower(preg_replace('/\s+/',' ',$q));if(isset($seen[$nq])){continue;}$seen[$nq]=true;
            $prio=isset($entry['faq_priority'])&&is_numeric($entry['faq_priority'])?(int)$entry['faq_priority']:(is_numeric($idx)?(int)$idx:999);
            $rows[]=array('p'=>$prio,'q'=>$q,'a'=>function_exists('mb_substr')?mb_substr($a,0,360):substr($a,0,360));
        }
        if(!$rows){return'';}usort($rows,function($x,$y){return $x['p']<=>$y['p'];});$html=array();
        foreach(array_slice($rows,0,6) as $row){$html[]='<div class="dfsb-term-detail__faq-item"><div class="dfsb-term-detail__faq-q"><strong>'.esc_html($row['q']).'</strong></div><p class="dfsb-term-detail__faq-a">'.esc_html($row['a']).'</p></div>';}
        return '<div class="dfsb-term-detail__meta-item dfsb-term-detail__faq" data-meta-key="faqs"><strong class="dfsb-term-detail__meta-label">FAQs</strong>'.implode('',$html).'</div>';
    }
    private function termSetSections(array $set,string $role):string {
        $out=array();$seen=array();$records=array();
        foreach(array_slice($set,0,20) as $term){
            if(!is_array($term))continue;
            $id=absint($term['term_id']??0);
            $name=is_scalar($term['name']??null)?trim(wp_strip_all_tags((string)$term['name'])):'';
            if(!$id||$name===''||isset($seen[$id]))continue;
            $seen[$id]=true;
            $body=is_scalar($term['short_description']??null)?trim(wp_strip_all_tags((string)$term['short_description'])):'';
            if($body==='')$body=is_scalar($term['description']??null)?trim(wp_strip_all_tags((string)$term['description'])):'';
            $body=function_exists('mb_substr')?mb_substr($body,0,360):substr($body,0,360);
            $metaHtml=$this->termDescriptiveMetaSections($id,$term,$role,$body);
            $content=($body!==''?'<p>'.esc_html($body).'</p>':'').$metaHtml;
            $records[]=array($id,esc_html($name),$content);
        }
        foreach($records as list($id,$label,$body)){
            if(count($records)>1){$out[]='<details class="dfsb-term-detail" data-term-id="'.$id.'"><summary>'.$label.'</summary><div class="dfsb-term-detail__body">'.$body.'</div></details>';}
            else{$out[]='<article class="dfsb-term-detail dfsb-term-detail--single" data-term-id="'.$id.'"><h3>'.$label.'</h3>'.($body!==''?'<div class="dfsb-term-detail__body">'.$body.'</div>':'').'</article>';}
        }
        return $out?'<div class="dfsb-term-set" data-dfsb-role="'.esc_attr($role).'">'.implode('',$out).'</div>':'';
    }
    private function termSetValue(array $c,string $role,string $field){$set=(array)($c['term_sets'][$role]??array());if(!$set&&isset($c['terms'][$role])){$set=array((array)$c['terms'][$role]);}if(!$set){return'';}if('count'===$field){return(string)count($set);}if('sections'===$field){return isset($this->editorialRoles($c)[$role])?$this->termSetSections($set,$role):'';}$map=array('ids'=>'term_id','names'=>'name','slugs'=>'slug','descriptions'=>'description','short_descriptions'=>'short_description','seo_titles'=>'seo_title','meta_descriptions'=>'meta_description','focus_keywords'=>'focus_keyword');if(!isset($map[$field])){return'';}$key=$map[$field];$values=array();foreach(array_slice($set,0,20)as$term){$term=(array)$term;$v=$term[$key]??'';if(is_scalar($v)&&''!==trim((string)$v)){$values[]=trim((string)$v);}}$values=array_values(array_unique($values));$separator=in_array($field,array('descriptions','short_descriptions'),true)?"\n\n":', ';return implode($separator,$values);}
    private function termMeta(array $c,string $role,string $key){if(\DynamicFilterSEOBridge\Runtime\BootGuard::shouldHold())return'';$key=FieldKey::normalize($key);$term=(array)($c['terms'][$role]??array());$id=(int)($term['term_id']??0);if(!$id||''===$key||!function_exists('get_term_meta')){return'';}$v=get_term_meta($id,$key,true);if(is_string($v)&&function_exists('maybe_unserialize')){$candidate=maybe_unserialize($v);if($candidate!==$v){$v=$candidate;}}if(is_string($v)){$decoded=json_decode($v,true);if(JSON_ERROR_NONE===json_last_error()){$v=$decoded;}}return is_scalar($v)&&''!==trim((string)$v)?(string)$v:'';}
    private function url(array $c,string $which):string{$path='';if('current'===$which){$path=(string)($c['request_path']??($c['archive_path']??''));}elseif('archive'===$which){$path=(string)($c['archive_path']??'');}if(''===$path){return'';}if(filter_var($path,FILTER_VALIDATE_URL)){return$path;}return function_exists('home_url')?(string)home_url('/'.ltrim($path,'/')):$path;}
    private function sanitizeByType(string $value,string $type):string{if('html'===$type){return function_exists('wp_kses_post')?wp_kses_post($value):strip_tags($value);}if('url'===$type){return function_exists('esc_url_raw')?esc_url_raw($value):filter_var($value,FILTER_SANITIZE_URL);}if('image'===$type){$id=absint($value);if($id){return(string)$id;}return function_exists('esc_url_raw')?esc_url_raw($value):$value;}if('gallery'===$type){return implode(',',array_values(array_unique(array_filter(array_map('absint',preg_split('/[,\s]+/',$value))))));}if('json'===$type){$decoded=json_decode($value,true);if(JSON_ERROR_NONE!==json_last_error()){return'';}return function_exists('wp_json_encode')?wp_json_encode($decoded):json_encode($decoded);}return function_exists('sanitize_text_field')?sanitize_text_field(wp_strip_all_tags($value)):trim(strip_tags($value));}
    /** Date-only archive can expose count, never taxonomy-derived content. */
    private function dateCountRenderable(array $c):bool{
        if(empty($c['commerce_date_params'])||!empty($c['filters'])||empty($c['active'])||empty($c['in_scope'])||empty($c['scope_valid'])||empty($c['runtime_ready'])
            ||empty($c['result_count_authoritative'])||!is_numeric($c['result_count']??null)||($c['result_count_detail']??'')!=='commerce_date_projected_query_count'
            ||!empty($c['malformed'])||!empty($c['unknown_filters'])||!empty($c['missing_terms'])||!empty($c['translation_fallback']))return false;
        if(!empty($c['ajax_only'])){if(empty($c['provider_observation_matches_state'])||empty($c['filtered_query_complete']))return false;}
        elseif(empty($c['provider_server_observed'])||empty($c['provider_observation_matches_url']))return false;
        $profile=(array)($c['profile']??array());$binding=(array)($c['post_type_binding']??array());
        return empty($profile['require_post_type_binding'])||(!empty($binding['observed'])&&!empty($binding['matches_profile']));
    }
    private function renderable(array $c):bool{if(empty($c['active'])||empty($c['in_scope'])||empty($c['runtime_ready'])||empty($c['filters'])){return false;}if(isset($c['scope_valid'])&&empty($c['scope_valid'])){return false;}$ajax='ajax'===(string)($c['state_transport']??'');if($ajax){if(empty($c['provider_observation_matches_state'])){return false;}if(array_key_exists('presentation_state_complete',$c)&&empty($c['presentation_state_complete'])){return false;}}elseif(isset($c['provider_observation_matches_url'])&&empty($c['provider_observation_matches_url'])){return false;}$profile=(array)($c['profile']??array());$binding=(array)($c['post_type_binding']??array());if(!empty($profile['require_post_type_binding'])&&(empty($binding['observed'])||empty($binding['matches_profile']))){return false;}return empty($c['unknown_filters'])&&empty($c['malformed'])&&empty($c['missing_terms'])&&empty($c['translation_fallback'])&&!empty($c['terms']);}
}
