<?php
namespace DynamicFilterSEOBridge\SEO;

/** Expected content for optional browser diagnostics, never publication authority. */
final class RenderedContentObservation {
    private static function plain(string $html): string {
        $text=html_entity_decode(strip_tags(preg_replace('/<(?:\/?p|\/?div|br|\/?li|\/?section)\b[^>]*>/i',' ',$html)??''),ENT_QUOTES|ENT_HTML5,'UTF-8');
        return trim(preg_replace('/\s+/u',' ',$text)??'');
    }

    private static function expected(array $context): array {
        $title=self::plain((string)($context['combo']['title']??''));
        $segments=[];
        foreach((array)($context['terms']??[]) as $term){
            foreach(['short_description','description'] as $field){
                $s=self::plain((string)($term[$field]??''));
                if($s!=='')$segments[$s]=true;
            }
        }
        if(!$segments){
            $s=self::plain((string)($context['combo']['intro']??''));
            if($s!=='')$segments[$s]=true;
        }
        $segments=array_keys($segments);sort($segments,SORT_STRING);
        return [$title,$segments];
    }

    /** Read-only diagnostic oracle; never an evidence or publication grant. */
    public static function browserOracle(array $context,string $url,string $signature): array {
        $digest=self::digest($context);
        [$title,$segments]=self::expected($context);
        if($digest===''||$url===''||$signature===''||strlen($title)>4096
            ||count($segments)>64||strlen(implode('',$segments))>65536)return [];
        return ['contract'=>'dfsb.browser-publication-oracle.v1','url'=>$url,'signature'=>$signature,
            'language'=>(string)($context['language']??''),'content_digest'=>$digest,
            'heading'=>$title,'segments'=>$segments,'authorizing'=>false];
    }

    public static function digest(array $context): string {
        [$title,$segments]=self::expected($context);
        if($title==='' || !$segments || empty($context['content_readiness']['ready'])
            || !empty($context['content_readiness']['reasons'])) return '';
        $json=json_encode([$title,$segments]);
        return is_string($json)?hash('sha256',$json):'';
    }

}
