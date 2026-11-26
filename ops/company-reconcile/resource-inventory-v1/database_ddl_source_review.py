"""Offline static DDL candidate discovery, never execute plugin PHP or SQL."""
import argparse,collections,hashlib,json,os,re,stat
from pathlib import Path
from compare import digest

EXCLUDED={'vendor','node_modules','tests','test','fixtures','docs','assets','languages','legacy-mu-tree'}
DIRECT=re.compile(r"\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?\x60?\{\$wpdb->prefix\}([A-Za-z0-9_]+)\x60?\s*\(",re.I)
VARIABLE=re.compile(r"\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?\x60?\{?(\$[A-Za-z_]\w*)\}?\x60?\s*\(",re.I)
ASSIGN=re.compile(r"(\$[A-Za-z_]\w*)\s*=\s*\$wpdb->prefix\s*\.\s*(['\"])([A-Za-z0-9_]+)\2\s*;")
ANY_ASSIGN=re.compile(r"(\$[A-Za-z_]\w*)\s*(?:=(?!=|>)|\.=|\+=|-=)")
MAX_FILE=2*1024*1024

def candidates(text):
    """Recognize exact literal DDL and unambiguous local variable candidates.

    This is lexical evidence, not PHP dataflow or proof the DDL is reachable.
    Comments, historical code and conditional assignments can be false positives.
    """
    result=[]
    for m in DIRECT.finditer(text):
        result.append((m.group(1),'DIRECT_PREFIX_DDL_LITERAL',text.count('\n',0,m.start())+1))
    bindings=collections.defaultdict(list)
    for m in ASSIGN.finditer(text):bindings[m.group(1)].append(m)
    assignments=collections.Counter(m.group(1) for m in ANY_ASSIGN.finditer(text))
    for m in VARIABLE.finditer(text):
        var=m.group(1); rows=bindings[var]
        if len(rows)==assignments[var]==1 and rows[0].end()<m.start():
            result.append((rows[0].group(3),'UNIQUE_LITERAL_ASSIGNMENT_DDL_CANDIDATE',text.count('\n',0,m.start())+1))
    return sorted(set(result))

def scan(root,tables,*,mode='ddl'):
    if mode not in ('ddl','table_token'):raise ValueError('UNKNOWN_SCAN_MODE')
    if any(not isinstance(t,str) or not re.fullmatch('[A-Za-z0-9_]{1,64}',t) for t in tables):
        raise ValueError('INVALID_TABLE_TOKEN')
    pattern=(re.compile(r'(?<![A-Za-z0-9_])(?:'+ '|'.join(re.escape(t) for t in sorted(tables))+r')(?![A-Za-z0-9_])') if tables and mode=='table_token' else None)
    seen=set()
    root=Path(root)
    if root.is_symlink() or not root.is_dir():raise ValueError('PLUGIN_ROOT_UNAVAILABLE')
    root=root.resolve()
    evidence=collections.defaultdict(list);counts=collections.Counter()
    for base,dirs,files in os.walk(root,followlinks=False):
        dirs[:]=sorted(x for x in dirs if x.lower() not in EXCLUDED and not (Path(base)/x).is_symlink())
        for name in sorted(files):
            if not name.endswith('.php'):continue
            f=Path(base)/name;rel=f.relative_to(root)
            if len(rel.parts)<2:continue
            counts['php_files_seen']+=1
            try:
                before=f.lstat()
                if not stat.S_ISREG(before.st_mode) or before.st_size>MAX_FILE:
                    counts['unsafe_or_oversize_skipped']+=1;continue
                with f.open('rb') as stream:raw=stream.read(MAX_FILE+1)
                after=f.lstat()
                fields=('st_dev','st_ino','st_size','st_mtime_ns','st_ctime_ns')
                if len(raw)>MAX_FILE or any(getattr(before,k)!=getattr(after,k) for k in fields):
                    counts['changed_or_oversize_skipped']+=1;continue
                if mode=='ddl':
                    if not re.search(rb'\bCREATE\s+TABLE\b',raw,re.I):continue
                    counts['ddl_files_seen']+=1
                    matches=candidates(raw.decode('utf-8',errors='replace'))
                elif pattern:
                    text=raw.decode('utf-8',errors='replace')
                    matches=((m.group(),'EXACT_TABLE_NAME_TOKEN',text.count('\n',0,m.start())+1) for m in pattern.finditer(text))
                else:continue
                for table,kind,line in matches:
                    if table not in tables:continue
                    if mode=='table_token':
                        identity=(table,rel.parts[0])
                        if identity in seen:continue
                        seen.add(identity)
                    evidence[table].append({'component':rel.parts[0],'path':rel.as_posix(),'line':line,
                        'kind':kind,'file_sha256':hashlib.sha256(raw).hexdigest()})
            except OSError:counts['unreadable_skipped']+=1
    return dict(evidence),dict(counts)

