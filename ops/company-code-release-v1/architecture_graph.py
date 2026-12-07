"""Evidence graph: placement and declared ownership remain independent."""
import json
import posixpath
import re
from collections import defaultdict
from pathlib import PurePosixPath

DOMAINS={'add_action':'hook','do_action':'hook','add_filter':'filter','apply_filters':'filter','get_option':'option','update_option':'option','delete_option':'option','add_shortcode':'shortcode','register_rest_route':'rest_namespace','register_post_type':'post_type','register_taxonomy':'taxonomy','wp_schedule_event':'cron_hook'}

# Domain identities separate similarly named resources in different WordPress stores.
for domain, apis in {
    'option': 'add_option register_setting unregister_setting',
    'site_option': 'get_site_option add_site_option update_site_option delete_site_option',
    'transient': 'get_transient set_transient delete_transient',
    'site_transient': 'get_site_transient set_site_transient delete_site_transient',
    'cron_hook': 'wp_schedule_single_event wp_next_scheduled wp_unschedule_event wp_clear_scheduled_hook',
    'action_scheduler_hook': 'as_enqueue_async_action as_schedule_single_action as_schedule_recurring_action as_schedule_cron_action as_next_scheduled_action as_unschedule_action as_unschedule_all_actions',
    'script_handle': 'wp_register_script wp_enqueue_script wp_deregister_script wp_dequeue_script',
    'style_handle': 'wp_register_style wp_enqueue_style wp_deregister_style wp_dequeue_style',
    'admin_menu': 'add_menu_page add_submenu_page remove_menu_page remove_submenu_page',
    'block_type': 'register_block_type unregister_block_type',
    'role': 'add_role remove_role',
    'capability': 'current_user_can user_can',
    'hook': 'remove_action has_action',
    'filter': 'remove_filter has_filter',
    'shortcode': 'shortcode_exists remove_shortcode',
    'post_type': 'post_type_exists',
    'taxonomy': 'taxonomy_exists',
    'ability': 'wp_register_ability wp_unregister_ability wp_get_ability wp_has_ability',
    'ability_category': 'wp_register_ability_category wp_get_ability_category wp_has_ability_category wp_unregister_ability_category',
    'post_meta_schema': 'register_post_meta unregister_post_meta',
    'term_meta_schema': 'register_term_meta unregister_term_meta',
    'meta_schema': 'register_meta unregister_meta_key',
    'post_meta_key': 'get_post_meta add_post_meta update_post_meta delete_post_meta',
    'term_meta_key': 'get_term_meta add_term_meta update_term_meta delete_term_meta',
    'user_meta_key': 'get_user_meta add_user_meta update_user_meta delete_user_meta',
    'metadata_store_key': 'get_metadata add_metadata update_metadata delete_metadata',
    'theme_mod': 'get_theme_mod set_theme_mod remove_theme_mod',

}.items():
    DOMAINS.update((api,domain) for api in apis.split())

