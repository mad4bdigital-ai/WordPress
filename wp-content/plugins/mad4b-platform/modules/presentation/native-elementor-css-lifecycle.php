<?php
/**
 * Plugin Name: MAD4B Native Elementor Widget CSS Integrity
 * Description: Detects Elementor CSS generated without JetEngine/JetTabs widget selectors, repairs natively only in complete frontend context.
 * Version: 1.2.7
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Elementor_Widget_CSS_Integrity_V1', false)) {
final class MAD4B_Elementor_Widget_CSS_Integrity_V1 {
    private const OPTION = 'mad4b_native_elementor_css_templates_v1';
    private const CACHE_TTL = 120;
    private static array $auditMemo=[];
    /**
     * Shared native document CSS must include the authored child tree.
     * Elementor Pro and JetEngine temporarily register __return_false on
     * get_child_type while rendering hidden HTML. A nested CSS compilation
     * can inherit that request-local filter and persist root-only CSS.
     *
     * Initialise only this native compiler element's children with those
     * two known presentation callbacks suspended. Elementor still resolves
     * child types, builds controls, parses CSS and owns the output.
     * Never alter HTML visibility, other child-type callbacks, or
     * context-dependent Dynamic_CSS compilation.
     */
    public static function prepare_native_css_children($css,$element):void {
        if(!$css instanceof \Elementor\Core\Files\CSS\Post
            || $css->get_name()!=='post'
            || !$element instanceof \Elementor\Element_Base)return;
        $hook='elementor/element/get_child_type';
        $suspended=[];
        try {
            foreach([10,100] as $priority){
                if(remove_filter($hook,'__return_false',$priority))
                    $suspended[]=$priority;
            }
            if($suspended)$element->get_children();
        } finally {
            foreach($suspended as $priority)
                add_filter($hook,'__return_false',$priority,1);
        }
    }

    /**
     * Persistent observed-template catalog, not a static operation list.
     * Existing sites are enrolled once by their authorized native actor;
     * Elementor editor saves automatically enroll future Jet widgets.
     */
    public static function template_ids():array {
        $stored=get_option(self::OPTION,[]);
        $ids=is_array($stored)?array_values(array_unique(array_filter(array_map('absint',$stored)))):[];
        $filtered=apply_filters('mad4b/native_elementor_css_templates',$ids);
        return is_array($filtered)?array_values(array_unique(array_filter(array_map('absint',$filtered)))):$ids;
    }
    /**
     * Discover published native Elementor documents across post types.
     * Eligibility derives from authored element settings, not route names.
     * Executed only on approved editor admin visits or explicit CLI release,
     * never on a public guest render or AJAX price/booking operation.
     */
    public static function reconcile_route_templates(bool $write=false):array {
        global $wpdb;
        // Discover every published native template from its actual source.
        // No semantic route-name, widget-name, file-size or catalog ceilings.
        $sql=$wpdb->prepare(
            "SELECT DISTINCT p.ID
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID
             WHERE p.post_status=%s
                AND pm.meta_key=%s AND pm.meta_value NOT IN ('','[]')
             ORDER BY p.ID ASC",
            'publish','_elementor_data'
        );
        $candidateIds=array_map('absint',(array)$wpdb->get_col($sql));
        $eligible=[];
        foreach($candidateIds as $id) {
            if(count(self::expected_selectors($id)))$eligible[]=$id;
        }
        $current=self::template_ids();
        $toAdd=array_values(array_diff($eligible,$current));
        $next=array_values(array_unique(array_merge($current,$toAdd)));
        sort($next,SORT_NUMERIC);
        $state='already_complete';
        if($write && $next!==$current){
            if(!update_option(self::OPTION,$next,false))return [
                'state'=>'persist_failed','would_add'=>$toAdd,'expected_catalog'=>$next
            ];
            foreach($toAdd as $id){
                delete_transient(self::cache_key($id));
                unset(self::$auditMemo[$id]);
            }
            $state=self::template_ids()===$next?'written_verified':'readback_failed';
        }elseif($next!==$current)$state='ready_to_enroll';
        return [
            'state'=>$state,
            'candidate_count'=>count($candidateIds),
            'eligible_route_templates'=>$eligible,
            'would_add'=>$toAdd,
            'catalog_size'=>count($next),
            'catalog'=>$write?self::template_ids():$next
        ];
    }
    public static function maybe_admin_reconcile():void {
        if(!is_admin()||!current_user_can('manage_options')||wp_doing_ajax())return;
        if(get_transient('mad4b_css_route_discovery_v1'))return;
        $out=self::reconcile_route_templates(true);
        if(in_array($out['state']??'',['written_verified','already_complete'],true))
            set_transient('mad4b_css_route_discovery_v1',1,43200);
    }
    public static function track_elementor_source($meta_id,$post_id,$meta_key,$meta_value):void {
        if(!in_array($meta_key,['_elementor_data','_elementor_page_settings'],true))return;
        $post_id=absint($post_id);
        if(!$post_id||!get_post_type($post_id))return;
        // Elementor stores derived HTML independently of _elementor_data.
        // A native editor save or a WPML sync can otherwise serve stale
        // markup (including stale JetEngine lazy-load placeholders) for up
        // to the element-cache TTL. Invalidate this document only, never
        // every document or the public-page cache.
        // This hook also covers non-template Elementor post types.
        if(metadata_exists('post',$post_id,'_elementor_element_cache'))
            delete_post_meta($post_id,'_elementor_element_cache');
        if(get_post_type($post_id)==='revision')return;
        $catalog=self::template_ids();
        // A newly edited styled Jet widget joins without maintaining
        // an ID whitelist. Removed styling or deleted templates drop out.
        $hasSettings=(bool)self::expected_selectors($post_id);
        $next=array_values(array_diff($catalog,[$post_id]));
        if($hasSettings)$next[]=$post_id;
        sort($next,SORT_NUMERIC);
        if($next!==$catalog)update_option(self::OPTION,$next,false);
        // Keep the prior short-lived receipt so changed source with unchanged
        // CSS is detected. Native source revision is checked before reuse.
        unset(self::$auditMemo[$post_id]);
    }
    private static function cache_key(int $id):string {
        return 'mad4b_widget_css_audit_v127_'.$id;
    }
    public static function missing_selectors($css,array $expected):array {
        $missing=[];
        foreach($expected as $needle){
            if(!is_string($css)){$missing[]=$needle;continue;}
            if(str_starts_with($needle,'container-border:')){
                $parts=explode(':',$needle,3);
                $selector=$parts[1]??'';
                $style=$parts[2]??'';
                // The native Elementor declaration must belong to this
                // exact container, not to another styled widget.
                $pattern='~\.elementor-element\.'.preg_quote($selector,'~').
                    '\s*\{[^}]*\bborder-style\s*:\s*'.
                    preg_quote($style,'~').'\s*;~s';
                if(!$selector||!$style||!preg_match($pattern,$css))$missing[]=$needle;
            } elseif(!str_contains($css,$needle)) $missing[]=$needle;
        }
        return $missing;
    }
    private static function expected_selectors(int $id):array {
        if(!get_post_type($id)||get_post_type($id)==='revision')return [];
        $data=json_decode((string)get_post_meta($id,'_elementor_data',true),true);
        if(!is_array($data)) return [];
        $out=[];
        $walk=static function(array $parts)use(&$walk,&$out):void {
            foreach($parts as $node) {
                if(!is_array($node))continue;
                $type=(string)($node['widgetType']??'');
                $s=(array)($node['settings']??[]);
                // This also covers native Elementor parent containers. A
                // truncated post-*.css can silently remove the Tour Rates
                // border while leaving Jet widgets otherwise functional.
                $border=(string)($s['_border_border']??$s['border_border']??'');
                if(($node['elType']??'')==='container'&&!empty($node['id'])
                   &&in_array($border,['solid','dotted','dashed','double','groove','ridge'],true)){
                    $out[]='container-border:elementor-element-'.
                        (string)$node['id'].':'.$border;
                }
                // Explicit layout controls are authored on the native container,
                // independently of Jet widgets or its visibility.
                if(($node['elType']??'')==='container'&&!empty($node['id'])){
                    if(($s['container_type']??'')==='grid'
                        || in_array($s['flex_direction']??'',['row','row-reverse','column-reverse'],true))
                        $out[]='elementor-element-'.(string)$node['id'];
                }
                $expect=false;
                // Ask only for selectors belonging to a native, styled
                // JetAccordion/JetListing widget already present in Elementor.
                if($type==='jet-accordion') {
                    $expect=isset($s['toggle_label_typography_font_size'])
                      ||isset($s['toggle_control_background_color']);
                } elseif($type==='jet-listing-grid') {
                    $expect=isset($s['arrow_color'])||isset($s['dots_bg_color'])
                      ||isset($s['horizontal_gap']['size']);
                } elseif($type==='jet-listing-dynamic-field') {
                    $expect=isset($s['field_color'])||isset($s['__globals__']['field_color'])
                      ||isset($s['field_typography_typography']);
                }
                if($expect&&!empty($node['id'])) {
                    $base='elementor-element-'.(string)$node['id'];
                    $out[]=$base;
                    // Presence of a widget ID alone does not prove its
                    // native appearance rules survived Elementor CSS
                    // generation. Match a key control selector as well.
                    if($type==='jet-accordion'&&isset($s['toggle_label_typography_font_size']))
                        $out[]=$base.' .jet-accordion > .jet-accordion__inner > .jet-toggle > .jet-toggle__control .jet-toggle__label-text';
                    if($type==='jet-listing-dynamic-field')
                        $out[]=$base.' .jet-listing-dynamic-field__content';
                }
                if(!empty($node['elements'])&&is_array($node['elements']))$walk($node['elements']);
            }
        };
        $walk($data);
        return array_values(array_unique($out));
    }
    /**
     * Derived asset identity, not a second source of design. The native
     * document and active Kit settings remain authoritative.
     */
    /**
     * Saved positive document references. The existing adaptive discovery is
     * reused when present, but Platform remains independent of its runtime.
     * Dynamic providers and translated runtime targets are not guessed.
     */
    public static function document_references(array $nodes):array {
        $refs=[];$unresolved=[];
        if(is_callable(['MAD4B_SCP_Adaptive_Presentation_Discovery','document_asset_inputs'])){
            $existing=\MAD4B_SCP_Adaptive_Presentation_Discovery::document_asset_inputs($nodes);
            foreach($existing['references']??[] as $ref){
                if(preg_match('/^(template|global|listing):([1-9][0-9]*)$/D',$ref,$m))
                    $refs[$ref]=['kind'=>$m[1],'id'=>(int)$m[2]];
            }
        }
        $add=static function(string $kind,$value,bool $dynamic=false)use(&$refs,&$unresolved):void{
            if($dynamic||(!empty($value)&&(!is_scalar($value)||!ctype_digit((string)$value)))){
                if($dynamic&&is_scalar($value))unset($refs[$kind.':'.(int)$value]);
                $unresolved[$kind]=true;return;
            }
            if(is_scalar($value)&&ctype_digit((string)$value)&&(int)$value>0)
                $refs[$kind.':'.(int)$value]=['kind'=>$kind,'id'=>(int)$value];
        };
        $pending=[$nodes];
        while($pending){
            foreach(array_pop($pending) as $node){
                if(!is_array($node))continue;
                $type=$node['widgetType']??'';
                $settings=is_array($node['settings']??null)?$node['settings']:[];
                $dynamic=(array)($settings['__dynamic__']??[]);
                if($type==='shortcode'&&is_string($settings['shortcode']??null)){
                    if(!empty($dynamic['shortcode']))$unresolved['shortcode']=true;
                    elseif(preg_match_all('~(?<!\[)\[elementor-template\s+([^\]]+)\]~i',$settings['shortcode'],$matches)){
                        foreach($matches[1] as $attributes){
                            $attrs=shortcode_parse_atts($attributes);
                            $add('template',$attrs['id']??null);
                        }
                    }
                }
                if(in_array($type,['template','jet-dropbar'],true))$add('template',$settings['template_id']??null,!empty($dynamic['template_id']));
                if($type==='global')$add('global',$node['templateID']??null);
                if($type==='jet-listing-grid'){
                    $add('listing',$settings['lisitng_id']??null,!empty($dynamic['lisitng_id']));
                    if(!empty($dynamic['injection_items']))$unresolved['injection_items']=true;
                    else foreach((array)($settings['injection_items']??[]) as $injection){
                        if(!is_array($injection))continue;
                        $add('listing',$injection['item']??null,!empty($injection['__dynamic__']['item']));
                    }
                }
                if(in_array($type,['jet-accordion','jet-tabs'],true)){
                    $key=$type==='jet-accordion'?'toggles':'tabs';
                    if(!empty($dynamic[$key]))$unresolved[$type]=true;
                    foreach((array)($settings[$key]??[]) as $item){
                        if(!is_array($item)||($item['content_type']??'template')!=='template')continue;
                        $add('template',$item['item_template_id']??null,!empty($item['__dynamic__']['item_template_id']));
                    }
                }
                if(is_array($node['elements']??null)&&$node['elements'])$pending[]=$node['elements'];
            }
        }
        ksort($refs,SORT_STRING);
        return ['references'=>array_values($refs),'unresolved'=>array_keys($unresolved)];
    }
    public static function dependency_snapshot(int $id):array {
        $source=[];$edges=[];$unresolved=[];$cycles=[];$active=[];$seen=[];
        $stack=[[$id,false]];
        while($stack){
            [$document,$exit]=array_pop($stack);
            if($exit){unset($active[$document]);continue;}
            if(isset($active[$document])){$cycles[$document]=true;continue;}
            if(isset($seen[$document]))continue;
            $seen[$document]=true;$active[$document]=true;$stack[]=[$document,true];
            $raw=get_post_meta($document,'_elementor_data',true);
            $settings=get_post_meta($document,'_elementor_page_settings',true);
            $source[$document]=hash('sha256',serialize([$raw,$settings]));
            $nodes=is_array($raw)?$raw:json_decode((string)$raw,true);
            if(!is_array($nodes)){
                if($document!==$id)$unresolved[$document]=['missing_source'];
                $edges[$document]=[];continue;
            }
            $direct=self::document_references($nodes);
            $edges[$document]=$direct['references'];
            if($direct['unresolved'])$unresolved[$document]=$direct['unresolved'];
            foreach(array_reverse($direct['references']) as $ref)$stack[]=[$ref['id'],false];
        }
        ksort($source,SORT_NUMERIC);ksort($edges,SORT_NUMERIC);ksort($unresolved,SORT_NUMERIC);
        $cycleIds=array_keys($cycles);sort($cycleIds,SORT_NUMERIC);
        return ['sources'=>$source,'edges'=>$edges,'unresolved'=>$unresolved,
            'cycles'=>$cycleIds,'scope'=>'stored_positive_document_dependencies'];
    }
    public static function source_revision(int $id):string {
        $kit=(int)get_option('elementor_active_kit',0);
        $kitSource=$kit>0?[get_post_meta($kit,'_elementor_data',true),
            get_post_meta($kit,'_elementor_page_settings',true)]:[];
        return hash('sha256',serialize([$id,$kit,$kitSource,self::dependency_snapshot($id),
            get_option('elementor_css_print_method','external'),
            defined('ELEMENTOR_VERSION')?ELEMENTOR_VERSION:null,
            defined('ELEMENTOR_PRO_VERSION')?ELEMENTOR_PRO_VERSION:null]));
    }
    /**
     * Inspect the authored native Kit without altering tokens or the active
     * language. Duplicate identities can have different design semantics;
     * even identical rows are reported, not deleted on frontend requests.
     */
    public static function inspect_kit_tokens(array $settings):array {
        $groups=[];
        foreach(['colors','typography'] as $kind){
            $items=[];
            $invalid=0;
            foreach(['system_','custom_'] as $prefix){
                foreach((array)($settings[$prefix.$kind]??[]) as $row){
                    if(!is_array($row)||!is_string($row['_id']??null)||$row['_id']===''){
                        ++$invalid;continue;
                    }
                    $id=$row['_id'];
                    $canonical=$row;
                    // Identity of saved values includes all responsive controls.
                    ksort($canonical,SORT_STRING);
                    $items[$id][]=hash('sha256',serialize($canonical));
                }
            }
            $duplicates=[];$conflicts=[];
            foreach($items as $id=>$hashes){
                if(count($hashes)<2)continue;
                $variants=count(array_unique($hashes));
                $duplicates[$id]=count($hashes);
                if($variants>1)$conflicts[$id]=$variants;
            }
            $groups[$kind]=['rows'=>array_sum(array_map('count',$items)),
                'unique_ids'=>count($items),'duplicate_ids'=>$duplicates,
                'conflicting_ids'=>$conflicts,'invalid_rows'=>$invalid];
        }
        return $groups;
    }
    /**
     * Management-only plan. Identical duplicate rows are harmless to collapse.
     * A conflicting typography ID is eligible only when the native last row
     * agrees with every explicitly observed effective font and all other
     * authored controls are identical. Never invent a locale design policy.
     */
    public static function plan_typography_reconciliation(array $settings,array $effective):array {
        $rows=$settings['custom_typography']??[];
        if(!is_array($rows))return ['settings'=>$settings,'removed'=>0,'held'=>[],'resolved'=>[]];
        $groups=[];$system=[];
        foreach((array)($settings['system_typography']??[]) as $row){
            if(is_array($row)&&is_string($row['_id']??null))$system[$row['_id']]=true;
        }
        foreach($rows as $i=>$row){
            if(is_array($row)&&is_string($row['_id']??null)&&$row['_id']!=='')$groups[$row['_id']][$i]=$row;
        }
        $remove=[];$held=[];$resolved=[];
        foreach($groups as $id=>$variants){
            if(count($variants)<2)continue;
            if(isset($system[$id])){$held[$id]='cross_group_identity';continue;}
            $lastKey=array_key_last($variants);$last=$variants[$lastKey];
            $canonical=$last;ksort($canonical,SORT_STRING);
            $base=$canonical;unset($base['typography_font_family']);
            $identical=true;$fontOnly=true;
            foreach($variants as $row){
                ksort($row,SORT_STRING);
                if($row!==$canonical)$identical=false;
                unset($row['typography_font_family']);
                if($row!==$base)$fontOnly=false;
            }
            if(!$identical){
                $font=$last['typography_font_family']??null;
                $observations=$effective[$id]??[];
                if(!$fontOnly||!is_string($font)||$font===''||!is_array($observations)
                    ||!$observations||array_unique(array_values($observations))!==[$font]){
                    $held[$id]='effective_context_or_non_font_conflict';continue;
                }
            }
            foreach(array_keys($variants) as $key)if($key!==$lastKey)$remove[$key]=true;
            $resolved[$id]=count($variants)-1;
        }
        $settings['custom_typography']=array_values(array_diff_key($rows,$remove));
        return ['settings'=>$settings,'removed'=>count($remove),'held'=>$held,'resolved'=>$resolved];
    }
    public static function native_comparison(int $id):array {
        $revision=self::source_revision($id);
        $compiler=new \Elementor\Core\Files\CSS\Post($id);
        $native=$compiler->get_content();
        $artifact=self::native_artifact($id);
        $stored=$artifact['raw'];
        $sameSource=self::source_revision($id)===$revision;
        $equal=is_string($stored)&&is_string($native)
            &&hash('sha256',$stored)===hash('sha256',$native);
        return ['template'=>$id,'source_revision'=>$revision,
            'source_stable'=>$sameSource,'mode'=>$artifact['mode'],
            'native_bytes'=>is_string($native)?strlen($native):null,
            'stored_bytes'=>is_string($stored)?strlen($stored):null,
            'native_sha256'=>is_string($native)?hash('sha256',$native):null,
            'stored_sha256'=>is_string($stored)?hash('sha256',$stored):null,
            'state'=>!$sameSource?'source_changed':(!is_string($stored)?'not_generated':
                ($equal?'exact_native_match':'context_or_artifact_difference')),
            'scope'=>'current_native_compiler_context',
            'mutation_performed'=>false];
    }
    private static function native_artifact(int $id):array {
        $meta=get_post_meta($id,'_elementor_css',true);
        $mode=is_array($meta)?($meta['status']??''):'';
        $path=class_exists('\Elementor\Core\Files\CSS\Post')
            ?(new \Elementor\Core\Files\CSS\Post($id))->get_path()
            :WP_CONTENT_DIR.'/uploads/elementor/css/post-'.$id.'.css';
        clearstatcache(true,$path);
        if($mode==='inline'){
            $raw=$meta['css']??null;
            return ['mode'=>'inline','raw'=>is_string($raw)?$raw:false];
        }
        if($mode==='empty')return ['mode'=>'empty','raw'=>''];
        return ['mode'=>'file','raw'=>is_file($path)?@file_get_contents($path):false];
    }
    /** The original WordPress stylesheet must already have been printed.
     * Matching a file on disk alone does not establish frontend delivery. */
    public static function native_style_already_delivered(int $id,string $digest):bool {
        $artifact=self::native_artifact($id);
        if(!is_string($artifact['raw'])||!hash_equals($digest,hash('sha256',$artifact['raw'])))return false;
        if($artifact['mode']!=='file'||!function_exists('wp_style_is'))return false;
        return wp_style_is('elementor-post-'.$id,'done');
    }
    public static function artifact_revision(array $artifact):array {
        return [$artifact['mode'],is_string($artifact['raw'])
            ?hash('sha256',$artifact['raw']):null];
    }
    public static function fast_audit(int $id):array {
        $id=absint($id);
        $artifact=self::native_artifact($id);
        $state=self::artifact_revision($artifact);
        $source=self::source_revision($id);
        $receipt=get_transient(self::cache_key($id));
        if(is_array($receipt)&&($receipt['state']??null)===$state
            &&($receipt['source_revision']??null)===$source
            &&($receipt['status']??'')==='complete')return $receipt;
        // File length and mtime cannot distinguish same-size rewrites.
        unset(self::$auditMemo[$id]);
        $out=self::audit($id,$artifact);
        $out['state']=$state;
        $out['source_revision']=$source;
        if(($receipt['status']??'')==='complete'
            &&(($receipt['state']??null)!==$state
                ||($receipt['source_revision']??null)!==$source)
            &&$out['status']==='complete')$out['status']='revision_changed';
        if($out['status']==='complete')
            set_transient(self::cache_key($id),$out,self::CACHE_TTL);
        return $out;
    }
    public static function audit(int $id,?array $artifact=null):array {
        $id=absint($id);
        if(isset(self::$auditMemo[$id]))return self::$auditMemo[$id];
        $expected=self::expected_selectors($id);
        if(!$expected)return self::$auditMemo[$id]=['template'=>$id,'status'=>'not_applicable','expected'=>0];
        $artifact=$artifact??self::native_artifact($id);
        $raw=$artifact['raw'];
        $missing=self::missing_selectors($raw,$expected);
        return self::$auditMemo[$id]=['template'=>$id,
          'status'=>$missing?'incomplete':'complete',
          'mode'=>$artifact['mode'],
          'verification'=>'selector_coverage_only',
          'file_bytes'=>is_string($raw)?strlen($raw):0,
          'expected'=>count($expected),'missing'=>$missing];
    }
    /**
     * Elementor 4 native Stylesheet_Manager keeps compiling an empty
     * design-system-sync.css on every cold GET: Base_File::update_file()
     * deletes an empty result, so the native enqueue repeats its expensive
     * variables/classes scan forever. This is a negative file receipt, not
     * a parallel stylesheet generator or a cache of visitor-dependent HTML.
     *
     * Core global-classes/update invalidates this same native file. A short
     * TTL additionally rechecks newly enrolled design variables even if
     * an external editor missed the core invalidation hook.
     */
    private const EMPTY_DESIGN_SYNC_MARKER = '/* MAD4B verified empty Elementor design-system-sync; native invalidation remains authoritative */';
    private static function empty_design_sync_context():bool {
        return !((defined('WP_CLI') && WP_CLI) || is_admin()
            || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)
            || is_user_logged_in() || is_preview()
            || (($_SERVER['REQUEST_METHOD']??'')!=='GET'))
            && class_exists('MAD4B_Experience_Site_Scope_V1',false)
            && MAD4B_Experience_Site_Scope_V1::bound()
            && get_option('mad4b_native_design_system_empty_css_mode','auto')==='auto';
    }
    private static function native_design_sync_path():string {
        static $path=null;
        if ($path!==null)return $path;
        $dir=WP_CONTENT_DIR.'/uploads/elementor/design-system-sync';
        $path=$dir.'/design-system-sync.css';
        if (!is_dir($dir) || is_link($dir) || !is_writable($dir))return $path='';
        return $path;
    }
    private static function is_native_empty_receipt(string $path):bool {
        if (!is_file($path) || is_link($path)
            || @filesize($path)!==strlen(self::EMPTY_DESIGN_SYNC_MARKER))return false;
        $content=@file_get_contents($path);
        return is_string($content) && hash_equals(self::EMPTY_DESIGN_SYNC_MARKER,$content);
    }
    public static function native_empty_design_sync_before():void {
        if (!self::empty_design_sync_context())return;
        $path=self::native_design_sync_path();
        if (!$path || !self::is_native_empty_receipt($path))return;
        // Bounded retry means newly enabled global variables become visible
        // even when the editor bypasses Elementor's own invalidation action.
        $ttl=max(120,min(3600,(int)get_option('mad4b_native_design_system_empty_css_ttl',600)));
        $mtime=@filemtime($path);
        if ($mtime!==false && $mtime<time()-$ttl)@unlink($path);
    }
    private static function native_design_sync_registered():bool {
        global $wp_filter;
        $hook=$wp_filter['wp_enqueue_scripts']??null;
        if (!$hook instanceof WP_Hook)return false;
        foreach ($hook->callbacks[10]??[] as $row) {
            $cb=$row['function']??null;
            if (is_array($cb) && is_object($cb[0])
                && get_class($cb[0])==='Elementor\Modules\DesignSystemSync\Module'
                && ($cb[1]??'')==='enqueue_sync_stylesheet')return true;
        }
        return false;
    }
    public static function native_empty_design_sync_after():void {
        if (!self::empty_design_sync_context()
            || !self::native_design_sync_registered())return;
        $path=self::native_design_sync_path();
        if (!$path)return;
        if (self::is_native_empty_receipt($path)) {
            // Native enqueue sees the receipt; an empty CSS request is useless.
            wp_dequeue_style('elementor-design-system-sync');
            return;
        }
        if (is_file($path))return; // Actual vendor CSS always wins.
        // The receipt is optional. Restricted hosts may disable link().
        // Without atomic no-clobber publication, leave Elementor's native
        // lifecycle untouched rather than create a partial or overwrite CSS.
        if (!function_exists('link'))return;
        $klass='Elementor\Modules\DesignSystemSync\Classes\Stylesheet_Manager';
        if (!class_exists($klass))return;
        $sheet=new $klass();
        if ($sheet->get_path()!==$path)return;
        // An unsuccessful native write of real CSS must never be turned into
        // a fake success: rebuild/read the native content and require empty.
        if ($sheet->get_content()!=='')return;
        if (file_exists($path))return;
        $dir=dirname($path);
        $tmp=@tempnam($dir,'.mad4b-dsync-');
        if (!is_string($tmp))return;
        try {
            @chmod($tmp,0644);
            $written=@file_put_contents($tmp,self::EMPTY_DESIGN_SYNC_MARKER);
            if ($written===strlen(self::EMPTY_DESIGN_SYNC_MARKER)) {
                // Hard-link is atomic and cannot overwrite genuine CSS
                // created by another PHP-FPM worker in the meantime.
                @link($tmp,$path);
            }
        } finally {@unlink($tmp);}
    }

    /**
     * Commit a complete native compiler result with a same-directory rename.
     * This protects the MAD4B repair path; Elementor's own other writers
     * are not intercepted. Never replace the original with partial bytes.
     */
    public static function atomic_native_file(string $path,string $content):void {
        if($content===''||is_link($path)||!is_dir(dirname($path)))
            throw new \RuntimeException('native_css_publish_path_invalid');
        $tmp=tempnam(dirname($path),'.mad4b-native-css-');
        if($tmp===false)throw new \RuntimeException('native_css_publish_temp_failed');
        try {
            if(realpath(dirname($tmp))!==realpath(dirname($path))
                ||file_put_contents($tmp,$content,LOCK_EX)!==strlen($content)
                ||hash_file('sha256',$tmp)!==hash('sha256',$content)
                ||!chmod($tmp,is_file($path)?(fileperms($path)&0777):(0666&~umask()))
                ||!rename($tmp,$path))
                throw new \RuntimeException('native_css_publish_failed');
        } finally {
            if(is_file($tmp))unlink($tmp);
        }
    }
    private static function lock_path(int $id):string {
        $path=(new \Elementor\Core\Files\CSS\Post($id))->get_path();
        $dir=realpath(dirname($path))?:dirname($path);
        return sys_get_temp_dir().'/mad4b-native-elementor-css-'.hash('sha256',$dir.'/'.basename($path)).'.lock';
    }
    public static function publish_native_repair(int $id,string $revision,string $digest):void {
        $lock=@fopen(self::lock_path($id),'c');
        if(!$lock)throw new \RuntimeException('native_css_lock_unavailable');
        try{
            if(!@flock($lock,LOCK_EX|LOCK_NB))throw new \RuntimeException('native_css_lock_busy');
            self::publish_native_repair_locked($id,$revision,$digest);
        }finally{
            @flock($lock,LOCK_UN);@fclose($lock);
        }
    }
    private static function publish_native_repair_locked(int $id,string $revision,string $digest):void {
        // Keep native CSS compilation, metadata and inline mode. Override
        // only the final file write for this explicitly checked repair.
        $writer=new class($id,$revision,$digest) extends \Elementor\Core\Files\CSS\Post {
            public function __construct($id,private string $revision,private string $digest){
                parent::__construct($id);
            }
            public function write(){
                $content=$this->get_content();
                if(!is_string($content)||hash('sha256',$content)!==$this->digest
                    ||MAD4B_Elementor_Widget_CSS_Integrity_V1::source_revision($this->get_post_id())!==$this->revision)
                    throw new \RuntimeException('native_css_publish_revision_changed');
                if($this->use_external_file())
                    MAD4B_Elementor_Widget_CSS_Integrity_V1::atomic_native_file($this->get_path(),$content);
            }
            public function delete(){
                // Repair was authorized only for a nonempty preview.
                throw new \RuntimeException('native_css_publish_unexpected_empty');
            }
        };
        $writer->update();
    }

    public static function verify_and_repair($documentCss):void {
        if((defined('WP_CLI')&&WP_CLI)||is_admin()||wp_doing_ajax()
           ||(defined('REST_REQUEST')&&REST_REQUEST)
           ||!$documentCss instanceof \Elementor\Core\Files\CSS\Post
           ||$documentCss->get_name()!=='post')
            return;
        if(!class_exists('\Elementor\Core\Files\CSS\Post')
          ||!class_exists('\Elementor\Plugin'))return;
        $manager=\Elementor\Plugin::instance()->widgets_manager;
        if(!is_object($manager))return;
        $id=(int)$documentCss->get_post_id();
        $artifact=self::native_artifact($id);
        if(!is_string($artifact['raw'])||$artifact['mode']==='empty')return;
        foreach([$id] as $id){
            $audit=self::fast_audit($id);
            if(!in_array($audit['status']??'',['incomplete','revision_changed'],true))continue;
            // A failed native rebuild must never loop on every uncached
            // frontend request; try again after the bounded cooldown.
            if(get_transient('mad4b_css_repair_cooldown_'.$id))continue;
            $lockPath=self::lock_path($id);
            $lock=@fopen($lockPath,'c');
            if(!$lock)continue;
            if(!@flock($lock,LOCK_EX|LOCK_NB)){@fclose($lock);continue;}
            try{
                // Revalidate under the mutex; another request might have
                // already healed the file while this one was waiting.
                unset(self::$auditMemo[$id]);
                $locked=self::fast_audit($id);
                if(!in_array($locked['status']??'',['incomplete','revision_changed'],true))continue;
                $revision=self::source_revision($id);
                $css=new \Elementor\Core\Files\CSS\Post($id);
                if(!is_object($css)||!method_exists($css,'update'))continue;
                $expected=self::expected_selectors($id);
                $preview=$css->get_content();
                if(!$expected || self::missing_selectors($preview,$expected)
                    ||self::source_revision($id)!==$revision){
                    set_transient('mad4b_css_repair_cooldown_'.$id,1,180);
                    continue;
                }
                $current=self::native_artifact($id);
                if(is_string($current['raw'])&&hash('sha256',$current['raw'])===hash('sha256',$preview)){
                    $locked['status']='complete';
                    $locked['verification']='native_exact_current_context';
                    $locked['state']=self::artifact_revision($current);
                    $locked['source_revision']=$revision;
                    set_transient(self::cache_key($id),$locked,self::CACHE_TTL);
                    continue;
                }
                if(($locked['status']??'')==='revision_changed'){
                    // A valid selector set may differ because the active Kit or
                    // provider context differs. Do not start a guest-triggered
                    // rewrite loop until native equivalence is established.
                    set_transient('mad4b_css_repair_cooldown_'.$id,1,180);
                    continue;
                }
                // Fresh native writer: do not append into the preview's stylesheet.
                self::publish_native_repair_locked($id,$revision,hash('sha256',$preview));
                unset(self::$auditMemo[$id]);
                $after=self::audit($id);
                $published=self::native_artifact($id);
                if(($after['status']??'')!=='complete'
                    ||self::source_revision($id)!==$revision
                    ||!is_string($published['raw'])
                    ||hash('sha256',$published['raw'])!==hash('sha256',$preview)) {
                    set_transient('mad4b_css_repair_cooldown_'.$id,1,180);
                    error_log('MAD4B_ELEMENTOR_WIDGET_CSS_REPAIR_HOLD template='.$id);
                } else {
                    delete_transient('mad4b_css_repair_cooldown_'.$id);
                    $after['verification']='native_exact_current_context';
                    $after['state']=self::artifact_revision($published);
                    $after['source_revision']=$revision;
                    set_transient(self::cache_key($id),$after,self::CACHE_TTL);
                }
            } catch(\Throwable $e) {
                set_transient('mad4b_css_repair_cooldown_'.$id,1,180);
                error_log('MAD4B_ELEMENTOR_WIDGET_CSS_REPAIR_ERROR template='.$id.' class='.get_class($e));
            } finally {
                @flock($lock,LOCK_UN);
                @fclose($lock);
            }
        }
    }
}
add_action('elementor/element/before_parse_css',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'prepare_native_css_children'],-1000,2);
add_action('wp_enqueue_scripts',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'native_empty_design_sync_before'],8);
add_action('wp_enqueue_scripts',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'native_empty_design_sync_after'],12);
add_action('elementor/css-file/before_enqueue',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'verify_and_repair'],10,1);
add_action('added_post_meta',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'track_elementor_source'],10,4);
add_action('updated_post_meta',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'track_elementor_source'],10,4);
add_action('deleted_post_meta',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'track_elementor_source'],10,4);
add_action('admin_init',[MAD4B_Elementor_Widget_CSS_Integrity_V1::class,'maybe_admin_reconcile'],90);

