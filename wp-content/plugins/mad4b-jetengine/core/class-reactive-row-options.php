<?php
defined('ABSPATH') || exit;
/** Native single-select repeater enhancement; registered contracts are server-owned. */
final class MAD4B_JetEngine_Reactive_Row_Options_V1 {
    const ACTION='mad4b_jetengine_row_options';
    public static function boot(): void {
        add_action('admin_enqueue_scripts',[self::class,'enqueue']);
        add_filter('jet-engine/meta-fields/field/args',[self::class,'prepare'],99,3);
        add_action('wp_ajax_'.self::ACTION,[self::class,'ajax']);
    }
    private static function id($v): int {
        return (is_int($v)||is_string($v)) && preg_match('/^[1-9][0-9]*$/D',(string)$v) && (string)(int)$v===(string)$v ? (int)$v : 0;
    }
    public static function contracts(int $owner): array {
        $type=get_post_type($owner);
        if(!$type||!current_user_can('edit_post',$owner))return [];
        $rows=apply_filters('mad4b/jetengine/reactive_row_contracts',[],$type);
        $out=[];$duplicates=[];
        foreach(is_array($rows)?$rows:[] as $r){
            if(!is_array($r)||($r['owner_type']??null)!==$type||!is_callable($r['resolver']??null))continue;
            foreach(['group','field','selector'] as $key)if(!is_string($r[$key]??null)||!preg_match('/^[A-Za-z0-9_-]+$/D',$r[$key]))continue 2;
            if($r['field']===$r['selector'])continue;
            $key=$r['group'].'/'.$r['field'];
            if(isset($out[$key]))$duplicates[$key]=true;
            $out[$key]=$r;
        }
        return array_diff_key($out,$duplicates);
    }
    private static function screen_owner(): int {
        if(!is_admin()||!function_exists('get_current_screen'))return 0;
        $screen=get_current_screen();
        if(!$screen||$screen->base!=='post')return 0;
        global $post;
        return self::id($post->ID??null);
    }
    public static function prepare($args,$field,$provider) {
        $owner=self::screen_owner();
        if(!$owner||!is_array($args)||!is_array($field)||($field['type']??'')!=='repeater'||filter_var($field['repeater_save_separate']??false,FILTER_VALIDATE_BOOLEAN))return $args;
        $group=$field['name']??null;
        foreach(self::contracts($owner) as $contract){
            if($contract['group']!==$group)continue;
            $target=$contract['field'];$selector=$contract['selector'];
            $defs=array_column($field['repeater-fields']??[] ,null,'name');
            if(($defs[$target]['type']??null)!=='select'||filter_var($defs[$target]['is_multiple']??false,FILTER_VALIDATE_BOOLEAN)||!in_array($defs[$selector]['type']??null,['posts','select'],true)||filter_var($defs[$selector]['is_multiple']??false,FILTER_VALIDATE_BOOLEAN)||!isset($args['fields'][$target]))continue;
            // Native CX select cannot render a stored value absent from its options.
            // Seed only existing values (labels contain no foreign object data).
            $saved=get_post_meta($owner,$group,true);$options=[''=>'Select an option'];
            if(!is_array($saved)&&$saved!=='')continue;
            foreach(is_array($saved)?$saved:[] as $row){
                if(!is_array($row))continue 2;
                $value=$row[$target]??'';
                if($value!==''&&!is_string($value)&&!is_int($value))continue 2;
                if((string)$value!=='')$options[(string)$value]='Saved value: '.(string)$value;
            }
            $args['fields'][$target]['options']=$options;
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
        wp_enqueue_script('mad4b-reactive-row-options',plugins_url('assets/reactive-row-options.js',dirname(__DIR__).'/mad4b-jetengine.php'),['jquery'],'1.0.2',true);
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
