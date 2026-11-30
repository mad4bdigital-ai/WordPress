<?php
/** Hermetic regression: source title classification must dominate incidental body references. */
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/class-mad4b-scp-context-authority.php';
$cases=array(
    array('Sample Travel — Editorial Guidelines — Review Draft v1.0','editorial_guidelines',"BRAND STRATEGY\nBrand Core\nTone of Voice\nSEO", 'editorial_title_wins'),
    array('Sample Travel — Brand Strategy — Review Draft v1.0','brand_strategy',"Editorial Guidelines\nTone of Voice\nContent Policy", 'strategy_title_wins'),
    array('Sample Travel — Tone of Voice — Review','tone_of_voice',"Brand Strategy\nBrand Core\nEditorial Guidelines", 'voice_title_wins'),
    array('Source Hub MCP connector registry','uncategorized',"Brand Strategy and Brand Core diagnostics", 'operational_reference_not_brand'),
);
foreach($cases as $test) {
    $actual=MAD4B_SCP_Context_Authority::classify_asset($test[0],$test[0].'.txt',$test[2]);
    if(($actual['category']??'')!==$test[1]) {
        fwrite(STDERR,'FAIL '.$test[3].' expected='.$test[1].' got='.($actual['category']??'none')."\n");
        exit(1);
    }
    echo $test[3].": PASS\n";
}
echo "mad4b.context-classification-title-contract.v1: PASS\n";

$cases=[
 ['Logo.png','00 Brand Core/Brand Strategy/Logo.png','Brand Strategy and Tone of Voice','uncategorized','reference'],
 ['Hotel list.csv','Brand Core/Hotel list.csv','Brand Strategy','uncategorized','reference'],
 ['Keyword Planner.xlsx','Brand Core/Keyword Planner.xlsx','Editorial Guidelines','market_research','task_knowledge'],
 ['Message Map.docx','Research/Message Map.docx','','messaging','brand_authority'],
 ['Core Brand Identity.docx','Research/Core Brand Identity.docx','','brand_strategy','brand_authority'],
 ['Brand Identity.docx','Brand Identity.docx','','brand_strategy','brand_authority'],
 ['استراتيجية العلامة','folder/asset','other body','brand_strategy','brand_authority'],
 ['Trip notes.txt','Brand Core/Trip notes.txt','Tone of Voice, glossary, audience persona','uncategorized','reference'],
];
foreach($cases as [$name,$path,$content,$category,$authority]){
 $a=MAD4B_SCP_Context_Authority::classify_asset($name,$path,$content);
 if($a['category']!==$category||$a['authority_class']!==$authority||($authority==='reference'&&$a['required']!==false)){
  fwrite(STDERR,"FAIL title-only ".$name.PHP_EOL);exit(1);
 }
}
echo "PASS: 8 additional title-only, folder and body non-authority cases".PHP_EOL;
