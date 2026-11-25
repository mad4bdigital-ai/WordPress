<?php
// Run with the pure inventory helper definitions, without the WordPress probe.
function is_serialized($v){return false;}
function wp_json_encode($v){return json_encode($v);}
function check_inventory($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$cct=mad4b_inventory_jet_families([['status'=>'content-type','slug'=>'departures','meta_fields'=>'[{"name":"date","type":"date"}]']]);
check_inventory($cct['content_type'][0]['identity']==='departures'&&$cct['content_type'][0]['field_types']->date==='date','CCT native status and slug');
$boxes=mad4b_inventory_meta_boxes([['args'=>['name'=>'Tour fields'],'meta_fields'=>[['name'=>'days','type'=>'repeater','repeater-fields'=>[['name'=>'title','type'=>'text']]]]]]);
check_inventory($boxes[0]['field_types']->{'days/title'}==='text','meta box repeater field path');
$form=['fields'=>[['element'=>'container','columns'=>[['fields'=>[['element'=>'input_date','attributes'=>['name'=>'arrival','value'=>'local private value']]]]]]]];
$out=mad4b_inventory_fluent_fields($form);
check_inventory((array)$out===['arrival'=>'input_date'],'form containers and value exclusion');
$form['fields'][0]['columns'][]=$form['fields'][0]['columns'][0];
check_inventory(mad4b_inventory_fluent_fields($form)===null,'duplicate form field is unresolved');
check_inventory(mad4b_inventory_fluent_fields('not-json')===null,'malformed form is unresolved');
check_inventory((array)mad4b_inventory_fluent_fields(['fields'=>[]])===[],'observed empty form distinct from invalid');
