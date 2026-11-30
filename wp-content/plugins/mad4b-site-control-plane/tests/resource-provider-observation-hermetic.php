<?php
/** Pure resource-effect observation. No JetEngine, WP hooks, DB or provider calls. */
define('ABSPATH', __DIR__ . '/');
function resource_observation_check($ok,$label){ if(!$ok) throw new RuntimeException('FAIL: '.$label); echo 'PASS '.$label.PHP_EOL; }
require_once dirname(__DIR__).'/includes/trait-mad4b-scp-resource-provider-observation.php';
final class ResourceProviderObservationFixture {
    use MAD4B_SCP_Resource_Provider_Observation_Trait;
    private static function digest($value){ return hash('sha256',serialize($value)); }
    public static function instance_projection(array $declaration,callable $add){ return self::instance_targets($declaration,$add); }
}
$f='ResourceProviderObservationFixture';
$events=array(
 array('kind'=>'table','name'=>'wp_posts'),
 array('kind'=>'table','name'=>'wp_posts'),
 array('kind'=>'hook','name'=>'save_post'),
 array('kind'=>'external','name'=>'mail_attempt'),
 array('kind'=>'external','name'=>'http_attempt'),
 array('kind'=>'deferred','name'=>'as_after_execute'),
 array('kind'=>'deferred','name'=>'cron_callback_returned'),
 array('kind'=>'unknown','name'=>'private-payload-must-not-escape'),
 array('kind'=>'table','name'=>'bad table name'),
 array('unexpected'=>'shape'),
);
$out=$f::summarize_effect_observation($events);
resource_observation_check($out['contract']==='mad4b.resource-effect-observation.v1'&&$out['basis']==='caller_observed_attempts','effect summary contract states caller-observed attempt basis');
resource_observation_check($out['tables']===array('wp_posts'=>2),'table attempts are counted deterministically');
resource_observation_check($out['hooks']===array('save_post'=>1),'hook attempts are classified');
resource_observation_check($out['external_attempts']===array('http_attempt'=>1,'mail_attempt'=>1),'external attempts are classified without delivery claims');
resource_observation_check($out['deferred_signals']===array('as_after_execute'=>1,'cron_callback_returned'=>1),'deferred scheduler signals are observed separately');
resource_observation_check($out['invalid_events']===3,'unknown, malformed and unsafe event names are rejected');
resource_observation_check($out['committed_effects_verified']===false&&$out['effect_closure_verified']===false&&$out['authorizing']===false,'observed attempts never certify committed effects or authority');
resource_observation_check(!str_contains(serialize($out),'private-payload-must-not-escape'),'unrecognized payload is not copied into observation');

// Bounded collection reports truncation and processes only the allowed prefix.
$large=array_fill(0,4097,array('kind'=>'table','name'=>'wp_options'));
$bounded=$f::summarize_effect_observation($large);
resource_observation_check($bounded['truncated']===true&&$bounded['tables']===array('wp_options'=>4096),'effect input is bounded to 4096 observations');
resource_observation_check($bounded['committed_effects_verified']===false&&$bounded['authorizing']===false,'truncated observation remains non-authorizing');

// Provider discovery fails closed when the original JetEngine provider is absent.
$added=array();
$instances=$f::instance_projection(array('provider'=>'jetengine','family'=>'content_type'),static function($table,$role,$selector=null)use(&$added){$added[]=array($table,$role,$selector);});
resource_observation_check($instances===array('instances'=>0,'truncated'=>false,'errors'=>0)&&$added===array(),'missing JetEngine provider performs no discovery or lazy store creation');
$nonprovider=$f::instance_projection(array('provider'=>'wordpress','family'=>'content_type'),static function()use(&$added){$added[]='unexpected';});
resource_observation_check($nonprovider['instances']===0&&$added===array(),'non-JetEngine family cannot enter JetEngine instance discovery');
echo "RESOURCE_PROVIDER_OBSERVATION_HERMETIC: PASS".PHP_EOL;
