<?php
/** Execute original Rate provider callbacks against a minimal registry fixture. */
namespace Elementor\Core\DynamicTags { class Data_Tag {} }
namespace Elementor\Modules\DynamicTags { class Module { const TEXT_CATEGORY='text'; } }
namespace Elementor { class Widget_Base {} }
namespace {
$mode=$argv[1]??'presentation';
if(!in_array($mode,['presentation','commerce','off','conflict'],true))exit(3);
define('ABSPATH','/');
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',in_array($mode,['presentation','conflict'],true));
define('MAD4B_COMMERCE_RUNTIME_ENABLED',in_array($mode,['commerce','conflict'],true));
$GLOBALS['hooks']=[];
function add_action($name,$callback,$priority=10,$accepted=1){$GLOBALS['hooks'][$name][$priority][]=$callback;}
function add_filter($name,$callback,$priority=10,$accepted=1){add_action($name,$callback,$priority,$accepted);}
function shared_product_rate_selection_actions_markup(){return '';}
class FixtureRegistry {
 public array $tags=[];
 public function register_group(...$args){}
 public function register($tag){$name=$tag->get_name();if(isset($this->tags[$name]))throw new \RuntimeException('duplicate_registration');$this->tags[$name]=$tag;}
 public function get_tags(){return $this->tags;}
}
function run_fixture_hooks($name,$manager){
 $hooks=$GLOBALS['hooks'][$name]??[];
 ksort($hooks);foreach($hooks as $callbacks)foreach($callbacks as $cb)$cb($manager);
}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/';
require $root.'presentation/native-rate-runtime-owner-v1.php';
require $root.'compat/tour-rate-native-display-tags.php';
$registry=new FixtureRegistry();
run_fixture_hooks('elementor/dynamic_tags/register',$registry);
$names=array_keys($registry->tags);sort($names);
$expected=['tour-rate-native-card-price','tour-rate-structured-amount','tour-rate-structured-currency','tour-rate-structured-discount','tour-rate-structured-occupancy-label'];
sort($expected);
$active=in_array($mode,['presentation','commerce'],true);
$widgets=new FixtureRegistry();
if($mode==='presentation')run_fixture_hooks('elementor/widgets/register',$widgets);
$observed=\MAD4B_Native_Rate_Registry_Observation_V1::status();
$ok=$names===($active?$expected:[])&&$widgets->tags===[]&&$observed['state']===($active?'registered':'registration_incomplete');
echo json_encode(['mode'=>$mode,'tags'=>$names,'registry'=>$observed,'presentation_widgets'=>array_keys($widgets->tags),'passed'=>$ok]),"\n";
exit($ok?0:1);
}
