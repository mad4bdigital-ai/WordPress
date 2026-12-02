<?php
defined('ABSPATH') || exit;
/**
 * Scoped transaction for the native CX separate-field projection.
 * Does not own a post save or a transaction started by another component.
 */
final class MAD4B_JetEngine_Repeater_Projection_Save_V1 {
    public static function plan(string $group,array $field,$value,$provider,array $registered) {
        if(($field['type']??null)!=='repeater'||empty($field['save_separate'])||!is_array($field['fields']??null)
            ||!is_callable([$provider,'get_repeater_separate_field_key']))return new WP_Error('row_projection_native_contract_unavailable');
        if($value!==false&&!is_array($value))return new WP_Error('row_projection_invalid_rows');
        $keys=[];$expected=[];
        foreach($field['fields'] as $name=>$def){
            $key=$provider->get_repeater_separate_field_key($group,$name);
            if(!is_string($key)||$key===''||$key===$group||isset($expected[$key])||in_array($key,$registered,true))
                return new WP_Error('row_projection_key_collision');
            $keys[$name]=$key;$expected[$key]=[];
        }
        foreach(is_array($value)?$value:[] as $row){
            if(!is_array($row))return new WP_Error('row_projection_invalid_row');
            foreach($row as $name=>$v){
                if(!isset($keys[$name]))return new WP_Error('row_projection_unknown_child');
                $expected[$keys[$name]][]=maybe_serialize(wp_unslash($v));
            }
        }
        $expected[$group]=[maybe_serialize(wp_unslash($value))];
        // WordPress stores false as an empty string, not a serialized boolean.
        foreach($expected as &$rows){$rows=array_map(static fn($v)=>(string)$v,$rows);}unset($rows);
        return $expected;
    }
    public static function execute(int $owner,string $group,array $field,$value,$provider,array $registered) {
        global $wpdb;
        if(!current_user_can('edit_post',$owner)||!is_callable([$provider,'save_repeater_separate_fields'])
            ||!is_callable([$provider,'delete_repeater_separate_fields']))return new WP_Error('row_projection_native_save_unavailable');
        $expected=self::plan($group,$field,$value,$provider,$registered);
        if(is_wp_error($expected))return $expected;
        foreach([$wpdb->posts,$wpdb->postmeta] as $table){
            if(!preg_match('/^[A-Za-z0-9_]+$/D',$table)||strtoupper((string)$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table)))!=='INNODB')
                return new WP_Error('row_projection_transaction_unavailable');
        }
        if((string)$wpdb->get_var('SELECT @@in_transaction')!=='0'||$wpdb->query('START TRANSACTION')===false)
            return new WP_Error('row_projection_transaction_unavailable');
        $committed=false;
        try{
            if((int)$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE",$owner))!==$owner||$wpdb->last_error)
                return new WP_Error('row_projection_owner_lock_failed');
            $locked=$wpdb->get_results($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d FOR UPDATE",$owner),ARRAY_A);
            if(!is_array($locked)||$wpdb->last_error)return new WP_Error('row_projection_meta_lock_failed');
            wp_cache_delete($owner,'post_meta');
            $before=get_post_meta($owner,$group,false);
            if(!is_array($before)||count($before)>1)return new WP_Error('row_projection_parent_ambiguous');
            $validation=MAD4B_JetEngine_Reactive_Row_Options_V1::validate_rows($owner,$group,$before[0]??[],$value);
            if(is_wp_error($validation))return $validation;
            if($value===false)$provider->delete_repeater_separate_fields($owner,$group,$field);
            else $provider->save_repeater_separate_fields($owner,$group,$value,$field);
            if($wpdb->last_error)return new WP_Error('row_projection_native_write_failed');
            update_post_meta($owner,$group,$value);
            if($wpdb->last_error)return new WP_Error('row_projection_parent_write_failed');
            $rows=$wpdb->get_results($wpdb->prepare("SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$owner),ARRAY_A);
            if(!is_array($rows)||$wpdb->last_error)return new WP_Error('row_projection_readback_failed');
            $actual=array_fill_keys(array_keys($expected),[]);
            foreach($rows as $r)if(array_key_exists($r['meta_key'],$actual))$actual[$r['meta_key']][]=(string)$r['meta_value'];
            if($actual!==$expected)return new WP_Error('row_projection_readback_mismatch');
            if((string)$wpdb->get_var('SELECT @@in_transaction')!=='1')return new WP_Error('row_projection_transaction_lost');
            if($wpdb->query('COMMIT')===false)return new WP_Error('row_projection_commit_uncertain');
            $committed=true;return true;
        }catch(Throwable $e){return new WP_Error('row_projection_execution_failed');}
        finally{
            if(!$committed)$wpdb->query('ROLLBACK');
            wp_cache_delete($owner,'post_meta');
        }
    }
}
