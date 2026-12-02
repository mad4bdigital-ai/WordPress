"""Resolve ownership dimensions without equating writes with implementation."""
from collections import Counter, defaultdict, deque
import hashlib
import json
import re

RELATIONS={'REGISTERS':'registration','WRITES':'data_write','READS':'data_read','SUBSCRIBES':'subscription','EMITS':'emission','CONSUMES':'consumption','IMPLEMENTS':'implementation','CALLS':'call','DEFINES_SYMBOL':'implementation','REFERENCES_SYMBOL':'call'}
DIMENSIONS={'code','data','shared_contract','compatibility_bridge'}

def discover_profile_claims(graph):
    """Only explicit, identity-bound declarations can become code owner claims.
    Legacy replacement owner_class is transitional evidence, never a completed transfer.
    """
    claims=[]; gaps=[]; transitions=[]
    for edge in graph['edges']:
        if edge['relation']!='DECLARES_PLUGIN_SCOPE': continue
        owner=edge['source']; evidence=edge.get('evidence',{})
        profile=evidence.get('profile_path')
        for field in ('ownership_claims','legacy_replacements'):
            rows=evidence.get(field,[])
            if not isinstance(rows,list):
                gaps.append({'placement':owner,'field':field,'reason':'INVALID_DECLARATION'})
                continue
            for row in rows:
                if not isinstance(row,dict):
                    gaps.append({'placement':owner,'field':field,'reason':'INVALID_DECLARATION'})
                    continue
                if field=='legacy_replacements':
                    transitions.append({'placement':owner,'profile_path':profile,'legacy_file':row.get('legacy_file'),'replacement':row.get('replacement'),'owner_class':row.get('owner_class'),'reconcile_contract':row.get('reconcile_contract'),'runtime_verified':False})
                    continue
                resource=row.get('resource'); dimension=row.get('dimension','code'); feature=row.get('capability')
                # A declaration is bound to this profile, never an arbitrary target.
                if (not isinstance(resource,str) or not re.fullmatch(r'[a-z_]+:[^\s]+',resource)
                    or dimension not in DIMENSIONS or not isinstance(feature,str)
                    or feature not in evidence.get('features',[])
                    or not isinstance(row.get('contract'),str) or not row['contract'].strip()
                    or 'owner_placement' in row):
                    gaps.append({'placement':owner,'field':field,'reason':'INVALID_OWNERSHIP_CLAIM','resource':resource})
                    continue
                claims.append({'resource':resource,'dimension':dimension,'owner_placement':owner,
                    'capability':feature,'contract':row['contract'],'provenance':{'kind':'IDENTITY_BOUND_GIT_PROFILE','path':profile,'sha256':evidence.get('sha256')}})
    return {'claims':sorted(claims,key=lambda r:(r['resource'],r['dimension'],r['owner_placement'])),
            'gaps':gaps,'transitions':transitions,'source_commit':graph['source_commit'],'transfer_authorized':False}


