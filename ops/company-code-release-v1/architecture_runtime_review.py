"""Validate bounded out-of-band native stack samples for source review."""
import re
from collections import defaultdict

SYMBOL = re.compile(r'[a-z0-9_\\]+(?:::[a-z0-9_]+)?')
CLASS = re.compile(r'[a-z0-9_]+(?:\\[a-z0-9_]+)*')
PATH = re.compile(r'wp-content/(?:plugins|mu-plugins)/[A-Za-z0-9_./-]+\.php')
DIGEST = re.compile(r'[a-f0-9]{64}')
BLOB = re.compile(r'[a-f0-9]{40}')


def _match(pattern, value):
    return isinstance(value,str) and pattern.fullmatch(value) is not None


def normalize_runtime_stacks(packets, hooks):
    """Host-authenticated input only. Never certify complete execution."""
    if not isinstance(packets,(list,tuple)) or len(packets)>16:
        raise ValueError('INVALID_RUNTIME_STACK_PACKETS')
    roots={};reports=[]
    for packet in packets:
        if not isinstance(packet,dict) or packet.get('contract')!='mad4b.native-runtime-stack-observation.v1' or packet.get('hook') not in hooks or any(packet.get(k) is not False for k in ('coverage_complete','authorizing','read_only_certified')):
            raise ValueError('INVALID_RUNTIME_STACK_SCOPE')
        if not _match(DIGEST,packet.get('body_sha256')) or type(packet.get('observed_epoch')) is not int or type(packet.get('truncated')) is not bool:
            raise ValueError('INVALID_RUNTIME_STACK_CONTEXT')
        samples=packet.get('samples')
        if not isinstance(samples,list) or not 1<=len(samples)<=32:
            raise ValueError('INVALID_RUNTIME_STACK_SAMPLES')
        classes={};properties=set();receiver_bindings=set();edges=set();symbols=set();events=set()
        def receiver(obj):
            if not isinstance(obj,dict) or not _match(CLASS,obj.get('class')) or type(obj.get('object_ordinal')) is not int or not 1<=obj['object_ordinal']<=256:
                raise ValueError('INVALID_RUNTIME_RECEIVER')
            def identity(ordinal,cls):
                if ordinal in classes and classes[ordinal]!=cls:raise ValueError('RUNTIME_OBJECT_IDENTITY_CONFLICT')
                classes[ordinal]=cls
            identity(obj['object_ordinal'],obj['class'])
            props=obj.get('object_properties')
            if not isinstance(props,list) or len(props)>32 or type(obj.get('properties_truncated')) is not bool:
                raise ValueError('INVALID_RUNTIME_PROPERTY_INVENTORY')
            names=set()
            for prop in props:
                if not isinstance(prop,dict) or not _match(re.compile(r'[A-Za-z_][A-Za-z0-9_]{0,79}'),prop.get('property')) or not _match(CLASS,prop.get('class')) or type(prop.get('object_ordinal')) is not int or not 1<=prop['object_ordinal']<=256 or prop['property'] in names:
                    raise ValueError('INVALID_RUNTIME_PROPERTY')
                names.add(prop['property']);identity(prop['object_ordinal'],prop['class'])
                properties.add((obj['class'],prop['property'],prop['class']))
            return obj['class']
        for sample in samples:
            if not isinstance(sample,dict) or not _match(re.compile(r'[a-z_]{1,80}'),sample.get('event')) or sample.get('coverage_complete') is not False or sample.get('authorizing') is not False:
                raise ValueError('INVALID_RUNTIME_STACK_SAMPLE')
            events.add(sample['event'])
            frames=sample.get('frames'); objects=sample.get('native_objects')
            if not isinstance(frames,list) or len(frames)>64 or not isinstance(objects,(dict,list)) or (isinstance(objects,list) and objects) or len(objects)>12:
                raise ValueError('INVALID_RUNTIME_STACK_FRAMES')
            for obj in objects.values() if isinstance(objects,dict) else ():
                receiver(obj)
            framekeys=[]
            for i,frame in enumerate(frames):
                if not isinstance(frame,dict) or not _match(SYMBOL,frame.get('symbol')) or not _match(PATH,frame.get('path')) or '..' in frame['path'].split('/') or not _match(BLOB,frame.get('blob')) or not _match(DIGEST,frame.get('sha256')) or type(frame.get('declaration_line')) is not int or frame['declaration_line']<1:
                    raise ValueError('INVALID_RUNTIME_STACK_FRAME')
                key=(packet['hook'],frame['path'],frame['symbol'])
                root={'contract':'mad4b.native-selected-callable-observation.v1','hook':packet['hook'],
                      'path':frame['path'],'symbol':frame['symbol'],'blob':frame['blob'],
                      'authorizing':False,'read_only_certified':False}
                if key in roots and roots[key]!=root:raise ValueError('RUNTIME_SOURCE_CONFLICT')
                roots[key]=root;symbols.add((frame['path'],frame['symbol']))
                if len(roots)>250:raise ValueError('RUNTIME_STACK_ROOT_LIMIT')
                if frame.get('receiver') is not None:
                    receiver_bindings.add((frame['path'],frame['symbol'],receiver(frame['receiver'])))
                adjacent=frame.get('adjacent_callee')
                if adjacent is not None:
                    if type(adjacent) is not int or i==0 or adjacent!=i-1:raise ValueError('INVALID_RUNTIME_STACK_ADJACENCY')
                    edges.add(((frame['path'],frame['symbol']),framekeys[adjacent]))
                framekeys.append((frame['path'],frame['symbol']))
        reports.append({'hook':packet['hook'],'samples':len(samples),'events':sorted(events),
                        'observed_callables':len(symbols),'observed_receiver_classes':len(set(classes.values())),
                        'receiver_bindings':[{'path':p,'symbol':s,'class':c} for p,s,c in sorted(receiver_bindings)],
                        'property_types':[{'class':c,'property':p,'value_class':v} for c,p,v in sorted(properties)],
                        'adjacent_edges':[{'caller':{'path':a[0],'symbol':a[1]},'callee':{'path':b[0],'symbol':b[1]}} for a,b in sorted(edges)],
                        'truncated':packet['truncated'],'coverage_complete':False,'read_only_certified':False,'authorizing':False})
    return list(roots.values()),{'contract':'mad4b.native-runtime-stack-review.v1','operations':reports,
                                'coverage_complete':False,'authorizing':False,'read_only_certified':False}


