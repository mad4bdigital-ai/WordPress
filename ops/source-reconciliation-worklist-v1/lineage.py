"""Advisory static source lineage. No load, install, retirement or authority."""
import collections, hashlib, json, re
from pathlib import PurePosixPath

def sha(data):
    return hashlib.sha256(data).hexdigest()

def symbols(raw):
    # Lexical hints only: comments, methods, or strings can produce false hits.
    return set(x.decode('ascii').lower() for x in re.findall(
        rb'\b(?:function|class|interface|trait)\s+([A-Za-z][A-Za-z0-9]*_[A-Za-z0-9_]+)\b',raw,re.I))

def interfaces(raw):
    """Literal PHP registration hints, not a PHP parser or runtime observation.
    Store only hashes of identifiers; distinguish consumers from registrations.
    """
    out=set()
    def literal(kind,*parts):
        out.add((kind,sha(b'\0'.join(parts))))
    for m in re.finditer(rb"""\b(add_action|add_filter|do_action|apply_filters)\s*\(\s*(['"])([A-Za-z0-9_./:-]{3,191})\2\s*,""",raw):
        kind=m.group(1).decode()
        literal(kind,m.group(3))
    for m in re.finditer(rb"""\bregister_rest_route\s*\(\s*(['"])([A-Za-z0-9_/-]{3,100})\1\s*,\s*(['"])(/[A-Za-z0-9_/-]{1,150})\3\s*,""",raw):
        literal('rest_registration',m.group(2),m.group(4))
    for m in re.finditer(rb"""\b(?:wp_register_ability|add_ability)\s*\(\s*(['"])([A-Za-z0-9_-]+/[A-Za-z0-9_-]+)\1\s*,""",raw):
        literal('ability_registration',m.group(2))
    return out

def ordered_map(manifest,php):
    rows=manifest['ordered_entries']
    if (manifest.get('contract')!='mad4b.mu-ordered-map-integrity.v1'
        or len(rows)!=manifest.get('expected_count')
        or sha(json.dumps(rows,separators=(',',':'),ensure_ascii=False).encode())!=manifest.get('ordered_entries_sha256')):
        raise ValueError('ordered map integrity mismatch')
    pairs=re.findall(r"\[\s*'([^']+)'\s*,\s*'([^']+)'\s*\]",php.decode())
    if [list(x) for x in pairs]!=rows:raise ValueError('ordered map source mismatch')
    if len({x[0] for x in rows})!=len(rows):raise ValueError('duplicate legacy mapping')
    counts=collections.Counter()
    for old,new in rows:
        if not re.fullmatch(r'[A-Za-z0-9._-]+\.php',old) or not re.fullmatch(r'mad4b-(?:platform|commerce)/modules/[a-z-]+/[A-Za-z0-9._-]+\.php',new):
            raise ValueError('invalid ordered map path')
        counts[new.split('/')[0]]+=1
    if dict(counts)!=manifest['by_family']:raise ValueError('ordered map family mismatch')
    return {'mu/'+old:'wp-content/plugins/'+new for old,new in rows}

class Index:
    def __init__(self):
        self.paths={};self.hashes=collections.defaultdict(list);self.names=collections.defaultdict(set);self.interfaces=collections.defaultdict(set)
    def add(self,path,raw):
        if path in self.paths:raise ValueError('duplicate source path')
        digest=sha(raw);self.paths[path]=digest;self.hashes[digest].append(path)
        if path.endswith('.php'):
            for name in symbols(raw):self.names[name].add(path)
            for key in interfaces(raw):self.interfaces[key].add(path)
    def review(self,delta,raw,mapping):
        path=delta['path'];digest=delta['target_sha256']
        if delta['difference']!='live_only_preserve' or sha(raw)!=digest:
            raise ValueError('live preimage mismatch')
        mapped=mapping.get(path);mapped_hash=self.paths.get(mapped)
        exact=sorted(self.hashes.get(digest,[]))
        hits=collections.Counter()
        for name in symbols(raw) if path.endswith('.php') else ():
            candidates=self.names.get(name,())
            if len(candidates)<=10:
                for p in candidates:hits[p]+=1
        links=collections.defaultdict(collections.Counter)
        for key in interfaces(raw) if path.endswith('.php') else ():
            kind=key[0];candidates=self.interfaces.get(key,())
            if len(candidates)<=10:
                for p in candidates:links[p][kind]+=1
        if mapped and mapped_hash:state='MAPPED_EXACT_BYTES' if mapped_hash==digest else 'MAPPED_DIFFERENT_BYTES'
        elif mapped:state='MAPPED_SOURCE_MISSING'
        elif exact:state='EXACT_CONTENT_CANDIDATE'
        elif links:state='LITERAL_INTERFACE_CANDIDATE'
        elif hits:state='LEXICAL_SYMBOL_CANDIDATE'
        else:state='UNRESOLVED'
        return {'path':path,'target_sha256':digest,'state':state,'mapped_path':mapped,
                'mapped_sha256':mapped_hash,'exact_paths':exact,
                'symbol_candidate_count':len(hits),'symbol_candidates':[{'path':p,'shared_symbol_count':n} for p,n in sorted(hits.items(),key=lambda x:(-x[1],x[0]))[:10]],
                'interface_candidate_count':len(links),
                'interface_candidates':[{'path':p,'shared_interface_counts':dict(sorted(n.items()))} for p,n in sorted(links.items(),key=lambda x:(-sum(x[1].values()),x[0]))[:10]],
                'interface_scope':'literal_lexical_calls_only',
                'semantic_equivalence_verified':False,'runtime_owner_verified':False,'retirement_eligible':False,'authorizing':False}

def attach(worklist,observation,receipt_sha256):
    """Attach advisory evidence to exact shared rows, never close obligations."""
    if (worklist.get('contract')!='mad4b.source-reconciliation-fleet-worklist.v1'
        or observation.get('contract')!='mad4b.shared-component-lineage-review.v1'
        or observation.get('source_commit')!=worklist.get('source_sha')
        or observation.get('receipt_sha256')!=receipt_sha256
        or any(observation.get(k) is not False for k in ('authorizing','mutation_performed','runtime_equivalence_verified'))):
        raise ValueError('lineage observation generation mismatch')
    groups={(g['delta']['path'],g['delta']['target_sha256']):g for g in worklist['rows']
            if len(g['targets'])>1 and g['delta']['difference']=='live_only_preserve'}
    observed={}
    for row in observation['rows']:
        key=(row['path'],row['target_sha256'])
        if key not in groups or key in observed or row.get('retirement_eligible') is not False or row.get('authorizing') is not False:
            raise ValueError('lineage observation scope mismatch')
        observed[key]=row
    if set(observed)!=set(groups):raise ValueError('incomplete shared lineage observation')
    for key,row in observed.items():groups[key]['lineage_review']=row
    return worklist
