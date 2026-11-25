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
def field_type_drift(source, target):
    changes = []
    compared = 0
    unavailable = 0
    for identity in sorted(source.keys() & target.keys()):
        left, right = source[identity], target[identity]
        if len(left) != 1 or len(right) != 1:
            unavailable += 1
            continue
        a, b = left[0].get('field_types'), right[0].get('field_types')
        if not isinstance(a, dict) or not isinstance(b, dict):
            unavailable += 1
            continue
        compared += 1
        for name in sorted(a.keys() | b.keys()):
            if a.get(name) != b.get(name):
                changes.append({'definition': identity[0], 'field': name,
                                'source_type': a.get(name), 'target_type': b.get(name)})
    return {'matched_definitions_compared': compared, 'matched_definitions_unresolved': unavailable,
            'differences': changes, 'mutation_eligible': False}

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


def plan(source,target,policy,expected_uuid,expected_origin,previous=None,*,expected_environment="staging"):
    if policy.get('contract')!='mad4b.company-start-reconcile-completeness.v1':raise ValueError('POLICY_CONTRACT_INVALID')
    if source.get('contract')!=CONTRACT or target.get('contract')!=CONTRACT:raise ValueError('INVENTORY_CONTRACT_INVALID')
    if source.get('origin')!='https://tours.dev.mad4b.com' or source.get('enrolled') is not True or target.get('enrolled') is not True or target.get('site_uuid')!=expected_uuid or target.get('origin')!=expected_origin or target.get('environment')!=expected_environment or not isinstance(expected_environment,str) or not expected_environment or expected_uuid==source.get('site_uuid'):raise ValueError('TARGET_OR_SOURCE_IDENTITY_MISMATCH')
    observations={}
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
        'jetengine_queries_options':('query','options_page','relation'),
    }
    for check in definition_kinds:
        mapping[check].append('jet_definition_families')
    for row in checks:
        row['observation_keys']=mapping.get(row['check'],[])
    def observation(inventory, field, check):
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
    p=argparse.ArgumentParser();p.add_argument('--source',type=Path,required=True);p.add_argument('--target',type=Path,required=True);p.add_argument('--policy',type=Path,required=True);p.add_argument('--target-uuid',required=True);p.add_argument('--target-origin',required=True);a=p.parse_args()
    print(json.dumps(plan(*[json.loads(x.read_text()) for x in (a.source,a.target,a.policy)],a.target_uuid,a.target_origin),ensure_ascii=False,indent=2))
