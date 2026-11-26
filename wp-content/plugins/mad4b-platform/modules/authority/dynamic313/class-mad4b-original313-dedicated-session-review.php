<?php
/** Read-only connection qualification. No handle escapes, no transaction or mutation. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-storage-preflight.php';
require_once __DIR__.'/class-mad4b-original313-database-endpoint-resolver.php';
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

    public static function observe():array {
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
            $st=$db->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?');
            if(!$st)throw new RuntimeException('OPTION_SESSION_TRIGGER_OBSERVATION_UNAVAILABLE');
            try{
                $name=$wpdb->options;
                if(!$st->bind_param('s',$name)||!$st->execute()||!$st->bind_result($count)||$st->fetch()!==true)
                    throw new RuntimeException('OPTION_SESSION_TRIGGER_OBSERVATION_UNAVAILABLE');
            }finally{$st->close();}
            $result=$db->query(self::SQL);
            if(!$result)throw new RuntimeException('OPTION_SESSION_IDENTITY_UNAVAILABLE');
            $after=$result->fetch_assoc();$result->free();
            if($after!==$session||is_wp_error(MAD4B_SCP_Database_Topology::assert_same_writer($writer))
                ||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
                throw new RuntimeException('OPTION_SESSION_WRITER_CHANGED');
            return ['contract'=>self::CONTRACT,'state'=>'DEDICATED_READ_SESSION_MATCHED',
                'transport'=>$endpoint['transport'],'writer_server_sha256'=>$writer['server_fingerprint'],
                'distinct_session_verified'=>true,'same_observed_server_verified'=>true,
                'visible_trigger_count'=>(int)$count,'trigger_visibility_complete'=>false,
                'trigger_policy_verified'=>false,'operational_transaction_ready'=>false,
                'authorizing'=>false,'mutation_performed'=>false];
        }catch(mysqli_sql_exception $e){
            // Do not expose connection strings, credentials or SQL driver diagnostics.
            throw new RuntimeException('OPTION_SESSION_DRIVER_FAILURE');
        }finally{
            try{$db->close();}catch(Throwable $ignored){}
        }
    }
}
