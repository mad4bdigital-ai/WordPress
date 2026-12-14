<?php
namespace DynamicFilterSEOBridge\Content { final class GalleryComposer {} }
namespace {
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$s));}
function apply_filters($hook,$value,$context){$GLOBALS['hooks'][]=$hook;return $value;}
require dirname(__DIR__).'/includes/Content/ContentComposer.php';
$c=new \DynamicFilterSEOBridge\Content\ContentComposer(new \DynamicFilterSEOBridge\Content\GalleryComposer());
function check($expected,$actual){if($expected!==$actual){fwrite(STDERR,var_export([$expected,$actual],true)."\n");exit(1);}}
$records=[['term_id'=>1,'name'=>'Aswan'],['term_id'=>2,'name'=>'Cairo'],['term_id'=>3,'name'=>'Luxor']];
$context=['profile'=>['composition_mode'=>'travel'],'terms'=>['location'=>$records[0]],'term_sets'=>['location'=>$records]];
foreach(['en'=>'Aswan, Cairo & Luxor','es'=>'Aswan, Cairo y Luxor','ar'=>'Aswan، Cairo وLuxor','de'=>'Aswan, Cairo und Luxor','fr'=>'Aswan, Cairo et Luxor','it'=>'Aswan, Cairo e Luxor'] as $lang=>$expected){$context['language']=$lang;check($expected,$c->title($context));}
$context['language']='en';$context['term_sets']['location']=[$records[0],$records[0],$records[1]];check('Aswan & Cairo',$c->title($context));
$context['term_sets']=[];check('Aswan',$c->title($context));
$context=['profile'=>['composition_mode'=>'generic'],'language'=>'en','term_sets'=>['destination'=>$records]];check('Aswan, Cairo & Luxor',$c->title($context));
check(['etg_filter_seo_h1','dfsb/seo/h1'],array_slice($GLOBALS['hooks'],-2));
// Exercise the actual WordPress HTML parser, without a database or WP bootstrap.
$core=dirname(__DIR__,4).'/wp-includes/html-api/';
foreach(['attribute-token','span','text-replacement','decoder','tag-processor'] as $file)require_once $core.'class-wp-html-'.$file.'.php';
function esc_html($value){return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
require_once dirname(__DIR__).'/includes/Presentation/ContentSlotRegistry.php';
require_once dirname(__DIR__).'/includes/Presentation/PresentationResolver.php';
require_once dirname(__DIR__).'/includes/Elementor/ArchiveHeroPreset.php';
$context=['active'=>true,'in_scope'=>true,'runtime_ready'=>true,'filters'=>['destinations'=>['aswan','cairo']],'provider'=>'jet-engine','query_id'=>'tours','language'=>'en','profile'=>['composition_mode'=>'travel'],'terms'=>['location'=>$records[0]],'term_sets'=>['location'=>[$records[0],$records[1]]]];
$resolver=new \DynamicFilterSEOBridge\Presentation\PresentationResolver(function()use(&$context){return $context;},$c,new \DynamicFilterSEOBridge\Content\GalleryComposer(),new \DynamicFilterSEOBridge\Presentation\ContentSlotRegistry());
$hero=new \DynamicFilterSEOBridge\Elementor\ArchiveHeroPreset($resolver);
$widget=new class{public function get_name(){return 'heading';}};
$html='<h1><span class="dfsb-archive-title" data-etg-dfsb-token="title" data-etg-dfsb-group="auto">Tours &amp; Activities</span></h1>';
check(str_replace('Tours &amp; Activities','Aswan &amp; Cairo',$html),$hero->renderArchiveTitle($html,$widget));
$foreign=str_replace('"auto"','"jet-engine/other"',$html);check($foreign,$hero->renderArchiveTitle($foreign,$widget));
$unmarked=str_replace('dfsb-archive-title','ordinary-title',$html);check($unmarked,$hero->renderArchiveTitle($unmarked,$widget));
$context['in_scope']=false;check($html,$hero->renderArchiveTitle($html,$widget));
echo "PASS: marked Elementor heading server render, escaping, group and scope isolation\n";
echo "PASS: native multi-term title, six locales, generic roles, duplicate suppression, legacy fallback and hooks\n";
}
