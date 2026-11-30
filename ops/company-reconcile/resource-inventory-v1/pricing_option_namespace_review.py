"""Review physical keys of one observed prefixed options page, without values or writes."""
import re
from compare import digest

IDENT=re.compile(r'[A-Za-z0-9_-]+')
CONTRACT='travel.pricing-option-namespace-observation.v1'

def names(value):
    if (not isinstance(value,list) or any(not isinstance(x,str) or not IDENT.fullmatch(x) for x in value)
        or len(value)!=len(set(value))):
        raise ValueError('INVALID_OR_DUPLICATE_FIELD_IDENTITY')
    return set(value)

def review(observation):
    if observation.get('contract')!=CONTRACT or observation.get('read_only') is not True:
        raise ValueError('NATIVE_NAMESPACE_OBSERVATION_REQUIRED')
    old,new=observation.get('source_slug'),observation.get('destination_slug')
    if any(not isinstance(x,str) or not IDENT.fullmatch(x) for x in (old,new)) or old==new:
        raise ValueError('DISTINCT_PAGE_IDENTITIES_REQUIRED')
    if observation.get('storage_type')!='separate' or observation.get('option_prefix') is not True:
        raise ValueError('PREFIXED_SEPARATE_STORAGE_REQUIRED')
    stored=names(observation.get('stored_fields'));runtime=names(observation.get('runtime_fields'))
    prepared=names(observation.get('prepared_fields'))
    if not {'tax_percent','service_fee_percent','pricing_engine_enabled'}<=stored&runtime:
        raise ValueError('PRICING_SIGNATURE_MISSING')
    if type(observation.get('destination_registered')) is not bool:
        raise ValueError('DESTINATION_REGISTRATION_UNVERIFIED')
    rows=observation.get('physical_options')
    if not isinstance(rows,list):raise ValueError('PHYSICAL_OPTION_INVENTORY_REQUIRED')
    source={};destination=set();seen=set();other=[]
    for row in rows:
        if not isinstance(row,dict) or set(row)!={'name','bytes','autoload'}:
            raise ValueError('OPTION_METADATA_ONLY_REQUIRED')
        n=row['name']
        if (not isinstance(n,str) or not IDENT.fullmatch(n) or n in seen
            or type(row['bytes']) is not int or row['bytes']<0 or not isinstance(row['autoload'],str)):
            raise ValueError('OPTION_METADATA_INVALID')
        seen.add(n)
        if n==old:other.append(n)
        elif n==new or n.startswith(new+'_'):destination.add(n)
        elif n.startswith(old+'_'):
            suffix=n[len(old)+1:]
            if not IDENT.fullmatch(suffix):raise ValueError('OPTION_SUFFIX_INVALID')
            source[suffix]=row
        else:raise ValueError('OPTION_OUTSIDE_OBSERVED_NAMESPACE')
    mapped=[]
    for field,row in sorted(source.items()):
        target=new+'_'+field
        if len(target.encode())>191:raise ValueError('DESTINATION_OPTION_NAME_TOO_LONG')
        mapped.append({'source':row['name'],'destination':target,'observed_bytes':row['bytes'],
                       'autoload':row['autoload'],'runtime_field_observed':field in runtime,
                       'prepared_key_observed':field in prepared,
                       'state':'DESTINATION_EXISTS' if target in destination else 'CANDIDATE_REVIEW',
                       'value_copy_authorized':False})
    return {'contract':'travel.pricing-option-namespace-review.v1',
            'observation_sha256':digest(observation),
            'state':'CONFLICT_REVIEW' if destination or other or observation['destination_registered'] else 'MAPPING_REVIEW_ONLY',
            'source_slug':old,'destination_slug':new,'stored_field_count':len(stored),
            'runtime_field_count':len(runtime),'prepared_key_count':len(prepared),
            'physical_option_count':len(source),'physical_bytes':sum(r['bytes'] for r in source.values()),
            'outside_runtime':sorted(set(source)-runtime),
            'runtime_without_physical_option':sorted(runtime-set(source)),
            'destination_existing_keys':sorted(destination),'source_group_keys':sorted(other),
            'mapping':mapped,'raw_value_equality_verified':False,'consumer_migration_verified':False,
            'schema_change_authorized':False,'authorizing':False,'mutation_performed':False}
