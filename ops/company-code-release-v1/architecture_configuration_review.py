"""Join the original read-only configuration inventory to immutable source evidence."""
import hashlib
import json
from collections import Counter, defaultdict

CONTRACT='mad4b.company.resource.inventory.readonly.v1'

def review_configuration(graph, snapshot, identity):
    if (snapshot.get('contract')!=CONTRACT or snapshot.get('enrolled') is not True
            or not all(isinstance(identity.get(k),str) and identity[k] and snapshot.get(k)==identity[k]
                       for k in ('site_uuid','origin','environment'))):
        raise ValueError('CONFIGURATION_SITE_IDENTITY_MISMATCH')
    files={}; definitions=defaultdict(set); resource_edges=defaultdict(list)
    for e in graph['edges']:
        if e['relation']=='CONTAINS': files[e['target']]={'placement':e['source'],'blob':e.get('evidence',{}).get('blob')}
        elif e['relation']=='DEFINES_SYMBOL' and e.get('evidence',{}).get('source_role')!='TEST_CANDIDATE': definitions[e['target']].add(e['source'])
        elif e['relation'] in ('REGISTERS','READS','WRITES','CONSUMES') and e.get('evidence',{}).get('source_role')!='TEST_CANDIDATE':
            resource_edges[e['target']].append({'source_file':e['source'],'relation':e['relation'],'line':e.get('evidence',{}).get('line')})
    providers=[]; availability={}; counts=Counter(); definitions_out=[]; bindings=[]; fields=defaultdict(list)
    for kind,registry_key,provider_key in [('widget','registered_widgets','registered_widget_providers'),('dynamic_tag','registered_dynamic_tags','registered_dynamic_tag_providers')]:
        registry=snapshot.get(registry_key); observed=snapshot.get(provider_key)
        availability[kind]=isinstance(registry,list)
        if not availability[kind]: continue
        if len(registry)!=len(set(registry)): raise ValueError('DUPLICATE_REGISTRY_IDENTITY')
        for name in sorted(registry):
            row=(observed or {}).get(name,{}) if isinstance(observed,dict) else {}
            path=row.get('source_path'); symbol='php_class:'+str(row.get('class','')); source='source_file:'+str(path); meta=files.get(source)
            state=row.get('state','PROVIDER_NOT_OBSERVED')
            if state=='UNRESOLVED_PROVIDER': state='PROVIDER_NOT_OBSERVED'
            if row.get('state')=='REFLECTED_SOURCE':
                if meta is None: state='SOURCE_OUTSIDE_GIT_INVENTORY'
                elif not row.get('git_blob_candidate') or meta['blob']!=row['git_blob_candidate']: state='SOURCE_BLOB_DRIFT'
                elif source not in definitions[symbol]: state='CLASS_DEFINITION_UNRESOLVED'
                else: state='EXACT_SOURCE_PROVIDER_MATCH'
            counts[state]+=1
            providers.append({'kind':kind,'name':name,'state':state,'class':row.get('class'),'source_path':path,
                              'placement_candidate':meta['placement'] if state=='EXACT_SOURCE_PROVIDER_MATCH' else None,'transfer_authorized':False})
    families=snapshot.get('jet_definition_families'); jet=snapshot.get('jet_definitions') or {}
    collection={**(families if isinstance(families,dict) else {}),'taxonomy':jet.get('jet_taxonomies'),'meta_box':snapshot.get('jet_meta_boxes')}
    local_definitions=defaultdict(list); option_links=[]
    for family,rows in sorted(collection.items()):
        if not isinstance(rows,list): continue
        identities=Counter(r.get('identity',r.get('slug')) for r in rows)
        for row in rows:
            name=row.get('identity',row.get('slug')); kind=row.get('identity_kind','slug' if family=='taxonomy' else 'unknown')
            state='OBSERVED_IDENTITY' if name and kind=='slug' and identities[name]==1 else 'AMBIGUOUS_OR_LABEL_ONLY'
            local_id=row.get('local_id')
            if not isinstance(local_id,str) or not local_id.isdigit() or local_id.startswith('0'): local_id=None
            rid=json.dumps([snapshot['site_uuid'],family,name,row.get('definition_sha256'),local_id],separators=(',',':'))
            if local_id: local_definitions[(family,local_id)].append(rid)
            mapped=[]
            for field,typ in sorted((row.get('field_types') or {}).items()):
                # The key is a candidate, not proof of a particular post ID or storage encoding.
                key=field.replace('~1','/').replace('~0','~') if '/' not in field else None
                domains=['term_meta_key'] if family=='taxonomy' else ['post_meta_key'] if family=='post_type' else []
                matches=[{'resource':d+':'+key,'source_edges':resource_edges[d+':'+key]} for d in domains if key is not None and d+':'+key in resource_edges]
                mapped.append({'field':field,'type':typ,'source_key_candidates':matches})
                if key is not None: fields[key].append({'definition':rid,'family':family,'name':name})
            definitions_out.append({'identity':rid,'family':family,'name':name,'state':state,'local_id':local_id,'native_status':row.get('native_status'),'glossary_option_count':row.get('glossary_option_count'),'fields':mapped,'option_sources_observed':isinstance(row.get('option_sources'),dict) or row.get('option_sources')==[],'field_inventory_observed':isinstance(row.get('field_types'),dict),'transfer_authorized':False})
            sources=row.get('option_sources')
            if isinstance(sources,dict):
                for field,desc in sorted(sources.items()):
                    option_links.append({'definition':rid,'field':field,'declaration':desc})
    taxonomies=snapshot.get('taxonomies') or {}
    hook_providers=snapshot.get('option_source_providers'); option_providers=[]; provider_index=defaultdict(list)
    for row in hook_providers if isinstance(hook_providers,list) else []:
        source_file='source_file:'+str(row.get('source_path')); meta=files.get(source_file)
        state=row.get('state')
        if state=='REFLECTED_SOURCE':
            state='SOURCE_OUTSIDE_GIT_INVENTORY' if meta is None else ('EXACT_SOURCE_BYTES_MATCH' if row.get('git_blob_candidate')==meta['blob'] else 'SOURCE_BLOB_DRIFT')
        provider_class=row.get('provider_class_source') or {}
        class_meta=files.get('source_file:'+str(provider_class.get('source_path')))
        class_state=provider_class.get('state')
        if class_state=='REFLECTED_SOURCE':
            class_state='SOURCE_OUTSIDE_GIT_INVENTORY' if class_meta is None else ('EXACT_SOURCE_BYTES_MATCH' if class_meta['blob']==provider_class.get('git_blob_candidate') else 'SOURCE_BLOB_DRIFT')
        record={**row,'source_match_state':state,'provider_class_match_state':class_state,'transfer_authorized':False}
        index=len(option_providers); option_providers.append(record)
        if row.get('state')!='REFLECTED_SOURCE':continue
        if row.get('source_name'):provider_index[row['source_name']].append({'provider_index':index,'evidence':'REGISTERED_OBJECT_SOURCE_NAME'})
        for candidate in row.get('selector_candidates',[]):
            provider_index[candidate].append({'provider_index':index,'evidence':'LEXICAL_CALLBACK_SELECTOR'})
    for link in option_links:
        desc=link['declaration']; source=desc.get('source'); target=None; candidates=[]
        if source in ('glossary','query'):
            target=desc.get(source+'_id'); candidates=local_definitions.get((source,target),[])
            state='LOCAL_REFERENCE_MATCH' if len(candidates)==1 else 'AMBIGUOUS_LOCAL_REFERENCE' if candidates else 'LOCAL_REFERENCE_UNRESOLVED'
        elif source=='taxonomy':
            target=desc.get('taxonomy'); state='REGISTERED_TAXONOMY_MATCH' if target in taxonomies else 'LOCAL_REFERENCE_UNRESOLVED'
        elif source in ('manual','manual_bulk'): state='STORED_MANUAL_DECLARATION'
        elif source is None: state='SOURCE_UNSPECIFIED'
        else: state='EXTENSION_SOURCE_REVIEW'
        original_state=state
        # The standard select/radio/checkbox render path is known, but
        # extensions may consume these settings on any type. Preserve evidence.
        if state=='LOCAL_REFERENCE_UNRESOLVED' and desc.get('field_type') in ('text','posts','map'):
            state='NON_STANDARD_CHOICE_FIELD_REVIEW'
        elif state=='LOCAL_REFERENCE_UNRESOLVED' and target is None:
            state='MISSING_LOCAL_REFERENCE'
        elif state=='LOCAL_REFERENCE_UNRESOLVED':
            state='LOCAL_REFERENCE_NOT_FOUND'
        elif state=='SOURCE_UNSPECIFIED' and desc.get('manual_option_count',0) and provider_index.get('manual'):
            state='LEGACY_MANUAL_PROVIDER_CANDIDATE'
        elif state=='EXTENSION_SOURCE_REVIEW' and provider_index.get(source):
            state='REGISTERED_EXTENSION_PROVIDER_CANDIDATE'
        link.update(reference_state=state,original_reference_state=original_state,local_reference=target,definition_candidates=candidates,
                    provider_candidates=provider_index.get('manual' if state=='LEGACY_MANUAL_PROVIDER_CANDIDATE' else source,[]),
                    effective_options_verified=False,cross_site_identity_verified=False,transfer_authorized=False)
    registered={(r['kind'],r['name']):r for r in providers}
    for row in snapshot.get('resources',[]):
        if row.get('type')!='elementor_library': continue
        data=row.get('elementor_bindings'); conditions=row.get('theme_conditions')
        refs=[]
        if isinstance(data,dict):
            for ref in data.get('candidate_references',[]):
                candidates=fields.get(ref.get('field'),[])
                if ref.get('taxonomy'): candidates=[c for c in candidates if c['family']=='taxonomy' and c['name']==ref['taxonomy']]
                refs.append({'tag':ref.get('tag'),'field':ref.get('field'),'taxonomy':ref.get('taxonomy'),'definition_candidates':candidates,'semantic_binding_verified':False})
        used=[]
        if isinstance(data,dict):
            for kind,key in [('widget','widgets'),('dynamic_tag','tags')]:
                for name in data.get(key,[]):
                    used.append({'kind':kind,'name':name,'state':registered.get((kind,name),{}).get('state','NOT_REGISTERED_IN_OBSERVATION' if availability[kind] else 'REGISTRY_UNOBSERVED')})
        bindings.append({'local_id':row.get('id'),'slug':row.get('slug'),'language':row.get('lang'),'template_kind':row.get('kind'),'bindings_observed':isinstance(data,dict),'used_providers':used,'field_references':refs,'condition_count':len(conditions) if isinstance(conditions,list) else None,'unresolved_tag_count':data.get('unresolved_tag_count') if isinstance(data,dict) else None})
    policy=snapshot.get('wpml_translation_policy') or {}; translations=[]
    for key,value in sorted((policy.get('custom_fields_translation') or {}).items()):
        translations.append({'field':key,'policy_value':value,'definition_candidates':fields.get(key,[]),'source_key_candidates':[d+':'+key for d in ('post_meta_key','term_meta_key') if d+':'+key in resource_edges],'ownership_verified':False})
    return {'contract':'mad4b.architecture.configuration-review.v1','source_commit':graph['source_commit'],'identity':{k:identity[k] for k in ('site_uuid','origin','environment')},'snapshot_sha256':hashlib.sha256(json.dumps(snapshot,sort_keys=True,separators=(',',':')).encode()).hexdigest(),'provider_counts':dict(counts),'providers':providers,'jet_definitions':definitions_out,'option_source_providers':option_providers,'option_source_provider_registry_observed':isinstance(hook_providers,list),'option_source_links':option_links,'option_source_counts':dict(Counter(x['reference_state'] for x in option_links)),'templates':bindings,'wpml':{'languages':snapshot.get('languages'),'default_language':snapshot.get('default_language'),'field_policies':translations},'coverage':{'jet_families_observed':isinstance(families,dict),'elementor_registry_observed':availability,'glossary_definitions_verified':False,'effective_display_conditions_verified':False,'option_sources_verified':False},'ownership_certified':False,'transfer_authorized':False}
