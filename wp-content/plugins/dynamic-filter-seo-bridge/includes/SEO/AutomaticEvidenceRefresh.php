<?php
namespace DynamicFilterSEOBridge\SEO;

/** Request a public page on this site's exact origin. HTTP status is not evidence. */
final class AutomaticEvidenceRefresh {
    public static function eligibleUrl(string $url,string $home,string $language):bool{
        if(strlen($url)>8192||preg_match('/[\x00-\x20\x7f\\\\]/',$url))return false;
        $u=parse_url($url);$h=parse_url($home);
        if(!is_array($u)||!is_array($h)||empty($u['host'])||empty($h['host'])
            || isset($u['user'])||isset($u['pass'])||isset($u['fragment'])
            || !in_array(strtolower($u['scheme']??''),['https','http'],true)
            || strtolower($u['scheme']??'')!==strtolower($h['scheme']??'')
            || strtolower($u['host'])!==strtolower($h['host']))return false;
        $port=static fn($x)=>(int)($x['port']??(strtolower($x['scheme']??'')==='https'?443:80));
        if($port($u)!==$port($h))return false;
        $path=(string)($u['path']??'');$base=rtrim((string)($h['path']??''),'/');
        if($base!==''&&strpos($path,$base.'/')!==0)return false;
        if(!preg_match('~^/(?:[^/]+/)*jsf/[a-z0-9_-]+:[a-z0-9_-]+/tax/[^/]+/$~iD',$path))return false;
        // Reject ambiguous encoded path separators, control bytes, dot segments
        // and percent-encoded percent signs (double decoding).
        if(preg_match('~%(?:2f|5c|2e|25|0[0-9a-f]|1[0-9a-f]|7f)|(?:^|/)\.{1,2}(?:/|$)~i',$path))return false;
        if(isset($u['query'])&&$u['query']!==''
            && $u['query']!=='lang='.rawurlencode($language))return false;
        return true;
    }

    public static function request(string $url,string $home,string $language):bool{
        if(!self::eligibleUrl($url,$home,$language)||!function_exists('wp_safe_remote_get'))return false;
        $response=wp_safe_remote_get($url,[
            'timeout'=>5,'redirection'=>0,'sslverify'=>true,'blocking'=>true,
            'limit_response_size'=>524288,'cookies'=>[],
            'headers'=>['Accept'=>'text/html','Cache-Control'=>'no-cache'],
        ]);
        return !is_wp_error($response)&&(int)wp_remote_retrieve_response_code($response)===200;
    }
}
