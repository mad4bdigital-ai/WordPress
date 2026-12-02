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
                        'coverage_complete':False,'authorizing':False,'read_only_certified':False,'certifies_commit':False})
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
