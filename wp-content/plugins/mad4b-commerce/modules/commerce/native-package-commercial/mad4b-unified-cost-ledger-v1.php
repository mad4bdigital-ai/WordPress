<?php
defined('ABSPATH')||exit;
final class MAD4B_Unified_Cost_Ledger_V1 {
    public const VERSION='1.1.0';
    public const SCHEMA_VERSION='1';
    public const SCHEMA_OPTION='mad4b_unified_cost_ledger_schema_v1';
    public const CHANNELS_OPTION='mad4b_cost_channel_mappings_v1';
    public const MODE_OPTION='mad4b_unified_cost_ledger_mode_v1';
    public const PAGE_SLUG='mad4b-unified-cost-sheet';
    public const REST_NS='mad4b-pricing/v1';
    public const TABLE_SUFFIX='mad4b_unified_cost_ledger';

    public static function init():void{
        add_action('admin_menu',[self::class,'register_admin_menu'],872);
        add_action('rest_api_init',[self::class,'register_rest_routes']);
        add_action('mad4b/unified-cost-ledger/import-record',[self::class,'hook_import_record'],10,3);
    }
    public static function table_name():string{global $wpdb;return $wpdb->prefix.self::TABLE_SUFFIX;}
    public static function manageable():bool{return current_user_can('manage_options');}
    public static function management_mode():string{
        $m=(string)get_option(self::MODE_OPTION,'hybrid');
        return in_array($m,['internal_sheet','external_only','hybrid'],true)?$m:'hybrid';
    }
    public static function ensure_table():void{
        global $wpdb;$t=self::table_name();
        if(get_option(self::SCHEMA_OPTION)===self::SCHEMA_VERSION && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t)return;
        $c=$wpdb->get_charset_collate();
        $sql="CREATE TABLE {$t} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            registry_key VARCHAR(128) NOT NULL,
            entity_kind VARCHAR(16) NOT NULL DEFAULT 'post_type',
            entity_slug VARCHAR(64) NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            wpml_trid BIGINT UNSIGNED NOT NULL DEFAULT 0,
            entity_title VARCHAR(255) NOT NULL DEFAULT '',
            amount_field VARCHAR(96) NOT NULL,
            cost_amount DECIMAL(14,4) NULL DEFAULT NULL,
            currency VARCHAR(8) NOT NULL DEFAULT 'USD',
            currency_field VARCHAR(96) NOT NULL DEFAULT '',
            basis VARCHAR(32) NOT NULL DEFAULT 'per_person',
            basis_field VARCHAR(96) NOT NULL DEFAULT '',
            source_provider VARCHAR(64) NOT NULL DEFAULT '',
            profit_override_mode VARCHAR(32) NOT NULL DEFAULT '',
            profit_override_percent DECIMAL(8,4) NULL DEFAULT NULL,
            sync_state VARCHAR(24) NOT NULL DEFAULT 'seeded',
            synced_langs VARCHAR(191) NOT NULL DEFAULT '',
            notes TEXT NULL,
            updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_seeded_at DATETIME NULL DEFAULT NULL,
            last_pushed_at DATETIME NULL DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_entity_field (entity_kind,entity_slug,entity_id,amount_field),
            KEY idx_slug_state (entity_slug,sync_state),
            KEY idx_trid (wpml_trid)
        ) {$c};";
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        update_option(self::SCHEMA_OPTION,self::SCHEMA_VERSION,false);
    }
    public static function registry_entries():array{$r=get_option('mad4b_cost_source_registry_v1',[]);return is_array($r)?$r:[];}
    public static function providers():array{
        $out=[
            ''=>'Generic reference',
            'unified_cost_ledger'=>'Unified Cost Ledger — internal pricing table',
            'native_cct'=>'Native JetEngine CCT — internal cost table',
            'company_hotel_sheet'=>'Company hotel sheet — verified cost value only',
            'company_tour_sheet'=>'Company tour sheet — dynamic cost + markup',
            'company_transport_sheet'=>'Company transport sheet — dynamic cost + markup',
            'google_sheets_sync'=>'Google Sheets cost sync — reference metadata',
            'rest_api_dynamic'=>'External REST API — dynamic field mapping',
            'wp_all_import_addon'=>'WP All Import addon — mapped cost feed',
        ];
        if(class_exists('MAD4B_Cost_Source_Registry_V1',false)&&method_exists('MAD4B_Cost_Source_Registry_V1','providers')){
            foreach((array)MAD4B_Cost_Source_Registry_V1::providers() as $k=>$v){$out[$k]=$v;}
        }
        return $out;
    }
    public static function active_languages():array{
        $l=apply_filters('wpml_active_languages',null,[]);
        return (is_array($l)&&$l)?array_values(array_map('strval',array_keys($l))):[substr(get_locale(),0,2)?:'en'];
    }
    public static function default_language():string{
        $d=apply_filters('wpml_default_language',null);
        return (is_string($d)&&$d!=='')?$d:(substr(get_locale(),0,2)?:'en');
    }
    public static function resolve_translations(string $kind,string $slug,int $eid):array{
        $et=($kind==='taxonomy'?'tax_':'post_').$slug;
        $trid=(int)apply_filters('wpml_element_trid',null,$eid,$et);
        $map=[];
        if($trid>0){
            $ts=apply_filters('wpml_get_element_translations',null,$trid,$et);
            if(is_array($ts)){
                foreach($ts as $lg=>$o){
                    $tid=is_object($o)?(int)($o->element_id??0):(is_array($o)?(int)($o['element_id']??0):0);
                    if($tid>0)$map[sanitize_key((string)$lg)]=$tid;
                }
            }
        }
        if(!$map)$map[self::default_language()]=$eid;
        ksort($map);
        return ['trid'=>$trid,'translations'=>$map];
    }
    private static function meta_get(string $k,int $id,string $f){return $f===''?'':($k==='taxonomy'?get_term_meta($id,$f,true):get_post_meta($id,$f,true));}
    private static function meta_update(string $k,int $id,string $f,$v):void{if($f==='')return;$k==='taxonomy'?update_term_meta($id,$f,$v):update_post_meta($id,$f,$v);}
    private static function dec($r):?string{if($r===null||$r==='')return null;$c=str_replace([',',' '],'',(string)$r);return is_numeric($c)?number_format((float)$c,4,'.',''):null;}
    private static function cur(string $r,string $fb='USD'):string{$c=strtoupper(preg_replace('/[^A-Za-z]/','',$r));return strlen($c)===3?$c:$fb;}
    public static function extract_path($d,string $p){
        if($p==='')return null;$cur=$d;
        foreach(explode('.',$p) as $s){
            if(is_array($cur)&&array_key_exists($s,$cur))$cur=$cur[$s];
            elseif(is_object($cur)&&isset($cur->$s))$cur=$cur->$s;
            else return null;
        }
        return $cur;
    }
    public static function seed_from_live_meta(string $filter_slug='',bool $overwrite_dirty=false):array{
        global $wpdb;self::ensure_table();
        $t=self::table_name();$def_l=self::default_language();$now=current_time('mysql',true);
        $ins=0;$upd=0;$sk=0;$sources=[];
        foreach(self::registry_entries() as $rk=>$cfg){
            if(!is_array($cfg))continue;
            $kind=(string)($cfg['kind']??'post_type');$slug=(string)($cfg['slug']??'');
            $af=(string)($cfg['amount_field']??'');if($slug===''||$af==='')continue;
            if($filter_slug!==''&&$filter_slug!==$slug)continue;
            $cf=(string)($cfg['currency_field']??'');$bf=(string)($cfg['basis_field']??'');
            $dc=self::cur((string)($cfg['currency']??'USD'));$db=sanitize_key((string)($cfg['basis']??'per_person'))?:'per_person';
            $dp=sanitize_key((string)($cfg['source_provider']??''));
            $mf=(string)($cfg['profit_override_mode_field']??'');$pf=(string)($cfg['profit_override_percent_field']??'');
            $items=[];
            if($kind==='taxonomy'){
                if(!taxonomy_exists($slug))continue;
                $ts=get_terms(['taxonomy'=>$slug,'hide_empty'=>false,'suppress_filters'=>false]);
                if(is_array($ts))foreach($ts as $tm)$items[]=['id'=>(int)$tm->term_id,'title'=>(string)$tm->name];
            }else{
                if(!post_type_exists($slug))continue;
                foreach(get_posts(['post_type'=>$slug,'post_status'=>['publish','draft','pending','private'],'posts_per_page'=>-1,'suppress_filters'=>false,'orderby'=>'ID','order'=>'ASC']) as $ps)$items[]=['id'=>(int)$ps->ID,'title'=>(string)$ps->post_title];
            }
            $seen=[];$cnt=0;
            foreach($items as $it){
                $eid=$it['id'];$tr=self::resolve_translations($kind,$slug,$eid);$trid=$tr['trid'];
                if($trid>0){if(isset($seen[$trid]))continue;$seen[$trid]=1;if(isset($tr['translations'][$def_l]))$eid=(int)$tr['translations'][$def_l];}
                $title=$kind==='taxonomy'?(($tm=get_term($eid,$slug))&&!is_wp_error($tm)?(string)$tm->name:$it['title']):(($ps=get_post($eid))?(string)$ps->post_title:$it['title']);
                $spm=sanitize_key((string)self::meta_get($kind,$eid,'_mad4b_unified_cost_source_provider'));
                $data=[
                    'registry_key'=>$rk,'wpml_trid'=>$trid,'entity_title'=>$title,
                    'cost_amount'=>self::dec(self::meta_get($kind,$eid,$af)),
                    'currency'=>self::cur((string)self::meta_get($kind,$eid,$cf),$dc),
                    'currency_field'=>$cf,
                    'basis'=>sanitize_key((string)self::meta_get($kind,$eid,$bf))?:$db,
                    'basis_field'=>$bf,
                    'source_provider'=>$spm!==''?$spm:$dp,
                    'profit_override_mode'=>$mf!==''?sanitize_key((string)self::meta_get($kind,$eid,$mf)):'',
                    'profit_override_percent'=>$pf!==''?self::dec(self::meta_get($kind,$eid,$pf)):null,
                    'synced_langs'=>implode(',',array_keys($tr['translations'])),
                    'last_seeded_at'=>$now,
                ];
                $ex=$wpdb->get_row($wpdb->prepare("SELECT id,sync_state FROM {$t} WHERE entity_kind=%s AND entity_slug=%s AND entity_id=%d AND amount_field=%s",$kind,$slug,$eid,$af),ARRAY_A);
                if($ex){
                    if(!$overwrite_dirty&&$ex['sync_state']==='dirty'){$sk++;continue;}
                    $wpdb->update($t,$data,['id'=>(int)$ex['id']]);$upd++;
                }else{
                    $wpdb->insert($t,array_merge($data,['entity_kind'=>$kind,'entity_slug'=>$slug,'entity_id'=>$eid,'amount_field'=>$af,'sync_state'=>'seeded']));$ins++;
                }
                $cnt++;
            }
            $sources[$slug]=$cnt;
        }
        return ['ok'=>true,'inserted'=>$ins,'updated'=>$upd,'skipped'=>$sk,'sources'=>$sources];
    }
    public static function save_rows(array $rows):array{
        global $wpdb;self::ensure_table();$t=self::table_name();$uid=get_current_user_id();$vp=self::providers();$saved=0;$errs=[];
        foreach($rows as $i=>$r){
            if(!is_array($r))continue;$id=(int)($r['id']??0);if($id<=0){$errs[]="row_{$i}_no_id";continue;}
            $d=['sync_state'=>'dirty','updated_by'=>$uid];
            if(array_key_exists('cost_amount',$r))$d['cost_amount']=self::dec($r['cost_amount']);
            if(array_key_exists('currency',$r))$d['currency']=self::cur((string)$r['currency']);
            if(array_key_exists('basis',$r))$d['basis']=sanitize_key((string)$r['basis'])?:'per_person';
            if(array_key_exists('source_provider',$r)){$sp=$r['source_provider']===''?'':sanitize_key((string)$r['source_provider']);if(array_key_exists($sp,$vp))$d['source_provider']=$sp;}
            if(array_key_exists('profit_override_mode',$r))$d['profit_override_mode']=sanitize_key((string)$r['profit_override_mode']);
            if(array_key_exists('profit_override_percent',$r))$d['profit_override_percent']=self::dec($r['profit_override_percent']);
            if(array_key_exists('notes',$r))$d['notes']=sanitize_textarea_field((string)$r['notes']);
            $wpdb->update($t,$d,['id'=>$id])===false?$errs[]="db_{$id}":$saved++;
        }
        return ['ok'=>empty($errs),'saved'=>$saved,'errors'=>$errs];
    }
    public static function push_rows(array $row_ids=[],bool $only_dirty=true):array{
        global $wpdb;self::ensure_table();$t=self::table_name();$reg=self::registry_entries();$now=current_time('mysql',true);
        if($row_ids){
            $ids=array_values(array_filter(array_map('intval',$row_ids)));
            if(!$ids)return ['ok'=>true,'pushed'=>0,'synced_entities'=>0,'details'=>[]];
            $ph=implode(',',array_fill(0,count($ids),'%d'));
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE id IN ({$ph})",...$ids),ARRAY_A);
        }elseif($only_dirty){
            $rows=$wpdb->get_results("SELECT * FROM {$t} WHERE sync_state='dirty'",ARRAY_A);
        }else{
            $rows=$wpdb->get_results("SELECT * FROM {$t}",ARRAY_A);
        }
        $pushed=0;$synced=0;$details=[];
        foreach((array)$rows as $row){
            $rid=(int)$row['id'];$kind=(string)$row['entity_kind'];$slug=(string)$row['entity_slug'];$eid=(int)$row['entity_id'];$af=(string)$row['amount_field'];
            $cfg=is_array($reg[$row['registry_key']]??null)?$reg[$row['registry_key']]:[];
            $cf=(string)($row['currency_field']?:($cfg['currency_field']??''));$bf=(string)($row['basis_field']?:($cfg['basis_field']??''));
            $mf=(string)($cfg['profit_override_mode_field']??'');$pf=(string)($cfg['profit_override_percent_field']??'');$sf=(string)($cfg['sync_status_field']??'');
            $tr=self::resolve_translations($kind,$slug,$eid);$targets=$tr['translations'];
            $av=$row['cost_amount']!==null?(string)(0+(float)$row['cost_amount']):'';
            foreach($targets as $lg=>$tid){
                self::meta_update($kind,(int)$tid,$af,$av);
                if($cf!==''&&$row['currency']!=='')self::meta_update($kind,(int)$tid,$cf,(string)$row['currency']);
                if($bf!==''&&$row['basis']!=='')self::meta_update($kind,(int)$tid,$bf,(string)$row['basis']);
                if($mf!=='')self::meta_update($kind,(int)$tid,$mf,(string)$row['profit_override_mode']);
                if($pf!=='')self::meta_update($kind,(int)$tid,$pf,$row['profit_override_percent']!==null?(string)(0+(float)$row['profit_override_percent']):'');
                if($sf!=='')self::meta_update($kind,(int)$tid,$sf,'unified_ledger_synced');
                self::meta_update($kind,(int)$tid,'_mad4b_unified_cost_synced_at',$now);
                self::meta_update($kind,(int)$tid,'_mad4b_unified_cost_source_provider',(string)$row['source_provider']);
                $synced++;
            }
            $wpdb->update($t,['wpml_trid'=>$tr['trid'],'sync_state'=>'pushed','synced_langs'=>implode(',',array_keys($targets)),'last_pushed_at'=>$now],['id'=>$rid]);
            $pushed++;$details[]=['id'=>$rid,'slug'=>$slug,'entity_id'=>$eid,'langs'=>array_keys($targets),'targets'=>$targets,'amount'=>$av];
        }
        return ['ok'=>true,'pushed'=>$pushed,'synced_entities'=>$synced,'details'=>$details];
    }
    public static function default_channels():array{
        return [
            'internal_sheet'=>['channel_key'=>'internal_sheet','label'=>'Internal Unified Cost Sheet','provider_type'=>'internal_sheet','endpoint_url'=>'','auth_option'=>'','items_path'=>'','target_kind'=>'post_type','target_slug'=>'tours-and-activities','match_by'=>'id','auto_push_wpml'=>true,'enabled'=>true,'field_map'=>['entity_key'=>'id','cost_amount'=>'cost_amount','currency'=>'currency','basis'=>'basis','profit_override_mode'=>'profit_override_mode','profit_override_percent'=>'profit_override_percent','notes'=>'notes']],
            'google_sheets_tours'=>['channel_key'=>'google_sheets_tours','label'=>'Google Sheets — Tours & Activities','provider_type'=>'google_sheets','endpoint_url'=>'https://docs.google.com/spreadsheets/d/1oaZlUfnpqWR3Fc-QwGG-qtmHFOjQj5YYVqjr_C1wHK0/edit?gid=110962944#gid=110962944','auth_option'=>'','items_path'=>'rows','target_kind'=>'post_type','target_slug'=>'tours-and-activities','match_by'=>'id','auto_push_wpml'=>true,'enabled'=>true,'field_map'=>['entity_key'=>'post_id','cost_amount'=>'tour_start_cost','currency'=>'tour_cost_currency','basis'=>'tour_cost_basis','profit_override_mode'=>'profit_override_mode','profit_override_percent'=>'profit_override_percent','notes'=>'notes']],
            'wp_all_import_addon'=>['channel_key'=>'wp_all_import_addon','label'=>'WP All Import / Dynamic API Feed','provider_type'=>'wp_all_import_addon','endpoint_url'=>'','auth_option'=>'','items_path'=>'data.items','target_kind'=>'post_type','target_slug'=>'tours-and-activities','match_by'=>'slug','auto_push_wpml'=>true,'enabled'=>true,'field_map'=>['entity_key'=>'sku_or_slug','cost_amount'=>'net_cost','currency'=>'currency','basis'=>'unit_basis','profit_override_mode'=>'markup_mode','profit_override_percent'=>'markup_percent','notes'=>'supplier_note']],
        ];
    }
    public static function get_channels():array{
        $s=get_option(self::CHANNELS_OPTION,[]);
        return (is_array($s)&&$s)?array_merge(self::default_channels(),$s):self::default_channels();
    }
    public static function save_channel(array $in):array{
        $k=sanitize_key((string)($in['channel_key']??''));if($k==='')return ['ok'=>false,'error'=>'missing_channel_key'];
        $ch=self::get_channels();$fmi=is_array($in['field_map']??null)?$in['field_map']:[];$fm=[];
        foreach(['entity_key','cost_amount','currency','basis','profit_override_mode','profit_override_percent','notes'] as $f)$fm[$f]=sanitize_text_field((string)($fmi[$f]??''));
        $pt=(string)($in['provider_type']??'rest_api_json');
        if(!in_array($pt,['internal_sheet','google_sheets','rest_api_json','wp_all_import_addon'],true))$pt='rest_api_json';
        $ch[$k]=[
            'channel_key'=>$k,'label'=>sanitize_text_field((string)($in['label']??$k)),'provider_type'=>$pt,
            'endpoint_url'=>esc_url_raw((string)($in['endpoint_url']??'')),'auth_option'=>sanitize_key((string)($in['auth_option']??'')),
            'items_path'=>sanitize_text_field((string)($in['items_path']??'')),
            'target_kind'=>((string)($in['target_kind']??'post_type'))==='taxonomy'?'taxonomy':'post_type',
            'target_slug'=>sanitize_key((string)($in['target_slug']??'tours-and-activities')),
            'match_by'=>in_array((string)($in['match_by']??'id'),['id','slug','title'],true)?(string)$in['match_by']:'id',
            'auto_push_wpml'=>!empty($in['auto_push_wpml']),'enabled'=>!isset($in['enabled'])||!empty($in['enabled']),'field_map'=>$fm,
        ];
        update_option(self::CHANNELS_OPTION,$ch,false);
        return ['ok'=>true,'channel'=>$ch[$k]];
    }
    public static function hook_import_record($rec,string $ck='wp_all_import_addon',bool $push=false):void{
        if(is_array($rec))self::import_mapped_records($ck,[$rec],$push);
    }
    private static function resolve_eid(string $kind,string $slug,string $mb,$v):int{
        if($v===null||$v==='')return 0;if($mb==='id')return (int)$v;
        if($kind==='taxonomy'){$tm=get_term_by($mb==='title'?'name':'slug',(string)$v,$slug);return ($tm&&!is_wp_error($tm))?(int)$tm->term_id:0;}
        if($mb==='slug'){$p=get_page_by_path((string)$v,OBJECT,$slug);return $p?(int)$p->ID:0;}
        $ps=get_posts(['post_type'=>$slug,'title'=>(string)$v,'posts_per_page'=>1,'post_status'=>['publish','draft','pending','private']]);
        return $ps?(int)$ps[0]->ID:0;
    }
    public static function import_mapped_records(string $ck,array $recs,?bool $fp=null):array{
        global $wpdb;self::ensure_table();$chs=self::get_channels();if(empty($chs[$ck]))return ['ok'=>false,'error'=>'unknown_channel'];
        $ch=$chs[$ck];$kind=(string)$ch['target_kind'];$slug=(string)$ch['target_slug'];$mb=(string)$ch['match_by'];$fm=(array)$ch['field_map'];
        $push=$fp===null?!empty($ch['auto_push_wpml']):$fp;$rk='';$cfg=[];
        foreach(self::registry_entries() as $k=>$c){if(($c['kind']??'')===$kind&&($c['slug']??'')===$slug){$rk=$k;$cfg=$c;break;}}
        if($rk==='')return ['ok'=>false,'error'=>'target_not_in_registry'];
        $af=(string)($cfg['amount_field']??'');$t=self::table_name();$now=current_time('mysql',true);$ids=[];$un=0;
        $sp=$ch['provider_type']==='wp_all_import_addon'?'wp_all_import_addon':($ch['provider_type']==='rest_api_json'?'rest_api_dynamic':($ch['provider_type']==='google_sheets'?'google_sheets_sync':'unified_cost_ledger'));
        foreach($recs as $rec){
            if(!is_array($rec))continue;
            $eid=self::resolve_eid($kind,$slug,$mb,self::extract_path($rec,(string)($fm['entity_key']??'')));
            if($eid<=0){$un++;continue;}
            $tr=self::resolve_translations($kind,$slug,$eid);$dl=self::default_language();
            if(isset($tr['translations'][$dl]))$eid=(int)$tr['translations'][$dl];
            $title=$kind==='taxonomy'?(($tm=get_term($eid,$slug))&&!is_wp_error($tm)?(string)$tm->name:''):(($p=get_post($eid))?(string)$p->post_title:'');
            $d=['registry_key'=>$rk,'wpml_trid'=>$tr['trid'],'entity_title'=>$title,'cost_amount'=>self::dec(self::extract_path($rec,(string)($fm['cost_amount']??''))),'currency'=>self::cur((string)(self::extract_path($rec,(string)($fm['currency']??''))??''),(string)($cfg['currency']??'USD')),'currency_field'=>(string)($cfg['currency_field']??''),'basis'=>sanitize_key((string)(self::extract_path($rec,(string)($fm['basis']??''))??''))?:(string)($cfg['basis']??'per_person'),'basis_field'=>(string)($cfg['basis_field']??''),'source_provider'=>$sp,'profit_override_mode'=>sanitize_key((string)(self::extract_path($rec,(string)($fm['profit_override_mode']??''))??'')),'profit_override_percent'=>self::dec(self::extract_path($rec,(string)($fm['profit_override_percent']??''))),'notes'=>sanitize_textarea_field((string)(self::extract_path($rec,(string)($fm['notes']??''))??'')),'sync_state'=>'dirty','synced_langs'=>implode(',',array_keys($tr['translations'])),'last_seeded_at'=>$now];
            $ex=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE entity_kind=%s AND entity_slug=%s AND entity_id=%d AND amount_field=%s",$kind,$slug,$eid,$af));
            if($ex>0){$wpdb->update($t,$d,['id'=>$ex]);$ids[]=$ex;}
            else{$wpdb->insert($t,array_merge($d,['entity_kind'=>$kind,'entity_slug'=>$slug,'entity_id'=>$eid,'amount_field'=>$af]));$ids[]=(int)$wpdb->insert_id;}
        }
        $pr=($push&&$ids)?self::push_rows($ids,false):['pushed'=>0,'synced_entities'=>0];
        return ['ok'=>true,'channel'=>$ck,'imported'=>count($ids),'unmatched'=>$un,'pushed'=>$pr['pushed']??0,'synced_wpml'=>$pr['synced_entities']??0];
    }
    public static function fetch_channel(string $ck):array{
        $chs=self::get_channels();if(empty($chs[$ck]))return ['ok'=>false,'error'=>'unknown_channel'];
        $ch=$chs[$ck];$url=(string)($ch['endpoint_url']??'');if($url==='')return ['ok'=>false,'error'=>'missing_endpoint_url'];
        $hdr=[];if(!empty($ch['auth_option'])){$tk=(string)get_option((string)$ch['auth_option'],'');if($tk!=='')$hdr['Authorization']='Bearer '.$tk;}
        $rs=wp_remote_get($url,['timeout'=>25,'headers'=>$hdr]);if(is_wp_error($rs))return ['ok'=>false,'error'=>$rs->get_error_message()];
        $j=json_decode((string)wp_remote_retrieve_body($rs),true);if(!is_array($j))return ['ok'=>false,'error'=>'invalid_json'];
        $it=((string)($ch['items_path']??''))!==''?self::extract_path($j,(string)$ch['items_path']):$j;
        if(!is_array($it))return ['ok'=>false,'error'=>'items_path_not_array'];
        return self::import_mapped_records($ck,$it);
    }
    public static function status():array{
        global $wpdb;self::ensure_table();$t=self::table_name();
        return [
            'version'=>self::VERSION,'table'=>$t,'mode'=>self::management_mode(),
            'total_rows'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$t}"),
            'dirty_rows'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE sync_state='dirty'"),
            'pushed_rows'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE sync_state='pushed'"),
            'last_seeded_at'=>$wpdb->get_var("SELECT MAX(last_seeded_at) FROM {$t}")?:null,
            'last_pushed_at'=>$wpdb->get_var("SELECT MAX(last_pushed_at) FROM {$t}")?:null,
            'wpml_active'=>defined('ICL_SITEPRESS_VERSION'),
            'wp_all_import_active'=>class_exists('PMXI_Plugin',false),
            'active_languages'=>self::active_languages(),'default_language'=>self::default_language(),
            'providers'=>self::providers(),'channels'=>array_values(self::get_channels()),
            'by_slug'=>$wpdb->get_results("SELECT entity_slug,entity_kind,COUNT(*) AS rows_count,SUM(CASE WHEN sync_state='dirty' THEN 1 ELSE 0 END) AS dirty_count FROM {$t} GROUP BY entity_slug,entity_kind ORDER BY entity_slug ASC",ARRAY_A)?:[],
        ];
    }
    public static function query_rows(array $a=[]):array{
        global $wpdb;self::ensure_table();$t=self::table_name();$w=['1=1'];$p=[];
        if(!empty($a['slug'])){$w[]='entity_slug=%s';$p[]=sanitize_key((string)$a['slug']);}
        if(!empty($a['kind'])){$w[]='entity_kind=%s';$p[]=sanitize_key((string)$a['kind']);}
        if(!empty($a['sync_state'])){$w[]='sync_state=%s';$p[]=sanitize_key((string)$a['sync_state']);}
        if(!empty($a['search'])){$lk='%'.$wpdb->esc_like((string)$a['search']).'%';$w[]='(entity_title LIKE %s OR CAST(entity_id AS CHAR) LIKE %s OR notes LIKE %s)';$p[]=$lk;$p[]=$lk;$p[]=$lk;}
        $lim=max(1,min(500,(int)($a['limit']??200)));$off=max(0,(int)($a['offset']??0));$sw=implode(' AND ',$w);
        $tot=$p?(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE {$sw}",...$p)):(int)$wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE {$sw}");
        $rows=$wpdb->get_results($wpdb->prepare("SELECT id,registry_key,entity_kind,entity_slug,entity_id,wpml_trid,entity_title,amount_field,cost_amount,currency,basis,source_provider,profit_override_mode,profit_override_percent,sync_state,synced_langs,notes,last_seeded_at,last_pushed_at,updated_at FROM {$t} WHERE {$sw} ORDER BY entity_slug ASC,entity_id ASC LIMIT %d OFFSET %d",...array_merge($p,[$lim,$off])),ARRAY_A);
        return ['ok'=>true,'total'=>$tot,'limit'=>$lim,'offset'=>$off,'rows'=>$rows?:[]];
    }
    public static function register_rest_routes():void{
        $perm=[self::class,'manageable'];
        register_rest_route(self::REST_NS,'/unified-cost-sheet/status',['methods'=>'GET','permission_callback'=>$perm,'callback'=>static fn()=>rest_ensure_response(self::status())]);
        register_rest_route(self::REST_NS,'/unified-cost-sheet/rows',[
            ['methods'=>'GET','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $q)=>rest_ensure_response(self::query_rows(['slug'=>$q->get_param('slug'),'kind'=>$q->get_param('kind'),'sync_state'=>$q->get_param('sync_state'),'search'=>$q->get_param('search'),'limit'=>$q->get_param('limit'),'offset'=>$q->get_param('offset')]))],
            ['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $q)=>rest_ensure_response(self::save_rows((array)(($q->get_json_params())['rows']??[])))],
        ]);
        register_rest_route(self::REST_NS,'/unified-cost-sheet/seed',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static function(WP_REST_Request $q){$b=$q->get_json_params();return rest_ensure_response(self::seed_from_live_meta(sanitize_key((string)($b['slug']??'')),!empty($b['overwrite_dirty'])));}]);
        register_rest_route(self::REST_NS,'/unified-cost-sheet/push',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static function(WP_REST_Request $q){$b=$q->get_json_params();return rest_ensure_response(self::push_rows((array)($b['row_ids']??[]),!isset($b['only_dirty'])||!empty($b['only_dirty'])));}]);
        register_rest_route(self::REST_NS,'/unified-cost-sheet/channels',[
            ['methods'=>'GET','permission_callback'=>$perm,'callback'=>static fn()=>rest_ensure_response(['ok'=>true,'channels'=>array_values(self::get_channels())])],
            ['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $q)=>rest_ensure_response(self::save_channel((array)$q->get_json_params()))],
        ]);
        register_rest_route(self::REST_NS,'/unified-cost-sheet/channels/import',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static function(WP_REST_Request $q){
            $b=$q->get_json_params();$ck=sanitize_key((string)($b['channel_key']??''));
            if(!empty($b['records'])&&is_array($b['records']))return rest_ensure_response(self::import_mapped_records($ck,$b['records'],isset($b['auto_push'])?(bool)$b['auto_push']:null));
            return rest_ensure_response(self::fetch_channel($ck));
        }]);
        register_rest_route(self::REST_NS,'/unified-cost-sheet/mode',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static function(WP_REST_Request $q){
            $m=sanitize_key((string)(($q->get_json_params())['mode']??'hybrid'));
            if(!in_array($m,['internal_sheet','external_only','hybrid'],true))$m='hybrid';
            update_option(self::MODE_OPTION,$m,false);
            return rest_ensure_response(['ok'=>true,'mode'=>$m]);
        }]);
    }
    public static function register_admin_menu():void{
        if(!self::manageable())return;
        add_submenu_page('mad4b-pricing-workspace','Unified Cost Sheet','Unified Cost Sheet','manage_options',self::PAGE_SLUG,[self::class,'render_admin_page']);
    }
    public static function render_admin_page():void{
        if(!self::manageable())wp_die('Forbidden');
        self::ensure_table();
        $st=self::status();
        $nonce=wp_create_nonce('wp_rest');
        $rest=esc_url_raw(rest_url(self::REST_NS.'/unified-cost-sheet'));
        $langs=implode(', ',array_map('strtoupper',$st['active_languages']));
        ?>
        <div class="wrap ucs-wrap">
          <h1>Unified Cost Sheet <span class="ucs-badge">DB Table + Meta + WPML + Dynamic API</span></h1>
          <p class="description">جدول تسعير موحّد للوجهات والأنشطة والجولات — لا يستبدل <code>post_meta</code>/<code>term_meta</code> بل يغذّيها ويزامنها عبر WPML (<?php echo esc_html($langs); ?>) مع دعم مصادر خارجية (Google Sheets / REST API / WP All Import).</p>
          <div class="ucs-stats">
            <div class="ucs-stat"><b id="s-tot"><?php echo (int)$st['total_rows']; ?></b><span>إجمالي الصفوف</span></div>
            <div class="ucs-stat amber"><b id="s-drt"><?php echo (int)$st['dirty_rows']; ?></b><span>معلّق</span></div>
            <div class="ucs-stat green"><b id="s-psh"><?php echo (int)$st['pushed_rows']; ?></b><span>مُزامَن WPML</span></div>
            <div class="ucs-stat"><b><?php echo esc_html($st['mode']); ?></b><span>وضع الإدارة</span></div>
            <div class="ucs-stat"><b><?php echo $st['wp_all_import_active']?'YES':'HOOK'; ?></b><span>WP All Import</span></div>
          </div>
          <h2 class="nav-tab-wrapper">
            <a href="#" class="nav-tab nav-tab-active" data-tab="sheet">الجدول الموحّد (Sheet View)</a>
            <a href="#" class="nav-tab" data-tab="channels">قنوات الربط والـ Dynamic Mapping</a>
          </h2>
          <div id="tab-sheet" class="ucs-tab">
            <div class="ucs-bar">
              <input type="search" id="u-q" placeholder="بحث بالاسم أو ID..." />
              <select id="u-slug"><option value="">كل الأنواع</option><?php foreach($st['by_slug'] as $x): ?><option value="<?php echo esc_attr($x['entity_slug']); ?>"><?php echo esc_html($x['entity_slug'].' ('.$x['rows_count'].')'); ?></option><?php endforeach; ?></select>
              <select id="u-st"><option value="">كل الحالات</option><option value="dirty">dirty</option><option value="pushed">pushed</option><option value="seeded">seeded</option></select>
              <button type="button" class="button" id="u-seed">↓ سحب من Meta</button>
              <button type="button" class="button button-primary" id="u-save">حفظ (<span id="u-cnt">0</span>)</button>
              <button type="button" class="button button-primary" id="u-push">↑ دفع الكل المعلّق (Meta+WPML)</button>
              <button type="button" class="button" id="u-csv">CSV</button>
            </div>
            <div id="u-msg" class="notice inline" style="display:none;margin:8px 0;"></div>
            <div class="ucs-box"><table class="ucs-tbl"><thead><tr>
              <th>ID</th><th>النوع</th><th class="st">الاسم</th><th>Meta Field</th><th>Cost</th><th>Cur</th><th>Basis</th><th>Provider</th><th>Profit Mode</th><th>%</th><th>Langs</th><th>State</th><th>Notes</th>
            </tr></thead><tbody id="u-tb"><tr><td colspan="13" style="padding:18px;text-align:center;">جاري التحميل...</td></tr></tbody></table></div>
          </div>
          <div id="tab-channels" class="ucs-tab" style="display:none;">
            <p class="description">اضبط قنوات الإدخال الخارجية (<code>google_sheets</code> / <code>rest_api_json</code> / <code>wp_all_import_addon</code>) مع ربط ديناميكي للحقول بنمط dot-notation (مثل <code>data.items</code>).</p>
            <table class="widefat striped" id="u-ch-tbl"><thead><tr><th>Channel Key</th><th>النوع</th><th>الهدف</th><th>Match By</th><th>Items Path</th><th>Auto WPML</th><th>Status</th></tr></thead><tbody></tbody></table>
          </div>
        </div>
        <style>
          .ucs-badge{font-size:11px;background:#0f4c5c;color:#fff;padding:2px 8px;border-radius:99px;vertical-align:middle}
          .ucs-stats{display:flex;gap:10px;margin:12px 0;flex-wrap:wrap}
          .ucs-stat{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:8px 14px;min-width:110px}
          .ucs-stat b{display:block;font-size:18px}.ucs-stat span{font-size:11px;color:#646970}
          .ucs-stat.amber{border-color:#dba617;background:#fffaf0}.ucs-stat.green{border-color:#00a32a;background:#f2fbf4}
          .ucs-bar{display:flex;gap:6px;flex-wrap:wrap;background:#fff;padding:8px;border:1px solid #dcdcde;border-radius:6px;margin:10px 0}
          .ucs-box{overflow:auto;max-height:66vh;background:#fff;border:1px solid #c3c4c7}
          .ucs-tbl{width:100%;border-collapse:separate;border-spacing:0;font-size:12px}
          .ucs-tbl th{position:sticky;top:0;background:#f0f0f1;padding:6px;border-bottom:2px solid #c3c4c7;border-right:1px solid #e0e0e0;z-index:2;white-space:nowrap}
          .ucs-tbl td{padding:0;border-bottom:1px solid #e5e5e5;border-right:1px solid #eee}
          .ucs-tbl td.ro{padding:4px 6px;white-space:nowrap;color:#50575e}
          .ucs-tbl th.st,.ucs-tbl td.st{position:sticky;left:0;background:#fff;max-width:220px;overflow:hidden;text-overflow:ellipsis;z-index:1}
          .ucs-tbl th.st{background:#f0f0f1;z-index:3}
          .ucs-tbl input,.ucs-tbl select{width:100%;min-width:64px;border:0;background:transparent;padding:4px 6px;font-size:12px;box-shadow:none}
          .ucs-tbl td.drt{box-shadow:inset 0 0 0 2px #dba617;background:#fff8e1}
          .ucs-lp{display:inline-block;font-size:10px;background:#e8f1f8;color:#0c4a6e;padding:1px 4px;border-radius:3px;margin:1px;text-transform:uppercase}
        </style>
        <script>
        (()=>{
          const R=<?php echo wp_json_encode($rest); ?>,N=<?php echo wp_json_encode($nonce); ?>,P=<?php echo wp_json_encode(array_keys($st['providers'])); ?>;
          const B=['per_person','per_group','per_day','per_trip','per_vehicle','per_person_night','per_room_night','per_item'],M=['','global','override','fixed_percent','cost_plus'];
          let rows=[],dirty=new Map();const tb=document.getElementById('u-tb'),msg=document.getElementById('u-msg');
          const e=v=>String(v??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/"/g,'&quot;');
          const say=(t,k='info')=>{msg.className='notice inline notice-'+k;msg.innerHTML='<p>'+t+'</p>';msg.style.display='block';};
          const api=async(p,o={})=>{const r=await fetch(R+p,{method:o.m||'GET',headers:{'X-WP-Nonce':N,'Content-Type':'application/json'},body:o.b?JSON.stringify(o.b):undefined});const j=await r.json();if(!r.ok)throw new Error(j.message||r.status);return j;};
          const load=async()=>{const q=new URLSearchParams({limit:'500'});['u-slug','u-st','u-q'].forEach((id,i)=>{const v=document.getElementById(id).value.trim();if(v)q.set(['slug','sync_state','search'][i],v);});const d=await api('/rows?'+q);rows=d.rows||[];render();const s=await api('/status');document.getElementById('s-tot').textContent=s.total_rows;document.getElementById('s-drt').textContent=s.dirty_rows;document.getElementById('s-psh').textContent=s.pushed_rows;document.querySelector('#u-ch-tbl tbody').innerHTML=(s.channels||[]).map(c=>'<tr><td><code>'+e(c.channel_key)+'</code></td><td>'+e(c.provider_type)+'</td><td>'+e(c.target_kind+':'+c.target_slug)+'</td><td>'+e(c.match_by)+'</td><td><code>'+e(c.items_path||'-')+'</code></td><td>'+(c.auto_push_wpml?'YES':'NO')+'</td><td>'+(c.enabled?'ON':'OFF')+'</td></tr>').join('');};
          const render=()=>{tb.innerHTML=rows.length?rows.map(r=>'<tr data-id="'+r.id+'">'
            +'<td class="ro">'+e(r.entity_id)+'</td><td class="ro">'+e(r.entity_slug)+'</td><td class="ro st" title="'+e(r.entity_title)+'">'+e(r.entity_title)+'</td><td class="ro"><code>'+e(r.amount_field)+'</code></td>'
            +'<td><input data-f="cost_amount" value="'+e(r.cost_amount==null?'':Number(r.cost_amount))+'"></td>'
            +'<td><input data-f="currency" maxlength="3" style="width:46px" value="'+e(r.currency)+'"></td>'
            +'<td><select data-f="basis">'+B.map(x=>'<option'+(x===r.basis?' selected':'')+'>'+x+'</option>').join('')+'</select></td>'
            +'<td><select data-f="source_provider">'+P.map(x=>'<option value="'+e(x)+'"'+(x===(r.source_provider||'')?' selected':'')+'>'+e(x||'—')+'</option>').join('')+'</select></td>'
            +'<td><select data-f="profit_override_mode">'+M.map(x=>'<option value="'+e(x)+'"'+(x===(r.profit_override_mode||'')?' selected':'')+'>'+e(x||'—')+'</option>').join('')+'</select></td>'
            +'<td><input data-f="profit_override_percent" value="'+e(r.profit_override_percent==null?'':Number(r.profit_override_percent))+'"></td>'
            +'<td class="ro">'+(r.synced_langs||'').split(',').filter(Boolean).map(l=>'<span class="ucs-lp">'+e(l)+'</span>').join('')+'</td>'
            +'<td class="ro">'+e(r.sync_state)+'</td><td><input data-f="notes" value="'+e(r.notes||'')+'"></td></tr>').join(''):'<tr><td colspan="13" style="padding:18px;text-align:center;">لا توجد بيانات. اضغط سحب من Meta.</td></tr>';};
          const mark=el=>{const tr=el.closest('tr');if(!tr)return;const id=+tr.dataset.id;if(!dirty.has(id))dirty.set(id,{id});dirty.get(id)[el.dataset.f]=el.value;el.closest('td').classList.add('drt');document.getElementById('u-cnt').textContent=dirty.size;};
          tb.addEventListener('input',ev=>{if(ev.target.dataset.f)mark(ev.target);});
          tb.addEventListener('change',ev=>{if(ev.target.dataset.f)mark(ev.target);});
          tb.addEventListener('paste',ev=>{if(!ev.target.dataset.f)return;const t=(ev.clipboardData||window.clipboardData).getData('text');if(!t||(t.indexOf('\t')<0&&t.indexOf('\n')<0))return;ev.preventDefault();const flds=['cost_amount','currency','basis','source_provider','profit_override_mode','profit_override_percent','notes'],si=flds.indexOf(ev.target.dataset.f);let tr=ev.target.closest('tr');t.replace(/\r/g,'').split('\n').filter(Boolean).forEach(ln=>{if(!tr)return;ln.split('\t').forEach((v,i)=>{const inp=tr.querySelector('[data-f="'+flds[si+i]+'"]');if(inp){inp.value=v.trim();mark(inp);}});tr=tr.nextElementSibling;});});
          document.querySelectorAll('.nav-tab').forEach(a=>a.addEventListener('click',ev=>{ev.preventDefault();document.querySelectorAll('.nav-tab').forEach(x=>x.classList.remove('nav-tab-active'));a.classList.add('nav-tab-active');document.querySelectorAll('.ucs-tab').forEach(t=>t.style.display='none');document.getElementById('tab-'+a.dataset.tab).style.display='block';}));
          document.getElementById('u-seed').onclick=async()=>{const r=await api('/seed',{m:'POST',b:{slug:document.getElementById('u-slug').value}});say('سُحب: +'+r.inserted+' / حُدّث '+r.updated,'success');load();};
          document.getElementById('u-save').onclick=async()=>{if(!dirty.size)return;const r=await api('/rows',{m:'POST',b:{rows:[...dirty.values()]}});dirty.clear();document.getElementById('u-cnt').textContent='0';say('حُفظ '+r.saved+' صف.','success');load();};
          document.getElementById('u-push').onclick=async()=>{if(dirty.size){await api('/rows',{m:'POST',b:{rows:[...dirty.values()]}});dirty.clear();document.getElementById('u-cnt').textContent='0';}const r=await api('/push',{m:'POST',b:{only_dirty:true}});say('دُفع '+r.pushed+' صف / '+r.synced_entities+' نسخة WPML.','success');load();};
          document.getElementById('u-csv').onclick=()=>{const c=['id','entity_kind','entity_slug','entity_id','entity_title','amount_field','cost_amount','currency','basis','source_provider','profit_override_mode','profit_override_percent','synced_langs','sync_state','notes'];const csv=[c.join(',')].concat(rows.map(r=>c.map(k=>'"'+String(r[k]??'').replace(/"/g,'""')+'"').join(','))).join('\n');const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([csv],{type:'text/csv'}));a.download='mad4b-unified-cost-sheet.csv';a.click();};
          document.getElementById('u-slug').onchange=load;document.getElementById('u-st').onchange=load;document.getElementById('u-q').oninput=()=>{clearTimeout(window._ut);window._ut=setTimeout(load,250);};
          load().catch(err=>say(err.message,'error'));
        })();
        </script>
        <?php
    }
}
MAD4B_Unified_Cost_Ledger_V1::init();