def normalize_runtime_channels(packet):
    """Keep provider-instance counters distinct from service-wide telemetry."""
    out={}
    def bounded(v,limit):return type(v) is int and 0<=v<=limit
    if 'object_cache' in packet:
        c=packet['object_cache']
        keys=('reads','local_hits','backend_hits','local_misses','backend_misses','backend_set_attempts')
        if not isinstance(c,dict) or c.get('lane')!='litespeed_instance_counter_delta' or c.get('state') not in ('OBSERVED','UNRESOLVED') or c.get('certifies_backend_mutations') is not False or c.get('certifies_delete_history') is not False:
            raise ValueError('INVALID_OBJECT_CACHE_CHANNEL')
        counts=c.get('counts');sha=c.get('source_sha256')
        if c['state']=='OBSERVED':
            if not _match(DIGEST,sha) or not isinstance(counts,dict) or any(not bounded(counts.get(k),1000000) for k in keys):
                raise ValueError('INVALID_OBJECT_CACHE_COUNTERS')
            if counts['reads']!=sum(counts[k] for k in keys[1:5]):raise ValueError('OBJECT_CACHE_COUNT_MISMATCH')
            counts={k:counts[k] for k in keys}
        elif counts is not None or sha is not None:raise ValueError('UNRESOLVED_OBJECT_CACHE_CLAIM')
        out['object_cache']={'lane':c['lane'],'state':c['state'],'source_sha256':sha,'counts':counts,
                             'certifies_backend_mutations':False,'certifies_delete_history':False}
    if 'http' in packet:
        h=packet['http']
        methods={'GET','HEAD','POST','PUT','PATCH','DELETE','OPTIONS','CONNECT','TRACE','OTHER'}
        events={'PRE_CONTINUES','PRE_SHORT_CIRCUITED','API_BLOCKED','API_ERROR','RESPONSE_2XX','RESPONSE_3XX','RESPONSE_4XX','RESPONSE_5XX','OUTCOME_UNRESOLVED'}
        if not isinstance(h,dict) or h.get('lane')!='wordpress_http_api_hooks' or h.get('certifies_network_transmission') is not False or h.get('certifies_complete_history') is not False or not bounded(h.get('total'),1000) or type(h.get('truncated')) is not bool or not isinstance(h.get('groups'),list) or len(h['groups'])>90:
            raise ValueError('INVALID_RUNTIME_HTTP_CHANNEL')
        groups=[];seen=set()
        for g in h['groups']:
            if not isinstance(g,dict) or g.get('method') not in methods or g.get('event') not in events or not bounded(g.get('count'),1000) or g['count']==0:
                raise ValueError('INVALID_RUNTIME_HTTP_GROUP')
            key=(g['method'],g['event'])
            if key in seen:raise ValueError('DUPLICATE_RUNTIME_HTTP_GROUP')
            seen.add(key);groups.append({k:g[k] for k in ('method','event','count')})
        if sum(g['count'] for g in groups)!=h['total']:raise ValueError('RUNTIME_HTTP_COUNT_MISMATCH')
        out['http']={'lane':h['lane'],'total':h['total'],'groups':groups,'truncated':h['truncated'],
                     'certifies_network_transmission':False,'certifies_complete_history':False}
    if 'filesystem' in packet:
        f=packet['filesystem']
        if not isinstance(f,dict) or f.get('lane')!='bounded_file_endpoint_snapshot' or f.get('certifies_writer_attribution') is not False or f.get('certifies_complete_history') is not False or not isinstance(f.get('scopes'),list) or not 1<=len(f['scopes'])<=16:
            raise ValueError('INVALID_FILESYSTEM_CHANNEL')
        rows=[];seen=set();keys=('before','after','added','removed','changed')
        for row in f['scopes']:
            if not isinstance(row,dict) or not _match(re.compile(r'[a-z_]{1,40}'),row.get('scope')) or row['scope'] in seen or row.get('state') not in ('OBSERVED','UNRESOLVED'):
                raise ValueError('INVALID_FILESYSTEM_SCOPE')
            seen.add(row['scope']);counts=row.get('counts')
            if row['state']=='OBSERVED':
                if not isinstance(counts,dict) or any(not bounded(counts.get(k),2000) for k in keys):
                    raise ValueError('INVALID_FILESYSTEM_COUNTS')
                if counts['removed']>counts['before'] or counts['added']>counts['after'] or counts['after']!=counts['before']-counts['removed']+counts['added'] or counts['changed']>counts['before']-counts['removed']:
                    raise ValueError('FILESYSTEM_COUNT_MISMATCH')
                counts={k:counts[k] for k in keys}
            elif counts is not None:raise ValueError('UNRESOLVED_FILESYSTEM_CLAIM')
            rows.append({'scope':row['scope'],'state':row['state'],'counts':counts})
        out['filesystem']={'lane':f['lane'],'scopes':rows,'certifies_writer_attribution':False,'certifies_complete_history':False}
    return out


