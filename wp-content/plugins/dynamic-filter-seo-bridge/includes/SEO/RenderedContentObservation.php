<?php
namespace DynamicFilterSEOBridge\SEO;

/** Bounded server-render evidence; not a browser visibility or parity proof. */
final class RenderedContentObservation {
    private const MAX_BYTES=262144;
    private const MAX_WIDGETS=64;
    private $bytes=0;
    private $widgets=0;
    private $headings=[];
    private $texts=[];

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

    public function capture(string $html): void {
        if($html==='' || $this->widgets>=self::MAX_WIDGETS || $this->bytes+strlen($html)>self::MAX_BYTES
            || !class_exists('\DOMDocument')) return;
        $this->widgets++;$this->bytes+=strlen($html);
        $doc=new \DOMDocument();
        if(!@$doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) return;
        $xpath=new \DOMXPath($doc);
        // Exclude non-content and explicitly hidden markup. CSS/layout and
        // JS visibility still require a real browser; never infer them here.
        $nodes=$xpath->query('//script|//style|//noscript|//template|//*[@hidden or @aria-hidden="true"]');
        if($nodes!==false){
            $drop=[];foreach($nodes as $node)$drop[]=$node;
            foreach($drop as $node)if($node->parentNode)$node->parentNode->removeChild($node);
        }
        foreach($xpath->query('//h1') as $node){
            $text=self::plain($doc->saveHTML($node)?:'');
            if($text!=='')$this->headings[$text]=true;
        }
        $body=$doc->getElementsByTagName('body')->item(0);
        if($body){$text=self::plain($doc->saveHTML($body)?:'');if($text!=='')$this->texts[]=$text;}
    }

    public function proof(array $context): string {
        $digest=self::digest($context);
        if($digest==='')return '';
        [$title,$segments]=self::expected($context);
        if(!isset($this->headings[$title]))return '';
        foreach($segments as $segment){
            $found=false;
            foreach($this->texts as $text)if(strpos($text,$segment)!==false){$found=true;break;}
            if(!$found)return '';
        }
        return $digest;
    }
}
