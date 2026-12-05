"""Advisory comparison only: never copy tenant records, create grants or apply."""
import argparse,collections,hashlib,json,re
from pathlib import Path
from dependency_plan import schedule
CONTRACT='mad4b.company.resource.inventory.readonly.v1'
def digest(x):
    return hashlib.sha256(json.dumps(x,sort_keys=True,ensure_ascii=False,separators=(',',':')).encode()).hexdigest()
def compare_map(a,b):
    return {'source_count':len(a),'target_count':len(b),
            'source_only':sorted(a.keys()-b.keys()),'target_only':sorted(b.keys()-a.keys()),
            'different':sorted(k for k in a.keys()&b.keys() if a[k]!=b[k]),
            'exact_count':sum(a[k]==b[k] for k in a.keys()&b.keys())}
def plugin_release_observation(a,b):
    """Header equality is not artifact identity; activation is tenant-local."""
    numeric=re.compile(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)')
    def version(row):
        v=row.get('version') if isinstance(row,dict) else None
        return v if isinstance(v,str) and 0<len(v)<=80 and re.fullmatch(r'[0-9A-Za-z._+-]+',v) else None
    def activation(row):
        v=row.get('active') if isinstance(row,dict) else None
        return v if type(v) is bool else None
    rows=[]
    for k in sorted(a.keys()|b.keys()):
        left,right=a.get(k),b.get(k)
        x,y=version(left),version(right)
        if k not in a:state='TARGET_ONLY_SCOPE_REVIEW'
        elif k not in b:state='SOURCE_ONLY_SCOPE_REVIEW'
        elif x is None or y is None:state='VERSION_UNOBSERVED'
        elif x!=y:state='VERSION_DIFFERS'
        else:state='VERSION_HEADER_MATCH'
        la,ra=activation(left),activation(right)
        rows.append({'plugin':k,'source_version':x,'target_version':y,
          'source_numeric':bool(numeric.fullmatch(x)) if x is not None else None,
          'target_numeric':bool(numeric.fullmatch(y)) if y is not None else None,
          'state':state,'source_active':la,'target_active':ra,
          'activation_matches':la==ra if la is not None and ra is not None else None,
          'artifact_parity_verified':False,'ownership_verified':False,
          'mutation_eligible':False})
    return {'contract':'mad4b.plugin-release-parity.observation.v1',
            'counts':dict(sorted(collections.Counter(r['state'] for r in rows).items())),
            'rows':rows,'scope':'observed plugin headers, all providers; ownership and required activation not inferred',
            'artifact_parity_verified':False,'environment_parity_accepted':False,
            'authorizing':False,'mutation_eligible':False}

def index(rows,keys):
    out=collections.defaultdict(list)
    for row in rows:
        identity=tuple(row.get(k) for k in keys)
        # missing/empty identity is never an automatically matchable record.
        if all(isinstance(v,str) and v for v in identity):out[identity].append(row)
    return out
def resources(a,b,keys):
    x,y=index(a,keys),index(b,keys)
    common=x.keys()&y.keys()
    pairs=[(x[k][0],y[k][0]) for k in sorted(common) if len(x[k])==len(y[k])==1]
    return {'source_count':len(a),'target_count':len(b),'unique_candidate_pairs':len(pairs),
            'ambiguous_keys':len({k for k,v in x.items() if len(v)!=1} | {k for k,v in y.items() if len(v)!=1}),
            'source_only_keys':len(x.keys()-y.keys()),'target_only_keys':len(y.keys()-x.keys()),
            'unresolved_source_identity':len(a)-sum(len(v) for v in x.values()),
            'unresolved_target_identity':len(b)-sum(len(v) for v in y.values()),
            'raw_elementor_hash_different':sum(i.get('data_sha256')!=j.get('data_sha256') for i,j in pairs) if 'kind' in keys else None,
            'semantic_equivalence_verified':False,'mutation_eligible':False}
