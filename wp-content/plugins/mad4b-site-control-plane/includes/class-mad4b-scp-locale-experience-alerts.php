<?php
/**
 * Browser-observed public locale experience gaps, read-only first-party provider.
 *
 * The observation is evidence, not an instruction to publish, modify WPML,
 * infer translations, launch an external scraper or bypass ContentJobs.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Locale_Experience_Alerts {
    const VERSION = '1.0.0';
    const OPTION = 'mad4b_locale_browser_observations_v1';
    const MAX_AGE = 21600;
    const CODES = array('asset_http_error','cross_locale_link','visible_term_parity','filter_visibility_drift','untranslated_ui_candidate');

    private static function site() {
        return class_exists('MAD4B_SCP_Site_Profile')
            ? (string) MAD4B_SCP_Site_Profile::site_uuid() : '';
    }
    private static function languages() {
        if (!has_filter('wpml_active_languages')) return array();
        $active=apply_filters('wpml_active_languages',null,array('skip_missing'=>0));
        if (!is_array($active)) return array();
        $result=array();
        foreach($active as $key=>$entry) {
            $lang=sanitize_key((string)($entry['language_code']??$key));
            if(preg_match('/^[a-z]{2}$/D',$lang))$result[$lang]=true;
        }
        return array_keys($result);
    }
    // Trust only the canonical site and explicitly configured WPML language domains.
    // Never derive authority from observed pages, request payloads or link targets.
    public static function browser_origin($url): string {
        if(!is_string($url)||strlen($url)>1200||strpos($url,'https://')!==0)return '';
        $u=wp_parse_url($url);
        if(!is_array($u)||($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port']))return '';
        $host=strtolower((string)($u['host']??''));
        if(!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)||strlen($host)>253||
            preg_match('/\.(?:local|localhost|internal)$/D',$host)||filter_var($host,FILTER_VALIDATE_IP)||preg_match('/^[0-9.]+$/D',$host))return '';
        return 'https://'.$host;
    }
    public static function trusted_browser_origins(): array {
        $origins=[];
        $home=self::browser_origin(home_url('/'));
        if($home!=='')$origins[]=$home;
        if(has_filter('wpml_object_id')!==false){
            $settings=get_option('icl_sitepress_settings',[]);
            if(is_array($settings)&&(int)($settings['language_negotiation_type']??0)===2){
                foreach((array)($settings['language_domains']??[]) as $domain){
                    if(!is_string($domain)||$domain==='')continue;
                    $candidate=strpos($domain,'://')===false?'https://'.$domain:$domain;
                    $parts=wp_parse_url($candidate);
                    if(!is_array($parts)||isset($parts['query'])||isset($parts['fragment'])||!in_array($parts['path']??'',['','/'],true))continue;
                    $origin=self::browser_origin($candidate);
                    if($origin!=='')$origins[]=$origin;
                }
            }
        }
        $origins=array_values(array_unique($origins));sort($origins,SORT_STRING);
        return $origins;
    }
    private static function local_url($url) {
        $origin=self::browser_origin($url);
        return $origin!==''&&in_array($origin,self::trusted_browser_origins(),true);
    }
    /** Resolve published URL in the post's own WPML language and slug. */
    public static function browser_public_post_permalink(int $post_id,?string $language=null):?string {
        if($post_id<=0||get_post_status($post_id)!=='publish')return null;
        $post_type=get_post_type($post_id);
        $type_object=get_post_type_object($post_type);
        if(!$type_object||empty($type_object->publicly_queryable))return null;
        if(class_exists('MAD4B_SCP_Content_Readiness_Alerts')&&
            MAD4B_SCP_Content_Readiness_Alerts::browser_is_definition_post_type($post_type))return null;
        $base=get_permalink($post_id);
        if(!is_string($base)||$base==='')return null;
        if(has_filter('wpml_object_id')===false)return $base;
        if(!is_string($language)||$language===''){
            $type=get_post_type($post_id);
            $language=apply_filters('wpml_element_language_code',null,
                ['element_id'=>$post_id,'element_type'=>'post_'.$type]);
            if(!is_string($language)||$language===''){
                $details=apply_filters('wpml_post_language_details',null,$post_id);
                $language=is_array($details)?($details['language_code']??null):null;
            }
        }
        if(!is_string($language)||$language==='')return $base;
        $localized=apply_filters('wpml_permalink',$base,$language,true);
        if(is_string($localized)&&$localized!==''&&strpos($localized,'?')===false){
            $slug=(string)get_post_field('post_name',$post_id);
            $path=wp_parse_url($localized,PHP_URL_PATH);
            $last=is_string($path)?basename(rtrim($path,'/')):'';
            if($slug!==''&&$last!==''&&rawurldecode($slug)!==rawurldecode($last)&&function_exists('get_sample_permalink')){
                $before=apply_filters('wpml_current_language',null);
                try {
                    if($before!==$language)do_action('wpml_switch_language',$language);
                    $sample=get_sample_permalink($post_id);
                }finally{
                    if($before!==$language)do_action('wpml_switch_language',$before);
                }
                if(is_array($sample)&&is_string($sample[0]??null)&&(strpos($sample[0],'%pagename%')!==false||strpos($sample[0],'%postname%')!==false)){
                    $candidate=str_replace(['%pagename%','%postname%'],$slug,$sample[0]);
                    $trimmed=rtrim($localized,'/');
                    $parent=substr($trimmed,0,strrpos($trimmed,'/')+1);
                    if(strpos($candidate,$parent)===0&&self::local_url($candidate)&&strpos($candidate,'?')===false)return $candidate;
                }
            }
            return $localized;
        }
        // Any registered public content type can require WPML language-context
        // permalink generation. Internal definitions were excluded above.
        $previous=apply_filters('wpml_current_language',null);
        if($previous===$language){
            $current=get_permalink($post_id);
            return is_string($current)&&$current!==''?$current:null;
        }
        try{
            do_action('wpml_switch_language',$language);
            $switched=get_permalink($post_id);
            return is_string($switched)&&$switched!==''?$switched:null;
        }finally{do_action('wpml_switch_language',$previous);}
    }
    private static function normalized($snapshot) {
        if(!is_array($snapshot)||($snapshot['contract']??'')!=='mad4b.locale-browser-observation.v1'||
           ($snapshot['site_uuid']??'')!==self::site() || !self::site())return null;
        $at=strtotime((string)($snapshot['captured_at']??''));
        if(!$at||$at>time()+300||$at<time()-self::MAX_AGE)return null;
        $default=(string)apply_filters('wpml_default_language',null);
        $active=self::languages();
        if(!$active || !in_array($default,$active,true) || count($active)>16)return null;
        $surfaces=(array)($snapshot['surfaces']??array());
        if(!$surfaces||count($surfaces)>4||
           array_values(array_unique($surfaces))!==$surfaces||
           array_diff($surfaces,array('home','archive','single')))return null;
        $screens=(array)($snapshot['screens']??array());
        if(count($screens)>128 || count($screens)!==count($active)*2*count($surfaces))
            return null;
        $observed=array();
        foreach($surfaces as $surface)foreach($active as $lang) {
            foreach(array('desktop','mobile') as $device) {
                $key=$surface.'|'.$lang.'|'.$device;
                $screen=$screens[$key]??null;
                if(!is_array($screen)||($screen['language']??'')!==$lang||
                   ($screen['device']??'')!==$device||
                   (int)($screen['status']??0)!==200||
                   !self::local_url($screen['url']??null) ||
                   !is_array($screen['sliders']??null) ||
                   !is_array($screen['cross_locale_urls']??null)||
                   !is_array($screen['asset_errors']??null)||
                   !is_array($screen['suspect_labels']??null)||
                   !is_array($screen['visible_filters']??null))return null;
                $sliders=array();
                foreach(array_slice($screen['sliders'],0,8) as $n){
                    if(!is_int($n)||$n<0||$n>2000)return null;
                    $sliders[]=$n;
                }
                $urls=array();$assets=array();$labels=array();
                foreach(array_slice($screen['cross_locale_urls'],0,12) as $url) {
                    if(!self::local_url($url))return null;
                    $urls[]=$url;
                }
                foreach(array_slice($screen['asset_errors'],0,12) as $x) {
                    if(!is_array($x)||!in_array((int)($x['status']??0),array(404,410),true)||
                       !self::local_url($x['url']??null))return null;
                    $assets[]=array('status'=>(int)$x['status'],'url'=>(string)$x['url']);
                }
                foreach(array_slice($screen['suspect_labels'],0,12) as $label) {
                    if(!is_string($label)||mb_strlen($label)>100||trim($label)==='')return null;
                    $labels[]=sanitize_text_field($label);
                }
                $filters=array();
                foreach(array_slice($screen['visible_filters'],0,16) as $filter) {
                    if(!is_string($filter)||!preg_match('/^[a-z][a-z0-9_-]{0,49}$/D',$filter))return null;
                    $filters[$filter]=true;
                }
                $observed[$key]=array(
                    'url'=>$screen['url'],'sliders'=>$sliders,
                    'cross_locale_urls'=>array_values(array_unique($urls)),
                    'asset_errors'=>$assets,'suspect_labels'=>array_values(array_unique($labels)),
                    'visible_filters'=>array_keys($filters)
                );
            }
        }
        return array('contract'=>self::VERSION,'site_uuid'=>self::site(),
            'captured_at'=>gmdate('c',$at),'source_language'=>$default,
            'languages'=>$active,'surfaces'=>$surfaces,'screens'=>$observed);
    }
    // General browser findings use a separate local evidence store. No WPML or site UUID dependency.
    const BROWSER_OPTION = 'mad4b_browser_experience_observations_v1';
    const DOCUMENT_OPTION = 'mad4b_browser_elementor_documents_v1';
    /** Advisory observation under the existing browser intake lock.
     * Latest snapshots are not proof of absence or a route-coverage receipt. */
    public static function store_document_observation(array $input):array {
        $result=['stored'=>false,'authorizing'=>false,'complete_route_scope'=>false];
        if(!current_user_can('manage_options'))return $result+['state'=>'permission_denied'];
        $o=$input['elementor_document_observation']??null;
        if(!is_array($o)||($o['contract']??null)!=='mad4b.elementor-dom-document-observation.v1')
            return $result+['state'=>'invalid'];
        $page=$o['page']??null;$device=$o['device']??null;$language=$o['language']??null;
        $at=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
        if(!self::local_url($page)||wp_parse_url($page,PHP_URL_QUERY)!==null||wp_parse_url($page,PHP_URL_FRAGMENT)!==null
            ||!is_string($device)||!preg_match('/^viewport-[1-9][0-9]{0,4}x[1-9][0-9]{0,4}$/D',$device)
            ||!is_string($language)||($language!==''&&!preg_match('/^[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8}){0,5}$/D',$language))
            ||$at===false||$at>time()+300||$at<time()-self::MAX_AGE
            ||!is_array($o['documents']??null)||!array_is_list($o['documents'])||count($o['documents'])>500
            ||!is_bool($o['truncated']??null)||!is_int($o['malformed_wrappers']??null)||$o['malformed_wrappers']<0)
            return $result+['state'=>'invalid'];
        $completion=false;
        foreach((array)($input['checks']??[]) as $check){
            if(!is_array($check)||($check['page']??null)!==$page||($check['device']??null)!==$device)
                return $result+['state'=>'scope_mismatch'];
            if(($check['channel']??null)==='observer'&&($check['kind']??null)==='page_probe_complete'&&($check['status']??null)==='passed')$completion=true;
        }
        if(!$completion)return $result+['state'=>'probe_incomplete'];
        $documents=[];$seen=[];
        foreach($o['documents'] as $doc){
            if(!is_array($doc)||!is_int($doc['id']??null)||$doc['id']<1||
                !is_string($doc['type']??null)||!preg_match('/^[a-zA-Z0-9_-]{0,80}$/D',$doc['type'])||
                !is_string($doc['post_type']??null)||!preg_match('/^[a-zA-Z0-9_-]{0,80}$/D',$doc['post_type'])||
                !is_int($doc['instances']??null)||$doc['instances']<1||
                !is_int($doc['visible_instances']??null)||$doc['visible_instances']<0||$doc['visible_instances']>$doc['instances'])
                return $result+['state'=>'invalid_document'];
            $key=wp_json_encode([$doc['id'],$doc['type'],$doc['post_type']]);
            if(isset($seen[$key]))return $result+['state'=>'duplicate_document'];
            $seen[$key]=true;
            $documents[]=array_intersect_key($doc,array_flip(['id','type','post_type','instances','visible_instances']));
        }
        $old=(array)get_option(self::DOCUMENT_OPTION,[]);$next=$old;
        $key=hash('sha256',wp_json_encode([$page,$device,$language]));
        if(isset($old[$key])&&($old[$key]['at']??0)>=$at)return $result+['state'=>'older_or_equal_snapshot'];
        foreach($next as $k=>$row)if(($row['at']??0)<time()-self::MAX_AGE)unset($next[$k]);
        $next[$key]=['page'=>$page,'device'=>$device,'observed_language'=>$language,'at'=>$at,
            'documents'=>$documents,'truncated'=>$o['truncated'],'malformed_wrappers'=>$o['malformed_wrappers'],
            'complete_route_scope'=>false,'absence_proven'=>false,'authorizing'=>false];
        if(strlen(serialize($next))>4194304)return $result+['state'=>'capacity'];
        update_option(self::DOCUMENT_OPTION,$next,false);
        if((array)get_option(self::DOCUMENT_OPTION,[])!==$next)return $result+['state'=>'readback_failed'];
        return array_merge($result,['stored'=>true,'state'=>'stored','document_count'=>count($documents)]);
    }
    /** Positive, recent DOM evidence only. Missing matches never prove absence. */
    public static function observed_document_pages(array $template_ids):array {
        if(!current_user_can('manage_options'))return [];
        $ids=[];
        foreach($template_ids as $id)if(is_int($id)&&$id>0)$ids[$id]=true;
        if(!$ids)return [];
        $now=time();$pages=[];
        foreach((array)get_option(self::DOCUMENT_OPTION,[]) as $row){
            if(!is_array($row)||!is_int($row['at']??null)||$row['at']<$now-self::MAX_AGE||$row['at']>$now+300)continue;
            $page=$row['page']??null;
            if(!self::local_url($page)||wp_parse_url($page,PHP_URL_QUERY)!==null||wp_parse_url($page,PHP_URL_FRAGMENT)!==null)continue;
            $matches=[];$visible=false;
            foreach((array)($row['documents']??[]) as $doc){
                if(!is_array($doc)||($doc['post_type']??null)!=='elementor_library'||!is_int($doc['id']??null)||!isset($ids[$doc['id']])||($doc['instances']??0)<1)continue;
                $matches[$doc['id']]=true;
                if(($doc['visible_instances']??0)>0)$visible=true;
            }
            if(!$matches)continue;
            if(!isset($pages[$page]))$pages[$page]=['page'=>$page,'visible'=>false,'at'=>0,'matches'=>[]];
            $pages[$page]['visible']=$pages[$page]['visible']||$visible;
            $pages[$page]['at']=max($pages[$page]['at'],$row['at']);
            $pages[$page]['matches']+=$matches;
        }
        $pages=array_values($pages);
        usort($pages,static fn($a,$b)=>($b['visible']<=>$a['visible'])?: (count($b['matches'])<=>count($a['matches']))?:($b['at']<=>$a['at'])?:strcmp($a['page'],$b['page']));
        return array_column($pages,'page');
    }
    private static function browser_key(array $row): string {
        return hash('sha256',wp_json_encode([$row['page'],$row['device'],$row['component'],$row['channel'],$row['kind']]));
    }
    public static function import_browser_observations($input) {
        if(!current_user_can('manage_options'))return new WP_Error('browser_observation_permission_denied');
        if(!is_array($input)||($input['contract']??'')!=='mad4b.browser-observation.v1'||!is_array($input['checks']??null)||count($input['checks'])>500)return new WP_Error('browser_observation_invalid');
        $at=strtotime((string)($input['captured_at']??''));
        if(!$at||$at>time()+300||$at<time()-self::MAX_AGE)return new WP_Error('browser_observation_stale');
        $old=(array)get_option(self::BROWSER_OPTION,[]);$next=$old;
        // Expired observations cannot prove resolution and must not exhaust
        // the bounded inventory. Commit pruning only with a valid packet.
        $cutoff=time()-self::MAX_AGE;
        foreach($next as $key=>$previous){
            if(is_array($previous)&&is_int($previous['at']??null)&&$previous['at']<$cutoff)unset($next[$key]);
        }
        foreach($input['checks'] as $row){
            if(!is_array($row)||!self::local_url($row['page']??null)||!in_array($row['status']??null,['failed','passed','unknown'],true))return new WP_Error('browser_observation_invalid');
            $page=wp_parse_url($row['page']);
            if(isset($page['query'])||isset($page['fragment']))return new WP_Error('browser_observation_page_not_canonical');
            $clean=['page'=>$row['page']];
            foreach(['device','component','channel','kind'] as $k){
                $v=$row[$k]??null;if(!is_string($v)||!preg_match('/^[a-zA-Z0-9_.:-]{1,100}$/D',$v))return new WP_Error('browser_observation_invalid');$clean[$k]=$v;
            }
            $key=self::browser_key($clean);$previous=$next[$key]??[];
            if(($previous['at']??0)>$at)continue;
            if($row['status']==='unknown')continue; // no absence proof
            if(($previous['at']??0)===$at && ($previous['status']??'')==='failed' && $row['status']==='passed')continue;
            $clean['status']=$row['status'];$clean['at']=$at;
            $clean['occurrences']=max(1,min(100000,(int)($row['occurrences']??1)));
            $next[$key]=$clean;
        }
        if(count($next)>3000)return new WP_Error('browser_observation_capacity');
        if($next!==$old)update_option(self::BROWSER_OPTION,$next,false);
        if((array)get_option(self::BROWSER_OPTION,[])!==$next)return new WP_Error('browser_observation_readback_failed');
        return ['status'=>'stored','checks'=>count($input['checks']),'readback_verified'=>true];
    }
    public static function browser_discover(): array {
        $issues=[];foreach((array)get_option(self::BROWSER_OPTION,[]) as $key=>$r){
            if(($r['status']??'')!=='failed'||($r['at']??0)<time()-self::MAX_AGE)continue;
            $code='bexp_'.substr($key,0,32);
            $kind=strtolower($r['kind']);
            $high=preg_match('/csp|contentsecurity|mixedcontent|pageerror|initialization|runtime_stalled|overlap|http5[0-9]{2}/',$kind);
            $low=preg_match('/deprecat|autocomplete|documentcookie/',$kind);
            $severity=$high?'high':($low?'low':'medium');
            $priority=$high?90:($low?45:70);
            $issues[]=['id'=>hash('sha256',get_current_blog_id().'|site|0|'.$code),'post_type'=>'site','object_id'=>0,'code'=>$code,'severity'=>$severity,'priority'=>$priority,'label'=>'Browser finding: '.$r['kind'],'source'=>'mad4b-browser-experience','source_evidence'=>['check_key'=>$key,'observation'=>$r,'remediation_auto_authorized'=>false]];
        }return ['complete'=>true,'issues'=>$issues];
    }
    public static function browser_can_resolve(array $issue): bool {
        $key=$issue['source_evidence']['check_key']??'';$old=$issue['source_evidence']['observation']['at']??0;
        $r=((array)get_option(self::BROWSER_OPTION,[]))[$key]??[];
        return ($r['status']??'')==='passed'&&($r['at']??0)>$old&&$r['at']>=time()-self::MAX_AGE;
    }
    public static function import_observations($input) {
        if(!current_user_can('manage_options')||
           !class_exists('MAD4B_SCP_Policy') || !MAD4B_SCP_Policy::can_mutate())
            return new WP_Error('locale_browser_observation_authority_required');
        $data=self::normalized($input);
        if(!$data)return new WP_Error('locale_browser_observation_invalid_or_stale');
        $data['sha256']=hash('sha256',wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        if(!update_option(self::OPTION,$data,false))
            return new WP_Error('locale_browser_observation_not_updated');
        $saved=get_option(self::OPTION,null);
        if($saved!==$data)return new WP_Error('locale_browser_observation_readback_failed');
        return array('contract'=>'mad4b.locale-browser-observation-import.v1',
                     'site_uuid'=>self::site(),'sha256'=>$data['sha256'],
                     'screens'=>count($data['screens']),'readback_verified'=>true);
    }
    public static function current() {
        $stored=get_option(self::OPTION,null);
        if(!is_array($stored)||!preg_match('/^[a-f0-9]{64}$/D',(string)($stored['sha256']??'')))return null;
        $sha=$stored['sha256'];unset($stored['sha256']);
        if(!hash_equals($sha,hash('sha256',wp_json_encode($stored,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))))
            return null;
        // Normalized format is immutable and never treated as arbitrary new commands.
        if(($stored['contract']??'')!==self::VERSION||
           ($stored['site_uuid']??'')!==self::site() ||
           strtotime((string)($stored['captured_at']??''))<time()-self::MAX_AGE)return null;
        $stored['sha256']=$sha;
        return $stored;
    }
    private static function issue($lang,$kind,$severity,$priority,$label,$evidence) {
        $code='lexp_'.$kind.'_'.$lang;
        $id=hash('sha256',get_current_blog_id().'|site|0|'.$code);
        return array('id'=>$id,'post_type'=>'site','object_id'=>0,'code'=>$code,
            'severity'=>$severity,'priority'=>$priority,'label'=>$label,
            'source'=>'mad4b-locale-experience','source_evidence'=>$evidence);
    }
    public static function discover() {
        $snapshot=self::current();
        if(!$snapshot){
            $stale=self::issue('all','browser_snapshot_stale','high',90,
                'Browser locale observation snapshot is missing or expired (monitoring blind spot)',
                array('fresh'=>false,'max_age_seconds'=>self::MAX_AGE,
                    'remediation_auto_authorized'=>false,
                    'remediation_job'=>'locale_browser_recheck',
                    'source'=>'browser_observation_stale_guard'));
            return array('complete'=>true,'fresh'=>false,'issues'=>array($stale));
        }
        $screens=$snapshot['screens'];$source=$snapshot['source_language'];
        $issues=array();
        foreach($snapshot['languages'] as $lang) {
            $findings=array();
            foreach($snapshot['surfaces'] as $surface)
            foreach(array('desktop','mobile') as $device) {
                $cur=$screens[$surface.'|'.$lang.'|'.$device]??null;
                $base=$screens[$surface.'|'.$source.'|'.$device]??null;
                if(!$cur||!$base)continue;
                $common=array('language'=>$lang,'surface'=>$surface,'device'=>$device,'page_url'=>$cur['url'],
                    'snapshot_sha256'=>$snapshot['sha256'],
                    'observed_at'=>$snapshot['captured_at']);
                if($cur['asset_errors']){
                    $e=$common;$e['assets']=array_slice($cur['asset_errors'],0,5);
                    $findings['asset_http_error'][]=$e;
                }
                if($cur['cross_locale_urls']){
                    $e=$common;$e['links']=array_slice($cur['cross_locale_urls'],0,5);
                    $findings['cross_locale_link'][]=$e;
                }
                if($cur['suspect_labels']){
                    $e=$common;$e['labels']=array_slice($cur['suspect_labels'],0,5);
                    $findings['untranslated_ui_candidate'][]=$e;
                }
                // Counts are an investigation candidate, NOT a claim of missing
                // WPML translations. Owner must verify is_public/is_featured
                // and archive query eligibility before remediation.
                $a=(int)($base['sliders'][0]??0);$b=(int)($cur['sliders'][0]??0);
                if($lang!==$source && $surface==='home' && $a>=3 && $b<$a){
                    $e=$common;$e['source_visible_count']=$a;$e['locale_visible_count']=$b;
                    $e['diagnosis_required']='WPML term mapping, is_public, is_featured and actual native query';
                    $findings['visible_term_parity'][]=$e;
                }
                $missing=array_values(array_diff($base['visible_filters'],$cur['visible_filters']));
                $extra=array_values(array_diff($cur['visible_filters'],$base['visible_filters']));
                if($lang!==$source && $surface==='archive' && ($missing||$extra)){
                    $e=$common;$e['missing_filter_families']=array_slice($missing,0,12);
                    $e['extra_filter_families']=array_slice($extra,0,12);
                    $findings['filter_visibility_drift'][]=$e;
                }
            }
            $policy=array(
              'asset_http_error'=>array('high',94,'Published localized page requests missing 404/410 media'),
              'cross_locale_link'=>array('high',91,'Published listing links navigate into another language'),
              'filter_visibility_drift'=>array('high',88,'Visible native archive filters differ from default language'),
              'untranslated_ui_candidate'=>array('medium',82,'Visible interface label needs locale-owner translation review'),
              'visible_term_parity'=>array('medium',78,'Published destination slider has fewer visible terms than source; eligibility unverified')
            );
            foreach($findings as $kind=>$proofs) {
                $meta=$policy[$kind];
                $issues[]=self::issue($lang,$kind,$meta[0],$meta[1],
                    $meta[2].' ('.$lang.')',array('observations'=>$proofs,
                        'remediation_auto_authorized'=>false,
                        'source'=>'browser_observation_not_wpml_approval'));
            }
        }
        return array('complete'=>true,'fresh'=>true,'issues'=>$issues,
                     'evidence_sha256'=>$snapshot['sha256']);
    }

    /**
     * Audit WPML translation mode for structural destination term fields.
     * Expected mode is '1' (Copy) so structural flags never diverge across languages.
     */
    public static function audit_wpml_structural_term_fields(array $required_fields = array('is_featured', 'destination_type', 'destination_public_status')): array {
        $settings = function_exists('get_option') ? get_option('icl_sitepress_settings', array()) : array();
        if (!is_array($settings)) {
            $settings = array();
        }
        $tm = (isset($settings['translation-management']) && is_array($settings['translation-management']))
            ? $settings['translation-management']
            : array();
        $map = (isset($tm['custom_term_fields_translation']) && is_array($tm['custom_term_fields_translation']))
            ? $tm['custom_term_fields_translation']
            : array();

        $fields = array();
        $drifted = array();
        foreach ($required_fields as $field) {
            $key = (string) $field;
            if ($key === '') {
                continue;
            }
            $val = array_key_exists($key, $map) ? (string) $map[$key] : null;
            $fields[$key] = $val;
            if ($val !== '1') {
                $drifted[] = $key;
            }
        }

        $issues = array();
        if (!empty($drifted)) {
            $issues[] = self::issue(
                'global',
                'wpml_structural_term_field_drift',
                'high',
                92,
                'WPML structural term fields are not set to Copy (1): ' . implode(', ', $drifted),
                array(
                    'fields' => $fields,
                    'drifted_fields' => $drifted,
                    'expected_mode' => '1',
                    'remediation_auto_authorized' => true,
                    'remediation_method' => 'reconcile_wpml_structural_term_fields',
                )
            );
        }

        return array(
            'ok' => empty($drifted),
            'expected_mode' => '1',
            'fields' => $fields,
            'drifted_fields' => $drifted,
            'issues' => $issues,
        );
    }

    /**
     * Safe idempotent dry-run/apply reconciler ensuring structural destination term fields
     * are set to WPML Copy mode ('1') in icl_sitepress_settings.
     */
    public static function reconcile_wpml_structural_term_fields(bool $apply = false, array $required_fields = array('is_featured', 'destination_type', 'destination_public_status')): array {
        $before_audit = self::audit_wpml_structural_term_fields($required_fields);
        $before = $before_audit['fields'];
        $drifted = $before_audit['drifted_fields'];
        $changed = array();

        if ($apply && !empty($drifted) && function_exists('get_option') && function_exists('update_option')) {
            $settings = get_option('icl_sitepress_settings', array());
            if (!is_array($settings)) {
                $settings = array();
            }
            if (!isset($settings['translation-management']) || !is_array($settings['translation-management'])) {
                $settings['translation-management'] = array();
            }
            if (!isset($settings['translation-management']['custom_term_fields_translation']) || !is_array($settings['translation-management']['custom_term_fields_translation'])) {
                $settings['translation-management']['custom_term_fields_translation'] = array();
            }
            foreach ($drifted as $field) {
                $settings['translation-management']['custom_term_fields_translation'][$field] = 1;
                $changed[] = $field;
            }
            update_option('icl_sitepress_settings', $settings);
        }

        $after_audit = self::audit_wpml_structural_term_fields($required_fields);
        return array(
            'ok' => $apply ? $after_audit['ok'] : true,
            'apply' => $apply,
            'before' => $before,
            'after' => $after_audit['fields'],
            'drifted_before' => $drifted,
            'drifted_after' => $after_audit['drifted_fields'],
            'changed' => $changed,
        );
    }
}