def build_graph(inventory, catalog, portability=None):
    nodes, edges, findings = {}, [], []
    declarations=defaultdict(set)
    symbol_definitions=defaultdict(set); symbol_references=[]; unresolved_symbols=0; unresolved_loads=[]
    source_paths={f["path"] for f in inventory["files"]}
    definition_receipts=[]; bridge_candidates=[]; files_by_blob=defaultdict(list); ajax_candidates=[]; callable_sites=[]; policy_emissions=[]; policy_subscribers=defaultdict(list)
    def node(kind, key):
        identity=kind+':'+key
        nodes[identity]={'id':identity,'kind':kind,'key':key}
        return identity
    def edge(source, target, relation, **evidence):
        edges.append({'source':source,'target':target,'relation':relation,'evidence':evidence})
    for component in catalog['components']:
        owner=node('release_component',component['id'])
        for path in component['files']:
            declarations[path].add(owner)
            edge(owner,node('source_file',path),'DECLARES_RELEASE_MEMBERSHIP',capabilities=component.get('capabilities',[]))
    for file in inventory['files']:
        path=file['path']; source=node('source_file',path)
        edge(node('placement',file['placement']),source,'CONTAINS',blob=file['blob'])
        parts=PurePosixPath(path).parts
        test_candidate=any(part.lower() in ('test','tests','fixtures','__tests__') for part in parts[3:-1])
        if not test_candidate: files_by_blob[file['blob']].append((path,file['placement']))
        for index, observation in enumerate(file['observations']):
            operation=observation['operation']
            provenance={'blob':file['blob'],'line':observation['line'],'source_role':'TEST_CANDIDATE' if test_candidate else 'RUNTIME_CANDIDATE','confidence':'LEXICAL_CANDIDATE','lexical_guards':observation.get('lexical_guards',[])}
            if operation=='php_top_level_call':
                continue  # File-scope test candidates are not runtime ownership edges.
            if operation=='php_callable_site':
                if not test_candidate:
                    callable_sites.append({'path':path,'blob':file['blob'],**observation})
                continue
            if operation in ('php_class_definition','php_function_definition','php_method_definition','php_function_call'):
                if observation['literal'] is None:
                    unresolved_symbols+=1; continue
                symbol=node('php_'+observation['symbol_kind'],observation['literal'])
                if observation['edge']=='DEFINES_SYMBOL':
                    edge(source,symbol,'DEFINES_SYMBOL',**provenance,
                         callable_token_sha256=observation.get('callable_token_sha256'),
                         callable_rename_token_sha256=observation.get('callable_rename_token_sha256'),
                         type_token_sha256=observation.get('type_token_sha256'),
                         type_rename_token_sha256=observation.get('type_rename_token_sha256'))
                    if not test_candidate:
                        symbol_definitions[symbol].add(source)
                        definition_receipts.append((source,symbol,observation,provenance))
                else:
                    edge(source,symbol,'REFERENCES_SYMBOL',**provenance)
                    if not test_candidate: symbol_references.append((source,symbol,provenance))
                continue
            if operation=='php_include':
                literal=observation['literal']
                base=posixpath.dirname(path)
                for _ in range(observation.get('parent_levels',0)): base=posixpath.dirname(base)
                destination=posixpath.normpath(base+literal) if base and literal is not None and observation.get('path_base')=='SOURCE_DIR' else None
                if destination in source_paths:
                    edge(source,node('source_file',destination),'LOADS_CANDIDATE',**provenance,include_kind=observation.get('include_kind'))
                else:
                    unresolved_loads.append({'path':path,'line':observation['line'],'candidate':destination,'reason':'DYNAMIC_OR_OUTSIDE_INVENTORY'})
                continue
            domain=DOMAINS.get(operation)
            if not domain or observation['literal'] is None or domain=='cron_timestamp':
                findings.append({'classification':'UNRESOLVED_OWNERSHIP','path':path,'observation':observation}); continue
            if domain=='rest_namespace':
                if observation.get('route') is None:
                    findings.append({'classification':'REST_ROUTE_UNRESOLVED','path':path,'observation':observation}); continue
                namespace=node(domain,observation['literal'])
                target=node('rest_route',observation['literal'].rstrip('/')+'/'+observation['route'].lstrip('/'))
                edge(namespace,target,'CONTAINS_ROUTE')
            else:
                target=node(domain,observation['literal'])
            endpoints=observation.get('endpoints')
            if endpoints is None and observation.get('method_resolution')=='LEXICAL_LITERAL' and observation.get('methods'):
                endpoints=[{'methods':observation['methods']}]
            if domain=='rest_namespace' and endpoints:
                for endpoint_index, endpoint in enumerate(endpoints):
                    if not endpoint['methods']:
                        findings.append({'classification':'REST_METHOD_UNRESOLVED','path':path,'route':target,'endpoint_index':endpoint_index})
                        continue
                    for method in endpoint['methods']:
                        endpoint_node=node('rest_endpoint',method+' '+observation['literal'].rstrip('/')+'/'+observation['route'].lstrip('/'))
                        edge(target,endpoint_node,'CONTAINS_ENDPOINT')
                        edge(source,endpoint_node,'REGISTERS',source_role='TEST_CANDIDATE' if test_candidate else 'RUNTIME_CANDIDATE',confidence='LEXICAL_ONLY',blob=file['blob'],line=observation['line'],registration_condition='UNRESOLVED',lexical_guards=observation.get('lexical_guards',[]),caller=observation.get('caller'),callable_scope=observation.get('callable_scope'),api_binding=observation.get('api_binding'),endpoint_index=endpoint_index,callback=endpoint.get('callback'),permission_callback=endpoint.get('permission_callback'),callback_resolution='UNVERIFIED',override=observation.get('override'))
                continue
            if domain=='rest_namespace' and observation.get('method_resolution')=='LEXICAL_LITERAL' and observation.get('methods'):
                for method in observation['methods']:
                    endpoint=node('rest_endpoint',method+' '+observation['literal'].rstrip('/')+'/'+observation['route'].lstrip('/'))
                    edge(target,endpoint,'CONTAINS_ENDPOINT')
                    edge(source,endpoint,'REGISTERS',source_role='TEST_CANDIDATE' if test_candidate else 'RUNTIME_CANDIDATE',confidence='LEXICAL_ONLY',blob=file['blob'],line=observation['line'],registration_condition='UNRESOLVED',lexical_guards=observation.get('lexical_guards',[]))
                continue
            if domain=='hook' and not test_candidate and re.fullmatch(r'mad4b/native_[a-z0-9_]+_policy/[a-z0-9_/-]+',observation['literal']):
                site={'hook':observation['literal'],'path':path,'blob':file['blob'],'line':observation['line'],
                      'placement':file['placement'],'caller':observation.get('caller'),'api_binding':observation.get('api_binding'),
                      'lexical_guards':observation.get('lexical_guards',[])}
                if operation=='do_action':
                    policy=observation.get('policy_contract_id')
                    site.update(policy_id=policy,argument_count=observation.get('policy_argument_count'),
                                identity_state='LEXICAL_LITERAL' if policy else 'UNRESOLVED_DYNAMIC')
                    policy_emissions.append(site)
                    if policy:
                        edge(source,node('native_policy',policy),'EMITS_POLICY_CANDIDATE',**site)
                elif operation=='add_action':
                    policy_subscribers[site['hook']].append(site)
            if operation=='add_action' and domain=='hook' and observation['literal'].startswith('wp_ajax_') and not test_candidate:
                hook=observation['literal']
                anonymous=hook.startswith('wp_ajax_nopriv_')
                action=hook[len('wp_ajax_nopriv_' if anonymous else 'wp_ajax_'):]
                if action:
                    ajax_candidates.append({'action':action,'hook':hook,'anonymous':anonymous,'path':path,'blob':file['blob'],'line':observation['line'],
                        'registration_condition':'UNRESOLVED','read_only_certified':False,'authorizing':False})
            edge(source,target,observation['edge'],blob=file['blob'],line=observation['line'],operation=observation['operation'],observation_index=index,confidence='LEXICAL_ONLY',source_role='TEST_CANDIDATE' if test_candidate else 'RUNTIME_CANDIDATE',registration_condition='UNRESOLVED',lexical_guards=observation.get('lexical_guards',[]),method_resolution=observation.get('method_resolution'),caller=observation.get('caller'),callable_scope=observation.get('callable_scope'),api_binding=observation.get('api_binding'))
        if len(declarations[path])>1:
            findings.append({'classification':'OVERLAPPING_RELEASE_MEMBERSHIP','path':path,'components':sorted(declarations[path])})
    identical_source_groups=[]
    for blob,members in sorted(files_by_blob.items()):
        if len({placement for _,placement in members})<2: continue
        identical_source_groups.append({'blob':blob,'files':sorted(path for path,_ in members),'placements':sorted({placement for _,placement in members}),'classification':'IDENTICAL_CROSS_PLACEMENT_SOURCE','runtime_equivalence_verified':False,'removal_authorized':False})
    for source,symbol,provenance in symbol_references:
        providers=symbol_definitions.get(symbol,set())
        if len(providers)==1:
            edge(source,next(iter(providers)),'CALLS_CANDIDATE',**provenance,symbol=symbol)
        else:
            unresolved_symbols+=1
    for source,symbol,observation,provenance in definition_receipts:
        kind=observation['symbol_kind']
        guards=[g for g in observation.get('lexical_guards',[]) if g['predicate']==kind+'_exists' and g['symbol']==observation['literal']]
        if guards:
            bridge_candidates.append({'classification':'CONDITIONAL_FALLBACK_CANDIDATE','symbol':symbol,'source':source,'guards':guards,'other_definition_files':sorted(symbol_definitions[symbol]-{source}),'runtime_verified':False})
        forward=observation.get('forwarding_candidate')
        if forward:
            target='php_function:'+forward['target']
            providers=symbol_definitions.get(target,set())
            if target!=symbol and len(providers)==1:
                provider=next(iter(providers))
                edge(symbol,target,'DELEGATES_CANDIDATE',**provenance,source_file=source,target_file=provider)
                bridge_candidates.append({'classification':'FORWARDING_WRAPPER_CANDIDATE','symbol':symbol,'source':source,'target_symbol':target,'target_file':provider,'runtime_verified':False})
    for symbol, providers in sorted(symbol_definitions.items()):
        if len(providers)>1:
            findings.append({'classification':'MULTIPLE_SYMBOL_DEFINITION_CANDIDATES','symbol':symbol,'source_files':sorted(providers)})
    if portability is not None:
        if portability['source_commit'] != inventory['source_commit']:
            raise ValueError('SOURCE_COMMIT_MISMATCH')
        for plugin in portability['rows']:
            source=node('placement','wp-content/plugins/'+plugin['plugin'])
            profile=plugin.get('profile')
            if profile and profile.get('state')=='IDENTITY_MATCH':
                edge(source,node('plugin_scope',str(profile.get('scope') or 'UNDECLARED')),'DECLARES_PLUGIN_SCOPE',scope=profile.get('scope'),features=profile.get('features',[]),sha256=profile.get('sha256'),profile_path='wp-content/plugins/'+plugin['plugin']+'/mad4b-portability.json',ownership_claims=profile.get('ownership_claims',[]),legacy_replacements=profile.get('legacy_replacements',[]))
            for dependency in plugin['declared_dependencies']:
                target=node('placement','wp-content/plugins/'+dependency['plugin'])
                edge(source,target,'DEPENDS_ON',confidence='DECLARED_PLUGIN_HEADER',present_in_git=dependency['present_in_git'])
                if not dependency['present_in_git']:
                    findings.append({'classification':'DEPENDENCY_RUNTIME_UNVERIFIED','source':source,'target':target})
    # Preserve source placement, release declarations and dependency candidates
    # separately. None of these establishes actual owner or runtime activation.
    policy_groups=defaultdict(list)
    for site in policy_emissions:
        policy_groups[(site['hook'],site['policy_id'])].append(site)
    native_policies=[]
    policy_paths={'source_file:'+s['path'] for s in policy_emissions}
    dependency_index=defaultdict(list)
    for e in edges:
        if e['source'] in policy_paths and e['relation'] in ('READS','LOADS_CANDIDATE','CALLS_CANDIDATE','SUBSCRIBES'):
            dependency_index[e['source']].append({'source':e['source'],'target':e['target'],'relation':e['relation']})
    for (hook,policy),sites in sorted(policy_groups.items(),key=lambda x:(x[0][0],x[0][1] or '')):
        paths={s['path'] for s in sites}
        dependencies=[d for p in paths for d in dependency_index['source_file:'+p]]
        unique={(d['source'],d['target'],d['relation']):d for d in dependencies}
        native_policies.append({'policy_id':policy,'hook':hook,'emitters':sites,'subscribers':policy_subscribers.get(hook,[]),
            'placement_candidates':sorted({s['placement'] for s in sites}),
            'declared_release_components':sorted({d for p in paths for d in declarations[p]}),
            'source_dependency_candidates':[unique[k] for k in sorted(unique)[:500]],
            'dependency_candidates_truncated':len(unique)>500,'dependency_scope':'EMITTER_FILE_NOT_CAUSAL',
            'identity_state':'UNRESOLVED_DYNAMIC' if policy is None else 'MULTIPLE_EMISSION_SITES' if len(sites)>1 else 'LEXICAL_LITERAL',
            'runtime_observed':False,'ownership_certified':False,'qualification_supported':False,'authorizing':False})
    return {'contract':'mad4b.architecture.evidence-graph.v1','source_commit':inventory['source_commit'],'nodes':sorted(nodes.values(),key=lambda n:n['id']),'edges':edges,'findings':findings,'coverage_gaps':inventory['gaps'],'identical_source_groups':identical_source_groups,'compatibility_bridge_candidates':bridge_candidates,'ajax_operation_candidates':ajax_candidates,'native_policy_candidates':native_policies,'callable_sites':callable_sites,'symbol_resolution':{'unresolved_reference_count':unresolved_symbols,'unresolved_loads':unresolved_loads,'coverage_complete':False},'ownership_certified':False,'transfer_authorized':False}