def summarize_effect_channels(row):
    """Review priorities only. Zero observed effects never yields approval."""
    channels={}
    def item(state,count=None):
        return {'state':state,'count':count}
    counts=row['sql_counts']
    mutations=sum(counts.get(k,0) for k in ('MUTATION_VERB','SCHEMA_OR_ADMIN_VERB','CONTROL_OR_SESSION_VERB'))
    channels['database']=item('EFFECT_CANDIDATE_OBSERVED',mutations) if mutations else item('UNRESOLVED' if row['sql_truncated'] or counts.get('UNRESOLVED',0) or row['driver_results'].get('UNKNOWN',0) or row['driver_results'].get('FAILURE_FLAG',0) else 'NO_MUTATION_VERB_OBSERVED',0)
    h=row['hooks'];delta=h['added']+h['removed']+h['changed']
    channels['hooks']=item('NET_CHANGE_OBSERVED',delta) if delta else item('NO_NET_CHANGE_OBSERVED' if h['complete'] else 'UNRESOLVED',0)
    c=row.get('object_cache')
    if not c or c['state']!='OBSERVED':channels['object_cache']=item('UNRESOLVED')
    else:
        attempts=c['counts']['backend_set_attempts']
        channels['object_cache']=item('SET_ATTEMPT_OBSERVED' if attempts else 'NO_SET_ATTEMPT_OBSERVED',attempts)
    http=row.get('http')
    if not http:channels['http']=item('UNRESOLVED')
    else:
        outcomes=sum(g['count'] for g in http['groups'] if g['event'] in ('API_ERROR','OUTCOME_UNRESOLVED') or g['event'].startswith('RESPONSE_'))
        blocked=sum(g['count'] for g in http['groups'] if g['event']=='API_BLOCKED')
        continuing=sum(g['count'] for g in http['groups'] if g['event']=='PRE_CONTINUES')
        channels['http']=item('API_OUTCOME_REVIEW' if outcomes else ('UNRESOLVED' if http['truncated'] or continuing!=blocked else ('BLOCKED_EVENTS_OBSERVED' if blocked else 'NO_API_EVENT_OBSERVED' if not http['total'] else 'SHORT_CIRCUIT_EVENTS_OBSERVED')),outcomes if outcomes else blocked)
    fs=row.get('filesystem')
    if not fs:channels['filesystem']=item('UNRESOLVED')
    else:
        changed=sum(sum(s['counts'][k] for k in ('added','removed','changed')) for s in fs['scopes'] if s['counts'] is not None)
        channels['filesystem']=item('NET_CHANGE_OBSERVED',changed) if changed else item('UNRESOLVED' if any(s['state']=='UNRESOLVED' for s in fs['scopes']) else 'NO_NET_CHANGE_OBSERVED',0)
    # Never map an observed cache attempt, request outcome, or net filesystem
    # change to a permission or to automatic execution.
    review_states={'EFFECT_CANDIDATE_OBSERVED','NET_CHANGE_OBSERVED','SET_ATTEMPT_OBSERVED','API_OUTCOME_REVIEW'}
    return {'channels':channels,'review_state':'REVIEW_EFFECTS' if any(c['state'] in review_states for c in channels.values()) else 'INSUFFICIENT_EFFECT_COVERAGE',
            'coverage_complete':False,'authorizing':False,'read_only_certified':False,'automatic_execution_eligible':False}