def review(census,source,target):
    if (census.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or census.get('authorizing') is not False or census.get('mutation_performed') is not False):
        raise ValueError('EXACT_NONAUTHORIZING_CENSUS_REQUIRED')
    rows=[];seen=set()
    for row in census['tables']:
        name=row['table']
        if name in seen:raise ValueError('DUPLICATE_CENSUS_TABLE')
        seen.add(name);a=source.get(name,[]);b=target.get(name,[])
        ac=sorted({x['component'] for x in a});bc=sorted({x['component'] for x in b})
        state=('PRESERVE_TARGET_ONLY' if row['state']=='PRESERVE_TARGET_ONLY' else
               'MULTIPLE_COMPONENT_DDL_CANDIDATES' if len(ac)>1 or len(bc)>1 else
               'SHARED_COMPONENT_DDL_CANDIDATE' if ac and ac==bc else
               'ONE_SIDE_OR_DIFFERENT_DDL_CANDIDATE' if ac or bc else 'DDL_CANDIDATE_UNOBSERVED')
        rows.append({'table':name,'schema_state':row['state'],'state':state,'source_components':ac,
                     'target_components':bc,'source_evidence':a,'target_evidence':b,
                     'owner_verified':False,'activation_verified':False,'migration_eligible':False})
    return {'contract':'mad4b.database.installed-ddl-source-review.v1','census_sha256':digest(census),
            'source_site_uuid':census['source_site_uuid'],'target_site_uuid':census['target_site_uuid'],
            'target_environment':census['target_environment'],'tables':rows,
            'offline_filesystem_observation':True,'runtime_identity_verified_by_scan':False,
            'complete_discovery':False,'authorizing':False,'mutation_performed':False}

def table_token_review(census,source,target):
    """A name occurrence may be a consumer, comment or historical reference."""
    if (census.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or census.get('authorizing') is not False or census.get('mutation_performed') is not False):
        raise ValueError('EXACT_NONAUTHORIZING_CENSUS_REQUIRED')
    names={r['table'] for r in census['tables']}
    if len(names)!=len(census['tables']) or not set(source)<=names or not set(target)<=names:
        raise ValueError('TABLE_TOKEN_SCOPE_MISMATCH')
    rows=[]
    for name in sorted(names):
        a,b=source.get(name,[]),target.get(name,[])
        rows.append({'table':name,'source_components':sorted({x['component'] for x in a}),
            'target_components':sorted({x['component'] for x in b}),
            'source_evidence':a,'target_evidence':b,'owner_verified':False,'migration_eligible':False})
    return {'contract':'mad4b.database.installed-table-token-review.v1','census_sha256':digest(census),
            'source_site_uuid':census['source_site_uuid'],'target_site_uuid':census['target_site_uuid'],
            'target_environment':census['target_environment'],'tables':rows,
            'offline_filesystem_observation':True,'runtime_identity_verified_by_scan':False,
            'complete_discovery':False,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--census',type=Path,required=True)
    p.add_argument('--source-plugins',type=Path,required=True);p.add_argument('--target-plugins',type=Path,required=True)
    a=p.parse_args();c=json.loads(a.census.read_text());names={x['table'] for x in c['tables']}
    s,sc=scan(a.source_plugins,names);t,tc=scan(a.target_plugins,names)
    r=review(c,s,t);r['scan_counts']={'source':sc,'target':tc}
    print(json.dumps(r,indent=2))
if __name__=='__main__':main()