def field_path_inventory_valid(fields):
    # The native reader uses JSON Pointer escaping for each path segment.
    # A nested descriptor requires every ancestor to be a repeater.
    if not isinstance(fields, dict):
        return False
    for path, field_type in fields.items():
        if not isinstance(path, str) or not isinstance(field_type, str) or not field_type:
            return False
        parts = path.split('/')
        if any(not part or re.search(r'~(?![01])', part) for part in parts):
            return False
        if any(fields.get('/'.join(parts[:i])) != 'repeater' for i in range(1, len(parts))):
            return False
    return True

def field_type_drift(source, target):
    changes = []
    unresolved = []
    compared = 0
    unavailable = 0
    for identity in sorted(source.keys() | target.keys()):
        left, right = source.get(identity), target.get(identity)
        matched = left is not None and right is not None
        problems = []
        for side, rows in (('source',left),('target',right)):
            if rows is None:
                continue
            if len(rows) != 1:
                reason = 'ambiguous_definition'
            else:
                fields = rows[0].get('field_types')
                reason = ('field_inventory_unobserved' if fields is None else
                          'field_inventory_invalid' if not field_path_inventory_valid(fields) else None)
            if reason:
                problems.append({'identity':identity[0],'side':side,'reason':reason})
        if problems:
            unresolved.extend(problems)
            if matched:
                unavailable += 1
            continue
        if not matched:
            continue
        a, b = left[0]['field_types'], right[0]['field_types']
        compared += 1
        for name in sorted(a.keys() | b.keys()):
            if a.get(name) != b.get(name):
                changes.append({'definition': identity[0], 'field': name,
                                'source_type': a.get(name), 'target_type': b.get(name)})
    return {'matched_definitions_compared': compared, 'matched_definitions_unresolved': unavailable,
            'differences': changes, 'unresolved_definitions': unresolved, 'mutation_eligible': False}

def schema_review(differences, policy):
    """Only field descriptors were observed. Local values and overrides are unknown."""
    rules = policy.get('ownership_rules', {})
    shareable = 'provider_definitions' in rules.get('shareable', [])
    inheritance = policy.get('field_inheritance', {})
    local = ('company_text', 'company_option_activation', 'stored_value')
    inherit = (inheritance.get('missing_shared_definition') == 'inherit'
               and all(inheritance.get(key) == 'preserve' for key in local))
    review = []
    for change in differences:
        if change['source_type'] is None:
            decision = 'PRESERVE_TARGET_ONLY'
        elif not shareable:
            decision = 'SOURCE_OWNERSHIP_UNCLASSIFIED'
        elif change['target_type'] is None:
            decision = 'INHERIT_DEFINITION_ONLY' if inherit else 'REVIEW_ADDITIVE_DEFINITION'
        else:
            decision = 'REVIEW_TYPE_MIGRATION'
        row = {**change, 'decision': decision}
        contract = policy.get('field_consumer_contract', {})
        if decision == 'INHERIT_DEFINITION_ONLY' and contract:
            row['consumer_acceptance'] = {
                surface: {'state': 'BINDING_NOT_EVALUATED', 'required_if_bound': contract[surface]}
                for surface in ('public_frontend', 'admin_backend')
            }
        review.append(row)
    return review


