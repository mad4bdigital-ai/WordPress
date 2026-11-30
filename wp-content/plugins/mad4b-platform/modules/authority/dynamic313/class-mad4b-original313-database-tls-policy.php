<?php
/** TLS client mechanics only. Caller must independently bind the trusted CA to the native endpoint. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Database_TLS_Policy_V1 {
    public static function configure(mysqli $client,string $trusted_ca):int {
        if(!extension_loaded('mysqlnd')||!defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')
            ||!defined('MYSQLI_CLIENT_SSL')||!str_starts_with($trusted_ca,'/')
            ||!is_file($trusted_ca)||!is_readable($trusted_ca))
            throw new RuntimeException('OPTION_TLS_TRUST_INPUT_UNAVAILABLE');
        // No fallback to an unverified or plaintext connection. The CA path
        // is input, not evidence of enrollment or a provider trust decision.
        if(!$client->ssl_set(null,null,$trusted_ca,null,null)
            ||!$client->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT,true))
            throw new RuntimeException('OPTION_TLS_VERIFICATION_SETUP_FAILED');
        return MYSQLI_CLIENT_SSL;
    }
    public static function observe(mysqli $client):array {
        $status=[];
        foreach(['Ssl_cipher','Ssl_version'] as $name){
            $result=$client->query("SHOW SESSION STATUS LIKE '$name'");
            if(!$result)throw new RuntimeException('OPTION_TLS_SESSION_STATUS_UNAVAILABLE');
            $row=$result->fetch_assoc();$result->free();
            if(!is_array($row)||($row['Variable_name']??null)!==$name||!is_string($row['Value']??null))
                throw new RuntimeException('OPTION_TLS_SESSION_STATUS_UNAVAILABLE');
            $status[$name]=$row['Value'];
        }
        if($status['Ssl_cipher']===''||!in_array($status['Ssl_version'],['TLSv1.2','TLSv1.3'],true))
            throw new RuntimeException('OPTION_TLS_SESSION_POLICY_MISMATCH');
        return ['tls_negotiated'=>true,'tls_version'=>$status['Ssl_version'],
            'peer_trust_enrollment_verified'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
