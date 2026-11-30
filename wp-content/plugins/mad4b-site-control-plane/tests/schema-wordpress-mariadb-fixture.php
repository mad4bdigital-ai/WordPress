<?php
/** Standalone fixture: mount ONLY copied WordPress core, no wp-config or live wp-content. */
if (PHP_SAPI !== 'cli' || __DIR__ !== '/fixture-wp' || file_exists(__DIR__.'/wp-config.php')
    || !file_exists('/fixture-socket/db.sock') || defined('ABSPATH'))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');
define('DB_USER','root');
define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_INSTALLING',true);
define('WP_DEBUG',false);
define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');
define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';
$_SERVER['REQUEST_URI']='/';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
function explain($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().':'.$x->get_error_message());}
check($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database identity');
$count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
if (!in_array($count,[0,'0'],true) || $wpdb->last_error)
    throw new RuntimeException('EMPTY_FIXTURE_DATABASE_REQUIRED');
make_db_current_silent('all');
update_option('siteurl','http://fixture.invalid');
update_option('home','http://fixture.invalid');
$base='/package/includes/';
foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)require_once $base.'class-mad4b-scp-'.$n.'.php';
check((int)get_option(MAD4B_SCP_Schema::OPTION,0)===0,'fresh schema preimage');
$x=MAD4B_SCP_Schema::install_or_upgrade();explain($x);
check($x===true,'native WordPress dbDelta install');
MAD4B_SCP_Schema::reset_request_cache();
$status=MAD4B_SCP_Schema::status(true);
check($status['ready']&&$status['physical_integrity']['ready']&&$status['migration']['receipt_valid']&&count($status['tables'])===30,'30 tables physical receipt');
check(MAD4B_SCP_Schema::install_or_upgrade()===true,'idempotent reentry');
$tbl=MAD4B_SCP_Schema::tables()['mutations'];
check($wpdb->query("ALTER TABLE $tbl MODIFY COLUMN agent_id bigint(20) unsigned NOT NULL")!==false,'synthetic v13 column');
update_option(MAD4B_SCP_Schema::OPTION,13);
MAD4B_SCP_Schema::reset_request_cache();
check($wpdb->query('START TRANSACTION')!==false,'external transaction start');
$x=MAD4B_SCP_Schema::install_or_upgrade();
check(is_wp_error($x)&&$x->get_error_code()==='mad4b_database_nested_transaction_denied','external transaction denied before DDL');
$wpdb->query('ROLLBACK');
$x=MAD4B_SCP_Schema::install_or_upgrade();explain($x);
MAD4B_SCP_Schema::reset_request_cache();
$status=MAD4B_SCP_Schema::status(true);
check($x===true&&$status['installed_version']===14&&$status['physical_integrity']['ready']&&$status['migration']['receipt_valid'],'synthetic v13 to v14 repair');
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;

// Native WordPress storage observation only; all destructive DDL below targets
// the disposable fixture, never a live database.
$native=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check($native['ready']&&!$native['authorizing']&&count($native['tables'])===2,'native storage contract ready');
check($native['observation_sha256']===MAD4B_SCP_Schema::wordpress_typed_storage_status()['observation_sha256'],'native observation deterministic');
check(!isset(MAD4B_SCP_Schema::tables()['postmeta']),'native tables not enrolled into governance DDL');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} ENGINE=MyISAM");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_nontransactional:postmeta',$x['blockers'],true),'native MyISAM rejected');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} ENGINE=InnoDB");
$wpdb->query("ALTER TABLE {$wpdb->postmeta} DROP INDEX post_id");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_lookup_contract:postmeta',$x['blockers'],true),'missing native post lookup rejected');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} ADD KEY post_id(post_id)");
$wpdb->query("ALTER TABLE {$wpdb->options} DROP INDEX option_name, ADD KEY option_name(option_name)");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_lookup_contract:options',$x['blockers'],true),'nonunique option identity rejected');
$wpdb->query("ALTER TABLE {$wpdb->options} DROP INDEX option_name, ADD UNIQUE KEY option_name(option_name)");
$wpdb->query("ALTER TABLE {$wpdb->postmeta} MODIFY meta_value TEXT");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_column_contract:postmeta:meta_value',$x['blockers'],true),'narrow typed storage rejected');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} MODIFY meta_value LONGTEXT");
check(MAD4B_SCP_Schema::wordpress_typed_storage_status()['ready'],'native storage restored and reobserved');

