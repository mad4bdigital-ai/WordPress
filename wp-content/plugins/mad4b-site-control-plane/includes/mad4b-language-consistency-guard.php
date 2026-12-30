<?php
/* Plugin Name: MAD4B Language Consistency Guard
 * Version: 3.1.0 */
defined('ABSPATH') || exit;
function mad4b_lcg_lang(string $t): string {
 $t=mb_strtolower(strip_tags($t),'UTF-8');
 if(preg_match('/[\x{0600}-\x{06FF}]{4,}/u',$t))return 'ar';
 $s=['en'=>preg_match_all('/\b(the|and|of|to|in|for|with|on|our|was|were|is|are|from|by|at|very|great|amazing|egypt|trip|experience|guide|recommend\w*)\b/u',$t),
 'es'=>preg_match_all('/\b(el|la|los|las|de|del|en|por|para|con|una|un|que|muy|fue|nos|todo|egipto|viaje|experiencia|excelente|gu[ií]a|incre[ií]ble|inolvidable|recomend\w*)\b/u',$t),
 'fr'=>preg_match_all('/\b(le|les|des|une|pour|avec|tr[eè]s|nous|voyage|exp[eé]rience|guide|merci)\b/u',$t),
 'de'=>preg_match_all('/\b(der|die|das|und|mit|f[uü]r|sehr|wir|reise|erfahrung|danke)\b/u',$t),
 'it'=>preg_match_all('/\b(gli|delle|della|per|con|molto|siamo|viaggio|esperienza|ottimo|grazie)\b/u',$t)];
 arsort($s);$k=key($s);return $s[$k]>=2?(string)$k:'';
}
add_action('send_headers',static function():void{
 if(is_admin()||is_feed()||wp_doing_ajax()||(defined('REST_REQUEST')&&REST_REQUEST)||headers_sent())return;
 $w=apply_filters('wpml_current_language',null);
 $l=(is_string($w)&&$w!=='')?$w:str_replace('_','-',(string)get_bloginfo('language'));
 if($l!==''&&preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,4})?$/',$l))header('Content-Language: '.$l);
},20);
add_action('template_redirect',static function():void{
 if(is_admin()||is_feed()||wp_doing_ajax()||(defined('REST_REQUEST')&&REST_REQUEST))return;
 ob_start(static function(string $h):string{
  if($h===''||stripos($h,'<html')===false)return $h;
  $pl='en';
  if(preg_match('/<html\b[^>]*\blang=["\']([^"\']+)["\']/i',$h,$m)){
   $fl=htmlspecialchars(trim($m[1]),ENT_QUOTES,'UTF-8');$pl=strtolower(substr($fl,0,2));
   if(stripos($h,'Content-Language')===false)$h=preg_replace('/(<meta\b[^>]*\bcharset=[^>]*>)/i','$1<meta http-equiv="Content-Language" content="'.$fl.'">',$h,1)??$h;
  }
  $mixed=false;
  if(strpos($h,'ti-review-item')!==false&&preg_match_all('/<div\b[^>]*\bclass=["\'][^"\']*\bti-review-item\b[^"\']*["\'][^>]*>/i',$h,$st,PREG_OFFSET_CAPTURE)){
   $len=strlen($h);$edits=[];
   foreach($st[0] as $x){
    $p=$x[1];$tag=$x[0];$d=0;$c=$p;$e=-1;
    while($c<$len&&preg_match('/<\/?div\b[^>]*>/i',$h,$dm,PREG_OFFSET_CAPTURE,$c)){$d+=stripos($dm[0][0],'</div')===0?-1:1;$c=$dm[0][1]+strlen($dm[0][0]);if($d===0){$e=$c;break;}}
    if($e>$p){$rl=mad4b_lcg_lang(substr($h,$p,$e-$p));if($rl!==''&&$rl!==$pl)$mixed=true;$nt=$tag;if($rl!==''&&stripos($nt,' lang=')===false)$nt=substr($nt,0,-1).' lang="'.$rl.'">';if(stripos($nt,'translate=')===false)$nt=substr($nt,0,-1).' translate="no">';if(strpos($nt,'notranslate')===false)$nt=preg_replace('/(\bclass=["\'])([^"\']*)(["\'])/i','$1$2 notranslate$3',$nt,1)??$nt;if($nt!==$tag)$edits[]=[$p,strlen($tag),$nt];}
   }
   for($i=count($edits)-1;$i>=0;$i--)$h=substr_replace($h,$edits[$i][2],$edits[$i][0],$edits[$i][1]);
  }
  return $h;
 });
},2);