def normalize_runtime_effects(packets,hooks):
    """Host-supplied native post-driver observations, not commit evidence."""
    if not isinstance(packets,(list,tuple)) or len(packets)>16:
        raise ValueError('INVALID_RUNTIME_EFFECT_PACKETS')
    roots={};reports=[]
    kinds={'READ_VERB','MUTATION_VERB','SCHEMA_OR_ADMIN_VERB','CONTROL_OR_SESSION_VERB','UNRESOLVED'}
    results={'RESULT','SUCCESS_FLAG','FAILURE_FLAG','UNKNOWN'}
    def bounded(value,limit):
        return type(value) is int and 0<=value<=limit
    for packet in packets:
        if not isinstance(packet,dict) or packet.get('contract')!='mad4b.native-runtime-effect-observation.v1' or packet.get('hook') not in hooks or any(packet.get(k) is not False for k in ('coverage_complete','authorizing','read_only_certified')):
            raise ValueError('INVALID_RUNTIME_EFFECT_SCOPE')
        if not _match(DIGEST,packet.get('body_sha256')) or type(packet.get('observed_epoch')) is not int:
            raise ValueError('INVALID_RUNTIME_EFFECT_CONTEXT')
        sql=packet.get('sql');delta=packet.get('hooks')
        if not isinstance(sql,dict) or sql.get('lane')!='wpdb_post_driver_log' or sql.get('certifies_commit') is not False or not bounded(sql.get('total'),2000) or type(sql.get('truncated')) is not bool:
            raise ValueError('INVALID_RUNTIME_SQL')
        if not isinstance(sql.get('groups'),list) or len(sql['groups'])>250:
            raise ValueError('INVALID_RUNTIME_SQL_GROUPS')
        counts=defaultdict(int);drivers=defaultdict(int);groups=[];seen=set()
        for group in sql['groups']:
            if not isinstance(group,dict) or group.get('kind') not in kinds or group.get('driver_result') not in results or not bounded(group.get('count'),2000) or group['count']==0 or 'source' not in group:
                raise ValueError('INVALID_RUNTIME_SQL_GROUP')
            source=group['source'];clean=None
            if source is not None:
                if not isinstance(source,dict) or not _match(SYMBOL,source.get('symbol')) or not _match(PATH,source.get('path')) or '..' in source['path'].split('/') or not _match(BLOB,source.get('blob')):
                    raise ValueError('INVALID_RUNTIME_EFFECT_SOURCE')
                clean={k:source[k] for k in ('path','blob','symbol')}
                key=(packet['hook'],clean['path'],clean['symbol'])
                root={'contract':'mad4b.native-selected-callable-observation.v1','hook':packet['hook'],**clean,
                      'authorizing':False,'read_only_certified':False}
                if key in roots and roots[key]!=root:raise ValueError('RUNTIME_EFFECT_SOURCE_CONFLICT')
                roots[key]=root
                if len(roots)>250:raise ValueError('RUNTIME_EFFECT_ROOT_LIMIT')
            key=(group['kind'],group['driver_result'],tuple(clean.items()) if clean else None)
            if key in seen:raise ValueError('DUPLICATE_RUNTIME_SQL_GROUP')
            seen.add(key)
            counts[group['kind']]+=group['count'];drivers[group['driver_result']]+=group['count']
            groups.append({'kind':group['kind'],'driver_result':group['driver_result'],'count':group['count'],'source':clean})
        total=sum(counts.values())
        if total>sql['total'] or (not sql['truncated'] and total!=sql['total']):
            raise ValueError('RUNTIME_SQL_COUNT_MISMATCH')
        keys=('before','after','added','removed','changed')
        if not isinstance(delta,dict) or type(delta.get('complete')) is not bool or delta.get('certifies_full_history') is not False or any(not bounded(delta.get(k),20000) for k in keys):
            raise ValueError('INVALID_RUNTIME_HOOK_DELTA')
        if delta['removed']>delta['before'] or delta['added']>delta['after'] or delta['after']!=delta['before']-delta['removed']+delta['added'] or delta['changed']>delta['before']-delta['removed']:
            raise ValueError('RUNTIME_HOOK_DELTA_MISMATCH')
        reports.append({'hook':packet['hook'],'sql_total':sql['total'],'sql_counts':dict(counts),'driver_results':dict(drivers),
                        'sql_groups':groups,'sql_truncated':sql['truncated'],
                        'hooks':{k:delta[k] for k in (*keys,'complete','certifies_full_history')},
                        'coverage_complete':False,'authorizing':False,'read_only_certified':False,'certifies_commit':False,
                        **normalize_runtime_channels(packet)})
        reports[-1]['effect_summary']=summarize_effect_channels(reports[-1])
    return list(roots.values()),{'contract':'mad4b.native-runtime-effect-review.v1','operations':reports,
                                'coverage_complete':False,'authorizing':False,'read_only_certified':False,'certifies_commit':False}


