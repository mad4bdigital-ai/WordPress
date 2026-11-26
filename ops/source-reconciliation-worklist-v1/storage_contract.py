"""Advisory source-only storage reference discovery. No PHP/SQL execution or value reads."""
import re,collections
from lineage import sha

# Narrow literal API grammar. Computed keys, constants, CCT fields and SQL
# dataflow need independent native evidence; a lexical hit is not ownership.
OPTION=re.compile(rb"""\b(get_option|add_option|update_option|delete_option|get_site_option|add_site_option|update_site_option|delete_site_option)\s*\(\s*(['"])([A-Za-z0-9_.:-]{2,191})\2\s*[,)]""")
META=re.compile(rb"""\b(get|add|update|delete)_(post|term|user|comment)_meta\s*\(\s*(?:\$\w+(?:->\w+)?|\d+)\s*,\s*(['"])([A-Za-z0-9_.:-]{2,191})\3\s*[,)]""")
TABLE=re.compile(rb"""\$wpdb->prefix\s*\.\s*(['"])([A-Za-z0-9_]{1,64})\1\s*[,;)]""")
SENSITIVE=re.compile(rb'password|passwd|secret|credential|token|private|oauth|api.?key|auth|session|cookie|salt|nonce|email|phone|address|passport|payment',re.I)

def contracts(raw):
    out=collections.defaultdict(set)
    def add(kind,key,mode):
        if not SENSITIVE.search(key):
            out[(kind,sha(kind.encode()+b'\0'+key))].add(mode)
    for m in OPTION.finditer(raw):
        fn=m.group(1).decode();add('site_option' if '_site_' in fn else 'option',m.group(3),fn.split('_')[0])
    for m in META.finditer(raw):
        # Exclude user/comment storage from this company resource review.
        if m.group(2) in (b'post',b'term'):add(m.group(2).decode()+'_meta',m.group(4),m.group(1).decode())
    for m in TABLE.finditer(raw):
        key=m.group(2);add('cct_table' if key.startswith(b'jet_cct_') else 'custom_table',key,'reference')
    return out

class StorageIndex:
    def __init__(self):
        self.files={};self.reverse=collections.defaultdict(set)
    def add(self,path,raw):
        if path in self.files:raise ValueError('duplicate source')
        entries=contracts(raw);self.files[path]=(sha(raw),entries)
        for key in entries:self.reverse[key].add(path)
    def review(self,delta,raw):
        if delta['difference']!='live_only_preserve' or sha(raw)!=delta['target_sha256']:raise ValueError('preimage mismatch')
        own=contracts(raw);hits=collections.defaultdict(collections.Counter)
        for key,modes in own.items():
            paths=self.reverse.get(key,())
            if len(paths)>10:continue
            for p in paths:
                other=self.files[p][1][key]
                hits[p][key[0]+'_shared']+=1
                if modes==other:hits[p]['same_access_modes']+=1
                else:hits[p]['different_access_modes']+=1
                if modes&{'add','update','delete'} and other&{'add','update','delete'}:hits[p]['shared_write_reference']+=1
        return {'path':delta['path'],'target_sha256':delta['target_sha256'],
                'state':'STORAGE_REFERENCE_CANDIDATE' if hits else 'NO_STORAGE_REFERENCE_CANDIDATE',
                'reference_counts':dict(collections.Counter(k[0] for k in own)),
                'candidate_count':len(hits),
                'candidates':[{'path':p,'source_sha256':self.files[p][0],'counts':dict(c)} for p,c in sorted(hits.items(),key=lambda x:(-sum(v for k,v in x[1].items() if k.endswith('_shared')),x[0]))[:10]],
                'values_read':False,'ownership_verified':False,'retirement_eligible':False,'authorizing':False}

def attach(worklist,review,receipt_sha256):
    if (worklist.get('contract')!='mad4b.source-reconciliation-fleet-worklist.v1'
        or review.get('contract')!='mad4b.static-storage-contract-review.v1'
        or review.get('source_commit')!=worklist.get('source_sha')
        or review.get('receipt_sha256')!=receipt_sha256
        or any(review.get(k) is not False for k in ('values_read','authorizing','mutation_performed'))):
        raise ValueError('generation mismatch')
    groups={(g['delta']['path'],g['delta']['target_sha256']):g for g in worklist['rows'] if len(g['targets'])>1 and g['delta']['difference']=='live_only_preserve'}
    seen=set()
    for row in review['rows']:
        key=(row['path'],row['target_sha256'])
        if key not in groups or key in seen or any(row.get(k) is not False for k in ('values_read','ownership_verified','retirement_eligible','authorizing')):raise ValueError('scope mismatch')
        seen.add(key)
    if seen!=set(groups):raise ValueError('incomplete storage observation')
    for row in review['rows']:groups[(row['path'],row['target_sha256'])]['storage_reference_review']=row
    return worklist
