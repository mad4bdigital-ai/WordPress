<?php
defined('ABSPATH') || exit;
final class MAD4B_SCP_Grid_Policy {
    const KEY='mad4b_scp_grid_rules_v1';
    public static function scan():array {
        global $wpdb;
        $cursor=0;$seen=[];$rows=[];$types=[];$links=[];$empty=0;$bad=0;$collisions=[];
        $walk=function($nodes,$doc,$context='')use(&$walk,&$rows,&$types,&$links,&$collisions){
            foreach($nodes as $n){
                if(!is_array($n))continue;
                $s=(array)($n['settings']??[]);$type=$n['widgetType']??'';
                if($type)$types[$type]=($types[$type]??0)+1;
                $path=trim($context.' '.(string)($s['_css_classes']??'').' '.(string)($s['css_classes']??''));
                foreach((array)($s['toggles']??[]) as $toggle)if(!empty($toggle['item_template_id']))$links[$doc][(int)$toggle['item_template_id']]=1;
                foreach(['template_id','templateID','listing_id','lisitng_id','jet_template_id'] as $slot){
                    if(is_numeric($s[$slot]??null)&&$s[$slot]>0)$links[$doc][(int)$s[$slot]]=1;
                }
                if($type==='jet-listing-grid'){
                    $id=(string)($n['id']??'');$key=$doc.':'.$id;
                    if(isset($rows[$key])||!preg_match('/^[a-zA-Z0-9_-]+$/D',$id))$collisions[$key]=true;
                    $role=preg_match('/navigation-editor-grid|mega-menu|nav-menu/i',$path)?'navigation':(preg_match('/tour-place-|tour-journey-|highlights/i',$path)?'interactive':'standard');
                    $rows[$key]=['doc'=>$doc,'id'=>$id,'listing'=>absint($s['lisitng_id']??$s['listing_id']??0),'query'=>absint($s['custom_query_id']??0),'role'=>$role,'native'=>filter_var($s['lazy_load']??false,FILTER_VALIDATE_BOOLEAN),'classes'=>substr($path,0,140)];
                }
                if(!empty($n['elements']))$walk($n['elements'],$doc,$path);
            }
        };
        do {
            $batch=$wpdb->get_results($wpdb->prepare("SELECT m.meta_id,m.post_id,m.meta_value,p.post_title,p.post_type,p.post_status FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='_elementor_data' AND p.post_type<>'revision' AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_id>%d ORDER BY m.meta_id LIMIT 60",$cursor));
            if($wpdb->last_error)throw new RuntimeException('Elementor inventory query failed');
            foreach($batch as $item){
                $cursor=(int)$item->meta_id;$doc=(int)$item->post_id;
                $seen[$doc]=[$item->post_title,$item->post_type,$item->post_status];
                if(trim($item->meta_value)===''){$empty++;continue;}
                $tree=json_decode($item->meta_value,true);
                if(!is_array($tree)){$bad++;continue;}
                if(!$tree)$empty++;
                $walk($tree,$doc);
            }
        }while($batch);
        foreach($collisions as $key=>$_)$rows[$key]['role']='ambiguous';
        arsort($types);
        return ['documents'=>count($seen),'empty'=>$empty,'invalid'=>$bad,'widget_count'=>array_sum($types),'types'=>$types,'references'=>array_sum(array_map('count',$links)),'links'=>$links,'grids'=>count($rows),'roles'=>array_count_values(array_column($rows,'role')),'duplicates'=>count($collisions),'rows'=>$rows,'docs'=>$seen];
    }

