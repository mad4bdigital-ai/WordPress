"""Fixed schema-only local observation through existing registered reader.

No new transport, policy mutation, arbitrary SQL, or change to the pinned
remote inventory payload. Reports structural metadata, not table row data.
"""
import argparse
import json
from pathlib import Path
import live_inventory as live
from compare import digest

CONTRACT = 'mad4b.database.structural-census.v1'
HERE = Path(__file__).resolve().parent
FAMILIES = ('table','columns','indexes','constraints','keys')


class CensusDeferred(RuntimeError):
    pass


def validate(snapshot, identity):
    if (not isinstance(snapshot,dict) or snapshot.get('contract')!=CONTRACT
            or snapshot.get('enrolled') is not True or snapshot.get('read_only') is not True
            or snapshot.get('authorizing') is not False
            or snapshot.get('complete_schema_verified') is not False
            or any(snapshot.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
            or not isinstance(snapshot.get('tables'),dict)):
        raise ValueError('SCHEMA_CENSUS_IDENTITY_OR_CONTRACT_MISMATCH')
    for name,row in snapshot['tables'].items():
        if (not isinstance(name,str) or not name or not isinstance(row,dict)
                or set(row)!=set(FAMILIES) or not isinstance(row['table'],dict)
                or any(not isinstance(row[k],list) for k in FAMILIES[1:])
                or not row['columns']):
            raise ValueError('SCHEMA_CENSUS_METADATA_INVALID')
    return snapshot


def local_snapshot(identity,policy,binding):
    key=identity['company']+':'+identity['environment']
    scope=policy['scopes'].get(key)
    selected=live.reader_selection(identity,scope,binding)
    if selected not in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ'):
        raise ValueError('ORIGINAL_LOCAL_SCHEMA_READER_NOT_QUALIFIED')
    # Central source also requires an exact local runtime binding and the
    # existing host operator scope; no central-name shortcut.
    if (not isinstance(scope,dict) or scope.get('allow_operator') is not True
            or not isinstance(binding,dict) or binding.get('transport_kind')
            or binding.get('site_uuid')!=identity['site_uuid']
            or binding.get('canonical_origin')!=identity['origin']):
        raise ValueError('EXACT_LOCAL_SCHEMA_BINDING_REQUIRED')
    if any(scope.get(k) not in (None,'',identity[v])
           for k,v in (('site_uuid','site_uuid'),('canonical_origin','origin'))):
        raise ValueError('LOCAL_SCHEMA_SCOPE_IDENTITY_CONFLICT')
    m=live.local_operator()
    row={'site_uuid':identity['site_uuid'],'canonical_origin':identity['origin'],'environment':identity['environment']}
    try:
        container,before=m.exact_container(row)
        snapshot=m.wp(container,['eval',(HERE/'database-schema-read.php').read_text().removeprefix('<?php')],75)
        after=m.origin_proof(container)
    except m.Deferred as exc:
        raise CensusDeferred('ORIGINAL_SCHEMA_READER_DEFERRED') from exc
    except m.Blocked as exc:
        raise ValueError('ORIGINAL_SCHEMA_READER_BLOCKED') from exc
    if after!=before:
        raise ValueError('SCHEMA_PROFILE_CHANGED_DURING_READ')
    return validate(snapshot,identity)


def column_review(left,right):
    # Structural diagnostics only: use observed column identities and
    # attribute names, never return default values or infer provider ownership.
    result={'state':'TABLE_PAIR_NOT_OBSERVED','source_only':[],'target_only':[],
            'different':[],'order_differs':None,'complete_schema_verified':False}
    if left is None or right is None:
        return result
    def index(row):
        columns=row.get('columns')
        if not isinstance(columns,list) or not columns:
            return None
        out={}
        for column in columns:
            if not isinstance(column,dict):
                return None
            name=column.get('COLUMN_NAME')
            if not isinstance(name,str) or not name or name in out:
                return None
            out[name]=column
        return out
    a,b=index(left),index(right)
    if a is None or b is None:
        result['state']='COLUMN_IDENTITY_UNRESOLVED'
        return result
    result['source_only']=sorted(a.keys()-b.keys())
    result['target_only']=sorted(b.keys()-a.keys())
    for name in sorted(a.keys()&b.keys()):
        x,y=a[name],b[name]
        attrs=sorted(k for k in x.keys()|y.keys() if k not in x or k not in y or x[k]!=y[k])
        if attrs:
            result['different'].append({'column':name,'attributes':attrs})
    common=a.keys()&b.keys()
    result['order_differs']=[k for k in a if k in common]!=[k for k in b if k in common]
    result['state']='OBSERVED_COLUMN_DIFFERENCES' if any(result[k] for k in ('source_only','target_only','different','order_differs')) else 'OBSERVED_COLUMN_MATCH'
    return result


def structural_member_review(left,right,family,name_key,position_key=None):
    # Compare observed identities and attribute names only. This does not
    # establish semantic index equivalence or a complete migration contract.
    result={'state':'TABLE_PAIR_NOT_OBSERVED','source_only':[],'target_only':[],
            'different':[],'complete_schema_verified':False}
    if left is None or right is None:
        return result
    def index(table):
        rows=table.get(family)
        if not isinstance(rows,list):
            return None
        out={}
        for row in rows:
            if not isinstance(row,dict):
                return None
            name=row.get(name_key)
            if not isinstance(name,str) or not name:
                return None
            if position_key is None:
                if name in out:
                    return None
                out[name]=row
            else:
                raw=row.get(position_key)
                if type(raw) is int and raw>0:
                    pos=raw
                elif isinstance(raw,str) and raw.isascii() and raw.isdigit() and len(raw)<=9 and int(raw)>0:
                    pos=int(raw)
                else:
                    return None
                members=out.setdefault(name,{})
                if pos in members:
                    return None
                members[pos]=row
        if position_key is not None and any(
                sorted(members)!=list(range(1,len(members)+1)) for members in out.values()):
            return None
        return out
    a,b=index(left),index(right)
    if a is None or b is None:
        result['state']='IDENTITY_UNRESOLVED'
        return result
    result['source_only']=sorted(a.keys()-b.keys())
    result['target_only']=sorted(b.keys()-a.keys())
    def attributes(x,y):
        return sorted(k for k in x.keys()|y.keys() if k not in x or k not in y or x[k]!=y[k])
    for name in sorted(a.keys()&b.keys()):
        x,y=a[name],b[name]
        if position_key is None:
            changed=attributes(x,y)
            if changed:
                result['different'].append({'name':name,'attributes':changed})
        else:
            removed=sorted(x.keys()-y.keys())
            added=sorted(y.keys()-x.keys())
            changes=[]
            for pos in sorted(x.keys()&y.keys()):
                changed=attributes(x[pos],y[pos])
                if changed:
                    changes.append({'position':pos,'attributes':changed})
            if removed or added or changes:
                result['different'].append({'name':name,'source_only_positions':removed,
                    'target_only_positions':added,'member_differences':changes})
    result['state']='OBSERVED_DIFFERENCES' if any(result[k] for k in ('source_only','target_only','different')) else 'OBSERVED_MATCH'
    return result


def reference_review(snapshot):
    # Independent, site-local metadata observations; not an execution graph.
    tables=snapshot['tables']
    columns={}
    for name,row in tables.items():
        counts={}
        for col in row.get('columns',[]):
            key=col.get('COLUMN_NAME') if isinstance(col,dict) else None
            if isinstance(key,str) and key:
                counts[key]=counts.get(key,0)+1
        columns[name]=counts
    refs=[];dependents={}
    for name,row in sorted(tables.items()):
        for key in row.get('keys',[]):
            if not isinstance(key,dict):
                refs.append({'table':name,'state':'REFERENCE_METADATA_UNOBSERVED'})
                continue
            scope=key.get('reference_scope')
            target=key.get('reference_table')
            local_col=key.get('COLUMN_NAME')
            target_col=key.get('REFERENCED_COLUMN_NAME')
            if scope=='none' and target is None and target_col is None:
                continue
            if scope=='external_or_unresolved':
                state='EXTERNAL_OR_UNRESOLVED'
            elif scope!='same_site_prefix':
                state='REFERENCE_SCOPE_UNOBSERVED'
            elif not isinstance(local_col,str) or not local_col or not columns[name].get(local_col):
                state='LOCAL_COLUMN_UNOBSERVED'
            elif columns[name][local_col]!=1:
                state='LOCAL_COLUMN_AMBIGUOUS'
            elif not isinstance(target,str) or target not in tables:
                state='REFERENCED_TABLE_UNOBSERVED'
            elif not isinstance(target_col,str) or not target_col or not columns[target].get(target_col):
                state='REFERENCED_COLUMN_UNOBSERVED'
            elif columns[target][target_col]!=1:
                state='REFERENCED_COLUMN_AMBIGUOUS'
            else:
                state='LOCAL_COLUMN_PAIR_OBSERVED'
                dependents.setdefault(target,set()).add(name)
            refs.append({'table':name,'constraint':key.get('CONSTRAINT_NAME'),
                         'column':local_col,'reference_table':target if scope=='same_site_prefix' else None,
                         'reference_column':target_col if scope=='same_site_prefix' else None,
                         'state':state})
    return {'references':refs,'direct_dependents':{k:sorted(v) for k,v in sorted(dependents.items())},
            'dependency_closure_verified':False,'authorizing':False}


def dependency_impact(snapshot,references,seeds):
    # One multi-source traversal per site. Distances are minimum hop counts
    # over observed pairs, not proof of application or migration dependencies.
    from collections import deque
    roots=sorted(set(seeds)&snapshot['tables'].keys())
    distances={name:0 for name in roots}
    pending=deque(roots)
    while pending:
        name=pending.popleft()
        for child in references['direct_dependents'].get(name,[]):
            if child not in distances:
                distances[child]=distances[name]+1
                pending.append(child)
    affected=[{'table':name,'distance':distance}
              for name,distance in sorted(distances.items(),key=lambda item:(item[1],item[0]))
              if distance>0]
    return {'seed_tables':roots,'affected_tables':affected,'visited_count':len(distances),
            'unresolved_reference_count':sum(r['state']!='LOCAL_COLUMN_PAIR_OBSERVED'
                                             for r in references['references']),
            'scope':'observed_site_local_column_pairs',
            'dependency_closure_verified':False,'authorizing':False}


def compare(source,target):
    a,b=source['tables'],target['tables']
    rows=[]
    for name in sorted(a.keys()|b.keys()):
        l,r=a.get(name),b.get(name)
        differences=[] if l is None or r is None else [k for k in FAMILIES if l[k]!=r[k]]
        state=('SOURCE_ONLY_PROVIDER_REVIEW' if r is None else
               'PRESERVE_TARGET_ONLY' if l is None else
               'METADATA_DIFFERENCE_REVIEW' if differences else 'OBSERVED_METADATA_MATCH')
        rows.append({'table':name,'state':state,'different_families':differences,
                     'column_review':column_review(l,r),
                     'index_review':structural_member_review(l,r,'indexes','INDEX_NAME','SEQ_IN_INDEX'),
                     'constraint_review':structural_member_review(l,r,'constraints','CONSTRAINT_NAME'),
                     'key_review':structural_member_review(l,r,'keys','CONSTRAINT_NAME','ORDINAL_POSITION'),
                     'source_sha256':digest(l) if l is not None else None,
                     'target_sha256':digest(r) if r is not None else None,
                     'ddl_ready':False})
    references={'source':reference_review(source),'target':reference_review(target)}
    seeds=[r['table'] for r in rows if r['state']!='OBSERVED_METADATA_MATCH']
    impact={'source':dependency_impact(source,references['source'],seeds),
            'target':dependency_impact(target,references['target'],seeds)}
    return {'contract':'mad4b.database.structural-census-comparison.v1',
            'source_site_uuid':source['site_uuid'],'target_site_uuid':target['site_uuid'],
            'target_origin':target['origin'],'target_environment':target['environment'],
            'source_inventory_sha256':digest(source),'target_inventory_sha256':digest(target),
            'source_count':len(a),'target_count':len(b),'tables':rows,
            'reference_review':references,'dependency_impact':impact,
            'complete_schema_verified':False,'provider_ownership_verified':False,
            'read_only':True,'authorizing':False,'mutation_performed':False}


def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('--company',required=True)
    parser.add_argument('--environment',choices=('staging','production'),required=True)
    args=parser.parse_args()
    registry=live.registered_environments()
    m,policy=live.host_reader()
    bindings=live.local_bindings(m)
    target=args.company+':'+args.environment
    source='tours-central:staging'
    if target==source or target not in registry:
        raise ValueError('EXACT_DISTINCT_REGISTERED_TARGET_REQUIRED')
    try:
        a=local_snapshot(registry[source],policy,bindings.get(source))
        b=local_snapshot(registry[target],policy,bindings.get(target))
    except CensusDeferred:
        print(json.dumps({'contract':'mad4b.database.structural-census-comparison.v1',
                          'state':'DEFERRED','reason':'ORIGINAL_SCHEMA_READER_DEFERRED',
                          'target':target,'read_only':True,'authorizing':False,
                          'complete_schema_verified':False,'mutation_performed':False}))
        return 75
    print(json.dumps(compare(a,b),ensure_ascii=False,indent=2))
    return 0


if __name__=='__main__':
    raise SystemExit(main())
