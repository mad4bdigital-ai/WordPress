<?php
if (!defined('ABSPATH')) exit;
/** Internal authoritative supplier costs and versioned repricing decisions. No external feeds run here. */
final class Travel_Internal_Rate_Store {
    // Physical identifiers are retained solely for existing storage compatibility.
    // Callers use the neutral logical roles, never a brand-dependent table name.
    private const LEGACY_STORAGE = [
        'supplier_costs'=>'etg_supplier_costs',
        'repricing_policies'=>'etg_repricing_policies',
        'rate_proposals'=>'etg_rate_proposals',
        'rate_sync_state'=>'etg_rate_sync_state',
    ];
    private const LEGACY_SCHEMA_OPTION = 'etg_internal_rate_schema_version';
    private const SCHEMA_VERSION = '0.1.0';

    public static function table_names() {
        global $wpdb;
        return array_map(static fn($suffix)=>$wpdb->prefix.$suffix,self::LEGACY_STORAGE);
    }

    /** Read-only presence observation, not schema parity or pricing certification. */
    public static function schema_status() {
        global $wpdb;
        $missing=[];$unverified=[];
        foreach(self::table_names() as $role=>$table){
            $found=$wpdb->get_var($wpdb->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND TABLE_TYPE='BASE TABLE'",$table));
            if($wpdb->last_error!=='')$unverified[]=$role;
            elseif($found!==$table)$missing[]=$role;
        }
        $version=get_option(self::LEGACY_SCHEMA_OPTION,null);
        return ['contract'=>'travel.internal-rate-store.status.v1','expected_version'=>self::SCHEMA_VERSION,
            'observed_version'=>is_string($version)&&preg_match('/^\d+\.\d+\.\d+$/D',$version)?$version:null,
            'missing_roles'=>$missing,'unverified_roles'=>$unverified,
            'all_base_tables_observed'=>!$missing&&!$unverified,
            'full_schema_verified'=>false,'pricing_ready'=>false];
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $charset=$wpdb->get_charset_collate();$tables=self::table_names();
        $schemas=[
            "CREATE TABLE {$tables['supplier_costs']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                supplier_key varchar(96) NOT NULL,
                supplier_sku varchar(96) NOT NULL,
                service_type varchar(32) NOT NULL,
                source_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
                currency char(3) NOT NULL,
                travel_from date NOT NULL,
                travel_to date NOT NULL,
                cost decimal(18,4) NOT NULL,
                revision bigint(20) unsigned NOT NULL DEFAULT 1,
                source_kind varchar(24) NOT NULL DEFAULT 'internal',
                source_ref varchar(191) NOT NULL DEFAULT '',
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY supplier_rate (supplier_key,supplier_sku,travel_from,travel_to,currency),
                KEY source_post (service_type,source_post_id)
            ) $charset;",
            "CREATE TABLE {$tables['repricing_policies']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                policy_key varchar(96) NOT NULL,
                service_type varchar(32) NOT NULL,
                scope_sku varchar(96) NOT NULL DEFAULT '',
                policy_kind varchar(40) NOT NULL,
                policy_value decimal(18,4) NOT NULL,
                priority int NOT NULL DEFAULT 0,
                active_from date DEFAULT NULL,
                active_to date DEFAULT NULL,
                enabled tinyint(1) NOT NULL DEFAULT 0,
                revision bigint(20) unsigned NOT NULL DEFAULT 1,
                PRIMARY KEY  (id),
                UNIQUE KEY policy_key (policy_key),
                KEY rules_lookup (service_type,enabled,priority)
            ) $charset;",
            "CREATE TABLE {$tables['rate_proposals']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                cost_id bigint(20) unsigned NOT NULL,
                cost_revision bigint(20) unsigned NOT NULL,
                pricing_revision varchar(80) NOT NULL,
                proposed_amount decimal(18,4) NOT NULL,
                currency char(3) NOT NULL,
                applied_rules longtext NOT NULL,
                state varchar(24) NOT NULL DEFAULT 'pending',
                created_at datetime NOT NULL,
                reviewed_at datetime DEFAULT NULL,
                reviewer_id bigint(20) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                KEY cost_history (cost_id,created_at),
                KEY review_queue (state,created_at)
            ) $charset;",
            "CREATE TABLE {$tables['rate_sync_state']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                connector_key varchar(96) NOT NULL,
                cursor_value varchar(191) NOT NULL DEFAULT '',
                last_checked_at datetime DEFAULT NULL,
                last_success_at datetime DEFAULT NULL,
                sync_enabled tinyint(1) NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                UNIQUE KEY connector_key (connector_key)
            ) $charset;"
        ];
        foreach($schemas as $sql){
            dbDelta($sql);
            if($wpdb->last_error!=='')return new WP_Error('travel_internal_rate_schema_write_failed','Internal rate schema migration failed');
        }
        if(!self::schema_status()['all_base_tables_observed'])return new WP_Error('travel_internal_rate_schema_incomplete','Internal rate schema table presence not verified');
        update_option(self::LEGACY_SCHEMA_OPTION,self::SCHEMA_VERSION,false);
        if(get_option(self::LEGACY_SCHEMA_OPTION)!==self::SCHEMA_VERSION)return new WP_Error('travel_internal_rate_schema_version_unverified','Internal rate schema version readback failed');
        return true;
    }
    public static function upsert_cost($data) {
        global $wpdb;
        if (!is_array($data)) return new WP_Error('etg_cost_payload','Invalid cost payload');
        foreach(['supplier_key','supplier_sku','service_type','currency','travel_from','travel_to','cost'] as $k)if(!isset($data[$k]) || $data[$k]==='')return new WP_Error('etg_missing_cost_field',$k);
        foreach(['supplier_key','supplier_sku'] as $k)if(!preg_match('/^[A-Za-z0-9._:-]{1,96}$/D',(string)$data[$k]))return new WP_Error('etg_cost_identity','Invalid identity');
        if(!in_array($data['service_type'],['tour','property','transport'],true) || !preg_match('/^[A-Z]{3}$/D',(string)$data['currency']))return new WP_Error('etg_cost_class','Invalid service/currency');
        foreach(['travel_from','travel_to'] as $k){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$data[$k]);if(!$d||$d->format('Y-m-d')!==$data[$k])return new WP_Error('etg_cost_date','Invalid date');}
        if($data['travel_from']>$data['travel_to'] || !is_numeric($data['cost']) || !is_finite((float)$data['cost']) || (float)$data['cost']<0 || (float)$data['cost']>1000000000)return new WP_Error('etg_cost_amount','Invalid dates or amount');
        $table=self::table_names()['supplier_costs'];
        $key=['supplier_key'=>(string)$data['supplier_key'],'supplier_sku'=>(string)$data['supplier_sku'],'travel_from'=>$data['travel_from'],'travel_to'=>$data['travel_to'],'currency'=>$data['currency']];
        $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE supplier_key=%s AND supplier_sku=%s AND travel_from=%s AND travel_to=%s AND currency=%s",...array_values($key)),ARRAY_A);
        $record=$key+['service_type'=>$data['service_type'],'source_post_id'=>absint($data['source_post_id']??0),'cost'=>number_format((float)$data['cost'],4,'.',''),'source_kind'=>'internal','source_ref'=>'','updated_at'=>current_time('mysql',true)];
        if($existing){
            // Preserve existing review trail, bump revision only on substantive changes.
            if($existing['cost']==$record['cost'] && $existing['service_type']===$record['service_type'] && (int)$existing['source_post_id']===$record['source_post_id'])return (int)$existing['id'];
            $record['revision']=(int)$existing['revision']+1;
            $ok=$wpdb->update($table,$record,['id'=>(int)$existing['id']]);return $ok===false?new WP_Error('etg_db_update',$wpdb->last_error):(int)$existing['id'];
        }
        $record['revision']=1;$ok=$wpdb->insert($table,$record);
        return $ok===false?new WP_Error('etg_db_insert',$wpdb->last_error):(int)$wpdb->insert_id;
    }
}