    private static array $stack=[];
    private const MODES=['auto'=>'Automatic','ssr'=>'Render immediately','native'=>'JetEngine + existing guards','defer'=>'Defer if eligible'];
    private const STYLES=['inherit'=>'Site default','calm'=>'Quiet','off'=>'Native indicator','accordion'=>'Accordion rows','price'=>'Price & occupancy','list'=>'Icon list','choice'=>'Compact choice','text'=>'Text','card'=>'Photo cards'];
    private static function signature(array $r):string {
        return implode(':',[$r['doc'],$r['id'],$r['listing'],$r['query'],$r['role']]);
    }
    public static function enter($widget):void {
        if($widget->get_name()!=='jet-listing-grid')return;
        $manager=\Elementor\Plugin::$instance->documents??null;
        $document=$manager?$manager->get_current():null;
        $doc=$document?(int)$document->get_main_id():0;
        $id=$widget->get_id();
        $key=$doc.':'.$id;
        $rule=get_option(self::KEY,[])[$key]??null;
        if($rule && in_array($key,get_option('mad4b_scp_grid_inventory_v1',[])['stale']??[],true))$rule=null;
        $settings=(array)$widget->get_data('settings');
        $listing=absint($settings['lisitng_id']??$settings['listing_id']??0);
        $query=absint($settings['custom_query_id']??0);
        if(!$doc || !$listing || !is_array($rule) || ($rule['listing']??0)!==$listing || ($rule['query']??-1)!==$query)$rule=null;
        self::$stack[]=['object'=>spl_object_id($widget),'key'=>$key,'rule'=>$rule,'listing'=>$listing];
        if(is_callable(['MAD4B_Page_Dependency_Cache','depend']))MAD4B_Page_Dependency_Cache::depend('grid:'.$key);
        if($rule && in_array($rule['style'],['calm','off'],true))$widget->add_render_attribute('_wrapper','data-mad4b-loader',$rule['style']);
    }
    public static function leave($widget):void {
        if($widget->get_name()!=='jet-listing-grid')return;
        $frame=array_pop(self::$stack);
        if(($frame['object']??0)!==spl_object_id($widget))self::$stack=[];
    }
    public static function decide($prior,$settings):?bool {
        if(!is_array($settings)||!self::$stack)return null;
        $frame=end(self::$stack);$rule=$frame['rule'];
        if(!$rule || absint($settings['lisitng_id']??$settings['listing_id']??0)!==$frame['listing'])return null;
        $mode=$rule['mode'];
        if($mode==='ssr')return false;
        if($mode==='native')return (bool)$prior && filter_var($settings['lazy_load']??false,FILTER_VALIDATE_BOOLEAN);
        if($mode!=='defer')return null;
        if($rule['query']!==absint($settings['custom_query_id']??0))return false;
        if($rule['role']!=='standard'||is_user_logged_in()||!empty($settings['is_archive_template']) && filter_var($settings['is_archive_template'],FILTER_VALIDATE_BOOLEAN))return false;
        if(class_exists('MAD4B_Company_Adaptive_Listing_Policy_V1') && MAD4B_Company_Adaptive_Listing_Policy_V1::parent_context())return false;
        if(defined('MAD4B_Company_Adaptive_Controls::LISTING_META') && get_post_meta($frame['listing'],MAD4B_Company_Adaptive_Controls::LISTING_META,true)==='native')return false;
        // Explicit delay never overrides a failed provider delivery check.
        return (bool)$prior;
    }
    public static function style(int $id):string {
        $frame=end(self::$stack);
        return $frame && $frame['listing']===$id?($frame['rule']['style']??'inherit'):'inherit';
    }
    public static function styles():void {
        if(!get_option(self::KEY,[]))return;
        echo '<style id="mad4b-grid-overrides">[data-mad4b-loader] > .elementor-widget-container > .jet-listing-grid--lazy-load::before,[data-mad4b-loader] > .jet-listing-grid--lazy-load::before{animation:none!important;background:none!important;mask:none!important}[data-mad4b-loader="calm"] > .elementor-widget-container > .jet-listing-grid--lazy-load::before,[data-mad4b-loader="calm"] > .jet-listing-grid--lazy-load::before{border:1px solid currentColor;opacity:.18}[data-mad4b-loader="off"] > .elementor-widget-container > .jet-listing-grid--lazy-load::before,[data-mad4b-loader="off"] > .jet-listing-grid--lazy-load::before{content:none!important}</style>';
    }
    public static function summary(?array $scan=null):array {
        $x=$scan??self::scan();$rules=get_option(self::KEY,[]);$stale=[];
        foreach($rules as $k=>$rule)if(!isset($x['rows'][$k])||self::signature($x['rows'][$k])!==($rule['sig']??''))$stale[]=$k;
        return array_intersect_key($x,array_flip(['documents','widget_count','empty','invalid','references','grids','roles','duplicates']))+['overrides'=>count($rules),'stale'=>$stale,'at'=>gmdate('c')];
    }
    public static function audit():void {
        $summary=self::summary();
        $before=get_option('mad4b_scp_grid_inventory_v1',[])['stale']??[];
        update_option('mad4b_scp_grid_inventory_v1',$summary,false);
        $changed=array_merge(array_diff($summary['stale'],$before),array_diff($before,$summary['stale']));
        if($changed)self::invalidate(array_fill_keys($changed,true),[]);
        do_action('mad4b/scp/grid_inventory',$summary);
    }
    public static function invalidate($old,$new):void {
        if(!is_callable(['MAD4B_Page_Dependency_Cache','invalidate']))return;
        $deps=[];
        foreach(array_unique(array_merge(array_keys((array)$old),array_keys((array)$new))) as $key){
            if(($old[$key]??null)===($new[$key]??null))continue;
            $deps[]='grid:'.$key;
            $doc=absint(explode(':',$key)[0]);
            $deps[]='template:'.$doc;$deps[]='post:'.$doc;$deps[]='listing:'.$doc;
        }
        if($deps){
            $result=MAD4B_Page_Dependency_Cache::invalidate(array_unique($deps),'widget_grid_rule');
            if(empty($result['affected']))$result=MAD4B_Page_Dependency_Cache::invalidate(['presentation:lazy_grids'],'widget_grid_initial');
            do_action('mad4b_grid_cache_refresh_result',$result,$deps);
        }
    }
    public static function save():void {
        if(!MAD4B_SCP_Perf_Parity_Audit::can_manage())wp_die('Forbidden','',['response'=>403]);
        check_admin_referer('mad4b_grid_save');
        $key=sanitize_text_field(wp_unslash($_POST['grid_key']??''));
        $mode=sanitize_key($_POST['delivery']??'');$style=sanitize_key($_POST['loader']??'');
        $x=self::scan();$row=$x['rows'][$key]??null;
        $rules=get_option(self::KEY,[]);
        if(!isset(self::MODES[$mode],self::STYLES[$style])||!hash_equals(md5(serialize($rules)),(string)($_POST['revision']??'')))wp_die('Invalid or outdated selection. Reload the page.');
        if($mode==='auto'&&$style==='inherit')unset($rules[$key]);
        else{
            if(!$row||$row['role']==='ambiguous'||!hash_equals(self::signature($row),(string)($_POST['signature']??'')))wp_die('Widget changed. Refresh inventory.');
            if($row['role']!=='standard'&&$mode==='defer')wp_die('This widget requires its interactive context.');
            $rules[$key]=['mode'=>$mode,'style'=>$style,'listing'=>$row['listing'],'query'=>$row['query'],'role'=>$row['role'],'sig'=>self::signature($row)];
        }
        update_option(self::KEY,$rules,false);
        update_option('mad4b_scp_grid_inventory_v1',self::summary($x),false);
        wp_safe_redirect(add_query_arg(['page'=>'mad4b-grid-policy','saved'=>1,'q'=>$key],admin_url('options-general.php')));exit;
    }
    public static function page():void {
        if(!MAD4B_SCP_Perf_Parity_Audit::can_manage())return;
        $x=self::scan();$rules=get_option(self::KEY,[]);$sum=self::summary($x);
        $q=sanitize_text_field(wp_unslash($_GET['q']??''));
        echo '<div class="wrap"><h1>MAD4B · Listing grids</h1>';
        if(isset($_GET['saved']))echo '<div class="notice notice-success"><p>Selection saved.</p></div>';
        echo '<p>'.esc_html($x['documents'].' documents · '.$x['grids'].' grids · '.count($rules).' overrides · '.count($sum['stale']).' changed or missing').'</p>';
        echo '<p>Automatic uses site rules. Immediate rendering keeps content in the page. Native follows the provider. Deferred delivery requires provider approval. Navigation and interactive groups keep their SSR safeguards.</p>';
        echo '<form method="get"><input type="hidden" name="page" value="mad4b-grid-policy"><input type="search" name="q" class="regular-text" value="'.esc_attr($q).'" placeholder="Document, widget, role, listing, query"><button class="button">Search</button> <a href="'.esc_url(admin_url('options-general.php?page=mad4b-grid-policy')).'">All grids</a></form>';
        $shapes=get_option('mad4b_grid_shapes_v1',[]);
        $matches=[];
        foreach($x['rows'] as $key=>$r){
            $label=implode(' · ',$x['docs'][$r['doc']]);
            if($q===''||stripos($key.' '.$label.' '.$r['role'].' '.$r['listing'].' '.$r['query'].' '.$r['classes'],$q)!==false)$matches[$key]=$r;
        }
        foreach(array_diff_key($rules,$x['rows']) as $k=>$v)if(!$q||str_contains($k,$q))$matches[$k]=['doc'=>0,'role'=>'missing','listing'=>0,'query'=>0,'id'=>''];
        $page=max(1,absint($_GET['paged']??1));
        echo '<p>'.esc_html(count($matches).' matches').'</p><table class="widefat striped"><thead><tr><th>Document / Widget</th><th>Listing / Query</th><th>Context</th><th>Delivery / Loader</th></tr></thead><tbody>';
        foreach(array_slice($matches,($page-1)*25,25,true) as $key=>$r){
            $rule=$rules[$key]??[];$doc=$x['docs'][$r['doc']]??['Removed'];
            echo '<tr><td>'.esc_html(implode(' · ',$doc)).'<br><code>'.esc_html($key).'</code></td><td>'.esc_html($r['listing'].' / '.$r['query']).'</td><td>'.esc_html($r['role'].' · '.($shapes[$r['listing']]['shape']??'text').(in_array($key,$sum['stale'],true)?' · review':'')).'</td><td><form action="'.esc_url(admin_url('admin-post.php')).'" method="post">';
            wp_nonce_field('mad4b_grid_save');
            foreach(['action'=>'mad4b_grid_save','grid_key'=>$key,'signature'=>self::signature($r),'revision'=>md5(serialize($rules))] as $name=>$value)echo '<input type="hidden" name="'.esc_attr($name).'" value="'.esc_attr($value).'">';
            foreach(['delivery'=>[self::MODES,$rule['mode']??'auto'],'loader'=>[self::STYLES,$rule['style']??'inherit']] as $field=>[$opts,$current]){
                echo '<select aria-label="'.esc_attr($field.' '.$key).'" name="'.esc_attr($field).'">';
                foreach($opts as $value=>$title)if($value!=='defer'||$r['role']==='standard')echo '<option value="'.esc_attr($value).'"'.selected($current,$value,false).'>'.esc_html($title).'</option>';
                echo '</select> ';
            }
            echo '<button class="button">Save</button></form></td></tr>';
        }
        echo '</tbody></table><p>'.wp_kses_post(paginate_links(['total'=>(int)ceil(count($matches)/25),'current'=>$page,'base'=>str_replace('999999999','%#%',add_query_arg('paged',999999999))])?:'').'</p></div>';
    }
    public static function boot():void {
        add_action('admin_menu',static function(){add_options_page('MAD4B Listing grids','MAD4B Listing grids','manage_options','mad4b-grid-policy',[self::class,'page']);});
        add_action('admin_post_mad4b_grid_save',[self::class,'save']);
        add_action('elementor/frontend/widget/before_render',[self::class,'enter'],1);
        add_action('elementor/frontend/widget/after_render',[self::class,'leave'],PHP_INT_MAX);

        add_action('delete_option_'.self::KEY,static function(){self::invalidate(get_option(self::KEY,[]),[]);});
        add_action('mad4b_scp_perf_parity_audit_cron',[self::class,'audit'],20);
        add_action('update_option_'.self::KEY,[self::class,'invalidate'],10,2);
        add_action('add_option_'.self::KEY,static function($name,$value){self::invalidate([],$value);},10,2);
    }
}
MAD4B_SCP_Grid_Policy::boot();
