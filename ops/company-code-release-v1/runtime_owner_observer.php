<?php
/**
 * MAD4B runtime capability-owner observation v1.
 * Read-only WP-CLI audit. Never detaches hooks, activates plugins, grants
 * authority, mutates options, or decides semantic parity from class presence.
 */
if (!defined('ABSPATH')) {
    return;
}
if (!function_exists('mad4b_ajax_operation_observe_v1')) {
    /** Registration inventory, not callback execution or read-only proof. */
    function mad4b_ajax_operation_observe_v1():array {
        global $wp_filter;
        $rows=[];$complete=true;$files=[];
        foreach((array)$wp_filter as $hook=>$object){
            if(!is_string($hook)||!preg_match('/^wp_ajax_(nopriv_)?[A-Za-z0-9_-]{1,150}$/D',$hook))continue;
            if(count($rows)>=1000){$complete=false;break;}
            $callbacks=[];$resolved=true;$count=0;
            if(!is_object($object)||!is_array($object->callbacks??null)){$complete=false;continue;}
            foreach($object->callbacks as $priority=>$entries)foreach((array)$entries as $entry){
                if(++$count>100){$resolved=false;break 2;}
                $cb=$entry['function']??null;$symbol=null;$ref=null;
                try{
                    if(is_array($cb)&&count($cb)===2){
                        $class=is_object($cb[0])?get_class($cb[0]):$cb[0];
                        if(is_string($class)&&class_exists($class,false)&&is_string($cb[1])){
                            $ref=new ReflectionMethod($class,$cb[1]);$symbol=$class.'::'.$cb[1];
                        }
                    }elseif(is_string($cb)&&function_exists($cb)){
                        $ref=new ReflectionFunction($cb);$symbol=$cb;
                    }
                    // Closures and invokable instances may capture mutable state.
                    // Do not pretend a file hash describes their behavior.
                    if(!$ref||!is_string($symbol)||!preg_match('/^[A-Za-z0-9_:]+$/D',str_replace('\\','',$symbol))){$resolved=false;continue;}
                    $path=$ref->getFileName();$real=is_string($path)?realpath($path):false;
                    $root=realpath(ABSPATH);
                    if(!$real||!$root||!str_starts_with($real,$root.'/')||!is_file($real)){$resolved=false;continue;}
                    $relative=substr($real,strlen($root)+1);
                    if(!preg_match('~^[A-Za-z0-9_./-]+$~D',$relative)){$resolved=false;continue;}
                    if(!isset($files[$real]))$files[$real]=hash_file('sha256',$real);
                    if(!is_string($files[$real])){$resolved=false;continue;}
                    $callbacks[]=['priority'=>(int)$priority,'symbol'=>$symbol,'path'=>$relative,'sha256'=>$files[$real],
                        'line'=>$ref->getStartLine(),'accepted_args'=>(int)($entry['accepted_args']??1)];
                }catch(Throwable $e){$resolved=false;}
            }
            $anonymous=str_starts_with($hook,'wp_ajax_nopriv_');
            $rows[]=['hook'=>$hook,'action'=>substr($hook,strlen($anonymous?'wp_ajax_nopriv_':'wp_ajax_')),
                'anonymous'=>$anonymous,'callbacks'=>$callbacks,'resolved'=>$resolved&&count($callbacks)>0,
                'callback_digest'=>$resolved&&$callbacks?hash('sha256',wp_json_encode($callbacks,JSON_UNESCAPED_SLASHES)):null,
                'read_only_certified'=>false,'authorizing'=>false];
        }
        usort($rows,static fn($a,$b)=>strcmp($a['hook'],$b['hook']));
        return ['contract'=>'mad4b.ajax-operation-observation.v1','site_url'=>home_url('/'),'observed_epoch'=>time(),
            'lane'=>'read_only_wp_cli','complete'=>$complete,'operations'=>$rows,'authorizing'=>false,'read_only_certified'=>false];
    }
}
// Allow trusted local request observers to reuse inventory without CLI report output.
if (!defined('WP_CLI') || !WP_CLI) return;
if (!function_exists('mad4b_company_owner_observe_v1')) {
    function mad4b_company_owner_observe_v1(array $portableDiscovery=[]): array {
        $contract='mad4b.company-runtime-owner-observation.v1';
        $relations=[];
        $profiles=glob(WP_PLUGIN_DIR.'/mad4b-*/mad4b-portability.json') ?: [];
        if (count($profiles)>250) throw new RuntimeException('PROFILE_COUNT_EXCEEDED');
        $classesByFile=[];
        foreach(get_declared_classes() as $class){
            try{$r=new ReflectionClass($class);$f=$r->getFileName();}
            catch(Throwable $e){continue;}
            if(is_string($f))$classesByFile[$f][]=$class;
        }
        $hooksByFile=[];
        global $wp_filter;
        foreach((array)$wp_filter as $hook){
            if(!is_object($hook)||!is_array($hook->callbacks??null))continue;
            foreach($hook->callbacks as $entries)foreach((array)$entries as $entry){
                $callback=$entry['function']??null;
                try {
                    if($callback instanceof Closure ||
                        (is_string($callback)&&function_exists($callback))){
                        $ref=new ReflectionFunction($callback);
                    }elseif(is_array($callback)&&count($callback)===2){
                        $base=$callback[0];$class=is_object($base)?get_class($base):$base;
                        if(!is_string($class)||!class_exists($class,false)||
                           !method_exists($class,(string)$callback[1]))continue;
                        $ref=new ReflectionMethod($class,(string)$callback[1]);
                    }elseif(is_object($callback)&&method_exists($callback,'__invoke')){
                        $ref=new ReflectionMethod($callback,'__invoke');
                    }else continue;
                    $file=$ref->getFileName();
                    if(is_string($file))$hooksByFile[$file]=($hooksByFile[$file]??0)+1;
                }catch(Throwable $e){continue;}
            }
        }
        $included=array_fill_keys(array_filter(array_map('realpath',get_included_files())),true);
        foreach ($profiles as $profile) {
            if (is_link($profile)||is_link(dirname($profile))||
                filesize($profile)>200000) throw new RuntimeException('UNSAFE_PROFILE_FILE');
            $raw=file_get_contents($profile);
            $manifest=json_decode((string)$raw,true);
            $plugin=basename(dirname($profile));
            if (!is_array($manifest) || ($manifest['contract']??'')!=='mad4b.plugin-portability-profile.v1' ||
                ($manifest['plugin']??'')!==$plugin) throw new RuntimeException('PORTABILITY_IDENTITY_INVALID');
            $moves=$manifest['company_specific_legacy_mu_replacements']??[];
            if (!is_array($moves) || count($moves)>100) throw new RuntimeException('MIGRATION_CONTRACT_INVALID');
            foreach ($moves as $move) {
                if (!is_array($move)) throw new RuntimeException('MIGRATION_ITEM_INVALID');
                $old=$move['legacy_file']??null;$new=$move['replacement']??null;
                if (!is_string($old)||!is_string($new)||strlen($new)>240 ||
                    !preg_match('/^[A-Za-z0-9_-]{1,150}\.php$/D',$old) ||
                    !preg_match('~^(?:src|modules|legacy-mu-tree/shared-product-core/adapters)/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.php$~D',$new) ||
                    array_intersect(['vendor','node_modules','tests','uploads'],explode('/',$new)))
                    throw new RuntimeException('MIGRATION_PATH_INVALID');
                $oldFile=WPMU_PLUGIN_DIR.'/'.$old;
                $newFile=WP_PLUGIN_DIR.'/'.$plugin.'/'.$new;
                $oldReal=is_file($oldFile)?realpath($oldFile):false;
                $newReal=is_file($newFile)?realpath($newFile):false;
                if (is_link($oldFile)||is_link(WPMU_PLUGIN_DIR)||is_link(WP_PLUGIN_DIR)||
                    (file_exists($oldFile)&&!is_file($oldFile))||(file_exists($newFile)&&!is_file($newFile)))
                    throw new RuntimeException('SYMLINK_OWNER_REJECTED');
                $walk=WP_PLUGIN_DIR.'/'.$plugin;
                foreach(explode('/',$new) as $part){
                    $walk.='/'.$part;
                    if(is_link($walk))throw new RuntimeException('SYMLINK_OWNER_REJECTED');
                }
                $muRoot=realpath(WPMU_PLUGIN_DIR);$pluginRoot=realpath(WP_PLUGIN_DIR.'/'.$plugin);
                if (($oldReal!==false && !str_starts_with($oldReal,$muRoot.'/'))||
                    ($newReal!==false && !str_starts_with($newReal,$pluginRoot.'/')))
                    throw new RuntimeException('OWNER_PATH_ESCAPED_SITE');
                $paths=['legacy'=>$oldReal,'plugin'=>$newReal];
                $observed=[];
                foreach($paths as $role=>$real) {
                    $declared=$real!==false?($classesByFile[$real]??[]):[];
                    $hooks=$real!==false?($hooksByFile[$real]??0):0;
                    $observed[$role]=[
                        'file_present'=>$real!==false,
                        'included_in_php_runtime'=>$real!==false && isset($included[$real]),
                        'sha256'=>$real!==false?hash_file('sha256',$real):null,
                        'declared_classes'=>$declared,
                        'registered_hook_callbacks'=>$hooks,
                    ];
                }
                $legacyHooks=$observed['legacy']['registered_hook_callbacks'];
                $nativeHooks=$observed['plugin']['registered_hook_callbacks'];
                $state=$legacyHooks && $nativeHooks?'DUAL_HOOK_OWNERS_CONFLICT':
                    ($legacyHooks?'LEGACY_HOOK_OWNER_OBSERVED':
                     ($nativeHooks?'PLUGIN_HOOK_OWNER_OBSERVED':'OWNER_UNPROVEN'));
                $symbol=$move['owner_class']??null;
                $symbolObservation=null;
                if($symbol!==null){
                    if(!is_string($symbol)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,150}$/D',$symbol))
                        throw new RuntimeException('OWNER_CLASS_INVALID');
                    $role='not_loaded';
                    if(class_exists($symbol,false)){
                        $f=(new ReflectionClass($symbol))->getFileName();
                        $actual=is_string($f)?realpath($f):false;
                        $role=$actual!==false&&$actual===$oldReal?'legacy':
                            ($actual!==false&&$actual===$newReal?'canonical':'other');
                    }
                    $symbolObservation=['class'=>$symbol,'declared_by'=>$role,
                        'authorizing'=>false,'functional_parity_certified'=>false];
                }
                $relations[]=[
                    'owner_class_observation'=>$symbolObservation,
                    'plugin'=>$plugin,'reconcile_contract'=>(string)($move['reconcile_contract']??''),
                    'legacy_file'=>$old,'replacement'=>$new,
                    'state'=>$state,'legacy'=>$observed['legacy'],'canonical'=>$observed['plugin'],
                    'functional_parity_certified'=>false,
                    'signed_transition_authority'=>false,
                ];
            }
        }
        // Additional read-only observations from the generated source owner
        // discovery. No installed file is interpreted as activation or consent.
        $portable=[];
        if (count($portableDiscovery)>500) throw new RuntimeException('PORTABLE_DISCOVERY_LIMIT');
        $seen=[];
        foreach($portableDiscovery as $row){
            if(!is_array($row))throw new RuntimeException('PORTABLE_DISCOVERY_INVALID');
            $name=$row['module']??'';$path=$row['path']??'';$digest=$row['sha256']??'';
            if(!is_string($name)||!preg_match('/^[a-zA-Z0-9._-]+\.php$/D',$name)
                ||isset($seen[$name])||!is_string($path)||basename($path)!==$name
                ||!preg_match('~^wp-content/plugins/(?:mad4b-platform/modules/[a-z-]+|mad4b-experience/src/(?:presentation|visitor)/modules(?:/performance)?)/[a-zA-Z0-9._-]+\.php$~D',$path)
                ||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))
                throw new RuntimeException('PORTABLE_DISCOVERY_INVALID');
            $seen[$name]=true;
            $paths=['root_mu'=>WPMU_PLUGIN_DIR.'/'.$name,
                'portable_mu'=>WPMU_PLUGIN_DIR.'/portable-modules/'.$name,
                'canonical'=>WP_PLUGIN_DIR.'/'.substr($path,strlen('wp-content/plugins/'))];
            $observations=[];$active=[];
            foreach($paths as $role=>$file){
                if(is_link($file)||is_link(dirname($file))||(file_exists($file)&&!is_file($file)))
                    throw new RuntimeException('PORTABLE_OWNER_PATH_INVALID');
                $real=is_file($file)?realpath($file):false;
                $root=realpath($role==='canonical'?WP_PLUGIN_DIR:WPMU_PLUGIN_DIR);
                if($real!==false&&(!$root||!str_starts_with($real,$root.'/')))
                    throw new RuntimeException('PORTABLE_OWNER_PATH_INVALID');
                $hooks=$real!==false?($hooksByFile[$real]??0):0;
                $loaded=$real!==false&&isset($included[$real]);
                if($hooks>0)$active[]=$role;
                $hash=$real!==false?hash_file('sha256',$real):null;
                $observations[$role]=['file_present'=>$real!==false,'included_in_php_runtime'=>$loaded,
                    'sha256'=>$hash,'registered_hook_callbacks'=>$hooks,
                    'declared_classes'=>$real!==false?($classesByFile[$real]??[]):[]];
            }
            $portable[]=['module'=>$name,'source_path'=>$path,'source_sha256'=>$digest,
                'state'=>count($active)>1?'MULTIPLE_HOOK_OWNERS_CONFLICT':(count($active)===1?'SINGLE_HOOK_OWNER_OBSERVED':'OWNER_UNPROVEN'),
                'hook_owners'=>$active,'owners'=>$observations,
                'canonical_source_matches'=>$observations['canonical']['sha256']===$digest,
                'functional_parity_certified'=>false,'signed_transition_authority'=>false];
        }
        usort($relations,static fn(array $a,array $b):int=>strcmp($a['plugin'].$a['legacy_file'],$b['plugin'].$b['legacy_file']));
        // Observe the existing local provider only; never infer remote rights from central state.
        $authority=null;
        $profile='MAD4B_SCP_Site_Profile';
        $reader='MAD4B_Authority_Enrollment_Read_Interface';
        if(is_callable([$profile,'origin_enrolled'])&&is_callable([$profile,'site_uuid'])
            &&is_callable([$profile,'current_origin'])&&is_callable([$profile,'current_environment'])
            &&is_callable([$reader,'native_provider_inventory'])&&$profile::origin_enrolled()===true){
            $inventory=$reader::native_provider_inventory();
            if(($inventory['contract']??null)==='mad4b.native-wordpress-principal-inventory.v1'
                &&($inventory['authorization_conferred']??null)===false&&($inventory['execution_ready']??null)===false){
                $authority=['contract'=>'mad4b.native-principal-runtime-observation.v1',
                    'site_uuid'=>$profile::site_uuid(),'canonical_origin'=>$profile::current_origin(),
                    'environment'=>$profile::current_environment(),'observed_epoch'=>time(),
                    'inventory'=>$inventory,'read_only'=>true,'authorizing'=>false];
            }
        }
        return [
            'native_principal_observation'=>$authority,
            'ajax_operation_observation'=>mad4b_ajax_operation_observe_v1(),
            'contract'=>$contract,'site_url'=>home_url('/'),'observation_lane'=>'read_only_wp_cli',
            'relations'=>$relations,'portable_relations'=>$portable,'mutation_performed'=>false,
            'authorization_issued'=>false,'independent_313_receipt_issued'=>false,
        ];
    }
}
echo wp_json_encode(mad4b_company_owner_observe_v1(),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).PHP_EOL;