def resolve(graph, contracts):
    if contracts['source_commit'] != graph['source_commit']:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    placements=defaultdict(set); claims=defaultdict(set); observed=defaultdict(lambda:defaultdict(set))
    packages=defaultdict(set); receipts=defaultdict(list)
    for e in graph['edges']:
        if e['relation']=='CONTAINS': placements[e['target']].add(e['source'])
        elif e['relation']=='DECLARES_RELEASE_MEMBERSHIP': packages[e['target']].add(e['source'])
        elif e['relation'] in RELATIONS and not e['target'].startswith('rest_route:'):
            role=RELATIONS[e['relation']]
            receipts[e['target']].append({'source':e['source'],'role':role,'evidence':e.get('evidence',{})})
            if e.get('evidence',{}).get('source_role')!='TEST_CANDIDATE':
                observed[e['target']][role].add(e['source'])
    discovered=discover_profile_claims(graph)
    claim_receipts=defaultdict(list)
    for claim in [*contracts['claims'],*discovered['claims']]:
        dimension=claim.get('dimension','data' if claim['resource'].startswith(('option:','site_option:','transient:','site_transient:')) else 'code')
        if dimension not in DIMENSIONS: raise ValueError('INVALID_OWNERSHIP_DIMENSION')
        claims[(claim['resource'],dimension)].add(claim['owner_placement'])
        claim_receipts[(claim['resource'],dimension)].append(claim)
    claim_dimensions=defaultdict(set)
    for resource,dimension in claims: claim_dimensions[resource].add(dimension)
    findings=[]
    for resource in sorted(set(r for r,d in claims)|set(observed)):
        roles=observed[resource]
        dimensions=set(claim_dimensions[resource])
        if roles['registration'] or roles['implementation']: dimensions.add('code')
        if roles['data_write']: dimensions.add('data')
        if not dimensions: continue
        for dimension in sorted(dimensions):
            owners=claims[(resource,dimension)]
            files=(roles['registration']|roles['implementation']) if dimension=='code' else roles['data_write'] if dimension=='data' else set()
            actual=set().union(*(placements[f] for f in files)) if files else set()
            if not owners: state='UNRESOLVED_OWNERSHIP'
            elif len(owners)>1: state='DUPLICATE_OWNER'
            elif not files: state='IMPLEMENTATION_UNOBSERVED'
            elif any(len(placements[f])!=1 for f in files): state='UNRESOLVED_OWNERSHIP'
            elif actual-owners: state='DATA_WRITER_REVIEW_REQUIRED' if dimension=='data' else 'MISPLACED_COMPONENT_CANDIDATE'
            else: state='DECLARED_PLACEMENT_MATCH'
            findings.append({'resource':resource,'dimension':dimension,'classification':state,'declared_owners':sorted(owners),'observed_placements':sorted(actual),'source_files':sorted(files),'evidence_by_role':{r:sorted(fs) for r,fs in sorted(roles.items()) if fs},'consumer_placements':sorted({p for r in ('data_read','subscription','consumption','call') for f in roles[r] for p in placements[f]}),'requires_semantic_review':True,'claim_evidence':claim_receipts[(resource,dimension)],'single_placement':len(actual)==1})
    # Registry derives from evidence and declared contracts, not plugin names.
    # Runtime and package placement are candidates, not certified ownership.
    registry=[]
    bridges=defaultdict(list)
    for bridge in graph.get("compatibility_bridge_candidates",[]):
        bridges[bridge["symbol"]].append(bridge)
    for resource in sorted(set(receipts)|set(observed)|{r for r,d in claims}):
        roles=observed[resource]
        def locations(role_names):
            return sorted({p for role in role_names for f in roles[role] for p in placements[f]})
        implementation=roles['registration']|roles['implementation']
        sources=set().union(*roles.values()) if roles else set()
        registry.append({
            'capability_identity':resource,
            'declared_owners':{d:sorted(claims[(resource,d)]) for d in sorted(DIMENSIONS) if claims.get((resource,d))},
            'runtime_provider_candidates':locations(('registration','implementation')),
            'data_writer_candidates':locations(('data_write',)),
            'consumer_scope_candidates':locations(('data_read','subscription','consumption','call')),
            'runtime_placement_candidates':locations(tuple(roles)),
            'package_membership_candidates':sorted({p for f in implementation for p in packages[f]}),
            'source_files':sorted(sources),
            'evidence_provenance':receipts[resource],
            'compatibility_bridge_candidates':bridges[resource],
            'runtime_verified':False,
            'transfer_authorized':False,
        })
    return {'contract':'mad4b.architecture.ownership-review.v2','source_commit':graph['source_commit'],'findings':findings,'registry':{'contract':'mad4b.architecture.ownership-registry.v1','source_commit':graph['source_commit'],'entries':registry,'claims_provenance':contracts.get('provenance'),'profile_claim_discovery':discovered,'coverage_complete':False},'ownership_certified':False,'transfer_authorized':False}