def reconcile_runtime_effect_candidates(effect_review, runtime_review):
    """Correlate nearest provider callable with lexical effects; not exact callsite attribution."""
    candidates=defaultdict(set)
    for row in (effect_review or {}).get('callable_review',[]):
        for effect in row['effects']:
            candidates[(row['hook'],effect['path'],effect['caller'])].add(effect['effect'])
    for row in runtime_review['operations']:
        for group in row['sql_groups']:
            source=group['source']
            group['lexical_effect_candidates']=sorted(candidates[(row['hook'],source['path'],source['symbol'])]) if source else []
            group['certifies_exact_callsite']=False
    return runtime_review


def reconcile_runtime_policies(graph, packets):
    """Correlate trusted diagnostic receipts with immutable emission candidates."""
    if not isinstance(packets,list) or len(packets)>16:
        raise ValueError('INVALID_POLICY_PACKETS')
    hook_re=re.compile(r'mad4b/native_[a-z0-9_]+_policy/[a-z0-9_/-]+')
    policy_re=re.compile(r'[a-z][a-z0-9_.-]*\.v[1-9][0-9]*')
    sites=defaultdict(list)
    for candidate in graph.get('native_policy_candidates',[]):
        for emitter in candidate['emitters']:
            sites[(candidate['hook'],candidate['policy_id'],emitter['path'],emitter['line'])].append(emitter)
    reports=[]
    for packet in packets:
        if not isinstance(packet,dict) or packet.get('contract')!='mad4b.native-policy-runtime-observation.v1' or any(packet.get(k) is not False for k in ('coverage_complete','ownership_certified','authorizing')):
            raise ValueError('INVALID_POLICY_SCOPE')
        events=packet.get('events')
        if not isinstance(events,list) or len(events)>250 or type(packet.get('unresolved')) is not int or not 0<=packet['unresolved']<=250 or type(packet.get('truncated')) is not bool:
            raise ValueError('INVALID_POLICY_COUNTS')
        rows=[];objects={}
        for index,event in enumerate(events,1):
            if not isinstance(event,dict) or type(event.get('ordinal')) is not int or event['ordinal']!=index or not _match(hook_re,event.get('hook')) or len(event['hook'])>180 or not _match(policy_re,event.get('policy_id')) or len(event['policy_id'])>128 or not _match(CLASS,event.get('object_class')) or type(event.get('object_ordinal')) is not int or not 1<=event['object_ordinal']<=250:
                raise ValueError('INVALID_POLICY_EVENT')
            obj=event['object_ordinal'];cls=event['object_class']
            if obj in objects and objects[obj]!=cls:raise ValueError('POLICY_OBJECT_IDENTITY_CONFLICT')
            objects[obj]=cls
            source=event.get('source')
            if not isinstance(source,dict) or not _match(PATH,source.get('path')) or '..' in source['path'].split('/') or not _match(BLOB,source.get('blob')) or not _match(DIGEST,source.get('sha256')) or type(source.get('line')) is not int or source['line']<1:
                raise ValueError('INVALID_POLICY_SOURCE')
            candidates=sites.get((event['hook'],event['policy_id'],source['path'],source['line']),[])
            exact=[s for s in candidates if s['blob']==source['blob'] and s.get('api_binding')=='LEXICAL_GLOBAL_CANDIDATE']
            state='EMITTER_SITE_MATCH' if len(exact)==1 else 'AMBIGUOUS_EMISSION_SITE' if len(exact)>1 else 'SOURCE_DRIFT_OR_UNRESOLVED_BINDING' if candidates else 'NO_STATIC_EMISSION_SITE'
            rows.append({k:event[k] for k in ('ordinal','hook','policy_id','object_ordinal','object_class')}|{'source':{k:source[k] for k in ('path','blob','sha256','line')},'state':state,
                         'placement_candidate':exact[0]['placement'] if len(exact)==1 else None})
        reports.append({'events':rows,'object_count':len(objects),'unresolved':packet['unresolved'],'truncated':packet['truncated']})
    return {'contract':'mad4b.native-policy-runtime-review.v1','source_commit':graph['source_commit'],'observations':reports,'coverage_complete':False,'ownership_certified':False,'qualification_supported':False,'authorizing':False}


