"""Source-bound table reference discovery. References never confer ownership."""
import argparse,json,re,subprocess
from pathlib import Path
from compare import digest

LITERAL=re.compile(r"""\$wpdb->prefix\s*\.\s*(['"])([A-Za-z0-9_]+)\1(?!\s*\.)""")
EXCLUDED={'tests','test','fixtures','vendor','node_modules','docs','legacy-mu-tree'}

def references(lines, tables):
    found={}
    for line in lines:
        parts=line.split(':',3)
        if len(parts)!=4:continue
        commit,path,number,code=parts
        p=Path(path)
        if len(p.parts)<4 or p.parts[:2]!=('wp-content','plugins') or p.suffix!='.php' or EXCLUDED.intersection(p.parts):
            continue
        if not number.isdecimal():continue
        for match in LITERAL.finditer(code):
            name=match.group(2)
            if name in tables:
                found.setdefault(name,set()).add((p.parts[2],path,int(number)))
    return {k:[{'component':a,'source_path':b,'line':c} for a,b,c in sorted(v)] for k,v in found.items()}

def review(census,commit,refs):
    if (census.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or census.get('authorizing') is not False or census.get('mutation_performed') is not False
        or not re.fullmatch('[a-f0-9]{40}',commit) or not isinstance(census.get('tables'),list)):
        raise ValueError('EXACT_SCHEMA_OBSERVATION_REQUIRED')
    rows=[]
    seen=set()
    for row in census['tables']:
        name=row['table']
        if name in seen:raise ValueError('DUPLICATE_TABLE')
        seen.add(name)
        candidates=refs.get(name,[])
        components=sorted({r['component'] for r in candidates})
        state=('PRESERVE_TARGET_ONLY' if row['state']=='PRESERVE_TARGET_ONLY' else
               'SOURCE_REFERENCES_OBSERVED' if len(components)==1 else
               'MULTIPLE_COMPONENT_REFERENCES' if components else 'PROVIDER_NOT_IDENTIFIED')
        rows.append({'table':name,'schema_state':row['state'],'state':state,'components':components,
            'references':candidates,'owner_verified':False,'provider_activation_verified':False,
            'migration_eligible':False})
    return {'contract':'mad4b.database.provider-reference-review.v1','source_commit':commit,
            'schema_observation_sha256':digest(census),'target_site_uuid':census['target_site_uuid'],
            'target_environment':census['target_environment'],'tables':rows,'authorizing':False,
            'mutation_performed':False}

def main():
    a=argparse.ArgumentParser();a.add_argument('--census',required=True,type=Path);args=a.parse_args()
    census=json.loads(args.census.read_text())
    commit=subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip()
    tables={x['table'] for x in census['tables']}
    run=subprocess.run(['git','grep','-n','-I','-E',r"\$wpdb->prefix[[:space:]]*\.[[:space:]]*['\"]",commit,'--','wp-content/plugins'],capture_output=True,text=True,check=False)
    if run.returncode not in (0,1):raise RuntimeError('SOURCE_REFERENCE_DISCOVERY_FAILED')
    print(json.dumps(review(census,commit,references(run.stdout.splitlines(),tables)),indent=2))

if __name__=='__main__':main()
