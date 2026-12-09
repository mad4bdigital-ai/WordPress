<?php
namespace DynamicFilterSEOBridge\SEO;

/** Request a public page on this site's exact origin. HTTP status is not evidence. */
final class AutomaticEvidenceRefresh {
    // A time budget is a per-run resource guard, not an inventory ceiling.
    public const WORK_SECONDS=12.0;
    public const DISCOVERY_INTERVAL=300;
    public const REFRESH_MIN_INTERVAL=60;
    public const REFRESH_MAX_INTERVAL=300;

    public static function plan(int $inventory,int $profiles,array $previous=[],int $interval=self::DISCOVERY_INTERVAL):array{
        $profiles=max(1,$profiles);$inventory=max(0,$inventory);
        $cost=max(0.1,min(30.0,(float)($previous['seconds_per_candidate']??1.0)));
        $failures=max(0,(int)($previous['failures']??0));
        $interval=max(self::REFRESH_MIN_INTERVAL,min(self::REFRESH_MAX_INTERVAL,$interval));
        $target=max(1,AutomaticPublication::OBSERVATION_TTL-$interval);
        $needed=min($inventory,(int)ceil($inventory*$interval*$profiles/$target));
        $capacity=max(1,(int)floor(self::WORK_SECONDS/$cost));
        $batch=min($needed,$capacity);
        if($failures>0)$batch=min($batch,max(1,(int)floor($capacity/pow(2,min(4,$failures)))));
        return ['batch'=>$batch,'needed'=>$needed,'capacity'=>$capacity,'projected_cycle_seconds'=>$batch>0?(int)ceil($inventory/$batch)*$interval*$profiles:0,
            'capacity_limited'=>$batch<$needed,'seconds_per_candidate'=>$cost];
    }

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
