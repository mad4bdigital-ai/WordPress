<?php
/** Fixture-only readback of the native relation adapter in a real frontend request. */
if(wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test')return;
add_action('template_redirect',static function(){
 if(!is_readable(ABSPATH.'relation-ids.json'))return;
 $manifest=json_decode(file_get_contents(ABSPATH.'relation-ids.json'),true);
 $object=get_queried_object_id();
 if(!in_array($object,$manifest['pages']??[],true))return;
 $state=MAD4B_SCP_Native_Presentation_Adapters::relation_data(['binding'=>[
  'relation_id'=>$manifest['relation'],'object_id'=>$object,'direction'=>'children'
 ]],['complete'=>true]);
 header('X-Fixture-Relation-State: '.$state['data_state']);
 header('X-Fixture-Relation-Count: '.(string)$state['count']);
});
