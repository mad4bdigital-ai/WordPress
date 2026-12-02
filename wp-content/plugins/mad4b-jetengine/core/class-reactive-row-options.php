<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/class-choice-storage-codec.php';
require_once __DIR__.'/class-repeater-projection-save.php';
/** Native single-select repeater enhancement; registered contracts are server-owned. */
final class MAD4B_JetEngine_Reactive_Row_Options_V1 {
    const ACTION='mad4b_jetengine_row_options';
    private static array $native_preflight=[];
    public static function boot(): void {
        add_action('admin_enqueue_scripts',[self::class,'enqueue']);
        add_filter('jet-engine/meta-fields/field/args',[self::class,'prepare'],99,3);
        add_action('wp_ajax_'.self::ACTION,[self::class,'ajax']);
        add_filter('update_post_metadata',[self::class,'guard_update'],PHP_INT_MAX,5);
        add_filter('add_post_metadata',[self::class,'guard_add'],PHP_INT_MAX,5);
        add_action('cx_post_meta/before_save',[self::class,'attach_native_preflight'],10,3);
    }
    private static function id($v): int {
        return (is_int($v)||is_string($v)) && preg_match('/^[1-9][0-9]*$/D',(string)$v) && (string)(int)$v===(string)$v ? (int)$v : 0;
    }
    /** Compile per-group dependency DAG; quarantine cycles, collisions and their dependents. */
    public static function registry(int $owner): array {
        $type=get_post_type($owner);
        $rows=$type?apply_filters('mad4b/jetengine/reactive_row_contracts',[],$type):[];
        $nodes=[];$blocked=[];$guarded=[];
        foreach(is_array($rows)?$rows:[] as $r){
            if(!is_array($r)||($r['owner_type']??null)!==$type)continue;
            foreach(['group','field','selector'] as $key)if(!is_string($r[$key]??null)||!preg_match('/^[A-Za-z0-9_-]+$/D',$r[$key]))continue 2;
            $key=$r['group'].'/'.$r['field'];
            if(($r['validate_save']??false)===true && ($r['storage']??null)==='native_repeater_array')$guarded[$r['group']]=true;
            if(isset($nodes[$key]))$blocked[$key]='DUPLICATE_CONTRACT';
            if(!is_callable($r['resolver']??null))$blocked[$key]='RESOLVER_UNAVAILABLE';
            $nodes[$key]=$r;
        }
        ksort($nodes);$ordered=[];$pending=$nodes;
        // Dependency on an unregistered selector is a native input, not a graph gap.
        // Nodes that cannot be topologically ordered are cycles or depend on cycles.
        while($pending){
            $progress=false;
            foreach($pending as $key=>$r){
                $dep=$r['group'].'/'.$r['selector'];
                if(isset($blocked[$key])){unset($pending[$key]);$progress=true;continue;}
                if(isset($blocked[$dep])){$blocked[$key]='BLOCKED_DEPENDENCY';unset($pending[$key]);$progress=true;continue;}
                if(isset($pending[$dep]))continue;
                $ordered[$key]=$r;unset($pending[$key]);$progress=true;
            }
            if(!$progress){foreach($pending as $key=>$r)$blocked[$key]='CYCLE_OR_CYCLE_DEPENDENT';break;}
        }
        return ['contracts'=>$ordered,'blocked'=>$blocked,'guarded_groups'=>$guarded];
    }
    public static function contracts(int $owner): array {
        if(!current_user_can('edit_post',$owner))return [];
        return self::registry($owner)['contracts'];
    }

