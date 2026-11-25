<?php
function is_serialized($v){return false;}
function wp_json_encode($v){return json_encode($v);}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function tag($name,$settings){return '[elementor-tag id="1" name="'.$name.'" settings="'.urlencode(json_encode($settings)).'"]';}
$data=[['elType'=>'container','elements'=>[['widgetType'=>'heading','settings'=>['__dynamic__'=>[
 'title'=>tag('jet-post-custom-field',['meta_field'=>'days/title','fallback'=>'private text']),
 'other'=>tag('jet-term-field',['taxonomy'=>'destinations','term_field'=>'meta_field','meta_field'=>'excerpt']),
 'third'=>tag('jet-options-page',['option_field'=>'pricing::enabled']),
 'fourth'=>tag('jet-post-custom-image',['img_field'=>'hero']),
 'fifth'=>tag('unknown-provider',['value'=>'private text']),
]]]]]];
$r=mad4b_inventory_elementor_bindings(json_encode($data));
ck($r!==null&&$r['widgets']===['heading']&&count($r['tags'])===5,'nested widget and registered tag names');
ck(count($r['candidate_references'])===4&&$r['unresolved_tag_count']===1,'native identifiers and unresolved provider');
ck(!str_contains(json_encode($r),'private text'),'fallback and raw settings excluded');
ck(in_array(['tag'=>'jet-term-field','field'=>'excerpt','taxonomy'=>'destinations'],$r['candidate_references'],true),'taxonomy-scoped field candidate');
ck(mad4b_inventory_elementor_bindings('broken')===null,'malformed document unresolved');
$c=mad4b_inventory_theme_conditions(['include/general','exclude/singular/post/32']);
ck(count($c)===2&&count(array_filter($c,static fn($x)=>$x['local_target_present']))===1,'native include exclude and local reference');
ck(!str_contains(json_encode($c),'/32'),'no local target value exported');
ck(mad4b_inventory_theme_conditions(['invalid/general'])===null,'malformed condition unresolved');