def table_schema_review(source, target, policy):
    """Review physical schema observations, not rows, DDL or provider authority."""
    left, right = source.get('definition_tables'), target.get('definition_tables')
    context = {'source_site_uuid': source['site_uuid'], 'target_site_uuid': target['site_uuid'],
               'source_origin': source['origin'], 'target_origin': target['origin'],
               'target_environment': target['environment'],
               'source_inventory_sha256': digest(source), 'target_inventory_sha256': digest(target),
               'policy_sha256': digest(policy)}
    result = {'contract':'mad4b.company.database-schema.review.v1',
              'state':'PARTIAL_SCHEMA_OBSERVATION','tables':[],
              'observation_scope':'definition_tables_from_existing_provider_inventory',
              'observed_column_attributes':['name','type','nullable','key_indicator'],
              'complete_schema_verified':False,'provider_ownership_verified':False,
              'requires_native_migration_contract':True,'preserve_local_rows':True,
              'read_only':True,'authorizing':False,'mutation_performed':False}
    if not isinstance(left,dict) or not isinstance(right,dict):
        result['state']='NOT_OBSERVED'
        return result
    def columns(value):
        if not isinstance(value,list) or not value:
            return None
        out={}
        for row in value:
            if (not isinstance(row,list) or len(row)!=4 or not all(isinstance(x,str) for x in row)
                    or not row[0] or not row[1] or row[0] in out
                    or row[2] not in ('YES','NO') or row[3] not in ('','PRI','UNI','MUL')):
                return None
            out[row[0]]={'type':row[1],'nullable':row[2],'key_indicator':row[3]}
        return out
    for name in sorted(left.keys()|right.keys()):
        a,b=columns(left.get(name)),columns(right.get(name))
        row={**context,'table_identity':name,
             'source_observed':name in left,'target_observed':name in right,
             'source_column_observation_sha256':digest(left[name]) if a is not None else None,
             'target_column_observation_sha256':digest(right[name]) if b is not None else None,
             'state':'SCHEMA_REVIEW_REQUIRED','columns':[],
             'preserve_local_rows':True,'ddl_ready':False,'authorizing':False}
        if ((name in left and a is None) or (name in right and b is None)
                or not isinstance(name,str) or not re.fullmatch('[A-Za-z0-9_]+',name)):
            row['state']='INCOMPLETE_OR_AMBIGUOUS_SCHEMA'
        elif name not in left:
            row['state']='PRESERVE_TARGET_ONLY_TABLE'
        elif name not in right:
            row['state']='SOURCE_ONLY_TABLE_VERIFY_PROVIDER_AND_MIGRATION'
        else:
            for column in sorted(a.keys()|b.keys()):
                if a.get(column)==b.get(column):
                    continue
                kind=('PRESERVE_TARGET_ONLY_COLUMN' if column not in a else
                      'ADDITIVE_COLUMN_REVIEW' if column not in b else 'COLUMN_MIGRATION_REVIEW')
                row['columns'].append({'column':column,'source':a.get(column),
                                       'target':b.get(column),'state':kind})
            row['state']='COLUMN_OBSERVATIONS_MATCH' if left[name]==right[name] else 'SCHEMA_REVIEW_REQUIRED'
            if not row['columns'] and left[name]!=right[name]:
                row['state']='COLUMN_ORDER_REVIEW'
        row['candidate_sha256']=digest(row)
        result['tables'].append(row)
    result['state_counts']=dict(collections.Counter(row['state'] for row in result['tables']))
    return result