def plan_reconciliation(graph, ownership):
    """Evidence-bound, non-mutating plans. Never promote lexical matches to transfers."""
    commit=graph['source_commit']
    if ownership['source_commit']!=commit:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    registry={entry['capability_identity']:entry for entry in ownership['registry']['entries']}
    nodes={n['id'] for n in graph['nodes']}
    reverse=defaultdict(set); placements=defaultdict(set); by_file=defaultdict(set)
    for e in graph['edges']:
        a,b=e['source'],e['target']
        if e['relation']=='CONTAINS':
            placements[b].add(a)
        elif e['relation'] in ('CALLS_CANDIDATE','LOADS_CANDIDATE','DEPENDS_ON') and e.get('evidence',{}).get('source_role')!='TEST_CANDIDATE':
            reverse[b].add(a)
        elif e['relation']=='DELEGATES_CANDIDATE':
            evidence=e.get('evidence',{})
            if evidence.get('source_file') and evidence.get('target_file'):
                reverse[evidence['target_file']].add(evidence['source_file'])
        elif e['relation'] in RELATIONS and e.get('evidence',{}).get('source_role')!='TEST_CANDIDATE':
            by_file[a].add(b)
    identical_by_file=defaultdict(list)
    for group in graph.get('identical_source_groups',[]):
        for path in group['files']:
            identical_by_file['source_file:'+path].append(group)
    plans=[]
    for finding in ownership['findings']:
        state=finding['classification']
        if state=='DECLARED_PLACEMENT_MATCH':
            continue
        resource=finding['resource']; dimension=finding['dimension']
        entry=registry[resource]; owners=finding['declared_owners']
        files=set(finding['source_files'])
        consumers={receipt['source'] for receipt in entry['evidence_provenance']
                   if receipt['role'] in ('data_read','subscription','consumption','call')
                   and receipt['evidence'].get('source_role')!='TEST_CANDIDATE'}
        seeds=(files|consumers|set(finding['observed_placements'])) & nodes
        impacted=set(seeds); queue=deque(sorted(seeds))
        while queue:
            for dependent in sorted(reverse[queue.popleft()]):
                if dependent not in impacted:
                    impacted.add(dependent); queue.append(dependent)
        impacted_placements={p for f in impacted for p in placements[f]}
        impacted_placements.update(p for p in impacted if p.startswith('placement:'))
        affected_resources=sorted({r for f in files for r in by_file[f]}|{resource})
        blockers=['SEMANTIC_OWNERSHIP_UNVERIFIED','RUNTIME_VERIFICATION_MISSING','PACKAGE_PARITY_UNVERIFIED']
        if len(owners)!=1: blockers.append('OWNER_NOT_UNIQUELY_DECLARED')
        elif owners[0] not in nodes: blockers.append('DESTINATION_NOT_DISCOVERED')
        if not files: blockers.append('IMPLEMENTATION_UNOBSERVED')
        if graph.get('coverage_gaps'): blockers.append('SOURCE_EXTRACTION_GAPS')
        if entry.get('compatibility_bridge_candidates'): blockers.append('COMPATIBILITY_BEHAVIOR_UNVERIFIED')
        if dimension in ('shared_contract','compatibility_bridge'): blockers.append('SHARED_CONTRACT_REVIEW')
        if dimension=='data': blockers.append('DATA_MIGRATION_CONTRACT_UNVERIFIED')
        identical_groups={group['blob']:group for f in files for group in identical_by_file[f]}
        if identical_groups: blockers.append('IDENTICAL_SOURCE_LOAD_ORDER_UNVERIFIED')
        if len(affected_resources)>1: blockers.append('MIXED_FILE_RESPONSIBILITY_REVIEW')
        destination=owners[0] if len(owners)==1 and owners[0] in nodes else None
        action=('REVIEW_DATA_WRITER' if dimension=='data' else 'REVIEW_CODE_PLACEMENT') if destination and files else 'RESOLVE_OWNERSHIP'
        if state=='DUPLICATE_OWNER': action='RESOLVE_CONFLICTING_CLAIMS'
        identity=json.dumps([commit,resource,dimension],separators=(',',':'))
        plans.append({
            'plan_id':hashlib.sha256(identity.encode()).hexdigest(),
            'resource':resource,'dimension':dimension,'classification':state,
            'action_candidate':action,'source_files':sorted(files),
            'destination_candidate':destination,'direct_consumers':sorted(consumers),
            'candidate_impacted_nodes':sorted(impacted),'candidate_impacted_placements':sorted(impacted_placements),
            'co_located_resources':affected_resources,
            'identical_source_groups':[identical_groups[k] for k in sorted(identical_groups)],
            'compatibility_bridge_candidates':entry.get('compatibility_bridge_candidates',[]),
            'public_contracts_to_preserve':affected_resources,
            'required_verification':['SOURCE_CONTRACT','RUNTIME_ISOLATION','RUNTIME_INTEGRATION','PACKAGE_PARITY']+(['DATA_MIGRATION','ROLLBACK_READBACK'] if dimension=='data' else ['COMPATIBILITY_REGRESSION']),
            'blockers':sorted(set(blockers)),'coverage_complete':False,
            'state':'REVIEW_REQUIRED','transfer_authorized':False,
        })
    return {'contract':'mad4b.architecture.reconciliation-plan.v1','source_commit':commit,
            'plans':plans,'coverage_complete':False,'transfer_authorized':False}


def group_ownership_candidates(graph, ownership):
    """Group shared implementation locations, not similarly named resources.
    Catalog membership and plugin scope remain evidence, never owner claims.
    """
    if graph['source_commit'] != ownership['source_commit']:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    commit=graph['source_commit']
    files_meta={}; memberships=defaultdict(list); profiles={}
    for edge in graph['edges']:
        a,b=edge['source'],edge['target']
        evidence=edge.get('evidence',{})
        if edge['relation']=='CONTAINS':
            files_meta[b]={'placement':a,'blob':evidence.get('blob')}
        elif edge['relation']=='DECLARES_RELEASE_MEMBERSHIP':
            memberships[b].append({'component':a,'capabilities':evidence.get('capabilities',[])})
        elif edge['relation']=='DECLARES_PLUGIN_SCOPE':
            profiles[a]=evidence
    grouped=defaultdict(list)
    for finding in ownership['findings']:
        if len(finding['observed_placements'])<2:
            continue
        key=(finding['dimension'],tuple(finding['source_files']),tuple(finding['observed_placements']))
        grouped[key].append(finding)
    result=[]
    for (dimension,files,placements),rows in sorted(grouped.items()):
        blobs=[files_meta.get(f,{}).get('blob') for f in files]
        identical=bool(blobs) and all(blobs) and len(set(blobs))==1
        owners=sorted({o for row in rows for o in row['declared_owners']})
        resources=sorted(row['resource'] for row in rows)
        scopes={p:profiles[p] for p in placements if p in profiles}
        result.append({'group_id':hashlib.sha256(json.dumps([dimension,files,placements],separators=(',',':')).encode()).hexdigest(),
                       'dimension':dimension,'source_files':list(files),'placements':list(placements),
                       'resources':resources,'resource_count':len(resources),'declared_owner_candidates':owners,
                       'classification':'IDENTICAL_SOURCE_REVIEW' if identical else 'DISTINCT_SOURCE_REVIEW',
                       'file_evidence':[{'file':f,**files_meta.get(f,{}),'release_membership':memberships[f]} for f in files],
                       'scope_evidence':scopes,
                       'consumer_placements':sorted({p for row in rows for p in row['consumer_placements']}),
                       'transfer_authorized':False})
    return {'contract':'mad4b.architecture.grouped-ownership-review.v1','source_commit':commit,
            'groups':result,'resource_count':sum(g['resource_count'] for g in result),'transfer_authorized':False}


