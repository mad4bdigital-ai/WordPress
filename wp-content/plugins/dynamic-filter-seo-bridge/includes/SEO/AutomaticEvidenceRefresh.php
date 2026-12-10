<?php
namespace DynamicFilterSEOBridge\SEO;

/** Native publication scheduling and same-origin browser diagnostic URL validation. */
final class AutomaticEvidenceRefresh {
    // A time budget is a per-run resource guard, not an inventory ceiling.
    public const WORK_SECONDS=12.0;
    public const DISCOVERY_INTERVAL=300;
    public const REFRESH_MIN_INTERVAL=60;
    public const REFRESH_MAX_INTERVAL=300;

    public static function nextInterval(array $plan,array $feedback):int{
        if(empty($plan['batch'])||!empty($feedback['failures']))return self::REFRESH_MAX_INTERVAL;
        if(!empty($plan['capacity_limited']))return self::REFRESH_MIN_INTERVAL;
        return self::REFRESH_MAX_INTERVAL;
    }

    public static function feedback(array $prior,int $processed,float $elapsed,int $attempts,int $failed):array{
        $cost=max(0.1,min(30.0,(float)($prior['seconds_per_candidate']??1.0)));
        if($processed>0)$cost=0.5*$cost+0.5*max(0.1,min(30.0,$elapsed/$processed));
        $failures=(int)($prior['failures']??0);
        if($attempts>0)$failures=$failed>0?min(4,$failures+1):max(0,$failures-1);
        return ['seconds_per_candidate'=>$cost,'failures'=>$failures,
            'retry_after'=>$failures>0?time()+self::DISCOVERY_INTERVAL*(2**$failures):0];
    }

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

}
