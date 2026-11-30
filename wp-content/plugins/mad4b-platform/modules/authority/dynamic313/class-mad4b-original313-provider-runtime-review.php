<?php
/** Observes the existing registry descriptor, not provider readiness or authorization. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Provider_Runtime_Review_V1 {
    private static function source_digest(ReflectionMethod $method):string {
        $path=$method->getFileName();
        if(!$method->isPublic()||!$method->isStatic()||!is_string($path)||is_link($path)||realpath($path)!==$path)
            throw new RuntimeException('PROVIDER_SOURCE_UNQUALIFIED');
        clearstatcache(true,$path);
        $before=stat($path);
        if(!$before||($before['mode']&0170000)!==0100000||$before['uid']!==0
            ||($before['mode']&0022)!==0||$before['size']<1||$before['size']>2097152)
            throw new RuntimeException('PROVIDER_SOURCE_UNQUALIFIED');
        $hash=hash_file('sha256',$path);
        clearstatcache(true,$path);
        $after=stat($path);
        foreach(['dev','ino','uid','gid','mode','size','mtime','ctime'] as $field)
            if(!$after||$before[$field]!==$after[$field])throw new RuntimeException('PROVIDER_SOURCE_CHANGED');
        if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))
            throw new RuntimeException('PROVIDER_SOURCE_UNAVAILABLE');
        return $hash;
    }
    public static function observe():array {
        $base=['contract'=>'mad4b.original313.provider-runtime-observation.v1',
            'operation'=>'company.remote.wpcli.full','provider_callback_invoked'=>false,
            'loaded_opcode_bound'=>false,'provider_readiness_verified'=>false,
            'authorizing'=>false,'execution_performed'=>false];
        $registry='MAD4B_Original_Native_Operation_Providers_V1';
        if(!class_exists($registry,false))return $base+['state'=>'PROVIDER_REGISTRY_UNAVAILABLE'];
        try{
            $profile=$registry::profile($base['operation']);
            if($profile===null)return $base+['state'=>'PROVIDER_NOT_REGISTERED'];
            if(!is_array($profile)||($profile['operation']??null)!==$base['operation']
                ||($profile['authority_family']??null)!=='original_305'
                ||($profile['target_scope']??null)!=='wordpress'
                ||($profile['command_format']??null)!=='wpcli.argv.json.v1'
                ||!is_array($profile['readback']??null)||count($profile['readback'])!==2)
                return $base+['state'=>'PROVIDER_DESCRIPTOR_MISMATCH'];
            $callback=new ReflectionMethod($profile['readback'][0],$profile['readback'][1]);
            $registry_hash=self::source_digest(new ReflectionMethod($registry,'profile'));
            $callback_hash=self::source_digest($callback);
            if($registry::profile($base['operation'])!==$profile)
                return $base+['state'=>'PROVIDER_DESCRIPTOR_CHANGED'];
            return $base+['state'=>'PROVIDER_DESCRIPTOR_OBSERVED',
                'provider'=>$profile['provider'],
                'descriptor_sha256'=>hash('sha256',json_encode($profile,JSON_THROW_ON_ERROR)),
                'registry_file_sha256'=>$registry_hash,'callback_file_sha256'=>$callback_hash,
                'callback_symbol'=>$callback->getDeclaringClass()->getName().'::'.$callback->getName()];
        }catch(Throwable $e){return $base+['state'=>'PROVIDER_OBSERVATION_UNAVAILABLE'];}
    }
}
