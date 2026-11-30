<?php
/** Internal observation of declared TLS trust binding, not a trust issuer or executor. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-database-tls-policy.php';
final class MAD4B_Original313_Database_TLS_Endpoint_Review_V1 {
    const CONTRACT='mad4b.original313.database-tls-endpoint-review.v1';
    private static function digest(string $ca):string {
        if(!str_starts_with($ca,'/')||!is_file($ca)||!is_readable($ca)
            ||filesize($ca)>1048576)throw new RuntimeException('OPTION_TLS_CA_UNAVAILABLE');
        $digest=hash_file('sha256',$ca);
        if(!is_string($digest))throw new RuntimeException('OPTION_TLS_CA_UNAVAILABLE');
        return $digest;
    }
    public static function match(array $declared,string $native_host,string $ca):array {
        if(array_keys($declared)!==['native_host_sha256','endpoint_sha256','ca_sha256'])
            throw new RuntimeException('OPTION_TLS_DECLARED_BINDING_INVALID');
        foreach($declared as $v)
            if(!is_string($v)||!preg_match('/^[a-f0-9]{64}$/D',$v))
                throw new RuntimeException('OPTION_TLS_DECLARED_BINDING_INVALID');
        if(!hash_equals($declared['native_host_sha256'],hash('sha256',$native_host))
            ||!hash_equals($declared['ca_sha256'],self::digest($ca)))
            throw new RuntimeException('OPTION_TLS_DECLARED_BINDING_MISMATCH');
        return ['contract'=>self::CONTRACT,'declared_binding_matched'=>true,
            'original_trust_enrollment_verified'=>false,'authorizing'=>false];
    }
    /** The caller's connected client must already have verified its TLS peer. */
    public static function observe(mysqli $client,array $declared,string $native_host,string $ca):array {
        self::match($declared,$native_host,$ca);
        $before=$client->query('SELECT CONNECTION_ID() AS cid,SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256) AS endpoint_sha256');
        if(!$before)throw new RuntimeException('OPTION_TLS_ENDPOINT_UNAVAILABLE');
        $row=$before->fetch_assoc();$before->free();
        if(!is_array($row)||!is_string($row['endpoint_sha256']??null)
            ||!hash_equals($declared['endpoint_sha256'],$row['endpoint_sha256']))
            throw new RuntimeException('OPTION_TLS_WORDPRESS_ENDPOINT_MISMATCH');
        $tls=MAD4B_Original313_Database_TLS_Policy_V1::observe($client);
        $after=$client->query('SELECT CONNECTION_ID() AS cid,SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256) AS endpoint_sha256');
        if(!$after)throw new RuntimeException('OPTION_TLS_ENDPOINT_UNAVAILABLE');
        $current=$after->fetch_assoc();$after->free();
        if($current!==$row)throw new RuntimeException('OPTION_TLS_SESSION_CHANGED');
        self::match($declared,$native_host,$ca);
        return ['contract'=>self::CONTRACT,'state'=>'DECLARED_ENDPOINT_AND_TLS_OBSERVED',
            'endpoint_sha256'=>$row['endpoint_sha256'],'ca_sha256'=>$declared['ca_sha256'],
            'native_host_sha256'=>$declared['native_host_sha256'],
            'tls_version'=>$tls['tls_version'],'declared_binding_matched'=>true,
            'original_trust_enrollment_verified'=>false,'peer_binding_independently_verified'=>false,
            'operational_transaction_ready'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
