<?php
/** Original WordPress admin handler fixture plus cross-request denial checks. */
require __DIR__ . '/context-admin-recovery-runtime.php';
$count=0;
function guard_admin($label,$ok){global $count;if(!$ok){fwrite(STDERR,'FAIL '.$label.PHP_EOL);exit(1);}$count++;}
$GLOBALS['allowed']=false;$GLOBALS['nonce_valid']=true;
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['source_id'=>'second-source','write_policy'=>'read_only'];
$before=MAD4B_SCP_Context_Authority::$sources;
try{MAD4B_SCP_Context_Admin_UI::handle_update_source_policy();guard_admin('denied handler must terminate',false);}
catch(JsonResult $response){guard_admin('unprivileged source edit denied',!$response->success);}
guard_admin('unprivileged edit leaves sources unchanged',$before===MAD4B_SCP_Context_Authority::$sources);
$GLOBALS['allowed']=true;$GLOBALS['nonce_valid']=false;
try{MAD4B_SCP_Context_Admin_UI::handle_update_source_policy();guard_admin('nonce denied handler must terminate',false);}
catch(JsonResult $response){guard_admin('nonce invalid source edit denied',!$response->success);}
guard_admin('nonce failure leaves stored sources unchanged',$before===MAD4B_SCP_Context_Authority::$sources);
$GLOBALS['nonce_valid']=true;
MAD4B_SCP_Google_Drive_Context::$mode='managed_google';
MAD4B_SCP_Google_Drive_Context::$connected=false;
MAD4B_SCP_Google_Drive_Context::$managed=true;
$google=render('render_google_drive');
guard_admin('safe Google login UI has primary form',strpos($google,'mad4b-google-primary-signin-form')!==false);
guard_admin('no secret fields rendered in Google sign in',strpos($google,'client_secret')===false&&strpos($google,'refresh_token')===false);
$rows=views(render('render_sources'));
guard_admin('source form readback remains independently typed',count($rows)===2);
MAD4B_SCP_Google_Drive_Context::$connected=true;
MAD4B_SCP_Staging_Write_Authority::$current=false;
guard_admin('stale runtime authority never silently accepted',strpos(render('render_write_governance_readiness'),'runtime_authority_not_reconciled')!==false);
echo 'CONTEXT_ADMIN_INTEGRITY: PASS '.$count.PHP_EOL;

// Rendering observations is not a provider call or a new authority.
$id=str_repeat('a',64);$site='11111111-1111-4111-8111-111111111111';
$source=MAD4B_SCP_Context_Authority::$sources['first-source'];
$source['source_id']=$id;$source['site_uuid']=$site;$source['provider']='google_drive';
MAD4B_SCP_Context_Authority::$sources=[$id=>$source];
require_once dirname(__DIR__).'/includes/class-mad4b-scp-drive-scan-continuation.php';
$key=MAD4B_SCP_Drive_Scan_Continuation::progress_option_name($id);
$progress=['contract'=>'mad4b.scan-ui-progress.v1','source_id'=>$id,'site_uuid'=>$site,
 'expires_at'=>time()+600,'inventory_complete'=>true,'checkpoint_revision'=>3,'verified_files'=>4,'deferred_files'=>1,
 'readonly_evidence'=>true,'registry_mutation_performed'=>false,
 'source_definition_sha256'=>hash('sha256',wp_json_encode($source)),'observed_registry_revision'=>6,
 'queued_folders'=>0,'pending_files'=>0,'observed_change_pages'=>0,'change_observation_pending'=>false];
$GLOBALS['fixture_options'][$key]=array_replace($progress,['site_uuid'=>'22222222-2222-4222-8222-222222222222']);
guard_admin('foreign site progress not rendered',strpos(render('render_sources'),'Historical inventory observation')===false);
$GLOBALS['fixture_options'][$key]=$progress;
guard_admin('historical observation label',strpos(render('render_sources'),'Historical inventory observation')!==false);
$GLOBALS['fixture_options'][$key]=array_replace($progress,['readonly_evidence'=>false]);
guard_admin('nonobservational progress not rendered',strpos(render('render_sources'),'Historical inventory observation')===false);
$GLOBALS['fixture_options'][$key]=array_replace($progress,['expires_at'=>time()-1]);
guard_admin('expired observation not current',strpos(render('render_sources'),'current progress observation')===false);
$GLOBALS['fixture_options'][$key]=array_replace($progress,['source_definition_sha256'=>str_repeat('f',64)]);
guard_admin('changed definition not current',strpos(render('render_sources'),'current progress observation')===false);
$GLOBALS['fixture_options'][$key]=array_replace($progress,['inventory_complete'=>false,'change_observation_pending'=>true,'observed_change_pages'=>16]);
guard_admin('pending changes rendered distinctly',strpos(render('render_sources'),'Change observation pending')!==false);
$GLOBALS['fixture_options'][$key]=array_replace($progress,['observed_registry_revision'=>5]);
guard_admin('changed registry not current',strpos(render('render_sources'),'current progress observation')===false);
$legacy=$progress;unset($legacy['source_definition_sha256']);
$GLOBALS['fixture_options'][$key]=$legacy;
guard_admin('unbound legacy projection not current',strpos(render('render_sources'),'current progress observation')===false);
$GLOBALS['fixture_options'][$key]=array_replace($progress,['pending_files'=>1]);
guard_admin('contradictory completion not current',strpos(render('render_sources'),'current progress observation')===false);
$GLOBALS['fixture_options'][$key]=$progress;
$method=new ReflectionMethod('MAD4B_SCP_Context_Admin_UI','render_scan_progress_page');
if (PHP_VERSION_ID < 80100) $method->setAccessible(true);
ob_start();$method->invoke(null,$id);$detail=ob_get_clean();
guard_admin('read-only detail renders original counters',strpos($detail,'Observed normalized 4')!==false&&strpos($detail,'Deferred 1')!==false);
guard_admin('detail has no form or automatic action',strpos($detail,'<form')===false&&strpos($detail,'does not verify a sealed checkpoint')!==false);
ob_start();$method->invoke(null,str_repeat('b',64));$foreign=ob_get_clean();
guard_admin('unknown source cannot expose counters',strpos($foreign,'Registered source unavailable')!==false&&strpos($foreign,'Observed normalized')===false);
echo 'CONTEXT_ADMIN_PROGRESS_SCOPE: PASS 12'.PHP_EOL;