def correlate_legacy_runtime(retirement, observations):
    """Join recorded included paths with source candidates, not proof of byte parity.

    Inputs are historical or current host observations. A missing path in one
    PHP request is not proof that it is unused by other request channels.
    """
    from urllib.parse import urlsplit
    from pathlib import PurePosixPath
    if retirement.get('contract') != 'mad4b.architecture.legacy-file-retirement-review.v1' or not _match(BLOB, retirement.get('source_commit')):
        raise ValueError('INVALID_RETIREMENT_SOURCE')
    if not isinstance(observations, (list,tuple)) or not observations:
        raise ValueError('RUNTIME_OBSERVATIONS_REQUIRED')
    def valid_path(p):
        return (_match(PATH,p) and '..' not in p.split('/') and '.' not in p.split('/') and '//' not in p)
    def legacy(p):
        return p.startswith('wp-content/mu-plugins/') or bool(set(PurePosixPath(p).parts[3:-1]) & {'legacy-mu-tree','portable-modules'})
    rows={r['source_file'].removeprefix('source_file:'):r for r in retirement['files']}
    results=[]; seen=set()
    for packet in observations:
        if not isinstance(packet,dict) or packet.get('contract')!='mad4b.legacy-runtime-path-observation.v1' or packet.get('coverage_complete') is not False:
            raise ValueError('INVALID_RUNTIME_OBSERVATION')
        site=packet.get('site'); env=packet.get('environment'); stamp=packet.get('observed_epoch'); digest=packet.get('observation_sha256')
        if not isinstance(site,str) or not isinstance(env,str) or not env or type(stamp) is not int or stamp<=0 or not _match(DIGEST,digest):
            raise ValueError('INVALID_RUNTIME_IDENTITY')
        url=urlsplit(site)
        if url.scheme not in ('http','https') or not url.hostname or url.username or url.password or url.query or url.fragment:
            raise ValueError('INVALID_RUNTIME_SITE')
        identity=(site.rstrip('/'),env)
        if identity in seen: raise ValueError('DUPLICATE_SITE_OBSERVATION')
        seen.add(identity)
        included=packet.get('included')
        if not isinstance(included,list) or any(not valid_path(p) for p in included) or len(included)!=len(set(included)):
            raise ValueError('INVALID_INCLUDED_PATHS')
        included=set(included); reflected=defaultdict(list)
        for group in ('functions','classes'):
            symbols=packet.get(group,{})
            if not isinstance(symbols,dict): raise ValueError('INVALID_SYMBOL_OBSERVATION')
            for name,path in symbols.items():
                if not isinstance(name,str) or not _match(SYMBOL,name.lower()) or (path is not None and (not valid_path(path) or path not in included)):
                    raise ValueError('INVALID_REFLECTED_OWNER')
                if path: reflected[path].append({'symbol':name,'kind':group})
        files=[]; counts=defaultdict(int)
        for path in sorted(p for p in included if legacy(p)):
            source=rows.get(path)
            peers=[]; loaded=[]; coverage=[]
            if source:
                peers=sorted({p.removeprefix('source_file:') for p in source['native_peer_candidates']} | {p.removeprefix('source_file:') for p in source['identical_native_file_candidates']})
                loaded=[p for p in peers if p in included]
                for responsibility in source['responsibilities']:
                    candidates=[p.removeprefix('source_file:') for p in responsibility['native_peer_candidates']]
                    coverage.append({'resource':responsibility['resource'],'role':responsibility['role'],'loaded_peer_candidates':[p for p in candidates if p in included]})
            if source is None: state='LIVE_PATH_OUTSIDE_SOURCE_REVIEW'
            elif not loaded: state='NO_NATIVE_PEER_OBSERVED_LOADED'
            elif not coverage or any(not r['loaded_peer_candidates'] for r in coverage): state='PARTIAL_NATIVE_PEER_OBSERVED'
            else: state='ALL_LEXICAL_PEERS_OBSERVED_LOADED'
            counts[state]+=1
            files.append({'path':path,'state':state,'source_path_matched':source is not None,'source_blob':source.get('blob') if source else None,
                'native_peer_candidates':peers,'loaded_peer_candidates':loaded,'responsibilities':coverage,
                'reflected_symbols':sorted(reflected[path],key=lambda x:(x['kind'],x['symbol'])),
                'source_bytes_verified':False,'functional_parity_verified':False,'removal_authorized':False})
        results.append({'site':identity[0],'environment':env,'observed_epoch':stamp,'observation_sha256':digest,
            'included_count':len(included),'loaded_legacy_count':len(files),'counts':dict(sorted(counts.items())),
            'files':files,'source_revision_matches_live':False,'coverage_complete':False,'removal_authorized':False})
    return {'contract':'mad4b.architecture.legacy-runtime-correlation.v1','source_commit':retirement['source_commit'],
        'sites':results,'coverage_complete':False,'functional_parity_verified':False,'removal_authorized':False}


