"""Compare registered option key presence only under the existing preservation policy."""
from compare import digest
from database_native_declarations import _collect_fixed
CONTRACT='mad4b.database.option-storage-observation.v1'
def validate(doc,identity):
    if (doc.get('contract')!=CONTRACT or doc.get('state')!='REGISTERED_PAGES_OBSERVED'
        or any(doc.get(k)!=identity[k] for k in ('site_uuid','origin','environment'))
        or doc.get('enrolled') is not True or doc.get('read_only') is not True
        or any(doc.get(k) is not False for k in ('authorizing','mutation_performed','values_read'))
        or not isinstance(doc.get('pages'),dict)):
        raise ValueError('OPTION_STORAGE_OBSERVATION_UNAVAILABLE')
    for slug,page in doc['pages'].items():
        if (not isinstance(slug,str) or not isinstance(page,dict)
            or page.get('storage_type') not in ('default','separate')
            or type(page.get('option_prefix')) is not bool
            or not isinstance(page.get('fields'),dict)
            or type(page.get('excluded_field_count')) is not int or page['excluded_field_count']<0):
            raise ValueError('OPTION_STORAGE_LAYOUT_INVALID')
        if page['storage_type']=='default':
            if page['fields'] or type(page.get('group_present')) is not bool or type(page.get('group_key_ambiguous')) is not bool:
                raise ValueError('OPTION_STORAGE_GROUP_INVALID')
        elif page.get('group_present') is not None or page.get('group_key_ambiguous') is not None:
            raise ValueError('OPTION_STORAGE_SEPARATE_INVALID')
        for field,row in page['fields'].items():
            if not isinstance(field,str) or not isinstance(row,dict) or set(row)!={'present','ambiguous_key'} or any(type(v) is not bool for v in row.values()):
                raise ValueError('OPTION_STORAGE_FIELD_INVALID')
    return doc

def review(source,target,policy):
    if (policy.get('contract')!='mad4b.company-start-reconcile-completeness.v1'
        or any(policy.get('field_inheritance',{}).get(k)!='preserve' for k in ('stored_value','company_option_activation','company_text'))):
        raise ValueError('ORIGINAL_PRESERVATION_POLICY_REQUIRED')
    if source['site_uuid']==target['site_uuid']:raise ValueError('DISTINCT_TARGET_REQUIRED')
    a,b=source['pages'],target['pages'];rows=[]
    for slug in sorted(a.keys()|b.keys()):
        x,y=a.get(slug),b.get(slug)
        state=('PRESERVE_TARGET_ONLY' if x is None else 'MISSING_PAGE_DEFINITION_REVIEW' if y is None else
               'STORAGE_LAYOUT_DIFFERS' if (x['storage_type'],x['option_prefix'])!=(y['storage_type'],y['option_prefix']) else
               'AMBIGUOUS_GROUP_KEY_REVIEW' if x.get('group_key_ambiguous') or y.get('group_key_ambiguous') else 'PRESENCE_REVIEW_ONLY')
        fields=[]
        if x and y and state=='PRESENCE_REVIEW_ONLY':
            for name in sorted(x['fields'].keys()|y['fields'].keys()):
                l,r=x['fields'].get(name),y['fields'].get(name)
                fields.append({'field':name,'source':l,'target':r,
                    'state':'AMBIGUOUS_KEY_REVIEW' if any(q and q['ambiguous_key'] for q in (l,r)) else
                    'PRESERVE_TARGET_ONLY' if l is None else 'MISSING_DEFINITION_REVIEW' if r is None else
                    'PRESENCE_DIFFERS' if l['present']!=r['present'] else 'PRESENCE_MATCH',
                    'value_copy_authorized':False})
        rows.append({'page':slug,'state':state,'source_group_present':x['group_present'] if x else None,
                    'target_group_present':y['group_present'] if y else None,'fields':fields,'preserve_stored_values':True})
    return {'contract':'mad4b.database.option-storage-review.v1','source_site_uuid':source['site_uuid'],
        'target_site_uuid':target['site_uuid'],'target_environment':target['environment'],
        'source_sha256':digest(source),'target_sha256':digest(target),'policy_sha256':digest(policy),'pages':rows,
        'source_unresolved_pages':source['unresolved_pages'],'target_unresolved_pages':target['unresolved_pages'],
        'values_compared':False,'authorizing':False,'mutation_performed':False}

def collect(identity,policy,binding):
    return validate(_collect_fixed(identity,policy,binding,'option_storage'),identity)
