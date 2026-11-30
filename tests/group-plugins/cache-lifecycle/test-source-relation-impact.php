<?php
declare(strict_types=1);
define('ABSPATH','/fixture/');
function add_action(...$args){} function add_filter(...$args){}
$GLOBALS['posts']=[10=>['type'=>'units','status'=>'publish'],30=>['type'=>'transportations','status'=>'publish'],100=>['type'=>'properties','status'=>'publish'],101=>['type'=>'properties','status'=>'publish'],200=>['type'=>'tours-and-activities','status'=>'publish'],201=>['type'=>'tours-and-activities','status'=>'publish'],202=>['type'=>'tours-and-activities','status'=>'draft']];
function get_post($id){$p=$GLOBALS['posts'][(int)$id]??null;return $p?(object)['ID'=>(int)$id,'post_type'=>$p['type'],'post_status'=>$p['status']]:null;}
function get_post_type($id){return $GLOBALS['posts'][(int)$id]['type']??false;}
function get_post_status($id){return $GLOBALS['posts'][(int)$id]['status']??false;}
function jet_engine(){return $GLOBALS['jet_engine']??null;}
final class FixtureRelation {function __construct(private array $args,private array $parents=[],private array $children=[],private bool $throwRead=false,private bool $throwArgs=false){}function get_args(){if($this->throwArgs)throw new RuntimeException('args');return $this->args;}function get_parents($id,$mode){if($this->throwRead)throw new RuntimeException('read');return $this->parents[$id]??[];}function get_children($id,$mode){if($this->throwRead)throw new RuntimeException('read');return $this->children[$id]??[];}}
final class FixtureRelations {function __construct(private array $items,private bool $throw=false){}function get_active_relations(){if($this->throw)throw new RuntimeException('discovery');return $this->items;}}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
function ck($ok,$name){if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;}
$c='MAD4B_Cache_Lifecycle_V1';
$unitRel=new FixtureRelation(['parent_object'=>'posts::properties','child_object'=>'posts::units'],[10=>[100]]);
$propertyRel=new FixtureRelation(['parent_object'=>'posts::properties','child_object'=>'posts::tours-and-activities'],[],[100=>[200,201,202]]);
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([$unitRel,$propertyRel])];
$x=$c::source_relation_impact_preview(10);
ck($x['linked_property_ids']===[100]&&$x['linked_tour_ids']===[200,201],'unit -> property -> public tours');
ck($x['status']==='known_tour_links_partial'&&!$x['negative_impact_certified']&&!$x['mutation_performed'],'partial positive evidence only');
$transportRel=new FixtureRelation(['parent_object'=>'posts::tours-and-activities','child_object'=>'posts::transportations'],[30=>[200,201]]);
$unitRel2=new FixtureRelation(['parent_object'=>'posts::properties','child_object'=>'posts::units'],[10=>[101]]);
$propertyRel2=new FixtureRelation(['parent_object'=>'posts::properties','child_object'=>'posts::tours-and-activities'],[],[101=>[201]]);
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([$unitRel,$unitRel2,$propertyRel,$propertyRel2])];
$x=$c::source_relation_impact_preview(10);
ck($x['linked_property_ids']===[100,101]&&$x['linked_tour_ids']===[200,201],'multiple active relation definitions are aggregated');
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([$transportRel])];$x=$c::source_relation_impact_preview(30);
ck($x['linked_tour_ids']===[200,201]&&$x['status']==='known_tour_links_partial','transport -> public tours');
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([$propertyRel])];$x=$c::source_relation_impact_preview(100);
ck($x['linked_tour_ids']===[200,201],'property -> public tours');
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([])];$x=$c::source_relation_impact_preview(10);
ck(!$x['negative_impact_certified']&&$x['relations_checked']['posts::properties>posts::units']==='missing_or_unavailable','missing relation is not negative proof');
$GLOBALS['jet_engine']=null;$x=$c::source_relation_impact_preview(10);
ck($x['status']==='jetengine_relations_unavailable'&&!$x['negative_impact_certified'],'JetEngine unavailable fails open to normal invalidation');
$GLOBALS['posts'][10]=['type'=>'private_record','status'=>'publish'];$x=$c::source_relation_impact_preview(10);
ck($x['status']==='unsupported_source_type','unsupported source type');
$GLOBALS['posts'][10]=['type'=>'units','status'=>'publish'];
$many=range(1000,1040);foreach($many as $id)$GLOBALS['posts'][$id]=['type'=>'properties','status'=>'publish'];
$manyRel=new FixtureRelation(['parent_object'=>'posts::properties','child_object'=>'posts::units'],[10=>$many]);
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([$manyRel,$propertyRel])];$x=$c::source_relation_impact_preview(10);
ck(count($x['linked_property_ids'])===41,'bounded property IDs retained');
ck($x['status']==='partial_bounded_overflow'&&($x['relations_checked']['property_traversal']??'')==='bounded_40_properties','property traversal bound is reported');
$brokenRel=new FixtureRelation(['parent_object'=>'posts::properties','child_object'=>'posts::units'],[],[],true);
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([$brokenRel])];$x=$c::source_relation_impact_preview(10);
ck($x['relations_checked']['posts::properties>posts::units']==='partial_read_failure'&&!$x['negative_impact_certified'],'relation read error remains unproven');
$brokenArgs=new FixtureRelation([],[],[],false,true);
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([$brokenArgs,$unitRel,$propertyRel])];$x=$c::source_relation_impact_preview(10);
ck($x['linked_property_ids']===[100]&&$x['status']==='partial_unverified','malformed relation does not block valid relations');
$GLOBALS['jet_engine']=(object)['relations'=>new FixtureRelations([],true)];$x=$c::source_relation_impact_preview(10);
ck($x['status']==='jetengine_relation_discovery_failed'&&!$x['negative_impact_certified'],'discovery exception is contained');
echo "CACHE_SOURCE_RELATION_IMPACT: PASS 13\n";
