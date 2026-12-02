<?php
require __DIR__.'/page-dependency-ordinary-owner-hermetic.php';
$qualify=new ReflectionMethod(MAD4B_Page_Dependency_Cache::class,'qualify_origin_batch');
$valid=['status'=>'ok','paths'=>2,'versioned'=>2,'removed'=>3,'duration_ms'=>0.5];
pd_check($qualify->invoke(null,$valid,2),'exact acknowledged batch');
foreach([
 ['paths'=>1],['paths'=>3],['versioned'=>1],['versioned'=>3],['versioned'=>'2'],
 ['removed'=>-1],['removed'=>'3'],['duration_ms'=>-1],['duration_ms'=>INF],
 ['status'=>'failed'],['paths'=>null],['versioned'=>null]
] as $change)
 pd_check(!$qualify->invoke(null,array_replace($valid,$change),2),'invalid batch receipt');
pd_check(!$qualify->invoke(null,$valid,0),'empty batch is not proof');
pd_check(!$qualify->invoke(null,null,2),'missing receipt');
echo "PAGE_DEPENDENCY_ORIGIN_RECEIPT: PASS exact batch count, typed receipt, partial and invalid evidence\n";