def review_semantic_ownership(graph, ownership):
    """Rank review candidates using exact callable identities and declared anchors.

    Calls, consumers and co-location alone never establish ownership. No inferred
    result becomes a claim, permission, or transfer. Ambiguous definitions and
    dynamic dispatch are intentionally excluded from direct-call evidence.
    """
    if graph['source_commit'] != ownership['source_commit']:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    definitions=defaultdict(set); locations=defaultdict(set)
    for edge in graph['edges']:
        if edge['relation']=='CONTAINS':
            locations[edge['target']].add(edge['source'])
        elif edge['relation']=='DEFINES_SYMBOL' and edge.get('evidence',{}).get('source_role')!='TEST_CANDIDATE':
            definitions[edge['target']].add(edge['source'])
    unique={r:next(iter(files)) for r,files in definitions.items() if len(files)==1 and len(locations[next(iter(files))])==1}
    declared={r['resource'] for r in ownership['findings'] if r['dimension']=='code' and r['declared_owners']}
    anchors={}
    for row in ownership['findings']:
        r=row['resource']
        if row['dimension']=='code' and row['classification']=='DECLARED_PLACEMENT_MATCH' and r in unique and len(row['declared_owners'])==1:
            anchors[r]=row['declared_owners'][0]
    # Member identity is structural, not a prefix/name heuristic: require the
    # exact enclosing class declaration in the same uniquely identified file.
    members={}
    for r,f in unique.items():
        if not r.startswith('php_method:') or r in declared: continue
        enclosing='php_class:'+r.split(':',1)[1].rsplit('::',1)[0]
        if enclosing in anchors and unique.get(enclosing)==f:
            members[r]=enclosing
    callable_anchors={**anchors,**{r:anchors[c] for r,c in members.items() if r not in anchors}}
    evidence=defaultdict(lambda:defaultdict(lambda:defaultdict(set)))
    def note(resource,owner,kind,record):
        evidence[resource][owner][kind].add(record)
    def symbol(name):
        if not isinstance(name,str) or not name: return None
        return ('php_method:' if '::' in name else 'php_function:')+name
    resolved=0; unresolved=0
    for site in graph.get('callable_sites',[]):
        if site.get('call_kind') not in ('FUNCTION','METHOD','INDIRECT'): continue
        caller=symbol(site.get('caller')); target=symbol(site.get('literal'))
        path='source_file:'+site['path']
        if (caller not in unique or unique[caller]!=path or target not in unique or site.get('dispatch')=='PARENT'):
            unresolved+=1; continue
        if caller==target: continue
        resolved+=1
        receipt=(caller,target,path,site.get('line',0))
        if target in callable_anchors: note(caller,callable_anchors[target],'CALLS_ANCHORED_PROVIDER',receipt)
        if caller in callable_anchors: note(target,callable_anchors[caller],'CALLED_BY_ANCHORED_PROVIDER',receipt)
    for resource,cls in members.items():
        note(resource,anchors[cls],'ENCLOSING_CLASS_CONTRACT',(cls,resource,unique[resource],0))
    rows=[]; by_file=defaultdict(lambda:defaultdict(set)); counts=defaultdict(int)
    for resource,source in sorted(unique.items()):
        if resource in declared: continue
        actual=next(iter(locations[source])); candidates=evidence.get(resource,{})
        if not candidates:
            counts['NO_ANCHORED_EVIDENCE']+=1; continue
        strong=[]
        for owner,kinds in candidates.items():
            if 'ENCLOSING_CLASS_CONTRACT' in kinds or {'CALLS_ANCHORED_PROVIDER','CALLED_BY_ANCHORED_PROVIDER'}<=kinds.keys(): strong.append(owner)
        if len(candidates)>1: state='CONFLICTING_AFFINITY_REVIEW'; destination=None
        elif len(strong)==1:
            destination=strong[0]
            state='LOCAL_SEMANTIC_AFFINITY' if destination==actual else 'CROSS_PLACEMENT_SEMANTIC_REVIEW'
        else: state='ONE_WAY_AFFINITY_ONLY'; destination=None
        counts[state]+=1
        if destination: by_file[source][destination].add(resource)
        rows.append({'resource':resource,'source_file':source,'observed_placement':actual,'classification':state,'owner_candidate':destination,
                     'evidence':[{'placement':owner,'relations':{kind:[{'caller':c,'target':t,'source_file':f,'line':line} for c,t,f,line in sorted(records)] for kind,records in sorted(kinds.items())}} for owner,kinds in sorted(candidates.items())],
                     'ownership_certified':False,'transfer_authorized':False})
    for r,owner in anchors.items(): by_file[unique[r]][owner].add(r)
    mixed=[{'source_file':f,'candidate_groups':{o:sorted(rs) for o,rs in sorted(groups.items())},'classification':'MIXED_FILE_RESPONSIBILITY_REVIEW','transfer_authorized':False} for f,groups in sorted(by_file.items()) if len(groups)>1]
    return {'contract':'mad4b.architecture.semantic-ownership-review.v1','source_commit':graph['source_commit'],
            'declared_anchor_count':len(anchors),'structural_member_count':len(members),'unique_definition_count':len(unique),
            'resolved_call_sites':resolved,'unresolved_call_sites':unresolved,'counts':dict(sorted(counts.items())),
            'candidates':rows,'mixed_file_candidates':mixed,'coverage_complete':False,'ownership_certified':False,'transfer_authorized':False}


