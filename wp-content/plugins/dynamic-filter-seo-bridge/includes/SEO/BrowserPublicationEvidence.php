<?php
namespace DynamicFilterSEOBridge\SEO;

/** Evidence from the trusted local WP-CLI browser operator, never a public write API. */
final class BrowserPublicationEvidence {
    public const VIEWPORTS=[['width'=>1280,'height'=>900],['width'=>400,'height'=>900]];
    public const TTL=1800;
    public const PLAN_TTL=900;

    public static function reduce(array $plan,array $reports,int $now):array{
        $oracle=(array)($plan['oracle']??[]);
        $issued=$plan['issued_at']??null;
        if(!is_int($issued)||$issued>$now||$now-$issued>self::PLAN_TTL||count($reports)!==count(self::VIEWPORTS)
            ||empty($oracle['segments'])||empty($plan['identity']))return [];
        $seen=[];$failed=false;$oldest=$now;
        foreach($reports as $report){
            if(!is_array($report)||($report['contract']??'')!=='dfsb.browser-publication-observation.v1'
                ||($report['authorizing']??null)!==false||($report['certifies_publication']??null)!==false
                ||($report['url']??'')!==($oracle['url']??null)||($report['signature']??'')!==($oracle['signature']??null)
                ||($report['content_digest']??'')!==($oracle['content_digest']??null)||($report['complete']??null)!==true
                ||!is_bool($report['heading_matches']??null)||!is_bool($report['language_matches']??null)
                ||!is_int($report['segments_matched']??null)||($report['segments_expected']??null)!==count($oracle['segments'])
                ||$report['segments_matched']<0||$report['segments_matched']>$report['segments_expected'])return [];
            $viewport=$report['viewport']??null;
            if(!in_array($viewport,self::VIEWPORTS,true))return [];
            $key=$viewport['width'].'x'.$viewport['height'];if(isset($seen[$key]))return [];$seen[$key]=true;
            $raw=$report['observed_at']??'';
            if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{3})?Z$/D',$raw))return [];
            $stamp=strtotime($raw);
            if($stamp===false||$stamp<$issued||$stamp>$now||$now-$stamp>self::PLAN_TTL)return [];
            $oldest=min($oldest,$stamp);
            $pass=$report['heading_matches']&&$report['language_matches']&&$report['segments_matched']===$report['segments_expected'];
            if(($report['status']??'')!==($pass?'passed':'failed'))return [];
            if(!$pass)$failed=true;
        }
        return ['contract'=>'dfsb.browser-publication-evidence.v1','key'=>$plan['identity'],
            'content_digest'=>$oracle['content_digest'],'observed_at'=>$oldest,'status'=>$failed?'failed':'passed',
            'viewport_count'=>count($seen),'source'=>'local_browser_operator','authorizing'=>false];
    }

    public static function failed(array $context,array $row,int $now):bool{
        $key=AutomaticPublication::observationKey($context);$digest=RenderedContentObservation::digest($context);
        return $key!==''&&$digest!==''&&($row['contract']??'')==='dfsb.browser-publication-evidence.v1'
            &&($row['key']??'')===$key&&($row['content_digest']??'')===$digest
            &&($row['status']??'')==='failed'&&($row['source']??'')==='local_browser_operator'
            &&($row['authorizing']??null)===false&&($row['viewport_count']??null)===count(self::VIEWPORTS)
            &&is_int($row['observed_at']??null)&&$row['observed_at']<=$now&&$now-$row['observed_at']<self::TTL;
    }
}