def review_unmatched_legacy_paths(correlation, source_commit, tracked_paths, declared_replacements):
    """Recover source *candidates* from tracked paths and declared transitions.

    Neither a path match nor a historic snapshot establishes live byte equality.
    This review never reads or restores files from a tenant, or permits deletion.
    """
    from pathlib import PurePosixPath
    from collections import Counter
    if (not _match(BLOB, source_commit) or correlation.get('source_commit') != source_commit
        or correlation.get('contract') != 'mad4b.architecture.legacy-runtime-correlation.v1'):
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    def safe_path(p):
        return isinstance(p,str) and re.fullmatch(r'[A-Za-z0-9_./-]+\.php',p) and not p.startswith('/') and not any(x in ('','.','..') for x in p.split('/'))
    def runtime_path(p):
        return safe_path(p) and bool(_match(PATH,p)) and not set(PurePosixPath(p).parts)&{'tests','test','fixtures','vendor','__tests__'}
    tracked={p for p in tracked_paths if safe_path(p)}
    basename=defaultdict(set); historical=defaultdict(set)
    for p in sorted(tracked):
        if runtime_path(p):basename[PurePosixPath(p).name].add(p)
        elif p.startswith(('ops/','packages/','review/')) and '/mu-plugins/' in p and not set(PurePosixPath(p).parts)&{'tests','test','fixtures','vendor','__tests__'}:
            historical['wp-content/mu-plugins/'+p.split('/mu-plugins/',1)[1]].add(p)
    transitions=defaultdict(set); missing=defaultdict(set)
    for item in declared_replacements:
        old,new,origin=item['legacy_path'],item['replacement'],item['declaration']
        if not runtime_path(old) or not old.startswith('wp-content/mu-plugins/') or not runtime_path(new) or not new.startswith('wp-content/plugins/') or not isinstance(origin,str):
            raise ValueError('INVALID_LEGACY_TRANSITION')
        (transitions if new in tracked else missing)[old].add((new,origin))
    sites=defaultdict(set)
    for s in correlation['sites']:
        for f in s['files']:
            if f['state']!='LIVE_PATH_OUTSIDE_SOURCE_REVIEW':continue
            if not runtime_path(f['path']):raise ValueError('INVALID_UNMATCHED_RUNTIME_PATH')
            sites[f['path']].add((s['site'],s['environment']))
    rows=[]; counts=Counter(); cases=Counter()
    for path,identities in sorted(sites.items()):
        mapped=sorted(transitions[path]); stale=sorted(missing[path]); names=sorted(basename[PurePosixPath(path).name]-{path}); archive=sorted(historical[path]); targets={p for p,_ in mapped}
        if path in tracked:state='TRACKED_EXACT_PATH_REVIEW'
        elif len(targets)>1:state='CONFLICTING_DECLARED_REPLACEMENTS'
        elif mapped:state='DECLARED_REPLACEMENT_REVIEW'
        elif stale:state='MISSING_DECLARED_REPLACEMENT'
        elif names:state='BASENAME_CANDIDATE_REVIEW'
        elif archive:state='HISTORICAL_SNAPSHOT_REVIEW'
        else:state='SOURCE_NOT_LOCATED'
        counts[state]+=1;cases[state]+=len(identities)
        rows.append({'path':path,'classification':state,'sites':[{'site':s,'environment':e} for s,e in sorted(identities)],
            'tracked_exact_path':path in tracked,'declared_replacements':[{'path':p,'declaration':d} for p,d in mapped],
            'missing_replacements':[{'path':p,'declaration':d} for p,d in stale],'basename_candidates':names,'historical_snapshot_candidates':archive,
            'live_bytes_verified':False,'owner_verified':False,'restoration_authorized':False,'removal_authorized':False})
    return {'contract':'mad4b.architecture.unmatched-legacy-source-review.v1','source_commit':source_commit,
            'unique_paths':len(rows),'site_cases':sum(cases.values()),'counts':dict(sorted(counts.items())),
            'case_counts':dict(sorted(cases.items())),'files':rows,'history_exhausted':False,'coverage_complete':False,
            'restoration_authorized':False,'removal_authorized':False}


def review_declared_transition_observations(recovery, observations):
    """Compare declared replacement paths with included paths in the same sample.

    This does not establish that either file owns the same callbacks, or that an
    unobserved path is absent on disk. No runtime transition is performed.
    """
    from collections import Counter
    if recovery.get('contract')!='mad4b.architecture.unmatched-legacy-source-review.v1':
        raise ValueError('INVALID_SOURCE_RECOVERY')
    sites={}
    for packet in observations:
        if packet.get('contract')!='mad4b.legacy-runtime-path-observation.v1' or packet.get('coverage_complete') is not False:
            raise ValueError('INVALID_RUNTIME_OBSERVATION')
        key=(packet['site'].rstrip('/'),packet['environment'])
        if key in sites or not _match(DIGEST,packet.get('observation_sha256')):
            raise ValueError('INVALID_OBSERVATION_IDENTITY')
        sites[key]=packet
    counts=Counter(); rows=[]
    for file in recovery['files']:
        if not file['declared_replacements']:continue
        targets=sorted({r['path'] for r in file['declared_replacements']})
        for site in file['sites']:
            key=(site['site'].rstrip('/'),site['environment']); packet=sites.get(key)
            included=set(packet['included']) if packet else set()
            loaded=sorted(set(targets)&included)
            if not packet or file['path'] not in included:state='OBSERVATION_MISSING_OR_MISMATCH'
            elif len(targets)>1:state='DECLARATION_CONFLICT_REVIEW'
            elif loaded:state='LEGACY_AND_REPLACEMENT_COOBSERVED'
            else:state='REPLACEMENT_NOT_OBSERVED'
            counts[state]+=1
            rows.append({'legacy_path':file['path'],'site':key[0],'environment':key[1],
                'classification':state,'declared_targets':targets,'observed_replacement_paths':loaded,
                'observation_sha256':packet['observation_sha256'] if packet else None,
                'same_request_path_evidence_only':True,'functional_parity_verified':False,'removal_authorized':False})
    return {'contract':'mad4b.architecture.declared-transition-observation-review.v1',
            'source_commit':recovery['source_commit'],'counts':dict(sorted(counts.items())),
            'cases':rows,'coverage_complete':False,'removal_authorized':False}