// Extended resource closure; the original narrow contract remains unchanged.
$legacy=MAD4B_SCP_Schema::wordpress_typed_storage_status();
$full=MAD4B_SCP_Schema::wordpress_resource_storage_status();
check($full['ready']&&count($full['tables'])===6&&!$full['authorizing'],'six native resource tables observed');
check($full['observation_sha256']===MAD4B_SCP_Schema::wordpress_resource_storage_status()['observation_sha256'],'extended observation stable');
check($legacy===MAD4B_SCP_Schema::wordpress_typed_storage_status()&&count($legacy['tables'])===2,'narrow contract unaffected');
foreach(['posts','terms','term_taxonomy','term_relationships'] as $key){
 $table=$wpdb->$key;
 check($wpdb->query("ALTER TABLE $table ENGINE=MyISAM")!==false,'fixture nontransactional engine '.$key);
 $x=MAD4B_SCP_Schema::wordpress_resource_storage_status();
 check(!$x['ready']&&in_array('native_nontransactional:'.$key,$x['blockers'],true),'extended nontransactional rejected '.$key);
 check($wpdb->query("ALTER TABLE $table ENGINE=InnoDB")!==false,'fixture engine restored '.$key);
}
check($wpdb->query("ALTER TABLE {$wpdb->term_relationships} DROP PRIMARY KEY, ADD PRIMARY KEY(term_taxonomy_id,object_id)")!==false,'fixture reversed composite key');
$x=MAD4B_SCP_Schema::wordpress_resource_storage_status();
check(!$x['ready']&&in_array('native_primary_contract:term_relationships',$x['blockers'],true)&&in_array('native_lookup_contract:term_relationships',$x['blockers'],true),'reversed relationship key rejected');
check($wpdb->query("ALTER TABLE {$wpdb->term_relationships} DROP PRIMARY KEY, ADD PRIMARY KEY(object_id,term_taxonomy_id)")!==false,'fixture composite key restored');
check($wpdb->query("ALTER TABLE {$wpdb->posts} MODIFY post_content TEXT NOT NULL")!==false,'fixture narrow content');
$x=MAD4B_SCP_Schema::wordpress_resource_storage_status();
check(!$x['ready']&&in_array('native_column_contract:posts:post_content',$x['blockers'],true),'narrow post content rejected');
check($wpdb->query("ALTER TABLE {$wpdb->posts} MODIFY post_content LONGTEXT NOT NULL")!==false,'fixture content type restored');
check(MAD4B_SCP_Schema::wordpress_resource_storage_status()['ready'],'complete resource storage restored');

