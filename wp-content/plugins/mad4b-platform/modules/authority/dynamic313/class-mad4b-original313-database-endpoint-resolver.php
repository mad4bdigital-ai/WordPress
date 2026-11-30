<?php
/** Pure parsing of the native DB_HOST contract. No DNS, connection, or authority. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Database_Endpoint_Resolver_V1 {
    private static function deny():void {
        throw new RuntimeException('OPTION_SESSION_TRANSPORT_NOT_QUALIFIED');
    }
    public static function resolve(string $value):array {
        if(strlen($value)>512||preg_match('/[\x00-\x20\x7f]/',$value)||str_starts_with($value,'p:'))self::deny();
        $host='';$port=null;$socket=null;$family='dns';
        if(preg_match('~^localhost:(/[^\x00-\x20]{1,240})$~D',$value,$m)){
            return ['host'=>'localhost','port'=>null,'socket'=>$m[1],
                'transport'=>'explicit_local_unix_socket','policy'=>'local_socket_review',
                'authorizing'=>false];
        }
        if(preg_match('/^\[([0-9a-fA-F:]+)\](?::([0-9]{1,5}))?$/D',$value,$m)){
            $host=$m[1];$port=$m[2]??null;
            if(!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6))self::deny();
            $family='ipv6';
        }elseif(filter_var($value,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6)){
            $host=$value;$family='ipv6';
        }elseif(preg_match('/^([A-Za-z0-9.-]+)(?::([0-9]{1,5}))?$/D',$value,$m)){
            $host=$m[1];$port=$m[2]??null;
            if(filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))$family='ipv4';
            elseif(!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)||preg_match('/^[0-9.]+$/D',$host))self::deny();
        }else self::deny();
        if($port!==null&&((int)$port<1||(int)$port>65535))self::deny();
        $port=$port===null?null:(int)$port;
        // Core mysqli can interpret localhost as a socket even with a port.
        // Do not silently reinterpret this configuration as TCP.
        if(strtolower($host)==='localhost'){
            return ['host'=>$host,'port'=>$port,'socket'=>null,
                'transport'=>'implicit_localhost','policy'=>'socket_resolution_required','authorizing'=>false];
        }
        $loopback=$family==='ipv4'?str_starts_with($host,'127.'):
            ($family==='ipv6'&&inet_pton($host)===inet_pton('::1'));
        return ['host'=>$host,'port'=>$port,'socket'=>null,
            'transport'=>($loopback?'loopback_tcp_':'network_tcp_').$family,
            'policy'=>$loopback?'local_tcp_policy_required':'network_tls_policy_required','authorizing'=>false];
    }
}