// Follow the documents Elementor actually selected, including translated
// Theme Builder roots. Never preload every template assigned to a post type.
add_action('wp_print_styles',static function(){
 if(is_admin()||is_feed()||wp_doing_ajax()||!class_exists('Elementor\Core\Files\CSS\Post'))return;
 $pending=[];$seen=[];$accordion=false;$faqQueued=false;
 $roots=['header','footer','single','single-post','single-page','archive','error-404',
         'search-results','product','product-archive','single-product','archive-product'];
 foreach(wp_styles()->queue as $h){
  if(!preg_match('/^elementor-post-(\d+)$/',$h,$m))continue;
  $id=(int)$m[1];
  if(in_array(get_post_meta($id,'_elementor_template_type',true),$roots,true)||
     (is_singular()&&$id===(int)get_queried_object_id()))$pending[]=$id;
 }
 if(is_singular('tours-and-activities'))foreach($pending as $root){
  $asset=WP_PLUGIN_DIR.'/mad4b-commerce/legacy-mu-tree/shared-product-core/assets/presentation-pricing-basis-v1.css';
  $settings=get_post_meta($root,'_elementor_page_settings',true);
  $source=is_readable($asset)?trim((string)file_get_contents($asset)):'';
  if($source===''||!str_contains((string)($settings['custom_css']??''),$source))continue;
  $meta=get_post_meta($root,'_elementor_css',true);
  $compiled=(string)($meta['css']??'');
  if($compiled===''){
   $file=wp_get_upload_dir()['basedir'].'/elementor/css/post-'.(int)$root.'.css';
   if(is_readable($file))$compiled=(string)file_get_contents($file);
  }
  if(str_contains($compiled,'.mad4b-native-tier-choice')&&str_contains($compiled,'.shared-pricing-basis-select')&&
     str_contains($compiled,'.shared-stay-source-hotel')&&str_contains($compiled,'.shared-woo-tax-line'))
   wp_dequeue_style('shared-presentation-pricing-basis-v1');
 }
 for($index=0;isset($pending[$index]);$index++){
  $id=$pending[$index];
  if(isset($seen[$id]))continue;
  $seen[$id]=true;
  $queried=is_singular()&&$id===(int)get_queried_object_id();
  if(get_post_status($id)!=='publish'||(!$queried&&!in_array(get_post_type($id),['elementor_library','jet-engine'],true)))continue;
  $raw=get_post_meta($id,'_elementor_data',true);
  $nodes=is_array($raw)?$raw:json_decode((string)$raw,true);
  if(!is_array($nodes)||!$nodes)continue;
  if(!wp_style_is('elementor-post-'.$id,'enqueued')&&!wp_style_is('elementor-post-'.$id,'done'))
   \Elementor\Core\Files\CSS\Post::create($id)->enqueue();
  $json=is_string($raw)?$raw:wp_json_encode($nodes);
  $accordion=$accordion||str_contains($json,'nested-accordion');
  if(!$faqQueued&&str_contains($json,'[mad4b_taxonomy_faq_archive')){
   $faqQueued=true;
   foreach(['mad4b_taxonomy_faq_template_id','mad4b_taxonomy_faq_listing_id'] as $option){
    $faq=absint(get_option($option,0));
    if($faq)$pending[]=$faq;
   }
  }
  foreach(MAD4B_Elementor_Widget_CSS_Integrity_V1::document_references($nodes)['references'] as $ref)$pending[]=$ref['id'];
 }
 if(!$accordion)return;
 $handle='widget-nested-accordion';
 if(!wp_style_is($handle,'registered'))wp_register_style($handle,ELEMENTOR_ASSETS_URL.'css/widget-nested-accordion.min.css',[],ELEMENTOR_VERSION);
 wp_enqueue_style($handle);
},20);
}
