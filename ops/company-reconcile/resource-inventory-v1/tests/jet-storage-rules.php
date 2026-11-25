<?php
$source=file_get_contents(dirname(__DIR__).'/database-jet-table-read.php');
eval(substr(explode('// END STORAGE HELPERS',$source,2)[0],5));
$c=['id'=>7,'status'=>'content-type','slug'=>'rates','args'=>['slug'=>'rates']];
$r=['id'=>42,'status'=>'relation','args'=>['name'=>'test','db_table'=>true]];
$tests=[
 [mad4b_jet_storage_candidate($c)['tables'],['jet_cct_rates']],
 [mad4b_jet_storage_candidate(array_replace($c,['slug'=>'other'])),null],
 [mad4b_jet_storage_candidate($r)['tables'],['jet_rel_42','jet_rel_42_meta']],
 [mad4b_jet_storage_candidate(array_replace($r,['args'=>['name'=>'test','db_table'=>false]]))['tables'],['jet_rel_default','jet_rel_default_meta']],
 [mad4b_jet_storage_candidate(array_replace($r,['args'=>['name'=>'test','db_table'=>'false']])),null],
 [mad4b_jet_storage_candidate(array_replace($r,['args'=>['name'=>'test','db_table'=>true,'is_legacy'=>true]])),null]
];
foreach($tests as $i=>[$actual,$expected])if($actual!==$expected){fwrite(STDERR,"failure ".$i."\n");exit(1);}
echo count($tests)." storage rule cases passed\n";