def definition_review_candidates(source, target, policy):
    """Bind additive field observations to exact inventories, never to write authority.

    A type observation is not a complete provider descriptor. Native local
    value/override and consumer evidence must be acquired independently.
    """
    families = {}
    a, b = source.get('jet_definition_families'), target.get('jet_definition_families')
    if isinstance(a, dict) and isinstance(b, dict):
        for family in sorted(a.keys() | b.keys()):
            families[family] = (a.get(family), b.get(family), 'identity',
                                family in ('post_type','options_page','content_type'))
    else:
        families['post_type'] = (None, None, 'identity', True)
    a, b = source.get('jet_definitions'), target.get('jet_definitions')
    if isinstance(a, dict) and isinstance(b, dict):
        families['taxonomy'] = (a.get('jet_taxonomies'), b.get('jet_taxonomies'), 'slug', True)
    else:
        families['taxonomy'] = (None, None, 'slug', True)
    for family in ('jet_meta_boxes', 'fluent_form_definitions'):
        families[family] = (source.get(family), target.get(family), 'identity', False)
    context = {'source_site_uuid':source['site_uuid'], 'target_site_uuid':target['site_uuid'],
               'source_origin':source['origin'], 'target_origin':target['origin'],
               'target_environment':target['environment'],
               'source_inventory_sha256':digest(source), 'target_inventory_sha256':digest(target),
               'policy_sha256':digest(policy)}
    output = {}
    for family, (left, right, key, stable_kind) in sorted(families.items()):
        if not isinstance(left,list) or not isinstance(right,list) or any(
                not isinstance(row,dict) for row in left+right):
            output[family] = {'state':'NOT_OBSERVED','candidates':[]}
            continue
        x,y = index(left,(key,)),index(right,(key,))
        candidates = []
        for identity in sorted(x.keys() & y.keys()):
            if len(x[identity]) != 1 or len(y[identity]) != 1:
                continue
            l,r = x[identity][0],y[identity][0]
            hashes = [l.get('definition_sha256'),r.get('definition_sha256')]
            a,b = l.get('field_types'),r.get('field_types')
            if (not stable_kind or not all(isinstance(h,str) and re.fullmatch('[a-f0-9]{64}',h) for h in hashes)
                    or not all(isinstance(v,dict) and all(isinstance(k,str) and k and
                        isinstance(t,str) and t for k,t in v.items()) for v in (a,b))):
                continue
            # A missing nested field is not an additive top-level repair
            # when an ancestor is absent or has a different native type.
            for change in schema_review(field_type_drift({identity:[l]},{identity:[r]})['differences'],policy):
                if change['decision'] != 'INHERIT_DEFINITION_ONLY':
                    continue
                field = change['field']
                ancestors = field.split('/')[:-1]
                if any(a.get('/'.join(ancestors[:i])) != 'repeater' or
                       b.get('/'.join(ancestors[:i])) != 'repeater'
                       for i in range(1,len(ancestors)+1)):
                    continue
                item = {**context,'family':family,'identity':identity[0],
                        'field_path':field,'field_type':change['source_type'],
                        'source_definition_sha256':hashes[0],'target_definition_sha256':hashes[1],
                        'state':'EXACT_DESCRIPTOR_AND_LOCAL_VALUE_REVIEW_REQUIRED',
                        'preserve_company_text':True,'preserve_stored_values':True,
                        'preserve_option_activation':True,
                        'descriptor_complete':False,'provider_execution_verified':False,
                        'mutation_eligible':False,'authorizing':False}
                item['candidate_sha256']=digest(item)
                candidates.append(item)
        output[family]={'state':'OBSERVED','candidates':candidates,
                        'source_only_definition_count':len(x.keys()-y.keys()),
                        'target_only_definition_count':len(y.keys()-x.keys()),
                        'ambiguous_identity_count':len({k for k,v in x.items() if len(v)!=1} |
                                                      {k for k,v in y.items() if len(v)!=1}),
                        'identity_kind':'slug' if stable_kind else 'candidate_label_only'}
    return {'contract':'mad4b.company.definition-reconciliation.review.v1',
            'families':output,'candidate_count':sum(len(x['candidates']) for x in output.values()),
            'read_only':True,'authorizing':False,'mutation_performed':False}


