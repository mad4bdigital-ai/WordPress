<?php
define('ABSPATH',__DIR__);
class WP_Error {public function __construct(public $code){}}
function is_wp_error($x){return $x instanceof WP_Error;}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$posts=[1=>['tour_bookings','publish'],10=>['properties','publish'],11=>['properties','publish'],12=>['properties','publish'],20=>['units','publish'],21=>['units','publish'],22=>['units','draft'],23=>['units','publish'],24=>['properties','publish']];
$deny=[23];
function get_post_type($id){return $GLOBALS['posts'][$id][0]??false;}
function get_post_status($id){return $GLOBALS['posts'][$id][1]??false;}
function get_the_title($id){return 'Fixture '.$id;}
function current_user_can($cap,$id){return !in_array($id,$GLOBALS['deny'],true);}
class RelationFixture {
 public function __construct(public $parent,public $child,public $map){}
 function get_args($k){return $k==='parent_object'?'posts::'.$this->parent:($k==='child_object'?'posts::'.$this->child:null);}
 function get_children($id,$kind){if($kind!=='ids')throw new RuntimeException('incorrect projection');return $this->map[$id]??[];}
}
$manager=new class {public $relations=[];function get_active_relations(){return $this->relations;}};
$manager->relations=[731=>new RelationFixture('tour_bookings','properties',[1=>[10,11]]),88=>new RelationFixture('properties','units',[10=>[20,20,22,23,24],11=>[21]])];
function jet_engine(){return (object)['relations'=>$GLOBALS['manager']];}
require dirname(__DIR__).'/core/class-row-context-options.php';
require dirname(__DIR__,2).'/commerce-operations-bridge/legacy-tour-bookings-adapter.php';
function resolve($id,$row){return Commerce_Operations_Tour_Bookings_Adapter::row_choices($id,'tour_booking_property','type',$row);}
function code($r){return is_wp_error($r)?$r->code:'';}
check(array_column(resolve(1,['name'=>'10'])['options'],'key')===['20'],'row A only its readable published units');
check(array_column(resolve(1,['name'=>'11'])['options'],'key')===['21'],'row B independent');
check(resolve(1,[])['state']==='SELECT_PARENT_FIRST','empty selector never broadens');
check(resolve(1,['name'=>[10]])['state']==='SELECT_PARENT_FIRST','malformed selection never broadens');
check(code(resolve(1,['name'=>12]))==='row_context_parent_not_related','unrelated property denied');
check(code(resolve(10,['name'=>10]))==='row_context_owner_denied','wrong owner type denied');
$deny[] = 1;check(code(resolve(1,['name'=>10]))==='row_context_owner_denied','owner capability required');array_pop($deny);
$deny[] = 10;check(code(resolve(1,['name'=>10]))==='row_context_parent_denied','parent capability required');array_pop($deny);
check(code(Commerce_Operations_Tour_Bookings_Adapter::row_choices(1,'tour_bookinxg_extras_addons','type',['name'=>10]))==='commerce_ops_row_contract_unresolved','unknown business domain not guessed');
$manager->relations[999]=new RelationFixture('properties','units',[]);
check(code(resolve(1,['name'=>10]))==='row_context_relation_ambiguous','duplicate semantic relation rejected');unset($manager->relations[999]);
$manager->relations[88]->map[10]=['invalid'];
check(code(resolve(1,['name'=>10]))==='row_context_relation_id_invalid','invalid relation projection rejected');
unset($manager->relations[88]);
check(code(resolve(1,['name'=>10]))==='row_context_relation_missing','missing relation not replaced by global query');