def review_transition_package_evidence(transitions, inventories, packages):
    """Compare separate recorded plugin and package observations, not live state.

    Package entries are evidence of archive membership only. A same-version
    installed plugin does not prove that its installed bytes match that archive.
    """
    from collections import Counter
    if transitions.get('contract')!='mad4b.architecture.declared-transition-observation-review.v1':
        raise ValueError('INVALID_TRANSITION_REVIEW')
    inventory_index={}; package_index={}
    for packet in inventories:
        key=(packet['site'].rstrip('/'),packet['environment'])
        if key in inventory_index or not _match(DIGEST,packet.get('observation_sha256')):
            raise ValueError('INVALID_PLUGIN_INVENTORY_IDENTITY')
        entries={}
        for plugin in packet['plugins']:
            slug=plugin['name']
            if slug in entries:raise ValueError('DUPLICATE_PLUGIN_INVENTORY_ENTRY')
            entries[slug]=plugin
        inventory_index[key]=(packet,entries)
    for package in packages:
        slug=package['slug']; version=package['version']
        if slug in package_index or not _match(DIGEST,package.get('archive_sha256')) or package.get('archive_digest_verified') is not True:
            raise ValueError('INVALID_PACKAGE_EVIDENCE')
        if any(not _match(PATH,p) or not p.startswith('wp-content/plugins/'+slug+'/') or '..' in p.split('/') for p in package['php_members']):
            raise ValueError('INVALID_PACKAGE_MEMBER')
        package_index[slug]=package
    rows=[];counts=Counter()
    for case in transitions['cases']:
        key=(case['site'].rstrip('/'),case['environment']);packet,entries=inventory_index.get(key,({},{}))
        for target in case['declared_targets']:
            if not _match(PATH,target) or not target.startswith('wp-content/plugins/'):raise ValueError('INVALID_TRANSITION_TARGET')
            slug=target.split('/')[2]; plugin=entries.get(slug); package=package_index.get(slug)
            member=target in package['php_members'] if package else None
            if case['classification']=='LEGACY_AND_REPLACEMENT_COOBSERVED':state='COOBSERVED_OWNER_REVIEW'
            elif case['classification']!='REPLACEMENT_NOT_OBSERVED':state='TRANSITION_OBSERVATION_REVIEW'
            elif package is None:state='PACKAGE_EVIDENCE_UNAVAILABLE'
            elif not member:state='REPLACEMENT_NOT_IN_VERIFIED_ARCHIVE'
            elif not packet:state='PLUGIN_INVENTORY_UNAVAILABLE'
            elif plugin is None:state='OWNER_NOT_LISTED_IN_INVENTORY'
            elif plugin.get('status') not in ('active','active-network'):state='OWNER_ACTIVATION_REVIEW'
            elif plugin.get('version')!=package['version']:state='OWNER_VERSION_DIFFERENCE_REVIEW'
            else:state='MATCHING_VERSION_LOAD_PATH_REVIEW'
            counts[state]+=1
            rows.append({'site':key[0],'environment':key[1],'legacy_path':case['legacy_path'],'replacement':target,
                'classification':state,'owner_plugin':slug,'recorded_version':plugin.get('version') if plugin else None,
                'recorded_status':plugin.get('status') if plugin else None,'archive_version':package['version'] if package else None,
                'archive_member_observed':member,'archive_sha256':package['archive_sha256'] if package else None,
                'inventory_sha256':packet.get('observation_sha256'),'runtime_observation_sha256':case.get('observation_sha256'),
                'observations_same_request_verified':False,'installed_bytes_verified':False,'functional_parity_verified':False,'removal_authorized':False})
    return {'contract':'mad4b.architecture.transition-package-evidence.v1','source_commit':transitions['source_commit'],
            'counts':dict(sorted(counts.items())),'rows':rows,'coverage_complete':False,'removal_authorized':False}
