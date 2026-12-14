<?php
/** Isolated local Elementor binding and tenant-neutral media diagnostics. */
define('ABSPATH',__DIR__);
$hooks=[];$providers=[];$mode=null;$enqueued=[];$n=0;$url='https://fixture.invalid/wp-content/uploads/2026/12/local.jpg';$term=null;
class WP_Term {function __construct(public int $term_id,public string $taxonomy){}}
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function mad4b_policy_register_provider($k,$v){$GLOBALS['providers'][$k]=$v;return true;}
function mad4b_policy_resolve($p,$ctx,$d){return ['values'=>$GLOBALS['mode']===null?$d:['mode'=>$GLOBALS['mode']]];}
function jet_engine(){return (object)['listings'=>(object)['data'=>new class{function get_current_object(){return $GLOBALS['term'];}}]];}
function get_term_meta(...$a){return $GLOBALS['url'];}
function wp_get_attachment_image_url(...$a){return $GLOBALS['url'];}
function wp_get_upload_dir(){return ['baseurl'=>'https://fixture.invalid/wp-content/uploads','basedir'=>'/fixture/uploads'];}
function wp_parse_url($v,$part){return parse_url($v,$part);}
function home_url(){return 'https://fixture.invalid';}
function trailingslashit($v){return rtrim($v,'/').'/';}
function esc_url_raw($s){return $s;}
function esc_url($s){return $s;}
function esc_attr($s){return $s;}
function rest_url($p){return home_url().'/wp-json/'.$p;}
function did_action($h){return $h==='elementor/loaded'?1:0;}
function is_admin(){return false;}
function is_preview(){return false;}
function is_feed(){return false;}
function is_front_page(){return true;}
function is_tax(...$a){return false;}
function is_post_type_archive(...$a){return false;}
function wp_is_mobile(){return false;}
function determine_locale(){return 'en';}
function plugins_url($p,$f){return home_url().'/wp-content/plugins/mad4b-platform/'.$p;}
function wp_enqueue_script(...$a){$GLOBALS['enqueued'][]=$a;}
class WP_Error {function __construct(public string $code,public string $message='',public array $data=[]){}}
class WP_REST_Response {function __construct(public $body,public int $status){}}
class FixtureRequest {function __construct(public array $rows,public string $body='[]'){}function get_body(){return $this->body;}function get_json_params(){return $this->rows;}}
$origin=home_url();$external=true;$quota=0;$writes=[];$options=[];
function get_http_origin(){return $GLOBALS['origin'];}
function untrailingslashit($v){return rtrim($v,'/');}
function wp_using_ext_object_cache(){return $GLOBALS['external'];}
function wp_cache_add(...$a){return true;}
function wp_cache_incr(...$a){return ++$GLOBALS['quota'];}
function absint($v){return abs((int)$v);}
function get_post_type($id){return $id===10?'jet-engine':($id===42?'attachment':'post');}
function get_post_status($id){return $id===42?'trash':'publish';}
function get_post_meta($id,$key,$single=false){if($key==='_elementor_data')return json_encode([['id'=>'localwidget','settings'=>['image'=>['id'=>42]]]]);if($key==='_mad4b_media_verified_widgets')return $GLOBALS['writes'];return '';}
function add_post_meta($id,$key,$value){$GLOBALS['writes'][]=$value;return true;}
function get_option($k,$v=false){return $GLOBALS['options'][$k]??$v;}
function update_option($k,$v,...$args){$GLOBALS['options'][$k]=$v;return true;}
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
class FixtureElement {public array $attrs=[];function __construct(public array $s){}function get_data($k){return $this->s;}function add_render_attribute($k,$a,$v){$this->attrs[$a]=$v;}}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/presentation/listing-media';require $root.'/module.php';$c=MAD4B_Adaptive_Listing_Media::class;$c::register();$count=count($hooks);$c::register();ck(count($hooks)===$count&&isset($providers['listing-media']),'one site-neutral provider registration');
$tag='[elementor-tag id="other-local-id" name="jet-term-image" settings="'.rawurlencode(json_encode(['taxonomy'=>'destinations','meta_field'=>'featured_image'])).'"]';
ck($c::term_image_binding($tag)===['taxonomy'=>'destinations','meta_field'=>'featured_image'],'binding follows original dynamic tag semantics');
ck($c::term_image_binding(str_replace('jet-term-image','another-tag',$tag))===null,'unrelated dynamic tag denied');
ck($c::term_image_binding(str_replace('featured_image','unrelated_meta',$tag))===null,'unrelated field denied');
$term=new WP_Term(991,'destinations');$element=new FixtureElement(['__dynamic__'=>['background_image'=>$tag]]);$c::mark($element);ck(($element->attrs['data-mad4b-source']??null)===$url&&isset($element->attrs['data-mad4b-media-critical']),'local term source marked without widget id and protected from deferral');
$term=new WP_Term(992,'other');$element=new FixtureElement(['__dynamic__'=>['background_image'=>$tag]]);$c::mark($element);ck(!isset($element->attrs['data-mad4b-source']),'unrelated term denied recovery');
$term=new WP_Term(991,'destinations');$url='https://other.invalid/wp-content/uploads/2026/12/local.jpg';$element=new FixtureElement(['__dynamic__'=>['background_image'=>$tag]]);$c::mark($element);ck(!isset($element->attrs['data-mad4b-source']),'foreign asset denied recovery');
$element=new FixtureElement([]);$c::mark($element);ck(!$element->attrs,'unbound background unchanged');
$c::enqueue();ck(count($enqueued)===1&&str_contains($c::tag('<script src="fixture">','mad4b-adaptive-media'),'data-media-mode="observe"'),'new company defaults to observation');
$mode='off';$c::enqueue();ck(count($enqueued)===1,'local off prevents enqueue');
$mode='adaptive';$c::enqueue();ck(count($enqueued)===2&&str_contains($c::tag('<script src="fixture">','mad4b-adaptive-media'),'data-media-mode="adaptive"'),'local adaptive selection honored');
$mode='unknown';$c::enqueue();ck(str_contains($c::tag('<script src="fixture">','mad4b-adaptive-media'),'data-media-mode="observe"'),'unknown policy falls back to observation');
$d=MAD4B_Listing_Media_Diagnostics::class;ck($d::browser_readback()===null&&$d::verification_evidence()['state']==='no_current_readback','historical foreign browser receipt never inherited');
$js=file_get_contents($root.'/runtime.js');ck(!str_contains($js,'95d1c9c')&&str_contains($js,'data-mad4b-media-critical'),'browser runtime honors semantic protection without fixed widget IDs');
$row=['template'=>10,'widget'=>'localwidget','code'=>'media_asset_failed'];
$origin='https://foreign.invalid';ck($d::receive(new FixtureRequest([$row])) instanceof WP_Error&&!$writes,'foreign observation rejected');
$origin=home_url();ck($d::receive(new FixtureRequest([$row],str_repeat('x',2049))) instanceof WP_Error&&!$writes,'oversized observation rejected');
$external=false;ck($d::receive(new FixtureRequest([$row]))->status===204&&!$writes,'no persistent backend means no observation write');$external=true;
$invalid=$row;$invalid['widget']='unknown';ck($d::receive(new FixtureRequest([$invalid]))->status===204&&!$writes,'unverified widget never writes evidence');
ck($d::receive(new FixtureRequest([$row]))->status===204&&$writes===['localwidget'],'only locally verified missing attachment records evidence');
$d::receive(new FixtureRequest([$row]));ck(count($writes)===1,'verified observation deduplicated');
$quota=24;ck($d::receive(new FixtureRequest([$row]))->status===429&&count($writes)===1,'bounded observation intake retained');
ck($d::reconcile_verification_readback()===false&&!$options,'no qualified local browser readback means no receipt write');
echo "PASS $n assertions\n";
