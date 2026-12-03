<?php
/** Read-only connection qualification. No handle escapes; fixed read-only transaction, no mutation. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-storage-preflight.php';
require_once __DIR__.'/class-mad4b-original313-database-endpoint-resolver.php';
require_once __DIR__.'/class-mad4b-original313-option-trigger-review.php';
final class MAD4B_Original313_Dedicated_Session_Review_V1 {
    const CONTRACT='mad4b.original313.dedicated-session-review.v1';
    private const SQL='SELECT CONNECTION_ID() AS cid,DATABASE() AS dbname,@@hostname AS host,@@port AS port,@@server_id AS sid,VERSION() AS version,@@read_only AS ro,@@autocommit AS ac';
    private static function endpoint(string $host):array {
        $endpoint=MAD4B_Original313_Database_Endpoint_Resolver_V1::resolve($host);
        if($endpoint['policy']!=='local_socket_review'
            &&!($endpoint['policy']==='local_tcp_policy_required'&&$endpoint['port']!==null))
            throw new RuntimeException('OPTION_SESSION_TRANSPORT_NOT_QUALIFIED');
        return $endpoint;
    }
    /** Public metadata only; never expose DB_HOST or credentials. */
    public static function connection_profile():array {
        if(!defined('DB_HOST')||!is_string(DB_HOST))
            throw new RuntimeException('OPTION_SESSION_WORDPRESS_CONFIG_REQUIRED');
        $endpoint=MAD4B_Original313_Database_Endpoint_Resolver_V1::resolve(DB_HOST);
        return ['transport'=>$endpoint['transport'],'policy'=>$endpoint['policy'],
            'explicit_port'=>$endpoint['port']!==null,
            'client_flags_present'=>defined('MYSQL_CLIENT_FLAGS')&&MYSQL_CLIENT_FLAGS!==0,
            'connection_established'=>false,'authorizing'=>false];
    }

    private static function transaction_state(mysqli $db):int {
        $result=$db->query('SELECT @@in_transaction');
        if(!$result)throw new RuntimeException('OPTION_SESSION_TRANSACTION_STATE_UNAVAILABLE');
        $row=$result->fetch_row();$result->free();
        if(!is_array($row)||!in_array((string)$row[0],['0','1'],true))
            throw new RuntimeException('OPTION_SESSION_TRANSACTION_STATE_UNAVAILABLE');
        return (int)$row[0];
    }
    private static function session_identity(mysqli $db):array {
        $result=$db->query(self::SQL);
        if(!$result)throw new RuntimeException('OPTION_SESSION_IDENTITY_UNAVAILABLE');
        $row=$result->fetch_assoc();$result->free();
        if(!is_array($row))throw new RuntimeException('OPTION_SESSION_IDENTITY_UNAVAILABLE');
        return $row;
    }
    /** Internal digest snapshot; only typed original option names reach this method. */
    private static function snapshot(mysqli $db,string $table,array $names):array {
        if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)||!$names||count($names)>32||count(array_unique($names))!==count($names))
            throw new RuntimeException('OPTION_SESSION_SNAPSHOT_SCOPE_INVALID');
        foreach($names as $name)
            if(!is_string($name)||!preg_match('/^[a-z0-9_-]{1,191}$/D',$name))
                throw new RuntimeException('OPTION_SESSION_SNAPSHOT_SCOPE_INVALID');
        $marks=implode(',',array_fill(0,count($names),'?'));
        $st=$db->prepare("SELECT option_name,SHA2(CAST(option_value AS BINARY),256),autoload FROM `$table` WHERE option_name IN ($marks)");
        if(!$st)throw new RuntimeException('OPTION_SESSION_SNAPSHOT_READ_FAILED');
        $values=array_values($names);$out=array_fill_keys(array_keys($names),null);
        try{
            if(!$st->bind_param(str_repeat('s',count($values)),...$values)||!$st->execute()||!$st->bind_result($physical,$hash,$autoload))
                throw new RuntimeException('OPTION_SESSION_SNAPSHOT_READ_FAILED');
            while(($found=$st->fetch())===true){
                $role=array_search($physical,$names,true);
                if($role===false||$out[$role]!==null||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
                    ||!in_array($autoload,['yes','no','on','off','auto','auto-on','auto-off'],true))
                    throw new RuntimeException('OPTION_SESSION_SNAPSHOT_ROW_INVALID');
                $out[$role]=['value_sha256'=>$hash,'autoload'=>$autoload];
            }
            if($found!==null)throw new RuntimeException('OPTION_SESSION_SNAPSHOT_READ_FAILED');
        }finally{$st->close();}
        return $out;
    }
    /** Only account existence and digests of site-specific authorization metadata.
     * No login names, password fields, email addresses, raw metadata or credentials.
     */
    private static function user_snapshot(mysqli $db,array $ids):array {
        global $wpdb;
        if(is_multisite()||!$ids||count($ids)>64||array_values(array_unique($ids))!==$ids
            ||!preg_match('/^[A-Za-z0-9_]{1,48}$/D',$wpdb->prefix)
            ||$wpdb->users!==$wpdb->prefix.'users'||$wpdb->usermeta!==$wpdb->prefix.'usermeta')
            throw new RuntimeException('USER_AUTHORITY_SCOPE_NOT_QUALIFIED');
        foreach($ids as $id)if(!is_int($id)||$id<1)throw new RuntimeException('USER_AUTHORITY_ID_INVALID');
        $out=[];
        $users=$db->prepare("SELECT ID FROM `{$wpdb->users}` WHERE ID=?");
        $meta=$db->prepare("SELECT meta_key,SHA2(CAST(meta_value AS BINARY),256) FROM `{$wpdb->usermeta}` WHERE user_id=? AND meta_key IN (?,?) ORDER BY umeta_id LIMIT 3");
        if(!$users||!$meta)throw new RuntimeException('USER_AUTHORITY_READ_FAILED');
        try{
            $cap=$wpdb->prefix.'capabilities';$level=$wpdb->prefix.'user_level';
            foreach($ids as $id){
                if(!$users->bind_param('i',$id)||!$users->execute()||!$users->bind_result($found))
                    throw new RuntimeException('USER_AUTHORITY_READ_FAILED');
                $has=$users->fetch();
                if($has===false||($has===true&&((int)$found!==$id||$users->fetch()!==null)))
                    throw new RuntimeException('USER_AUTHORITY_READ_FAILED');
                $users->free_result();
                $row=['exists'=>$has===true,'capabilities_sha256'=>null,'user_level_sha256'=>null];
                if(!$meta->bind_param('iss',$id,$cap,$level)||!$meta->execute()||!$meta->bind_result($key,$hash))
                    throw new RuntimeException('USER_AUTHORITY_READ_FAILED');
                while(($next=$meta->fetch())===true){
                    $role=$key===$cap?'capabilities_sha256':($key===$level?'user_level_sha256':null);
                    if($role===null||$row[$role]!==null||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))
                        throw new RuntimeException('USER_AUTHORITY_META_AMBIGUOUS');
                    $row[$role]=$hash;
                }
                if($next!==null)throw new RuntimeException('USER_AUTHORITY_READ_FAILED');
                $meta->free_result();
                $out[(string)$id]=$row;
            }
        }finally{$users->close();$meta->close();}
        return $out;
    }
    /** Fixed read-only transaction; deliberately no callback or arbitrary SQL. */
    private static function transaction_review(mysqli $db,array $session,string $table,array $names=[],array $ids=[]):array {
        if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)
            ||self::transaction_state($db)!==0||self::session_identity($db)!==$session)
            throw new RuntimeException('OPTION_SESSION_TRANSACTION_PREIMAGE_MISMATCH');
        if($names){
            $isolation=$db->query('SELECT @@tx_isolation');
            if(!$isolation)throw new RuntimeException('OPTION_SESSION_SNAPSHOT_ISOLATION_UNAVAILABLE');
            $level=$isolation->fetch_row();$isolation->free();
            if(($level[0]??null)!=='REPEATABLE-READ')throw new RuntimeException('OPTION_SESSION_SNAPSHOT_ISOLATION_NOT_QUALIFIED');
        }
        if(!$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY|($names?MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT:0)))
            throw new RuntimeException('OPTION_SESSION_TRANSACTION_BEGIN_FAILED');
        $triggers=MAD4B_Original313_Option_Trigger_Review_V1::observe($db,$table);
        if($names)$triggers['rows']=self::snapshot($db,$table,$names);
        if($ids)$triggers['user_rows']=self::user_snapshot($db,$ids);
        if(self::transaction_state($db)!==1||self::session_identity($db)!==$session)
            throw new RuntimeException('OPTION_SESSION_TRANSACTION_CONTINUITY_FAILED');
        if(!$db->rollback())throw new RuntimeException('OPTION_SESSION_TRANSACTION_RELEASE_UNCONFIRMED');
        if(self::transaction_state($db)!==0||self::session_identity($db)!==$session)
            throw new RuntimeException('OPTION_SESSION_TRANSACTION_RELEASE_UNCONFIRMED');
        return $triggers;
    }

    public static function observe():array {return self::observe_scope([]);}
    /** No arbitrary names/SQL/connection escape. Does not verify signatures or authorize. */
    public static function observe_recovery(array $proof,array $job):array {
        require_once __DIR__.'/class-mad4b-original313-receipt-recovery-readback.php';
        $names=MAD4B_Original313_Receipt_Recovery_Readback_V1::governance_names($proof,$job);
        $result=self::observe_scope($names);
        return $result+['scope_sha256'=>hash('sha256',json_encode($names,JSON_THROW_ON_ERROR)),
            'snapshot_consistency_verified'=>true,'authority_verified'=>false];
    }
    /** One independent consistent snapshot of the dynamically discovered physical scope.
     * No execution or arbitrary name input; repeat discovery after session release.
     */
    public static function observe_linked_recovery(array $proof,array $job):array {
        require_once __DIR__.'/class-mad4b-original313-linked-authority-review.php';
        $graph=MAD4B_Original313_Linked_Authority_Review_V1::class;
        $first=$graph::capture_full($proof,$job);
        $snapshot=self::observe_scope($first['names']);
        $last=$graph::capture_full($proof,$job);
        $observed=$first['observation'];
        if($first!==$last||$snapshot['rows']!==$observed['rows']
            ||$snapshot['writer_server_sha256']!==$observed['writer_server_sha256'])
            throw new RuntimeException('LINKED_AUTHORITY_SNAPSHOT_CHANGED');
        return $snapshot+['scope_sha256'=>$observed['scope_sha256'],
            'physical_count'=>$observed['physical_count'],'linked_edges'=>$observed['edges'],
            'linked_issues'=>$observed['issues'],'missing_roles'=>$observed['missing_roles'],
            'linked_observation_state'=>$observed['state'],'snapshot_consistency_verified'=>true,
            'complete_dependency_graph'=>false,'authority_verified'=>false,'write_transaction_bound'=>false];
    }
    /** Observe the normal WP object/metadata path. No capability is granted,
     * no role is changed and no filter is installed or removed.
     */
    private static function compare_user_view(array $snapshot,array $ids):array {
        global $wpdb;
        $role_row=$snapshot['rows']['user_roles']??null;
        $roles=wp_roles()->roles;
        $role_match=is_array($roles)&&is_array($role_row)
            &&hash('sha256',serialize($roles))===$role_row['value_sha256'];
        $changed=0;$sample=[];
        foreach($ids as $id){
            $stored=$snapshot['user_rows'][$id];
            $user=get_user_by('id',$id);
            $exists=$user instanceof WP_User&&$user->exists()&&(int)$user->ID===$id;
            $match=$exists===$stored['exists'];
            foreach(['capabilities','user_level'] as $kind){
                $values=get_user_meta($id,$wpdb->prefix.$kind,false);
                $expected=$stored[$kind.'_sha256'];
                if(!is_array($values)||count($values)>1){$match=false;continue;}
                if(!$values){if($expected!==null)$match=false;continue;}
                $v=$values[0];
                if(!is_array($v)&&!is_scalar($v)){$match=false;continue;}
                $bytes=maybe_serialize($v);
                if(!is_scalar($bytes)||hash('sha256',(string)$bytes)!==$expected)$match=false;
            }
            if($exists){
                if(!is_array($user->caps)||hash('sha256',serialize($user->caps))!==$stored['capabilities_sha256'])$match=false;
                // These are observations of the normal runtime, not admission results.
                $sample[]=['exists'=>true,'manage_options'=>user_can($user,'manage_options'),
                    'activate_plugins'=>user_can($user,'activate_plugins')];
            }else $sample[]=['exists'=>false];
            if(!$match)$changed++;
        }
        return ['state'=>($changed||!$role_match)?'USER_RUNTIME_VIEW_MISMATCH_HOLD':'USER_RUNTIME_VIEW_MATCHED_OBSERVED',
            'changed_user_count'=>$changed,'role_view_matched'=>$role_match,
            'runtime_sample_sha256'=>hash('sha256',json_encode($sample,JSON_THROW_ON_ERROR)),
            'effective_capabilities_verified'=>false,'evaluator_reads_bound'=>false,'authorizing'=>false];
    }
    /** Typed recovery user scope follows the original enrolled-owner enumeration.
     * Storage observations cannot establish effective WordPress capabilities.
     */
    public static function observe_user_recovery(array $proof,array $job):array {
        global $wpdb;
        require_once __DIR__.'/class-mad4b-original313-receipt-recovery-readback.php';
        $all=MAD4B_Original313_Receipt_Recovery_Readback_V1::governance_names($proof,$job);
        if(!class_exists('MAD4B_SCP_Site_Profile',false)||is_multisite()
            ||!is_int($job['central_principal_id']??null)||$job['central_principal_id']<1)
            throw new RuntimeException('USER_AUTHORITY_SCOPE_NOT_QUALIFIED');
        $names=array_intersect_key($all,array_flip(['job','profile','legacy_profile','home','siteurl','members','managers','assignments']));
        $names['user_roles']=$wpdb->prefix.'user_roles';
        $reader=MAD4B_Original313_Option_Storage_Readback_V1::class;
        $first=$reader::observe($names);
        if(get_option($names['job'],false)!==$job
            ||hash('sha256',serialize($job))!==($first['rows']['job']['value_sha256']??null))
            throw new RuntimeException('USER_AUTHORITY_JOB_VIEW_CHANGED');
        $ids=MAD4B_SCP_Site_Profile::oauth_user_ids();
        if(!is_array($ids)||count($ids)>63)throw new RuntimeException('USER_AUTHORITY_SCOPE_CAPACITY_HOLD');
        $ids[]=$job['central_principal_id'];
        foreach($ids as $id)if(!is_int($id)||$id<1)throw new RuntimeException('USER_AUTHORITY_ID_INVALID');
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        $snapshot=self::observe_scope($names,$ids);
        $runtime_view=self::compare_user_view($snapshot,$ids);
        $after=self::observe_scope($names,$ids);
        if($after['rows']!==$snapshot['rows']||$after['user_rows']!==$snapshot['user_rows']
            ||$after['writer_server_sha256']!==$snapshot['writer_server_sha256'])
            throw new RuntimeException('USER_AUTHORITY_STORAGE_CHANGED');
        $again=MAD4B_SCP_Site_Profile::oauth_user_ids();
        if(!is_array($again))throw new RuntimeException('USER_AUTHORITY_SCOPE_CHANGED');
        $again[]=$job['central_principal_id'];$again=array_values(array_unique($again));sort($again,SORT_NUMERIC);
        if($again!==$ids||$reader::observe($names)!==$first||$snapshot['rows']!==$first['rows']
            ||$snapshot['writer_server_sha256']!==$first['writer_server_sha256'])
            throw new RuntimeException('USER_AUTHORITY_SCOPE_CHANGED');
        // Return aggregate diagnostics only; user IDs and metadata hashes remain internal.
        $missing=0;$without_caps=0;
        foreach($snapshot['user_rows'] as $row){
            if(!$row['exists'])$missing++;
            if($row['capabilities_sha256']===null)$without_caps++;
        }
        return ['contract'=>'mad4b.original313.user-authority-storage-observation.v1',
            'state'=>($missing||$without_caps||$snapshot['rows']['user_roles']===null)?'USER_AUTHORITY_STORAGE_INCOMPLETE':'USER_AUTHORITY_STORAGE_OBSERVED',
            'user_count'=>count($ids),'missing_users'=>$missing,'missing_capability_rows'=>$without_caps,
            'role_definition_present'=>$snapshot['rows']['user_roles']!==null,'runtime_view'=>$runtime_view,
            'storage_scope_sha256'=>hash('sha256',json_encode([$first['scope_sha256'],$ids],JSON_THROW_ON_ERROR)),
            'storage_snapshot_sha256'=>hash('sha256',json_encode([$snapshot['rows'],$snapshot['user_rows']],JSON_THROW_ON_ERROR)),
            'writer_server_sha256'=>$snapshot['writer_server_sha256'],'read_only_snapshot_verified'=>true,
            'effective_capabilities_verified'=>false,'profile_cache_bound'=>false,
            'write_transaction_bound'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
    private static function observe_scope(array $names,array $ids=[]):array {
        global $wpdb;
        foreach(['DB_HOST','DB_NAME','DB_USER','DB_PASSWORD'] as $key)
            if(!defined($key)||!is_string(constant($key)))
                throw new RuntimeException('OPTION_SESSION_WORDPRESS_CONFIG_REQUIRED');
        if(!extension_loaded('mysqlnd')||!class_exists('mysqli')||
            (defined('MYSQL_CLIENT_FLAGS')&&MYSQL_CLIENT_FLAGS!==0))
            throw new RuntimeException('OPTION_SESSION_CLIENT_POLICY_NOT_QUALIFIED');
        $endpoint=self::endpoint(DB_HOST);
        $host=$endpoint['host'];$socket=$endpoint['socket'];$port=$endpoint['port']??0;
        if($endpoint['transport']==='loopback_tcp_ipv6')$host='['.$host.']';
        if(!isset($wpdb->dbhost)||$wpdb->dbhost!==DB_HOST)
            throw new RuntimeException('OPTION_SESSION_CONFIG_SCOPE_MISMATCH');
        $meta=MAD4B_Original313_Option_Storage_Preflight_V1::observe();
        if($meta['state']!=='STORAGE_METADATA_MATCHED')
            throw new RuntimeException('OPTION_SESSION_STORAGE_NOT_QUALIFIED');
        $writer=MAD4B_SCP_Database_Topology::assert_write_ready(true);
        if(is_wp_error($writer)||$writer['connection_fingerprint']!==$meta['writer_connection_sha256'])
            throw new RuntimeException('OPTION_SESSION_WRITER_CHANGED');
        $before=$wpdb->get_row(self::SQL,ARRAY_A);
        if($wpdb->last_error!==''||!is_array($before)||$before['dbname']!==DB_NAME
            ||(int)$before['cid']!==$writer['connection_id']||(string)$before['ac']!=='1')
            throw new RuntimeException('OPTION_SESSION_WORDPRESS_WRITER_MISMATCH');
        // WordPress may negotiate TLS even with zero explicit flags. Never
        // reconnect a TLS session as an unqualified plaintext transport.
        $tls=$wpdb->get_row("SHOW SESSION STATUS LIKE 'Ssl_cipher'",ARRAY_A);
        if($wpdb->last_error!==''||!is_array($tls)||!array_key_exists('Value',$tls)||$tls['Value']!=='')
            throw new RuntimeException('OPTION_SESSION_TLS_POLICY_REQUIRED');
        if(is_wp_error(MAD4B_SCP_Database_Topology::assert_same_writer($writer)))
            throw new RuntimeException('OPTION_SESSION_WRITER_CHANGED');
        $db=mysqli_init();
        if(!$db)throw new RuntimeException('OPTION_SESSION_CLIENT_UNAVAILABLE');
        try{
            if(!$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,3)
                ||!@$db->real_connect($host,DB_USER,DB_PASSWORD,DB_NAME,$port,$socket,0))
                throw new RuntimeException('OPTION_SESSION_CONNECT_FAILED');
            if(!$db->set_charset('utf8mb4'))
                throw new RuntimeException('OPTION_SESSION_CHARSET_FAILED');
            $result=$db->query(self::SQL);
            if(!$result)throw new RuntimeException('OPTION_SESSION_IDENTITY_UNAVAILABLE');
            $session=$result->fetch_assoc();$result->free();
            if(!is_array($session)||(int)$session['cid']<1||(int)$session['cid']===(int)$before['cid']
                ||(string)$session['ac']!=='1'||(string)$session['ro']!=='0')
                throw new RuntimeException('OPTION_SESSION_NOT_INDEPENDENT_WRITER');
            foreach(['dbname','host','port','sid','version','ro'] as $key)
                if((string)$session[$key]!==(string)$before[$key])
                    throw new RuntimeException('OPTION_SESSION_PHYSICAL_WRITER_MISMATCH');
            $triggers=self::transaction_review($db,$session,$wpdb->options,$names,$ids);
            $after=self::session_identity($db);
            if($after!==$session||is_wp_error(MAD4B_SCP_Database_Topology::assert_same_writer($writer))
                ||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
                throw new RuntimeException('OPTION_SESSION_WRITER_CHANGED');
            return ['contract'=>self::CONTRACT,'state'=>'DEDICATED_READ_SESSION_MATCHED',
                'transport'=>$endpoint['transport'],'writer_server_sha256'=>$writer['server_fingerprint'],
                'distinct_session_verified'=>true,'same_observed_server_verified'=>true,
                'read_only_transaction_verified'=>true,'same_session_release_verified'=>true,
                'visible_trigger_count'=>$triggers['visible_trigger_count'],'trigger_review_state'=>$triggers['state'],'trigger_visibility_complete'=>false,
                'trigger_policy_verified'=>false,'operational_transaction_ready'=>false,
                'authorizing'=>false,'mutation_performed'=>false]+($names?['rows'=>$triggers['rows']]:[])+($ids?['user_rows'=>$triggers['user_rows']]:[]);
        }catch(mysqli_sql_exception $e){
            // Do not expose connection strings, credentials or SQL driver diagnostics.
            throw new RuntimeException('OPTION_SESSION_DRIVER_FAILURE');
        }finally{
            try{$db->close();}catch(Throwable $ignored){}
        }
    }
}