// Reuse original journal and original schema; no additional durable store.
foreach(['canonicalization','database-failure-semantics','operation-journal','resource-registry'] as $n)require_once $base.'class-mad4b-scp-'.$n.'.php';
$j=MAD4B_SCP_Operation_Journal::class;
$ctx=['operation_id'=>wp_generate_uuid4(),'operation_key'=>'fixture.effect.observe','operation_binding_sha256'=>hash('sha256','fixture-operation'),'hard_deadline_at'=>gmdate('c',time()+3600)];
$g=$j::begin($ctx,'planned');explain($g);
$head=$j::head($ctx['operation_id']);explain($head);
$e=MAD4B_SCP_Resource_Registry::summarize_effect_observation([['kind'=>'deferred','name'=>'as_stored']]);
$ref=['scope'=>'deferred','resource_set_sha256'=>hash('sha256','fixture-resources'),'observation_sha256'=>$e['observation_sha256'],'job_identity_sha256'=>hash('sha256','fixture-job')];
$bad=$j::append($ctx,'resource_effect_observed',['metadata'=>$ref]);
check(is_wp_error($bad)&&$j::head($ctx['operation_id'])===$head,'effect observation requires exact head');
$bad=$j::record_effect_observation($ctx,1,$g['event_sha256'],array_merge($ref,['job_identity_sha256'=>null]));
check(is_wp_error($bad)&&$j::head($ctx['operation_id'])===$head,'deferred observation requires job identity digest');
$ok=$j::record_effect_observation($ctx,1,$g['event_sha256'],$ref);explain($ok);
$after=$j::head($ctx['operation_id']);explain($after);
check($ok['sequence']===2&&$after['lifecycle_state']==='planned'&&$after['terminal_outcome']==='','effect evidence appended without lifecycle advancement');
check($after['heartbeat_at']===$head['heartbeat_at']&&$after['stale_after']===$head['stale_after'],'observation does not renew operation heartbeat');
$t=$j::trace($ctx['operation_id']);explain($t);
$m=$t['events'][1]['safe_metadata'];
check($t['chain_valid']&&$t['complete']&&$m['observation_sha256']===$ref['observation_sha256']&&$m['job_identity_sha256']===$ref['job_identity_sha256']&&!$m['authorizing']&&!$m['committed_effects_verified'],'original journal verifies linked observation reference');
$bad=$j::record_effect_observation($ctx,1,$g['event_sha256'],$ref);
check(is_wp_error($bad)&&$bad->get_error_code()==='mad4b_operation_journal_cas_stale'&&$j::head($ctx['operation_id'])===$after,'stale observation replay rejected');
$dup=$j::record_effect_observation($ctx,2,$ok['event_sha256'],array_reverse($ref,true));
check(is_wp_error($dup)&&$dup->get_error_data()['reason']==='operation_effect_reference_duplicate'&&$j::head($ctx['operation_id'])===$after,'duplicate reference rejected even with fresh head and reordered keys');
$other=$ctx;$other['operation_binding_sha256']=hash('sha256','wrong-binding');
$bad=$j::record_effect_observation($other,2,$ok['event_sha256'],$ref);
check(is_wp_error($bad)&&$j::head($ctx['operation_id'])===$after,'different operation binding rejected');
$bad=$j::record_effect_observation($ctx,2,$ok['event_sha256'],array_merge($ref,['raw_payload'=>'fixture-private']));
check(is_wp_error($bad)&&$j::head($ctx['operation_id'])===$after,'arbitrary payload refused');
$different=$ref;$different['observation_sha256']=hash('sha256','new observation same job');
$next=$j::record_effect_observation($ctx,2,$ok['event_sha256'],$different);explain($next);
check($next['sequence']===3,'distinct observation of same job remains recordable');
$dup=$j::record_effect_observation($ctx,3,$next['event_sha256'],$ref);
check(is_wp_error($dup)&&$dup->get_error_data()['reason']==='operation_effect_reference_duplicate','duplicate detected across intervening observation');
$events=MAD4B_SCP_Schema::tables()['operation_events'];
$original=$wpdb->get_var($wpdb->prepare("SELECT safe_metadata_json FROM {$events} WHERE operation_id=%s AND sequence=2",$ctx['operation_id']));
check($wpdb->query($wpdb->prepare("UPDATE {$events} SET safe_metadata_json=%s WHERE operation_id=%s AND sequence=2",'{}',$ctx['operation_id']))===1,'fixture corrupt observation chain');
$bad=$j::record_effect_observation($ctx,3,$next['event_sha256'],array_replace($ref,['observation_sha256'=>hash('sha256','third')]));
check(is_wp_error($bad)&&$bad->get_error_data()['reason']==='operation_effect_trace_unverified','corrupt prior chain prevents new observation');
check($wpdb->query($wpdb->prepare("UPDATE {$events} SET safe_metadata_json=%s WHERE operation_id=%s AND sequence=2",$original,$ctx['operation_id']))===1&&$j::trace($ctx['operation_id'])['complete'],'fixture original chain restored');
$end=$j::append($ctx,'fixture_terminal',['expected_sequence'=>3,'expected_event_sha256'=>$next['event_sha256'],'lifecycle_state'=>'completed','terminal_outcome'=>'success']);explain($end);
$terminal=$j::head($ctx['operation_id']);
$bad=$j::record_effect_observation($ctx,4,$end['event_sha256'],$ref);
check(is_wp_error($bad)&&$j::head($ctx['operation_id'])===$terminal,'closed operation cannot be reopened by effect observation');
check($j::trace($ctx['operation_id'])['complete'],'terminal original journal chain remains complete');

$termStorage=MAD4B_SCP_Schema::wordpress_term_resource_storage_status();
check($termStorage['ready']&&count($termStorage['tables'])===7&&!$termStorage['authorizing'],'seven native term resource tables ready');
check($wpdb->query("ALTER TABLE {$wpdb->termmeta} ENGINE=MyISAM")!==false,'synthetic termmeta nontransactional engine');
$termStorage=MAD4B_SCP_Schema::wordpress_term_resource_storage_status();
check(!$termStorage['ready']&&in_array('native_nontransactional:termmeta',$termStorage['blockers'],true),'nontransactional termmeta rejected');
check(MAD4B_SCP_Schema::wordpress_resource_storage_status()['ready'],'original six-table contract remains independent');
check($wpdb->query("ALTER TABLE {$wpdb->termmeta} ENGINE=InnoDB")!==false&&MAD4B_SCP_Schema::wordpress_term_resource_storage_status()['ready'],'term storage restored');