def review_resource_ownership(graph, ownership):
    """Expose resource-specific roles without promoting registration to data ownership."""
    if graph['source_commit']!=ownership['source_commit']:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    locations=defaultdict(set); definitions=defaultdict(set)
    for edge in graph['edges']:
        if edge['relation']=='CONTAINS': locations[edge['target']].add(edge['source'])
        elif edge['relation']=='DEFINES_SYMBOL' and edge.get('evidence',{}).get('source_role')!='TEST_CANDIDATE':
            definitions[edge['target']].add(edge['source'])
    declared={(r['resource'],r['dimension']):r['declared_owners'] for r in ownership['findings'] if r['declared_owners']}
    resources=defaultdict(lambda:defaultdict(list)); counts=defaultdict(int)
    roles={'REGISTERS':'registration','WRITES':'write','READS':'read','CONSUMES':'consume',
           'SUBSCRIBES':'subscribe','EMITS':'emit','UNREGISTERS':'unregister','UNSUBSCRIBES':'unsubscribe'}
    for edge in graph['edges']:
        ev=edge.get('evidence',{}); relation=edge['relation']; target=edge['target']; source=edge['source']
        if relation not in roles or target.startswith('php_') or ev.get('source_role')=='TEST_CANDIDATE': continue
        if ev.get('api_binding')!='LEXICAL_GLOBAL_CANDIDATE' or len(locations[source])!=1:
            counts['UNRESOLVED_API_OR_PLACEMENT']+=1;continue
        caller=ev.get('caller')
        symbol=('php_method:' if '::' in caller else 'php_function:')+caller if isinstance(caller,str) and caller else None
        if not symbol or definitions[symbol]!={source}: symbol=None
        if symbol: counts['NAMED_CALLABLE_OBSERVATIONS']+=1
        else: counts['UNATTRIBUTED_OBSERVATIONS']+=1
        resources[target][roles[relation]].append({'source_file':source,'placement':next(iter(locations[source])),
            'callable':symbol,'line':ev.get('line'),'operation':ev.get('operation'),'blob':ev.get('blob')})
    rows=[]; callable_links=defaultdict(lambda:defaultdict(set)); classifications=defaultdict(int)
    for resource, evidence in sorted(resources.items()):
        placement=lambda names: sorted({r['placement'] for n in names for r in evidence.get(n,[])})
        registrars=placement(('registration',)); writers=placement(('write',))
        consumers=placement(('read','consume','subscribe')); emitters=placement(('emit',))
        foreign_writers=sorted(set(writers)-set(registrars)) if registrars else []
        # A registered setting's schema owner need not own all its data.
        # Generic hooks may have many legitimate subscribers and emitters.
        if len(registrars)>1: state='MULTIPLE_REGISTRATION_PLACEMENTS_REVIEW'
        elif len(writers)>1: state='SHARED_DATA_WRITERS_REVIEW'
        elif foreign_writers: state='CROSS_PLACEMENT_WRITE_REVIEW'
        elif registrars: state='REGISTRATION_EVIDENCE'
        elif writers: state='DATA_WRITE_EVIDENCE'
        else: state='CONSUMPTION_OR_EVENT_EVIDENCE'
        classifications[state]+=1
        for role, receipts in evidence.items():
            for receipt in receipts:
                if receipt['callable']: callable_links[(receipt['callable'],receipt['source_file'])][role].add(resource)
        rows.append({'resource':resource,'classification':state,'registration_placements':registrars,
            'writer_placements':writers,'consumer_placements':consumers,'emitter_placements':emitters,
            'foreign_writer_placements':foreign_writers,'declared_code_owners':declared.get((resource,'code'),[]),
            'declared_data_owners':declared.get((resource,'data'),[]),'evidence':dict(evidence),
            'ownership_certified':False,'transfer_authorized':False})
    links=[{'callable':symbol,'source_file':source,'resource_roles':{role:sorted(rs) for role,rs in sorted(roles.items())},
            'ownership_certified':False,'transfer_authorized':False} for (symbol,source),roles in sorted(callable_links.items())]
    return {'contract':'mad4b.architecture.resource-ownership-review.v1','source_commit':graph['source_commit'],
        'resource_count':len(rows),'callable_count':len(links),'observation_counts':dict(sorted(counts.items())),
        'classification_counts':dict(sorted(classifications.items())),'resources':rows,'callable_resource_links':links,
        'coverage_complete':False,'ownership_certified':False,'transfer_authorized':False}