def plan(source,target,policy,expected_uuid,expected_origin,previous=None,*,expected_environment="staging"):
    if policy.get('contract')!='mad4b.company-start-reconcile-completeness.v1':raise ValueError('POLICY_CONTRACT_INVALID')
    if source.get('contract')!=CONTRACT or target.get('contract')!=CONTRACT:raise ValueError('INVENTORY_CONTRACT_INVALID')
    if source.get('origin')!='https://tours.dev.mad4b.com' or source.get('enrolled') is not True or target.get('enrolled') is not True or target.get('site_uuid')!=expected_uuid or target.get('origin')!=expected_origin or target.get('environment')!=expected_environment or not isinstance(expected_environment,str) or not expected_environment or expected_uuid==source.get('site_uuid'):raise ValueError('TARGET_OR_SOURCE_IDENTITY_MISMATCH')
    observations={}
    from native_inventory_dependencies import review as dependency_review
    observations['native_dependency_projection']=dependency_review(source,target)
    for k in ('plugins','post_types','taxonomies','definition_tables','wpml_translation_policy','selected_definition_options'):
        observations[k]=compare_map(source[k],target[k])
    for k in ('languages','registered_widgets','definition_option_names'):
        a,b=source.get(k),target.get(k)
        observations[k]=compare_map(dict.fromkeys(a,True),dict.fromkeys(b,True)) if isinstance(a,list) and isinstance(b,list) else {'state':'NOT_OBSERVED'}
    observations['wpml_policy_maps']={}
    for k in sorted(source['wpml_translation_policy'].keys()|target['wpml_translation_policy'].keys()):
        a,b=source['wpml_translation_policy'].get(k),target['wpml_translation_policy'].get(k)
        observations['wpml_policy_maps'][k]=compare_map(a,b) if isinstance(a,dict) and isinstance(b,dict) else {'state':'NOT_OBSERVED'}
    a=source['wpml_translation_policy'].get('mad4b_design_auto_sync')
    b=target['wpml_translation_policy'].get('mad4b_design_auto_sync')
    observations['wpml_policy_maps']['mad4b_design_auto_sync']=(
        {'source':a,'target':b,'exact':a==b} if a in ('yes','no') and b in ('yes','no') else {'state':'NOT_OBSERVED'})
    observations['default_language']={'source':source['default_language'],'target':target['default_language'],'exact':source['default_language']==target['default_language']}
    observations['theme']={'source':source['theme'],'target':target['theme'],'exact':source['theme']==target['theme']}
    observations['plugin_release_parity']=plugin_release_observation(source['plugins'],target['plugins'])
    observations['source_active_not_target']=[k for k,v in sorted(source['plugins'].items()) if v['active'] and not target['plugins'].get(k,{}).get('active')]
    observations['resources']={}
    for kind in sorted({x['type'] for x in source['resources']+target['resources']}):
        a=[x for x in source['resources'] if x['type']==kind];b=[x for x in target['resources'] if x['type']==kind]
        # Elementor type + slug + language, not post ID. Other objects lack
        # provider-specific kind/identity and remain discovery only.
        observations['resources'][kind]=resources(a,b,('type','slug','kind','lang') if kind=='elementor_library' else ('type','slug','lang'))
    observations['resource_meta_keys']={}
    source_meta=source.get('resource_meta_keys') or {}
    target_meta=target.get('resource_meta_keys') or {}
    for kind in sorted(source_meta.keys() | target_meta.keys()):
        a,b=source_meta.get(kind),target_meta.get(kind)
        observations['resource_meta_keys'][kind]=(
            compare_map(dict.fromkeys(a,True),dict.fromkeys(b,True))
            if isinstance(a,list) and isinstance(b,list) else {'state':'NOT_OBSERVED'})
    observations['jet_definitions']={}
    for k in sorted(source['jet_definitions'].keys()|target['jet_definitions'].keys()):
        if k=='jet_post_types' and isinstance(source.get('jet_definition_families'),dict) and isinstance(target.get('jet_definition_families'),dict):
            observations['jet_definitions'][k]={'state':'CLASSIFIED_BY_NATIVE_STATUS'}
            continue
        a=source['jet_definitions'].get(k);b=target['jet_definitions'].get(k)
        if not isinstance(a,list) or not isinstance(b,list):observations['jet_definitions'][k]={'state':'NOT_OBSERVED'};continue
        x,y=index(a,('slug',)),index(b,('slug',))
        observations['jet_definitions'][k]={'source_count':len(a),'target_count':len(b),'unresolved_source_identity':len(a)-sum(len(v) for v in x.values()),'unresolved_target_identity':len(b)-sum(len(v) for v in y.values()),'ambiguous_keys':sum(len(v)!=1 for v in x.values())+sum(len(v)!=1 for v in y.values()),'source_only':sorted(k[0] for k in x.keys()-y.keys()),'target_only':sorted(k[0] for k in y.keys()-x.keys()),'meta_field_types':field_type_drift(x,y),'raw_definition_hash_different':sum(x[k][0]['definition_sha256']!=y[k][0]['definition_sha256'] for k in x.keys()&y.keys() if len(x[k])==len(y[k])==1)}
        fields = observations['jet_definitions'][k]['meta_field_types']
        fields['ownership_review'] = schema_review(fields['differences'], policy)
    observations['jet_definition_families']={}
    af=source.get('jet_definition_families')
    bf=target.get('jet_definition_families')
    if isinstance(af,dict) and isinstance(bf,dict):
        for family in sorted(af.keys() | bf.keys()):
            left,right=af.get(family,[]),bf.get(family,[])
            review=resources(left,right,('identity',))
            x,y=index(left,('identity',)),index(right,('identity',))
            review['raw_definition_hash_different']=sum(
                x[k][0]['definition_sha256']!=y[k][0]['definition_sha256']
                for k in x.keys() & y.keys() if len(x[k])==len(y[k])==1)
            review['meta_field_types']=field_type_drift(x,y)
            review['identity_kind']='slug' if family in ('post_type','options_page','content_type') else 'candidate_label_only'
            if family in ('post_type','options_page','content_type'):
                fields=review['meta_field_types']
                fields['ownership_review']=schema_review(fields['differences'],policy)
            observations['jet_definition_families'][family]=review
    else:
        observations['jet_definition_families']={'state':'NOT_OBSERVED'}
    for family in ('jet_meta_boxes','fluent_form_definitions'):
        left,right=source.get(family),target.get(family)
        if not isinstance(left,list) or not isinstance(right,list):
            observations[family]={'state':'NOT_OBSERVED'}
            continue
        review=resources(left,right,('identity',))
        x,y=index(left,('identity',)),index(right,('identity',))
        review['raw_definition_hash_different']=sum(
            x[k][0]['definition_sha256']!=y[k][0]['definition_sha256']
            for k in x.keys() & y.keys() if len(x[k])==len(y[k])==1)
        review['meta_field_types']=field_type_drift(x,y)
        review['identity_kind']='candidate_label_only'
        observations[family]=review
    def elementor_evidence(inventory):
        tags=inventory.get('registered_dynamic_tags')
        known=set(tags) if isinstance(tags,list) else None
        rows=[r for r in inventory['resources'] if r.get('type')=='elementor_library']
        bound=[r for r in rows if isinstance(r.get('elementor_bindings'),dict)]
        used={t for r in bound for t in r['elementor_bindings'].get('tags',[])}
        return {'template_count':len(rows),'binding_observed_count':len(bound),
                'condition_observed_count':sum(isinstance(r.get('theme_conditions'),list) for r in rows),
                'registered_tags_observed':known is not None,
                'used_tags':sorted(used),'unregistered_used_tags':sorted(used-known) if known is not None else None,
                'candidate_reference_count':sum(len(r['elementor_bindings'].get('candidate_references',[])) for r in bound),
                'unresolved_tag_count':sum(r['elementor_bindings'].get('unresolved_tag_count',0) for r in bound),
                'semantic_binding_verified':False,'mutation_eligible':False}
    observations['elementor_bindings']={'source':elementor_evidence(source),'target':elementor_evidence(target)}
    # This is an advisory review of the VPS native inventory, not a new
    # provider request. Keep persistent gaps visible without forcing loops.
    field_review_items=[]
    configured_checks={name for names in policy['stages'].values() for name in names}
    review_scopes=[]
    for family, owners in (('post_type',('post_taxonomy_schema','tenant_field_mapping')),
                           ('content_type',('post_taxonomy_schema','tenant_field_mapping')),
                           ('options_page',('tenant_field_mapping','jetengine_queries_options'))):
        review_scopes.append((family,observations['jet_definition_families'].get(family,{}),owners))
    review_scopes.extend([
        ('taxonomy',observations['jet_definitions'].get('jet_taxonomies',{}),('post_taxonomy_schema','tenant_field_mapping')),
        ('jet_meta_boxes',observations.get('jet_meta_boxes',{}),('tenant_field_mapping',)),
        ('fluent_form_definitions',observations.get('fluent_form_definitions',{}),('fluent_form_definitions',))])
    for family, review, owners in review_scopes:
        for item in review.get('meta_field_types',{}).get('unresolved_definitions',[]):
            field_review_items.append({**item,'family':family,
                'policy_checks':[owner for owner in owners if owner in configured_checks],
                'mutation_eligible':False})
    field_review_items.sort(key=lambda r:(r['family'],r['identity'],r['side'],r['reason']))
    observations['field_inventory_reinspection']={
        'items':field_review_items,'scope':'matched_native_definition_field_maps',
        'automatic_dispatch':False,'authorizing':False}
    observations['definition_reconciliation_review']=definition_review_candidates(source,target,policy)
    observations['database_schema_review']=table_schema_review(source,target,policy)
    # Existing policy is authoritative for scope; missing adapters are explicit.
    mapping={'target_identity':['identity'],'plugin_activation':['plugins'],'provider_dependency_graph':['plugins','registered_widgets'],'post_taxonomy_schema':['post_types','taxonomies','jet_definitions','definition_tables'],'tenant_field_mapping':['selected_definition_options','jet_definitions'],'wpml_translations':['languages','default_language','wpml_policy_maps'],'jetengine_queries_options':['resources','definition_option_names','selected_definition_options'],'jetsmartfilters_target_index':['resources','definition_tables'],'elementor_theme_conditions':['resources','registered_widgets'],'brand_kit_page_options':['resources','selected_definition_options'],'dynamic_tag_bindings':['registered_widgets'],}
    mapping['fluent_form_definitions']=['fluent_form_definitions']
    mapping['dynamic_tag_bindings'].extend(['registered_dynamic_tags','elementor_binding_evidence'])
    mapping['tenant_field_mapping'].append('jet_meta_boxes')
    checks=[]
    for stage,items in policy['stages'].items():
        for k in items:
            checks.append({'stage':stage,'check':k,'owner':policy.get('provider_owners',{}).get(k),'ownership':policy.get('reconcile_ownership_by_check',{}).get(k,'unclassified'),'observation_keys':mapping.get(k,[]),'state':'PARTIAL_INVENTORY_ONLY' if k in mapping and (k!='fluent_form_definitions' or isinstance(source.get(k),list) and isinstance(target.get(k),list)) else 'NOT_OBSERVED','write_ready':False})
    # Fingerprint inputs, not difference counts: equal-sized edits must invalidate.
    inputs = {'identity': ('origin','site_uuid','environment','enrolled'),
              'wpml_policy_maps': ('wpml_translation_policy',)}
    # Scope resource observations to the consumer that owns them. No
    # template drift should invalidate JetEngine query evidence directly.
    resource_kinds = {
        'jetengine_queries_options': ('jet-engine',),
        'jetsmartfilters_target_index': ('jet-smart-filters',),
        'elementor_theme_conditions': ('elementor_library',),
        'brand_kit_page_options': ('elementor_library',),
    }
    definition_kinds={
        'post_taxonomy_schema':('post_type','content_type'),
        'tenant_field_mapping':('post_type','options_page','relation','content_type'),
        'jetengine_queries_options':('query','glossary','options_page','relation'),
    }
    mapping['jetengine_queries_options'].append('jet_option_reference_inputs')
    for check in definition_kinds:
        mapping[check].append('jet_definition_families')
    for row in checks:
        row['observation_keys']=mapping.get(row['check'],[])
    def observation(inventory, field, check):
        if field == 'jet_option_reference_inputs':
            # Consumer option references change independently of provider rows.
            # Preserve missing versus observed empty inventories and duplicate
            # definitions; do not include unrelated field or presentation data.
            families=inventory.get('jet_definition_families')
            definitions=inventory.get('jet_definitions')
            def consumers(rows,key):
                if not isinstance(rows,list):return None
                return sorted([{'identity':r.get(key),'option_sources':r.get('option_sources')}
                               if isinstance(r,dict) else None for r in rows],key=digest)
            return {'families':{k:consumers(families.get(k),'identity')
                                for k in ('post_type','options_page','content_type')}
                    if isinstance(families,dict) else None,
                    'taxonomies':consumers(definitions.get('jet_taxonomies'),'slug')
                    if isinstance(definitions,dict) else None,
                    'meta_boxes':sorted([{'identity':r.get('identity'),'option_sources':r.get('option_sources'),
                                           'coverage':r.get('coverage')} if isinstance(r,dict) else None
                                          for r in inventory['jet_meta_boxes']],key=digest)
                    if isinstance(inventory.get('jet_meta_boxes'),list) else None}
        if field == 'jet_definition_families':
            value=inventory.get(field)
            if not isinstance(value,dict):return None
            keys=set(definition_kinds[check])
            if check=='post_taxonomy_schema':
                keys.update(k for k in value if k.startswith('unclassified:'))
            return {k:sorted(value.get(k,[]),key=digest) for k in sorted(keys)}
        if field == 'jet_definitions' and isinstance(inventory.get('jet_definition_families'),dict):
            # Mixed native table no longer fingerprints unrelated query/page rows.
            return {k:v for k,v in inventory.get(field,{}).items() if k!='jet_post_types'}
        if field == 'resources' and check in resource_kinds:
            kinds=resource_kinds[check]
            rows=[r for r in inventory.get('resources',[]) if r.get('type') in kinds]
            meta=inventory.get('resource_meta_keys') or {}
            return {'rows':sorted(rows,key=digest),
                    'meta_keys':{k:sorted(meta[k]) if isinstance(meta.get(k),list) else None for k in kinds}}
        if field == 'elementor_binding_evidence':
            return sorted([{'slug':r.get('slug'),'kind':r.get('kind'),'lang':r.get('lang'),
                            'bindings':r.get('elementor_bindings')}
                           for r in inventory['resources'] if r.get('type')=='elementor_library'],key=digest)
        if field in ('jet_meta_boxes','fluent_form_definitions'):
            value=inventory.get(field)
            return sorted(value,key=digest) if isinstance(value,list) else None
        if field in ('registered_widgets','registered_dynamic_tags','definition_option_names','languages'):
            value=inventory.get(field)
            return sorted(value) if isinstance(value,list) else value
        return inventory.get(field)
    fingerprints = {}
    for check, lanes in mapping.items():
        fields = sorted({field for lane in lanes for field in inputs.get(lane,(lane,))})
        fingerprints[check] = digest([[field,observation(source,field,check),
                                      observation(target,field,check)] for field in fields])
    scope_parts=[source['site_uuid'],target['site_uuid'],expected_origin,digest(policy)]
    if expected_environment!='staging':scope_parts.append(expected_environment)
    scope=digest(scope_parts)
    baseline = None
    if previous is not None:
        if previous.get('scope') != scope or not isinstance(previous.get('fingerprints'),dict):
            raise ValueError('INVENTORY_BASELINE_SCOPE_MISMATCH')
        baseline = previous['fingerprints']
    affected = schedule(checks,policy.get('check_dependencies',{}),fingerprints,baseline)
    return {'contract':'mad4b.company.resource.reconcile.observation.v1','source_site_uuid':source['site_uuid'],'target_site_uuid':target['site_uuid'],'target_origin':expected_origin,'target_environment':expected_environment,'source_inventory_sha256':digest(source),'target_inventory_sha256':digest(target),'policy_sha256':digest(policy),'observations':observations,'checks':checks,'reinspection_order':affected,'inventory_baseline':{'scope':scope,'fingerprints':fingerprints},'read_only':True,'authorizing':False,'mutation_performed':False,'reconcile_closure_accepted':False}
if __name__=='__main__':
    parser = argparse.ArgumentParser()
    for name in ('source', 'target', 'policy'):
        parser.add_argument('--' + name, type=Path, required=True)
    parser.add_argument('--target-uuid', required=True)
    parser.add_argument('--target-origin', required=True)
    parser.add_argument('--target-environment', default='staging')
    parser.add_argument('--previous-report', type=Path)
    args = parser.parse_args()
    previous = None
    if args.previous_report:
        previous = json.loads(args.previous_report.read_text())['inventory_baseline']
    inputs = [json.loads(path.read_text()) for path in (args.source, args.target, args.policy)]
    report = plan(*inputs, args.target_uuid, args.target_origin, previous,
                  expected_environment=args.target_environment)
    print(json.dumps(report, ensure_ascii=False, indent=2))