    private static function scalar_value($value): ?string {
        return is_string($value)||is_int($value)?(string)$value:null;
    }
    private static function row_pair(array $row,array $contract,array $formats): ?array {
        $a=MAD4B_JetEngine_Choice_Storage_Codec_V1::keys($row[$contract['selector']]??'',$formats['selector']);
        $b=MAD4B_JetEngine_Choice_Storage_Codec_V1::keys($row[$contract['field']]??'',$formats['field']);
        return $a===null||$b===null?null:[$a,$b];
    }
    /**
     * Validate changed dependency pairs only. A multiset of prior pairs
     * preserves unchanged legacy selections across reorder, but cannot be
     * reused to introduce extra copies of invalid saved selections.
     */
    public static function validate_rows(int $owner,string $group,$before,$after) {
        $registry=self::registry($owner);
        if(!isset($registry['guarded_groups'][$group])||$before===$after)return true;
        // Native CX clears the repeater with false; WordPress may expose it as an empty string.
        if($before===false||$before==='')$before=[];
        if($after===false||$after==='')$after=[];
        if(!is_array($before)||!is_array($after))return new WP_Error('row_context_storage_shape_unresolved');
        foreach($registry['blocked'] as $key=>$reason)
            if(str_starts_with($key,$group.'/'))return new WP_Error('row_context_dependency_graph_unresolved');
        foreach($registry['contracts'] as $contract){
            if($contract['group']!==$group||($contract['validate_save']??false)!==true||($contract['storage']??null)!=='native_repeater_array')continue;
            // Older server contracts retain their scalar contract. Native-schema
            // contracts must resolve the actual provider definition at save time.
            $formats=($contract['native_schema']??false)===true
                ? MAD4B_JetEngine_Choice_Storage_Codec_V1::native_formats($contract['owner_type'],$contract)
                : ['selector'=>'scalar','field'=>'scalar'];
            if($formats===null||$formats['selector']!=='scalar')return new WP_Error('row_context_native_storage_unresolved');
            $prior=[];
            foreach($before as $row){
                if(!is_array($row)||($pair=self::row_pair($row,$contract,$formats))===null)return new WP_Error('row_context_storage_shape_unresolved');
                $key=serialize($pair);$prior[$key]=($prior[$key]??0)+1;
            }
            $domains=[];
            foreach($after as $row){
                if(!is_array($row)||($pair=self::row_pair($row,$contract,$formats))===null)return new WP_Error('row_context_storage_shape_unresolved');
                $key=serialize($pair);
                if(!empty($prior[$key])){--$prior[$key];continue;}
                [$selectors,$values]=$pair;
                if(!$values)continue;
                $selected=$selectors[0]??''; // Clearing a value never assigns another.
                if(!self::id($selected)||!current_user_can('edit_post',$owner))return new WP_Error('row_context_save_denied');
                if(!isset($domains[$selected])){
                    try{$result=($contract['resolver'])($owner,[$contract['selector']=>$selected]);}
                    catch(Throwable $e){return new WP_Error('row_context_save_provider_unavailable');}
                    if(is_wp_error($result)||!is_array($result)||($result['state']??null)!=='RESOLVED'||!is_array($result['options']??null))
                        return new WP_Error('row_context_save_provider_unavailable');
                    $keys=[];
                    foreach($result['options'] as $option){
                        $id=is_array($option)?self::scalar_value($option['key']??null):null;
                        if($id===null||$id===''||isset($keys[$id]))return new WP_Error('row_context_save_domain_ambiguous');
                        $keys[$id]=true;
                    }
                    $domains[$selected]=$keys;
                }
                foreach($values as $value)if(!isset($domains[$selected][$value]))return new WP_Error('row_context_save_choice_invalid');
            }
        }
        return true;
    }
    /** CX validates the sanitized whole group before writing separate projections. */
    public static function attach_native_preflight($owner,$post,$provider): void {
        $owner=(int)$owner;
        if(!current_user_can('edit_post',$owner))return;
        foreach(self::registry($owner)['guarded_groups'] as $group=>$unused){
            // Opt-in contracts only. The native provider remains the writer.
            add_filter('cx_post_meta/pre_process_key/'.$group,static function($processed,$id,$key,$field,$instance)use($owner,$group,$provider){
                if($processed||(int)$id!==$owner||$key!==$group||$instance!==$provider)return $processed;
                return self::process_separate($owner,$group,$field,$provider);
            },PHP_INT_MAX,5);
            add_action('cx_post_meta/before_save_meta/'.$group,static function($id,$value,$key,$field,$instance)use($owner,$group,$provider){
                if((int)$id!==$owner||$key!==$group||$instance!==$provider)return;
                self::native_preflight($owner,$group,$value);
            },PHP_INT_MAX,5);
        }
    }
    public static function process_separate(int $owner,string $group,array $field,$provider): bool {
        if(empty($field['save_separate']))return false;
        $enabled=false;
        foreach(self::registry($owner)['contracts'] as $r)if($r['group']===$group&&($r['transactional_projection']??false)===true&&($r['validate_save']??false)===true)$enabled=true;
        if(!$enabled)return false;
        // A missing input is not proof the user intended to clear the group.
        if(!array_key_exists($group,$_POST))return true;
        $manager=function_exists('jet_engine')?(jet_engine()->meta_boxes??null):null;
        $registered=is_object($manager)&&is_callable([$manager,'get_meta_fields_for_object'])?$manager->get_meta_fields_for_object(get_post_type($owner)):null;
        if(!is_array($registered)||!is_callable([$provider,'sanitize_meta']))$result=new WP_Error('row_projection_native_definition_unavailable');
        else{
            $names=array_column($registered,'name');
            $value=$_POST[$group]===''?false:$provider->sanitize_meta($group,$_POST[$group]);
            $result=MAD4B_JetEngine_Repeater_Projection_Save_V1::execute($owner,$group,$field,$value,$provider,$names);
        }
        if(is_wp_error($result)){
            do_action('mad4b/jetengine/reactive_row_save_rejected',$owner,$group,$result->get_error_code());
            wp_die('Dependent repeater save failed. Reload before retrying.','Invalid dependent choices',['response'=>422,'back_link'=>true]);
        }
        return true;
    }
    public static function native_preflight(int $owner,string $group,$value): void {
        $stored=get_post_meta($owner,$group,false);
        $result=is_array($stored)&&count($stored)<=1
            ? self::validate_rows($owner,$group,$stored[0]??[],$value)
            : new WP_Error('row_context_storage_ambiguous');
        if(is_wp_error($result)){
            do_action('mad4b/jetengine/reactive_row_save_rejected',$owner,$group,$result->get_error_code());
            wp_die('Dependent field validation failed. The affected repeater was not saved.','Invalid dependent choices',['response'=>422,'back_link'=>true]);
            return;
        }
        self::$native_preflight[$owner][$group]=hash('sha256',serialize($value));
    }
    private static function guard($check,int $owner,string $group,$value,bool $adding){
        if($check===false)return false;
        if(!isset(self::registry($owner)['guarded_groups'][$group]))return $check;
        if(!$adding&&isset(self::$native_preflight[$owner][$group])){
            $receipt=self::$native_preflight[$owner][$group];unset(self::$native_preflight[$owner][$group]);
            if(hash_equals($receipt,hash('sha256',serialize($value))))return $check;
        }
        $existing=get_post_meta($owner,$group,false);
        if(!is_array($existing)||count($existing)>1||($adding&&count($existing)))
            $result=new WP_Error('row_context_storage_ambiguous');
        else $result=self::validate_rows($owner,$group,$existing[0]??[],$value);
        if(is_wp_error($result)){
            do_action('mad4b/jetengine/reactive_row_save_rejected',$owner,$group,$result->get_error_code());
            return false;
        }
        return $check;
    }
    public static function guard_update($check,$owner,$group,$value,$previous){return self::guard($check,(int)$owner,(string)$group,$value,false);}
    public static function guard_add($check,$owner,$group,$value,$unique){return self::guard($check,(int)$owner,(string)$group,$value,true);}
    private static function screen_owner(): int {
        if(!is_admin()||!function_exists('get_current_screen'))return 0;
        $screen=get_current_screen();
        if(!$screen||$screen->base!=='post')return 0;
        global $post;
        return self::id($post->ID??null);
    }
    public static function prepare($args,$field,$provider) {
        $owner=self::screen_owner();
        if(!$owner||!is_array($args)||!is_array($field)||($field['type']??'')!=='repeater')return $args;
        $group=$field['name']??null;
        foreach(self::contracts($owner) as $contract){
            if($contract['group']!==$group)continue;
            $separate=filter_var($field['repeater_save_separate']??false,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
            if($separate===null||($separate&&(($contract['transactional_projection']??false)!==true||($contract['native_schema']??false)!==true||($contract['validate_save']??false)!==true||($contract['storage']??null)!=='native_repeater_array')))continue;
            $target=$contract['field'];$selector=$contract['selector'];
            $children=$field['repeater-fields']??[];
            if(!is_array($children))continue;
            $defs=array_column($children,null,'name');
            if(count($defs)!==count($children))continue;
            $format=MAD4B_JetEngine_Choice_Storage_Codec_V1::format($defs[$target]??[]);
            $selectorFormat=MAD4B_JetEngine_Choice_Storage_Codec_V1::format($defs[$selector]??[]);
            if(($defs[$target]['type']??null)!=='select'||!in_array($format,['scalar','list'],true)||$selectorFormat!=='scalar'||!in_array($defs[$selector]['type']??null,['posts','select'],true)||!isset($args['fields'][$target]))continue;
            // Only enable controls whose native output matches the storage format.
            if(filter_var($args['fields'][$target]['multiple']??false,FILTER_VALIDATE_BOOLEAN)!==($format==='list'))continue;
            if($format==='list'&&($contract['native_schema']??false)!==true)continue;
            if(($contract['native_schema']??false)===true){
                $native=MAD4B_JetEngine_Choice_Storage_Codec_V1::native_formats($contract['owner_type'],$contract);
                if($native!==['selector'=>'scalar','field'=>$format,'separate_projection'=>$separate])continue;
            }
            $saved=get_post_meta($owner,$group,true);$options=$format==='scalar'?[''=>'Select an option']:[];
            if(!is_array($saved)&&$saved!==''&&$saved!==false)continue;
            foreach(is_array($saved)?$saved:[] as $row){
                if(!is_array($row))continue 2;
                $keys=MAD4B_JetEngine_Choice_Storage_Codec_V1::keys($row[$target]??'',$format);
                if($keys===null)continue 2;
                foreach($keys as $value)$options[$value]='Saved value: '.$value;
            }
            $args['fields'][$target]['options']=$options;
            // A fresh row has no resolved context; never seed an old provider default.
            $args['fields'][$target]['value']=$format==='scalar'?'':[];
            unset($args['fields'][$target]['options_callback']);
            $args['fields'][$target]['class']=trim(($args['fields'][$target]['class']??'').' mad4b-reactive-row-target');
        }
        return $args;
    }
    public static function enqueue(): void {
        $owner=self::screen_owner();if(!$owner)return;
        $contracts=self::contracts($owner);if(!$contracts)return;
        $public=[];
        foreach($contracts as $key=>$r)$public[]=['key'=>$key,'group'=>$r['group'],'field'=>$r['field'],'selector'=>$r['selector']];
        wp_enqueue_script('mad4b-reactive-row-options',plugins_url('assets/reactive-row-options.js',dirname(__DIR__).'/mad4b-jetengine.php'),['jquery'],'1.0.6',true);
        wp_localize_script('mad4b-reactive-row-options','MAD4BReactiveRowOptions',['url'=>admin_url('admin-ajax.php'),'action'=>self::ACTION,'nonce'=>wp_create_nonce(self::ACTION),'owner'=>$owner,'contracts'=>$public]);
    }
    public static function resolve(int $owner,string $key,$selected) {
        $contracts=self::contracts($owner);
        if(!isset($contracts[$key]))return new WP_Error('row_context_contract_unavailable');
        if($selected!==''&&!self::id($selected))return new WP_Error('row_context_selection_invalid');
        $r=$contracts[$key];
        return ($r['resolver'])($owner,[$r['selector']=>$selected]);
    }
    public static function ajax(): void {
        if(!check_ajax_referer(self::ACTION,'nonce',false))wp_send_json_error(['code'=>'row_context_nonce_invalid'],403);
        $owner=self::id($_POST['owner']??null);
        $key=$_POST['contract']??null;$selected=$_POST['selected']??null;
        if(!$owner||!is_string($key)||!is_string($selected)||!current_user_can('edit_post',$owner))wp_send_json_error(['code'=>'row_context_request_denied'],403);
        $result=self::resolve($owner,wp_unslash($key),wp_unslash($selected));
        if(is_wp_error($result))wp_send_json_error(['code'=>$result->get_error_code()],422);
        wp_send_json_success($result);
    }
}