def review_legacy_file_retirement(graph, ownership):
    """File-level source review. No absence, duplicate, or claim proves safe removal.

    Aggregate every observed responsibility before suggesting an owner review.
    Preserve ambiguous symbol consumers even when CALLS_CANDIDATE is unavailable.
    This is a lexical PHP/asset-handle review, not filesystem or runtime parity.
    """
    if graph['source_commit'] != ownership['source_commit']:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    def is_test(file):
        parts=file.removeprefix('source_file:').split('/')
        start=2 if parts[:2]==['wp-content','mu-plugins'] else 3
        return any(p.lower() in ('test','tests','fixtures','__tests__') for p in parts[start:-1])
    meta = {}; effects = defaultdict(lambda: defaultdict(set))
    providers = defaultdict(set); consumers = defaultdict(set)
    incoming = defaultdict(set); packages = defaultdict(set); callable_hashes=defaultdict(list); type_hashes=defaultdict(list)
    for e in graph['edges']:
        a, b, rel = e['source'], e['target'], e['relation']
        evidence = e.get('evidence', {})
        if rel == 'CONTAINS' and a.startswith('placement:') and b.startswith('source_file:'):
            meta[b] = {'placement': a, 'blob': evidence.get('blob')}
        elif rel == 'DECLARES_RELEASE_MEMBERSHIP':
            packages[b].add(a)
        if evidence.get('source_role') == 'TEST_CANDIDATE' or is_test(a):
            continue
        if rel in RELATIONS and a.startswith('source_file:'):
            role = RELATIONS[rel]
            effects[a][role].add(b)
            if rel=='DEFINES_SYMBOL' and b.startswith(('php_function:','php_method:')):
                callable_hashes[(a,b)].append((evidence.get('callable_token_sha256'),evidence.get('callable_rename_token_sha256')))
            if rel=='DEFINES_SYMBOL' and b.startswith(('php_class:','php_interface:','php_trait:','php_enum:')):
                type_hashes[(a,b)].append((evidence.get('type_token_sha256'),evidence.get('type_rename_token_sha256')))
            if role in ('implementation','registration','data_write','subscription','emission'):
                providers[(b,role)].add(a)
            if role in ('call','consumption','data_read','subscription'):
                consumers[b].add(a)
        elif rel in ('LOADS_CANDIDATE','CALLS_CANDIDATE'):
            incoming[b].add((a,rel))
        elif rel == 'DELEGATES_CANDIDATE':
            if evidence.get('target_file') and evidence.get('source_file'):
                incoming[evidence['target_file']].add((evidence['source_file'],rel))
    identical = defaultdict(set)
    by_blob = defaultdict(set)
    for file, row in meta.items():
        if row['blob']:
            by_blob[row['blob']].add(file)
    def is_legacy(file):
        path=file.removeprefix('source_file:')
        return path.startswith('wp-content/mu-plugins/') or (path.startswith('wp-content/plugins/')
            and any(p in ('legacy-mu-tree','portable-modules') for p in path.split('/')[3:-1]))
    def native_peer(file):
        return file in meta and file.startswith('source_file:wp-content/plugins/') and not is_test(file) and not is_legacy(file)
    for files in by_blob.values():
        for f in files:
            if is_legacy(f) and not is_test(f):
                identical[f].update(p for p in files-{f} if native_peer(p))
    # A shared event is not an implementation identity. Named callback
    # identities are only lexical candidates; closures/dynamic callbacks need
    # exact source evidence or independent semantic review.
    subscriptions = defaultdict(list)
    for site in graph.get('callable_sites', []):
        if site.get('call_kind') != 'SUBSCRIPTION' or site.get('hook_kind') not in ('add_action','add_filter'):
            continue
        path = site.get('path'); hook = site.get('hook')
        if not isinstance(path,str) or not isinstance(hook,str): continue
        resource = ('hook:' if site['hook_kind']=='add_action' else 'filter:') + hook
        subscriptions[('source_file:'+path,resource)].append(site.get('literal'))
    def callback_identity(file,resource):
        values=subscriptions[(file,resource)]
        if not values or any(not isinstance(v,str) or not v for v in values):return None
        return tuple(sorted(values))
    def digest(value):
        return isinstance(value,str) and re.fullmatch(r'[0-9a-f]{64}',value) is not None
    def single_hash(file,resource,index):
        values=(callable_hashes if resource.startswith(('php_function:','php_method:')) else type_hashes).get((file,resource),[])
        return values[0][index] if len(values)==1 and digest(values[0][index]) else None
    renamed_index=defaultdict(list)
    for file,resource in set(callable_hashes)|set(type_hashes):
        fp=single_hash(file,resource,1)
        if fp and native_peer(file):renamed_index[(resource.split(':',1)[0],fp)].append((file,resource))
    # Index named lexical call scopes once. Do not treat a shared hook or
    # an unresolved dispatch as proof of a common dependency implementation.
    outbound=defaultdict(Counter); unresolved=defaultdict(Counter)
    registrations=defaultdict(Counter); callers_by_symbol=defaultdict(set); permission_callbacks=set()
    def callable_symbol(name):
        if not isinstance(name,str) or not name:return None
        return ('php_method:' if '::' in name else 'php_function:')+name
    for site in graph.get('callable_sites',[]):
        path=site.get('path')
        if not isinstance(path,str):continue
        source='source_file:'+path
        if source not in meta or is_test(source):continue
        caller=callable_symbol(site.get('caller')); target=callable_symbol(site.get('literal'))
        kind=site.get('call_kind')
        if kind in ('REST_REGISTRATION','ABILITY_REGISTRATION'):
            permission=callable_symbol(site.get('permission_callback'))
            if permission:permission_callbacks.add(permission)
        if target and kind in ('FUNCTION','METHOD','INDIRECT','REFLECTION'):
            callers_by_symbol[target].add(source)
        if target and kind=='SUBSCRIPTION' and isinstance(site.get('hook'),str):
            registrations[target][(site.get('hook_kind') or '',site['hook'])]+=1
        if not caller:continue
        key=(source,caller)
        if kind in ('FUNCTION','METHOD','INDIRECT','REFLECTION') and target and site.get('dispatch')!='PARENT':
            outbound[key][(kind,target,site.get('effect') or '')]+=1
        elif kind=='UNRESOLVED' or site.get('dispatch')=='PARENT' or (kind in ('FUNCTION','METHOD','INDIRECT','REFLECTION') and not target):
            unresolved[key][site.get('reason') or 'UNRESOLVED_DISPATCH']+=1
    def compare_context(file,resource,peer,symbol):
        a,b=(file,resource),(peer,symbol)
        left,right=outbound[a],outbound[b]
        old_hooks,new_hooks=registrations[resource],registrations[symbol]
        # Multiple definitions of a target are not resolved merely by name.
        ambiguous=sorted({target for _,target,_ in left.keys()|right.keys() if len(providers[(target,'implementation')])>1})
        unindexed=sorted({target for _,target,_ in left.keys()|right.keys() if not providers[(target,'implementation')]})
        if left!=right or (old_hooks and new_hooks and old_hooks!=new_hooks):state='DEPENDENCY_CONTEXT_DIFFERENT'
        elif unresolved[a] or unresolved[b] or ambiguous:state='DEPENDENCY_CONTEXT_UNRESOLVED'
        elif not left and not (old_hooks and new_hooks):state='LOW_INFORMATION_MATCH'
        else:state='MATCHED_LEXICAL_CONTEXT_REVIEW'
        def rows(counter):
            return [{'kind':k,'target':t,'effect':e,'count':n} for (k,t,e),n in sorted(counter.items())]
        return {'classification':state,'legacy_calls':rows(left),'native_calls':rows(right),
                'legacy_unresolved':dict(sorted(unresolved[a].items())),'native_unresolved':dict(sorted(unresolved[b].items())),
                'ambiguous_target_symbols':ambiguous,'targets_outside_inventory':unindexed,
                'legacy_consumer_files':sorted(callers_by_symbol[resource]|consumers[resource]),
                'native_consumer_files':sorted(callers_by_symbol[symbol]|consumers[symbol]),
                'legacy_hook_candidates':[{'kind':k,'hook':h,'count':n} for (k,h),n in sorted(old_hooks.items())],
                'native_hook_candidates':[{'kind':k,'hook':h,'count':n} for (k,h),n in sorted(new_hooks.items())],
                'runtime_verified':False,'removal_authorized':False}
    def rename_candidates(file,resource):
        fp=single_hash(file,resource,1)
        if not fp:return []
        candidates=[(p,r) for p,r in sorted(renamed_index[(resource.split(':',1)[0],fp)]) if r!=resource]
        rows=[]
        for p,r in candidates:
            row={'source_file':p,'symbol':r,'match_basis':'DECLARATION_NAME_NORMALIZED_TOKENS',
                 'requires_reference_and_context_review':True,'candidate_count':len(candidates)}
            if resource.startswith(('php_function:','php_method:')):
                ctx=compare_context(file,resource,p,r)
                # Permission callbacks have separate contracts even if they
                # happen to use identical source. Never infer policy ownership.
                policy_related=resource in permission_callbacks or r in permission_callbacks or any(
                    target in ('php_function:current_user_can','php_function:user_can','php_function:is_user_logged_in','php_function:wp_verify_nonce','php_function:check_ajax_referer','php_function:check_admin_referer')
                    for _,target,_ in outbound[(file,resource)].keys()|outbound[(p,r)].keys())
                ctx['separate_permission_contract_review']=policy_related
                row['dependency_context']=ctx
                row['review_priority']='SEPARATE_POLICY_CONTRACT' if policy_related else ('AMBIGUOUS_RENAME_CANDIDATES' if len(candidates)>1 else ctx['classification'])
            rows.append(row)
        return rows
    def peer_basis(file, peer, resource, role):
        if meta[file]['blob'] and meta[file]['blob']==meta[peer]['blob']:return 'IDENTICAL_SOURCE_BLOB'
        if role=='implementation' and resource.startswith(('php_function:','php_class:','php_method:','php_interface:','php_trait:','php_enum:')):
            x,y=single_hash(file,resource,0),single_hash(peer,resource,0)
            if x and y:
                if x!=y:return None
                return 'EXACT_CALLABLE_TOKENS' if resource.startswith(('php_function:','php_method:')) else 'EXACT_TYPE_TOKENS'
            return 'SYMBOL_IDENTITY'
        if role=='subscription':
            a=callback_identity(file,resource);b=callback_identity(peer,resource)
            if a is not None and a==b:return 'NAMED_CALLBACK_IDENTITY'
        return None
    claims = {r['capability_identity']:r.get('declared_owners',{}) for r in ownership['registry']['entries']}
    rows=[]
    for file, info in sorted(meta.items()):
        if not is_legacy(file) or is_test(file):
            continue
        roles=effects[file]; responsibilities=[]; candidate_files=set(); unique=[]; referenced=set()
        for role in ('implementation','registration','data_write','subscription','emission'):
            for resource in sorted(roles[role]):
                shared=sorted(p for p in providers[(resource,role)]-{file} if native_peer(p))
                matches={p:basis for p in shared if (basis:=peer_basis(file,p,resource,role)) is not None}
                peers=sorted(matches)
                candidate_files.update(peers)
                if not peers: unique.append({'resource':resource,'role':role})
                callers=sorted(consumers[resource]-{file});referenced.update(callers)
                responsibilities.append({'resource':resource,'role':role,'native_peer_candidates':peers,
                    'declared_owners':claims.get(resource,{}),'consumer_candidates':callers,
                    'peer_match_basis':matches,'shared_surface_only_count':len(shared)-len(peers),
                    'renamed_callable_candidates':rename_candidates(file,resource) if role=='implementation' and resource.startswith(('php_function:','php_method:')) else [],
                    'renamed_type_candidates':rename_candidates(file,resource) if role=='implementation' and resource.startswith(('php_class:','php_interface:','php_trait:','php_enum:')) else []})
        blockers={'RUNTIME_LOAD_ORDER_UNVERIFIED','FUNCTIONAL_PARITY_UNVERIFIED','PACKAGE_PARITY_UNVERIFIED',
                  'DYNAMIC_DEPENDENCIES_UNVERIFIED','RETIREMENT_NOT_AUTHORIZED'}
        if unique: blockers.add('RESPONSIBILITIES_WITHOUT_NATIVE_PEER')
        if not responsibilities: blockers.add('FILE_SCOPE_EFFECTS_UNVERIFIED')
        if any(p!=file for p,r in incoming[file]) or referenced: blockers.add('REFERENCED_BY_OTHER_SOURCE')
        if roles['data_write']: blockers.add('DATA_WRITE_BEHAVIOR_REVIEW')
        if graph.get('coverage_gaps'): blockers.add('SOURCE_EXTRACTION_GAPS')
        rows.append({'source_file':file,**info,'responsibilities':responsibilities,
            'unmatched_responsibilities':unique,'native_peer_candidates':sorted(candidate_files),
            'identical_native_file_candidates':sorted(identical[file]),
            'direct_dependency_candidates':[{'source':p,'relation':r} for p,r in sorted(incoming[file]) if p!=file],
            'resource_consumer_candidates':sorted(referenced), 'release_memberships':sorted(packages[file]),
            'asset_handle_candidates':sorted({r for v in roles.values() for r in v if r.startswith(('style_handle:','script_handle:'))}),
            'classification':'UNMATCHED_RESPONSIBILITY_REVIEW' if unique else 'FILE_EFFECT_REVIEW' if not responsibilities else 'NATIVE_PEER_PARITY_REVIEW',
            'blockers':sorted(blockers),'runtime_verified':False,'removal_authorized':False})
    return {'contract':'mad4b.architecture.legacy-file-retirement-review.v1','source_commit':graph['source_commit'],
            'files':rows,'coverage_complete':False,'runtime_verified':False,'removal_authorized':False}
