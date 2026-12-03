"""Immutable source inventory; lexical observations are not ownership verdicts."""
import argparse
import hashlib
import sys
import tempfile
import os
import json
import re
import subprocess
import select
import time
from pathlib import Path


class FramedProcess:
    """Deadline-bound binary request/reply channel with bounded read chunks."""
    def __init__(self, command, cwd=None):
        self.process=subprocess.Popen(command,cwd=cwd,stdin=subprocess.PIPE,stdout=subprocess.PIPE,bufsize=0)
        self.buffer=bytearray()
        os.set_blocking(self.process.stdin.fileno(),False)
        os.set_blocking(self.process.stdout.fileno(),False)

    def close(self):
        if self.process.poll() is None:
            self.process.terminate()
            try: self.process.wait(timeout=2)
            except subprocess.TimeoutExpired:
                self.process.kill(); self.process.wait()
        self.process.stdin.close(); self.process.stdout.close()

    def deadline(self, timeout=30):
        return time.monotonic()+timeout

    def wait(self, fd, deadline, writing=False):
        remaining=deadline-time.monotonic()
        if remaining<=0: raise subprocess.TimeoutExpired(self.process.args,0)
        readable,writable,_=select.select([] if writing else [fd],[fd] if writing else [],[],remaining)
        if not (writable if writing else readable): raise subprocess.TimeoutExpired(self.process.args,0)

    def send(self, data, deadline):
        fd=self.process.stdin.fileno()
        view=memoryview(data)
        while view:
            self.wait(fd,deadline,True)
            try: sent=os.write(fd,view[:65536])
            except BlockingIOError: continue
            if not sent: raise OSError('WORKER_WRITE_FAILED')
            view=view[sent:]

    def fill(self, deadline):
        fd=self.process.stdout.fileno()
        while True:
            self.wait(fd,deadline)
            try: chunk=os.read(fd,65536)
            except BlockingIOError: continue
            if not chunk: raise OSError('WORKER_EOF')
            self.buffer.extend(chunk)
            return

    def line(self, deadline):
        start=0
        while True:
            end=self.buffer.find(b'\n',start)
            if end>=0:
                result=bytes(self.buffer[:end]); del self.buffer[:end+1]
                return result
            start=len(self.buffer)
            self.fill(deadline)

    def read(self, size, deadline):
        while len(self.buffer)<size: self.fill(deadline)
        result=bytes(self.buffer[:size]); del self.buffer[:size]
        return result


class InventoryWorkers:
    def __init__(self, repo, tokenizer):
        self.repo=repo; self.tokenizer=tokenizer
        self.git_worker=None; self.php_worker=None
        self.stats={'git_worker_starts':0,'php_worker_starts':0,'git_batch_reads':0,'php_worker_requests':0,'fallback_reads':0,'fallback_extractions':0}

    def close(self):
        for worker in (self.git_worker,self.php_worker):
            if worker is not None: worker.close()
        self.git_worker=self.php_worker=None

    def blob(self, oid):
        try:
            if self.git_worker is None:
                self.git_worker=FramedProcess(['git','-C',str(self.repo),'cat-file','--batch'])
                self.stats['git_worker_starts']+=1
            worker=self.git_worker; deadline=worker.deadline(120)
            worker.send(oid.encode()+b'\n',deadline)
            header=worker.line(deadline).split()
            if len(header)!=3 or header[0]!=oid.encode() or header[1]!=b'blob' or not header[2].isdigit():
                raise ValueError('INVALID_GIT_BATCH_HEADER')
            body=worker.read(int(header[2]),deadline)
            if worker.read(1,deadline)!=b'\n': raise ValueError('INVALID_GIT_BATCH_TRAILER')
            self.stats['git_batch_reads']+=1
            return body
        except (OSError,ValueError,subprocess.SubprocessError):
            if self.git_worker is not None: self.git_worker.close(); self.git_worker=None
            self.stats['fallback_reads']+=1
            return subprocess.check_output(['git','-C',str(self.repo),'cat-file','blob',oid],timeout=120)

    def extract(self, body):
        try:
            if self.php_worker is None:
                self.php_worker=FramedProcess(['php',str(self.tokenizer),'--worker'],cwd=self.tokenizer.parent)
                self.stats['php_worker_starts']+=1
            worker=self.php_worker; deadline=worker.deadline()
            worker.send(str(len(body)).encode()+b'\n',deadline)
            worker.send(body,deadline)
            result=json.loads(worker.line(deadline))
            evidence=validated_evidence(result['evidence'])
            self.stats['php_worker_requests']+=1
            return evidence
        except (OSError,ValueError,KeyError,TypeError,subprocess.SubprocessError):
            if self.php_worker is not None: self.php_worker.close(); self.php_worker=None
            self.stats['fallback_extractions']+=1
            return validated_evidence(json.loads(subprocess.check_output(['php',str(self.tokenizer)],input=body,timeout=30,cwd=self.tokenizer.parent))['evidence'])


def validated_evidence(value):
    if not isinstance(value,list) or any(not isinstance(v,dict) or not {'operation','edge','line','literal','resolution'} <= v.keys() for v in value):
        raise ValueError('INVALID_EVIDENCE')
    return value


def inventory(repo, commit, extract=None, cache_dir=None, progress=None, paths=None, *, test_scope=False):
    def git(*args):
        return subprocess.check_output(['git','-C',str(repo),*args], timeout=120)
    if not re.fullmatch(r'[0-9a-f]{40}', commit) or git('rev-parse',commit+'^{commit}').decode().strip()!=commit:
        raise ValueError('EXACT_COMMIT_REQUIRED')
    if cache_dir is not None and extract is not None:
        raise ValueError("CUSTOM_EXTRACTOR_CACHE_UNSUPPORTED")
    if cache_dir is not None:
        cache_dir = Path(cache_dir)
        cache_dir.mkdir(parents=True, exist_ok=True)
        fingerprint = hashlib.sha256(Path(__file__).with_name("architecture_source_tokens.php").read_bytes() + subprocess.check_output(["php", "-v"])).hexdigest()
    tokenizer=Path(__file__).resolve().with_name('architecture_source_tokens.php')
    workers=InventoryWorkers(repo,tokenizer)
    if extract is None: extract=workers.extract
    cache, files, gaps = {}, [], []
    if test_scope:
        if not paths or any(not isinstance(p,str) or '..' in p.split('/') or
                            not (p.startswith('tests/') or
                                 (p.startswith('wp-content/plugins/') and 'tests' in p.split('/')[3:-1]))
                            for p in paths):
            raise ValueError('EXPLICIT_TEST_SCOPE_REQUIRED')
        roots = ['tests','wp-content/plugins']
    else:
        roots = ['wp-content/plugins','wp-content/mu-plugins']
    entries = [e for e in git('ls-tree','-rz',commit,'--',*roots).split(b'\0') if e and e.lower().endswith(b'.php')]
    # A focused consumer shares the same immutable extraction/cache engine.
    # An explicit empty scope is not equivalent to repository-wide coverage.
    scope = None
    if paths is not None:
        scope = sorted(set(paths))
        if not scope or any(not isinstance(p,str) or not p.lower().endswith('.php') for p in scope):
            raise ValueError('INVALID_FOCUSED_SCOPE')
        available = {e.decode().split('\t',1)[1]:e for e in entries}
        missing = sorted(set(scope)-available.keys())
        gaps.extend({'path':p,'reason':'FOCUSED_SOURCE_NOT_FOUND'} for p in missing)
        entries = [available[p] for p in scope if p in available]
    hits = 0
    try:
        for index, entry in enumerate(entries, 1):
            if not entry: continue
            meta, path = entry.decode().split('\t',1)
            mode, kind, oid = meta.split()
            if not path.lower().endswith('.php'): continue
            if kind != 'blob' or mode not in ('100644','100755'):
                gaps.append({'path':path,'reason':'NON_REGULAR_SOURCE'}); continue
            parts = path.split('/')
            placement = '/'.join(parts[:3])
            try:
                if oid not in cache:
                    cached = cache_dir / (fingerprint + '-' + oid + '.json') if cache_dir is not None else None
                    if cached is not None and cached.exists():
                        try:
                            value = json.loads(cached.read_text())
                            validated_evidence(value)
                            cache[oid] = value; hits += 1
                        except (ValueError,OSError): pass
                    if oid not in cache:
                        cache[oid] = validated_evidence(extract(workers.blob(oid)))
                        if cached is not None:
                            with tempfile.NamedTemporaryFile(mode='w',dir=cache_dir,delete=False) as tmp:
                                json.dump(cache[oid],tmp); name=tmp.name
                            os.replace(name,cached)
                files.append({'path':path,'blob':oid,'placement':placement,'observations':cache[oid]})
            except (subprocess.SubprocessError,ValueError,KeyError,OSError) as exc:
                gaps.append({'path':path,'reason':type(exc).__name__})
            if progress and (index == len(entries) or index % 100 == 0):
                progress({'processed':index,'total':len(entries),'files':len(files),'gaps':len(gaps),'cache_hits':hits})
    finally:
        workers.close()
    result={'contract':'mad4b.architecture.source-inventory.v1','source_commit':commit,'files':files,'gaps':gaps,'unique_blobs':len(cache),'persistent_cache_hits':hits,'worker_stats':workers.stats,'ownership_certified':False,'runtime_certified':False}
    if scope is not None:
        result.update(scope='focused',requested_paths=scope,repository_coverage_complete=False)
    if test_scope:
        result['source_role']='TEST_CANDIDATE'
    return result

def legacy_asset_inventory(repo, commit):
    """Immutable MU asset peer discovery, not runtime or retirement approval."""
    from collections import defaultdict
    def git(*args):
        return subprocess.check_output(['git','-C',str(repo),*args],timeout=120)
    if not re.fullmatch(r'[0-9a-f]{40}',commit) or git('rev-parse',commit+'^{commit}').decode().strip()!=commit:
        raise ValueError('EXACT_COMMIT_REQUIRED')
    entries=git('ls-tree','-rz',commit,'--','wp-content/mu-plugins','wp-content/plugins')
    by_blob=defaultdict(list); by_name=defaultdict(list); legacy=[]; gaps=[]
    for entry in entries.split(b'\0'):
        if not entry:continue
        meta,path=entry.decode().split('\t',1)
        if not path.lower().endswith(('.js','.css')):continue
        parts=path.split('/')
        if any(x.lower() in ('test','tests','fixtures','__tests__') for x in parts[2:-1]):continue
        mode,kind,oid=meta.split()
        if mode not in ('100644','100755') or kind!='blob':
            gaps.append({'path':path,'reason':'NON_REGULAR_SOURCE'});continue
        row={'path':path,'blob':oid}
        if parts[1]=='mu-plugins':legacy.append(row)
        else:
            by_blob[oid].append(path)
            by_name[parts[-1]].append(row)
    # Attach exact-commit lexical dependency evidence to matching candidates.
    # A basename reference may denote a different placement; an absent
    # reference cannot rule out dynamic URLs, manifests or external consumers.
    catalog_path='ops/company-code-release-v1/catalog/mad4b-release-components.json'
    membership=defaultdict(list)
    catalog_state='NOT_PRESENT'
    if git('ls-tree',commit,'--',catalog_path).strip():
        catalog=json.loads(git('show',commit+':'+catalog_path))
        for component in catalog['components']:
            for file in component['files']:
                membership[file].append(component['id'])
        catalog_state='OBSERVED'
    reference_cache={}
    def references(name):
        if name in reference_cache:return reference_cache[name]
        result=subprocess.run(['git','-C',str(repo),'grep','-z','-l','-I','-F','-e',name,commit,'--',
                               'wp-content','ops','tools','packages','.github','docs','tests','specs'],
                              capture_output=True,timeout=120)
        if result.returncode not in (0,1):
            raise RuntimeError('ASSET_REFERENCE_DISCOVERY_FAILED')
        buckets=defaultdict(list)
        prefix=commit+':'
        for raw in result.stdout.split(b'\0'):
            if not raw:continue
            path=raw.decode('utf-8')
            if not path.startswith(prefix):raise ValueError('UNEXPECTED_ASSET_REFERENCE_PATH')
            path=path[len(prefix):]
            parts=path.split('/')
            if path.startswith('ops/site-company-overlays/'):role='historical_overlay'
            elif any(x.lower() in ('test','tests','fixtures','__tests__') for x in parts[:-1]):role='test'
            elif path.startswith(('docs/','specs/')):role='documentation'
            elif path.startswith(('ops/','tools/','packages/','.github/')):role='build_or_operations'
            else:role='runtime_source_candidate'
            buckets[role].append(path)
        reference_cache[name]={k:sorted(set(v)) for k,v in sorted(buckets.items())}
        return reference_cache[name]
    rows=[]
    for row in legacy:
        exact=sorted(by_blob[row['blob']])
        variants=sorted(p['path'] for p in by_name[Path(row['path']).name] if p['blob']!=row['blob'])
        state='IDENTICAL_PLUGIN_ASSET_CANDIDATE' if exact else ('DIVERGENT_NAME_CANDIDATE' if variants else 'NO_PLUGIN_PEER_FOUND')
        peers=[row['path'],*exact,*variants]
        candidate=bool(exact or variants)
        names=sorted({Path(path).name for path in peers})
        rows.append({**row,'classification':state,'identical_peers':exact,'name_variants':variants,
                     'reference_discovery':'LEXICAL_BASENAME_CANDIDATES' if candidate else 'NOT_SCANNED_NO_PEER',
                     'references_by_basename':{name:references(name) for name in names} if candidate else {},
                     'release_catalog_membership':{path:sorted(set(membership[path])) for path in peers},
                     'release_catalog_state':catalog_state,
                     'runtime_verified':False,'removal_authorized':False})
    return {'contract':'mad4b.architecture.legacy-asset-inventory.v1','source_commit':commit,
            'rows':sorted(rows,key=lambda r:r['path']),'gaps':gaps,
            'runtime_verified':False,'removal_authorized':False}


def callable_delta(before, after):
    """Compare exact focused inventories; lexical evidence is not coverage."""
    for packet in (before, after):
        if packet.get('contract') != 'mad4b.architecture.source-inventory.v1' or packet.get('scope') != 'focused':
            raise ValueError('FOCUSED_INVENTORY_REQUIRED')
    if before['requested_paths'] != after['requested_paths']:
        raise ValueError('INVENTORY_SCOPE_MISMATCH')
    def index(packet):
        return {f['path']: f for f in packet['files']}
    def symbols(file):
        result = {}
        for row in file.get('observations', []):
            if row['operation'] in ('php_method_definition', 'php_function_definition'):
                result.setdefault(row['literal'], []).append(row.get('callable_token_sha256'))
        return result
    old, new = index(before), index(after)
    absent_before = {g['path'] for g in before['gaps'] if g['reason'] == 'FOCUSED_SOURCE_NOT_FOUND'}
    absent_after = {g['path'] for g in after['gaps'] if g['reason'] == 'FOCUSED_SOURCE_NOT_FOUND'}
    rows = []
    for path in before['requested_paths']:
        a, b = old.get(path), new.get(path)
        source_state = 'SOURCE_REVIEW_REQUIRED'
        if not a and b and path in absent_before:
            a = {'blob': None, 'observations': []}
            source_state = 'ADDED_SOURCE'
        elif a and not b and path in absent_after:
            b = {'blob': None, 'observations': []}
            source_state = 'REMOVED_SOURCE'
        if not a or not b:
            rows.append({'path': path, 'state': 'UNRESOLVED_SOURCE', 'callables': []})
            continue
        if a['blob'] == b['blob']:
            rows.append({'path': path, 'state': 'UNCHANGED_BLOB', 'callables': []})
            continue
        x, y = symbols(a), symbols(b)
        changes = []
        for name in sorted(x.keys() | y.keys()):
            left, right = x.get(name, []), y.get(name, [])
            if len(left)>1 or len(right)>1 or None in left+right:
                state = 'UNRESOLVED_SYMBOL'
            elif not left:
                state = 'ADDED'
            elif not right:
                state = 'REMOVED'
            elif left[0] != right[0]:
                state = 'TOKEN_CHANGED'
            else:
                continue
            changes.append({'symbol': name, 'state': state, 'base_token_sha256': left[0] if len(left)==1 else None,
                            'head_token_sha256': right[0] if len(right)==1 else None})
        rows.append({'path': path, 'state': source_state, 'base_blob': a['blob'],
                     'head_blob': b['blob'], 'callables': changes,
                     'non_callable_context_review_required': True})
    additions = {r['path'] for r in rows if r['state'] == 'ADDED_SOURCE'}
    removals = {r['path'] for r in rows if r['state'] == 'REMOVED_SOURCE'}
    return {'contract': 'mad4b.architecture.callable-delta.v1',
            'base_sha': before['source_commit'], 'exact_head_sha': after['source_commit'],
            'items': rows, 'authorizing': False, 'behavior_coverage_verified': False,
            'base_gaps': [g for g in before['gaps'] if not (g['path'] in additions and g['reason']=='FOCUSED_SOURCE_NOT_FOUND')],
            'head_gaps': [g for g in after['gaps'] if not (g['path'] in removals and g['reason']=='FOCUSED_SOURCE_NOT_FOUND')]}


def callable_test_candidates(delta, tests):
    """Exact symbol call sites, not proof a test executed or asserted a result."""
    if (delta.get('contract') != 'mad4b.architecture.callable-delta.v1'
            or tests.get('contract') != 'mad4b.architecture.source-inventory.v1'
            or tests.get('source_role') != 'TEST_CANDIDATE'
            or tests.get('source_commit') != delta.get('exact_head_sha')):
        raise ValueError('TEST_INVENTORY_REVISION_MISMATCH')
    calls = {}
    hook_emissions = []
    dispatch_requests = []
    for f in tests['files']:
        local = {r['literal'] for r in f['observations'] if r['operation'] in
                 ('php_method_definition','php_function_definition')}
        for row in f['observations']:
            if (row['operation']=='php_callable_site' and row.get('native_api_candidate') is True
                    and row.get('call_kind') in ('REST_REQUEST','ABILITY_REQUEST')):
                api='rest_do_request' if row['call_kind']=='REST_REQUEST' else 'wp_get_ability'
                dispatch_requests.append({'test_path':f['path'],'test_blob':f['blob'],
                    'line':row['line'],'caller':row.get('caller'),'kind':row['call_kind'],
                    'route':row.get('route'),'method':row.get('method'),'ability':row.get('ability'),
                    'local_dispatch_defined':api in local,'local_definitions':sorted(local),
                    'executed':False,'assertion_verified':False})
            if (row['operation']=='php_callable_site' and row.get('call_kind')=='EMISSION'
                    and row.get('native_api_candidate') is True and row.get('hook')
                    and row.get('hook_kind') in ('do_action','apply_filters')):
                # Mock dispatch functions are common in hermetic tests. Record
                # the event, but do not infer native callback dispatch from it.
                hook_emissions.append({'test_path':f['path'],'test_blob':f['blob'],
                    'line':row['line'],'caller':row.get('caller'),'hook':row['hook'],
                    'hook_kind':row['hook_kind'],'local_dispatch_defined':row['hook_kind'] in local,
                    'local_definitions':sorted(local),'executed':False,'assertion_verified':False})
            if row['operation'] not in ('php_callable_site','php_top_level_call'):
                continue
            if row.get('call_kind') not in ('METHOD','FUNCTION','INDIRECT','REFLECTION') or not row.get('literal'):
                continue
            if row['literal'] in local:
                continue  # A fixture-local definition can shadow the source.
            if row.get('call_kind')=='INDIRECT' and local.intersection({'call_user_func','call_user_func_array'}):
                continue
            if row.get('call_kind')=='REFLECTION' and any(r['operation']=='php_class_definition' and r['literal']=='reflectionmethod' for r in f['observations']):
                continue
            if row.get('dispatch') == 'PARENT':
                continue  # Parent dispatch requires separate resolution.
            calls.setdefault(row['literal'], []).append({
                'test_path': f['path'], 'test_blob': f['blob'], 'line': row['line'],
                'caller': row.get('caller'), 'kind': row['call_kind'],
                'scope': 'FILE_SCOPE' if row['operation']=='php_top_level_call' else 'NAMED_CALLABLE',
                'executed': False, 'assertion_verified': False})
    # Duplicate declarations across the delta never establish a unique owner.
    owners = {}
    for f in delta['items']:
        for c in f['callables']:
            owners.setdefault(c['symbol'], set()).add(f['path'])
    items = []
    for f in delta['items']:
        for c in f['callables']:
            symbol = c['symbol']
            candidates = [r for r in calls.get(symbol, []) if r['kind'] in ('METHOD','FUNCTION')]
            state = ('OWNER_OR_REMOVAL_REVIEW_REQUIRED' if len(owners[symbol])!=1 or
                     c['state'] in ('REMOVED','UNRESOLVED_SYMBOL') else
                     'DIRECT_CALL_CANDIDATE' if candidates else 'NO_DIRECT_CALL_DISCOVERED')
            items.append({'source_path': f['path'], 'source_blob': f.get('head_blob'),
                          'symbol': symbol, 'change': c['state'], 'state': state,
                          'candidate_count': len(candidates), 'candidates': candidates[:100],
                          'truncated': len(candidates)>100, 'behavior_coverage_verified': False})
    return {'contract':'mad4b.architecture.callable-test-candidates.v1',
            'base_sha':delta['base_sha'],'exact_head_sha':delta['exact_head_sha'],
            'test_files_examined':len(tests['files']), 'test_extraction_gaps':tests['gaps'],
            'entry_candidates':[{'symbol':symbol,**entry} for symbol in sorted(calls) for entry in calls[symbol]],
            'hook_emission_candidates':hook_emissions,
            'dispatch_request_candidates':dispatch_requests,
            'source_extraction_gaps':delta['base_gaps']+delta['head_gaps'],
            'items':items,'authorizing':False,'behavior_coverage_verified':False}


def graph_digest(value):
    return hashlib.sha256(json.dumps(value,sort_keys=True,ensure_ascii=True,separators=(',',':')).encode()).hexdigest()


class GraphLookup:
    """Record positive and negative resolution dependencies, including absence."""
    def __init__(self,name,table,reads):
        self.name=name;self.table=table;self.reads=reads

    def get(self,key,default=None):
        if isinstance(key,str):self.reads.add((self.name,key))
        return self.table.get(key,default)

    def __contains__(self,key):
        if isinstance(key,str):self.reads.add((self.name,key))
        return key in self.table

    def __getitem__(self,key):
        if isinstance(key,str):self.reads.add((self.name,key))
        return self.table[key]


class CallableGraphCache:
    """Reuse resolved file fragments only while their consulted symbols agree.

    Every run rebuilds the global symbol tables from the current focused
    inventory. Negative lookups also invalidate on new definitions. Cached
    fragments are advisory; dispatch and reachability are recomputed.
    """
    def __init__(self,directory):
        self.directory=Path(directory)/'callable-graph-v1'
        self.directory.mkdir(parents=True,exist_ok=True)
        if self.directory.is_symlink():raise ValueError('CALLABLE_GRAPH_CACHE_SYMLINK')
        self.engine=graph_digest([hashlib.sha256(Path(__file__).read_bytes()).hexdigest(),
            hashlib.sha256(Path(__file__).with_name('architecture_impact.py').read_bytes()).hexdigest()])
        self.stats={'reused_fragments':0,'rebuilt_fragments':0,'invalidated_fragments':0,
                    'invalid_cache_entries':0,'writes':0,'reused_edges':0}

    @staticmethod
    def snapshot(tables,reads):
        out=[]
        for name,key in sorted(reads):
            table=tables[name];value=table.get(key)
            if isinstance(value,set):value=sorted(value)
            out.append([name,key,graph_digest([key in table,value])])
        return out

    def fragment(self,file,tables,build):
        identity={'engine':self.engine,'path':file['path'],'blob':file['blob'],
                  'observations':graph_digest(file['observations'])}
        target=self.directory/(graph_digest(identity)+'.json')
        try:
            if target.is_symlink() or target.stat().st_size>32*1024*1024:
                raise ValueError('INVALID_GRAPH_CACHE')
            packet=json.loads(target.read_text(encoding='utf-8'));data=packet['data']
            if packet['identity']!=identity or packet['digest']!=graph_digest(data):
                raise ValueError('INVALID_GRAPH_CACHE')
            deps=data['dependencies'];receipts=data['edges'];counts=data['counts']
            if not isinstance(deps,list) or not isinstance(receipts,list) or not isinstance(counts,dict):
                raise ValueError('INVALID_GRAPH_CACHE')
            if any(not isinstance(d,list) or len(d)!=3 or d[0] not in tables or not isinstance(d[1],str) for d in deps):
                raise ValueError('INVALID_GRAPH_CACHE')
            if any(not isinstance(v,int) or isinstance(v,bool) or v<0 for v in counts.values()):
                raise ValueError('INVALID_GRAPH_CACHE')
            current=self.snapshot(tables,{(d[0],d[1]) for d in deps})
            if deps!=current:
                self.stats['invalidated_fragments']+=1
            else:
                for edge in receipts:
                    if (edge['path']!=file['path'] or edge['blob']!=file['blob']
                        or tables['unique'].get(edge['caller'])!=(file['path'],file['blob'])
                        or edge['callee'] not in tables['unique']
                        or type(edge['line']) is not int or edge['line']<1
                        or not isinstance(edge['resolution'],str)):
                        raise ValueError('INVALID_GRAPH_CACHE')
                self.stats['reused_fragments']+=1;self.stats['reused_edges']+=len(receipts)
                return receipts,counts
        except FileNotFoundError:pass
        except (ValueError,KeyError,TypeError,OSError,AttributeError):
            self.stats['invalid_cache_entries']+=1
        reads=set()
        tracked={name:GraphLookup(name,table,reads) for name,table in tables.items()}
        receipts,counts=build(tracked)
        data={'dependencies':self.snapshot(tables,reads),'edges':receipts,'counts':counts}
        packet={'identity':identity,'data':data,'digest':graph_digest(data)}
        self.stats['rebuilt_fragments']+=1
        temp=None
        try:
            with tempfile.NamedTemporaryFile(mode='w',dir=self.directory,delete=False,encoding='utf-8') as f:
                temp=Path(f.name);json.dump(packet,f,ensure_ascii=True)
            os.replace(temp,target);self.stats['writes']+=1
        except OSError:
            if temp is not None:temp.unlink(missing_ok=True)
        return receipts,counts


def transitive_test_candidates(report, runtime, *, max_depth=12, max_visits=50000, cache_dir=None):
    """Reachability in the focused lexical call graph, never runtime coverage."""
    from collections import defaultdict, deque
    if (report.get('contract')!='mad4b.architecture.callable-test-candidates.v1'
            or runtime.get('contract')!='mad4b.architecture.source-inventory.v1'
            or runtime.get('scope')!='focused' or runtime.get('source_role')=='TEST_CANDIDATE'
            or report.get('exact_head_sha')!=runtime.get('source_commit')):
        raise ValueError('RUNTIME_INVENTORY_REVISION_MISMATCH')
    if type(max_depth) is not int or not 1<=max_depth<=64 or type(max_visits) is not int or not 1<=max_visits<=1000000:
        raise ValueError('INVALID_CALL_GRAPH_BUDGET')
    definitions=defaultdict(list)
    for f in runtime['files']:
        for row in f['observations']:
            if row['operation'] in ('php_method_definition','php_function_definition') and row['literal']:
                definitions[row['literal']].append((f['path'],f['blob']))
    unique={name:owners[0] for name,owners in definitions.items() if len(owners)==1}
    from architecture_impact import lexical_callable_target
    parents=defaultdict(list);traits=defaultdict(list);types=defaultdict(set);implementers=defaultdict(set)
    for f in runtime['files']:
        for row in f['observations']:
            kind=row.get('call_kind')
            if kind=='CLASS_PARENT':parents[row['class']].append(row.get('literal'))
            elif kind=='CLASS_TRAIT':traits[row['class']].append((row.get('literal'),row.get('simple',False)))
            elif kind=='CLASS_INTERFACE' and row.get('literal'):implementers[row['literal']].add(row['class'])
            elif kind=='OBJECT_TYPE' and row.get('literal'):
                types[(f['path'],row.get('caller'),row.get('variable'))].add(row['literal'])
    edges=defaultdict(dict);resolution_counts=defaultdict(int)
    tables={'definitions':definitions,'unique':unique,'parents':parents,
            'traits':traits,'implementers':implementers}
    graph_cache=CallableGraphCache(cache_dir) if cache_dir is not None else None
    def build_fragment(f,context):
        local_edges={};counts=defaultdict(int)
        for row in f['observations']:
            if row['operation']!='php_callable_site':continue
            caller=row.get('caller')
            if not caller or context['unique'].get(caller)!=(f['path'],f['blob']):continue
            sites=[]
            kind=row.get('call_kind')
            if kind in ('METHOD','FUNCTION','INDIRECT','REFLECTION'):
                sites=[(row,kind)]
            elif row.get('receiver_variable') and row.get('method'):
                owners=types[(f['path'],caller,row['receiver_variable'])]
                if len(owners)==1:
                    owner=next(iter(owners))
                    if not context['implementers'].get(owner):
                        sites=[({**row,'literal':owner+'::'+row['method']},'TYPED_RECEIVER_CANDIDATE')]
                    else:counts['POLYMORPHIC_RECEIVER_UNRESOLVED']+=1
                elif owners:counts['AMBIGUOUS_RECEIVER']+=1
            for site,origin in sites:
                targets,reason=lexical_callable_target(context['definitions'],context['parents'],context['traits'],site)
                if reason:
                    counts[reason]+=1;continue
                target=targets[0]
                mode=origin if target==row.get('literal') or origin=='TYPED_RECEIVER_CANDIDATE' else 'INHERITED_OR_TRAIT_CANDIDATE'
                receipt={'caller':caller,'callee':target,'path':f['path'],'blob':f['blob'],'line':row['line'],'resolution':mode}
                key=(caller,target)
                if key not in local_edges or receipt['line']<local_edges[key]['line']:
                    local_edges[key]=receipt
                counts[mode]+=1
        return list(local_edges.values()),dict(counts)
    for f in runtime['files']:
        receipts,counts=(graph_cache.fragment(f,tables,lambda ctx:build_fragment(f,ctx))
                         if graph_cache is not None else build_fragment(f,tables))
        for receipt in receipts:
            edges[receipt['caller']][receipt['callee']]=receipt
        for name,count in counts.items():resolution_counts[name]+=count
    # Hook registration is not invocation. Pair exact literal events with
    # registered callback candidates; keep a distinct evidence lane.
    registrations=defaultdict(list)
    for f in runtime['files']:
        local={r['literal'] for r in f['observations'] if r['operation']=='php_function_definition'}
        for row in f['observations']:
            if (row['operation']!='php_callable_site' or row.get('call_kind')!='SUBSCRIPTION'
                    or row.get('native_api_candidate') is not True or not row.get('hook')
                    or row.get('hook_kind') not in ('add_action','add_filter')
                    or row.get('hook_kind') in local or row.get('literal') not in unique):
                continue
            kind='do_action' if row['hook_kind']=='add_action' else 'apply_filters'
            registrations[(kind,row['hook'])].append({'symbol':row['literal'],'path':f['path'],
                'blob':f['blob'],'line':row['line'],'registrar':row.get('caller'),
                'hook':row['hook'],'registration_kind':row['hook_kind']})
    hook_seeds=[];hook_seed_truncated=False
    for event in report.get('hook_emission_candidates',[]):
        if event['local_dispatch_defined']:continue
        for registration in registrations.get((event['hook_kind'],event['hook']),[]):
            if registration['symbol'] in event['local_definitions']:continue
            if len(hook_seeds)>=max_visits:
                hook_seed_truncated=True;break
            hook_seeds.append({'symbol':registration['symbol'],'test_path':event['test_path'],
                'test_blob':event['test_blob'],'line':event['line'],'caller':event['caller'],
                'kind':'HOOK_DISPATCH_CANDIDATE','registration':registration,
                'hook_kind':event['hook_kind'],'executed':False,'assertion_verified':False})
    # REST method/path and Ability ID have independent dispatch identities.
    # Duplicate registrations, even to the same callable, remain ambiguous.
    dispatch_regs=defaultdict(list)
    for f in runtime['files']:
        local={r['literal'] for r in f['observations'] if r['operation']=='php_function_definition'}
        for row in f['observations']:
            if row['operation']!='php_callable_site' or row.get('native_api_candidate') is not True:continue
            kind=row.get('call_kind')
            if kind=='REST_REGISTRATION' and 'register_rest_route' not in local:
                keys=[('REST_REQUEST',row['route'],m) for m in row['methods']]
            elif kind=='ABILITY_REGISTRATION' and 'wp_register_ability' not in local:
                keys=[('ABILITY_REQUEST',row['ability'],None)]
            else:continue
            for key in keys:
                dispatch_regs[key].append({'symbol':row.get('literal'),'path':f['path'],'blob':f['blob'],
                    'line':row['line'],'registrar':row.get('caller'),'identity':list(key),
                    'permission_callback':row.get('permission_callback')})
    dispatch_seeds=[];dispatch_ambiguous=0;dispatch_truncated=False
    for request in report.get('dispatch_request_candidates',[]):
        if request['local_dispatch_defined']:continue
        key=(request['kind'],request['route'],request['method']) if request['kind']=='REST_REQUEST' else (request['kind'],request['ability'],None)
        regs=dispatch_regs.get(key,[])
        if len(regs)>1:
            dispatch_ambiguous+=1;continue
        if len(regs)!=1:continue
        registration=regs[0]
        if registration['symbol'] not in unique or registration['symbol'] in request['local_definitions']:continue
        if len(dispatch_seeds)>=max_visits:
            dispatch_truncated=True;break
        dispatch_seeds.append({'symbol':registration['symbol'],'test_path':request['test_path'],
            'test_blob':request['test_blob'],'line':request['line'],'caller':request['caller'],
            'kind':'REST_DISPATCH_CANDIDATE' if request['kind']=='REST_REQUEST' else 'ABILITY_DISPATCH_CANDIDATE',
            'registration':registration,'executed':False,'assertion_verified':False})
    # Seed from all discovered explicit calls, including unchanged entry points.
    seeds=report.get('entry_candidates',[])+hook_seeds+dispatch_seeds
    targets={(r['source_path'],r['symbol']):r for r in report['items']
             if r['change'] not in ('REMOVED','UNRESOLVED_SYMBOL') and
                unique.get(r['symbol'])==(r['source_path'],r['source_blob'])}
    found=defaultdict(list);hook_found=defaultdict(list);dispatch_found=defaultdict(list);visits=0;truncated=hook_seed_truncated or dispatch_truncated
    for seed in seeds:
        entry=seed['symbol']
        if entry not in unique:
            resolved,reason=lexical_callable_target(definitions,parents,traits,{'literal':entry})
            if reason:continue
            entry=resolved[0]
            seed={**seed,'resolved_entry':entry,'entry_resolution':'INHERITED_OR_TRAIT_CANDIDATE'}
        queue=deque([(entry,[])])
        visited={entry}
        while queue:
            if visits>=max_visits:
                truncated=True;break
            current,chain=queue.popleft();visits+=1
            key=(unique[current][0],current)
            is_hook=seed.get('kind')=='HOOK_DISPATCH_CANDIDATE'
            is_dispatch=seed.get('kind') in ('REST_DISPATCH_CANDIDATE','ABILITY_DISPATCH_CANDIDATE')
            if (chain or is_hook or is_dispatch or seed.get('resolved_entry') or seed.get('kind') in ('REFLECTION','INDIRECT')) and key in targets:
                lane=dispatch_found if is_dispatch else hook_found if is_hook else found
                if len(lane[key])<100:
                    lane[key].append({'entry':seed,'chain':chain,'executed':False,'assertion_verified':False})
                else:
                    truncated=True
            for target,edge in sorted(edges[current].items()):
                if target in visited:continue
                if len(chain)>=max_depth:
                    truncated=True;continue
                visited.add(target);queue.append((target,chain+[edge]))
        if visits>=max_visits:break
    for row in report['items']:
        candidates=found.get((row['source_path'],row['symbol']),[])
        row['transitive_candidates']=candidates
        row['hook_candidates']=hook_found.get((row['source_path'],row['symbol']),[])
        row['dispatch_candidates']=dispatch_found.get((row['source_path'],row['symbol']),[])
        if row['state']=='NO_DIRECT_CALL_DISCOVERED' and row['dispatch_candidates']:
            row['state']='API_DISPATCH_CANDIDATE'
        if row['state']=='NO_DIRECT_CALL_DISCOVERED' and row['hook_candidates']:
            row['state']='HOOK_DISPATCH_CANDIDATE'
        if row['state']=='NO_DIRECT_CALL_DISCOVERED' and candidates:
            row['state']='TRANSITIVE_CALL_CANDIDATE'
        # Focused scope cannot prove globally unique ownership.
        if row['symbol'] in definitions and len(definitions[row['symbol']])!=1:
            row['state']='OWNER_OR_REMOVAL_REVIEW_REQUIRED'
    report['transitive_analysis']={'runtime_files_examined':len(runtime['files']),
        'runtime_extraction_gaps':runtime['gaps'],'lexical_edges':sum(map(len,edges.values())),
        'call_resolution_counts':dict(sorted(resolution_counts.items())),
        'graph_cache':graph_cache.stats if graph_cache is not None else None,
        'entry_candidates':len(seeds),'hook_registration_candidates':sum(map(len,registrations.values())),
        'hook_emission_candidates':len(report.get('hook_emission_candidates',[])),
        'hook_dispatch_seeds':len(hook_seeds),'api_registration_identities':len(dispatch_regs),
        'api_request_candidates':len(report.get('dispatch_request_candidates',[])),
        'api_dispatch_seeds':len(dispatch_seeds),'api_ambiguous_requests':dispatch_ambiguous,'visits':visits,'max_depth':max_depth,'max_visits':max_visits,
        'truncated':truncated,'coverage_complete':False,'ownership_certified':False}
    return report


def search_runtime_definition_candidates(repo, commit, patterns):
    """Immutable Git discovery shared by focused review consumers."""
    if not re.fullmatch(r'[0-9a-f]{40}',commit):
        raise ValueError('EXACT_COMMIT_REQUIRED')
    if not patterns:return set()
    # Group identical definition prefixes into a single alternation. Avoid
    # one independent regex engine per symbol on every line of the tree.
    grouped={};other=[]
    for pattern in patterns:
        match=re.fullmatch(r'(function|\(class\|trait\|interface\|enum\))\[\[:space:\]\]\+&\?\[\[:space:\]\]\*([A-Za-z_][A-Za-z0-9_]*)\(\[\^A-Za-z0-9_\]\|\$\)',pattern)
        if match:grouped.setdefault(match[1],set()).add(match[2])
        else:other.append(pattern)
    combined=other+[prefix+r'[[:space:]]+&?[[:space:]]*('+ '|'.join(sorted(names))+r')([^A-Za-z0-9_]|$)'
                    for prefix,names in sorted(grouped.items())]
    args=['git','-C',str(repo),'grep','-l','-z','-i','-E']
    for pattern in combined:args.extend(['-e',pattern])
    args.extend([commit,'--',':(glob)wp-content/plugins/**/*.php',':(glob)wp-content/mu-plugins/**/*.php'])
    result=subprocess.run(args,capture_output=True,timeout=60)
    if result.returncode not in (0,1):raise RuntimeError('DEPENDENCY_DISCOVERY_FAILED')
    prefix=commit+':';hits=set()
    for item in result.stdout.decode().split(chr(0)):
        if not item:continue
        if not item.startswith(prefix):raise ValueError('DEPENDENCY_DISCOVERY_SCOPE')
        path=item[len(prefix):]
        if path.lower().endswith('.php') and not any(p.lower() in ('test','tests','fixtures','__tests__') for p in path.split('/')[3:-1]):
            hits.add(path)
    return hits


class DependencySearchIndex:
    """Persist advisory search results by exact runtime tree and pattern batch.

    Extraction remains content-addressed by the existing blob cache. Never
    cache a partial or failed search, nor accept cache data as authority.
    """
    def __init__(self, repo, commit, directory):
        self.repo=repo;self.commit=commit
        self.directory=Path(directory)/'dependency-search-v1'
        self.directory.mkdir(parents=True,exist_ok=True)
        if self.directory.is_symlink():raise ValueError('DEPENDENCY_CACHE_SYMLINK')
        if not re.fullmatch(r'[0-9a-f]{40}',commit):raise ValueError('EXACT_COMMIT_REQUIRED')
        def git(*args):
            return subprocess.check_output(['git','-C',str(repo),*args],timeout=120)
        if git('rev-parse',commit+'^{commit}').decode().strip()!=commit:
            raise ValueError('EXACT_COMMIT_REQUIRED')
        roots=('wp-content/plugins','wp-content/mu-plugins')
        # The tree object covers content, filenames, mode, additions/deletions.
        self.tree=hashlib.sha256(git('ls-tree','-z',commit,'--',*roots)).hexdigest()
        self.engine=hashlib.sha256(Path(__file__).read_bytes()).hexdigest()
        self.allowed=set()
        for entry in git('ls-tree','-rz',commit,'--',*roots).decode().split(chr(0)):
            if not entry:continue
            meta,path=entry.split('\t',1);mode,kind,blob=meta.split()
            if mode in ('100644','100755') and kind=='blob' and path.lower().endswith('.php') and not any(
                p.lower() in ('test','tests','fixtures','__tests__') for p in path.split('/')[3:-1]):
                self.allowed.add(path)
        self.stats={'search_cache_hits':0,'search_cache_misses':0,'search_cache_invalid':0,'search_cache_writes':0}

    def search(self, patterns):
        if not patterns:return set()
        identity={'contract':'mad4b.dependency-search-cache.v1','tree':self.tree,
                  'engine':self.engine,'patterns':sorted(set(patterns))}
        key=hashlib.sha256(json.dumps(identity,sort_keys=True,separators=(',',':')).encode()).hexdigest()
        target=self.directory/(key+'.json')
        try:
            if target.is_symlink() or target.stat().st_size>8*1024*1024:raise ValueError('INVALID_CACHE_ENTRY')
            packet=json.loads(target.read_text(encoding='utf-8'))
            paths=packet['paths']
            digest=hashlib.sha256(json.dumps(paths,ensure_ascii=True,separators=(',',':')).encode()).hexdigest()
            if (packet['identity']!=identity or packet['paths_sha256']!=digest or not isinstance(paths,list)
                or any(not isinstance(p,str) or p not in self.allowed for p in paths)
                or paths!=sorted(set(paths))):
                raise ValueError('INVALID_CACHE_ENTRY')
            self.stats['search_cache_hits']+=1
            return set(paths)
        except FileNotFoundError:pass
        except (ValueError,KeyError,TypeError,OSError):
            self.stats['search_cache_invalid']+=1
        self.stats['search_cache_misses']+=1
        paths=sorted(search_runtime_definition_candidates(self.repo,self.commit,patterns)&self.allowed)
        packet={'identity':identity,'paths':paths,
                'paths_sha256':hashlib.sha256(json.dumps(paths,ensure_ascii=True,separators=(',',':')).encode()).hexdigest()}
        # Atomic publication supports parallel readers; failure is only a miss.
        temp=None
        try:
            with tempfile.NamedTemporaryFile(mode='w',dir=self.directory,delete=False,encoding='utf-8') as f:
                temp=Path(f.name);json.dump(packet,f,ensure_ascii=True)
            os.replace(temp,target)
            self.stats['search_cache_writes']+=1
        except OSError:
            if temp is not None:temp.unlink(missing_ok=True)
        return set(paths)


def merge_focused_inventory(source, extra):
    if source['source_commit']!=extra['source_commit'] or source.get('scope')!='focused' or extra.get('scope')!='focused':
        raise ValueError('FOCUSED_INVENTORY_REVISION_MISMATCH')
    requested=set(source['requested_paths'])
    if requested.intersection(extra['requested_paths']):
        raise ValueError('OVERLAPPING_FOCUSED_INVENTORIES')
    files=sorted(source['files']+extra['files'],key=lambda f:f['path'])
    return {**source,'files':files,'gaps':source['gaps']+extra['gaps'],
        'requested_paths':sorted(requested|set(extra['requested_paths'])),
        'unique_blobs':len({f['blob'] for f in files}),
        'persistent_cache_hits':source['persistent_cache_hits']+extra['persistent_cache_hits'],
        'worker_stats':{k:source['worker_stats'].get(k,0)+extra['worker_stats'].get(k,0)
                        for k in set(source['worker_stats'])|set(extra['worker_stats'])}}


def callable_dependency_patterns(source, entries):
    """Prioritize missing entry owners, then referenced class/function definitions."""
    defined=set();classes=set()
    for f in source['files']:
        for row in f['observations']:
            if row['operation'] in ('php_method_definition','php_function_definition'):defined.add(row['literal'])
            elif row['operation']=='php_class_definition':classes.add(row['literal'])
    def pattern(symbol, cls=False):
        if not isinstance(symbol,str) or not symbol:return None
        if '::' in symbol:
            if symbol in defined:return None
            symbol=symbol.rsplit('::',1)[0];cls=True
        if symbol in (classes if cls else defined):return None
        name=symbol.split(chr(92))[-1]
        if not re.fullmatch(r'[A-Za-z_][A-Za-z0-9_]*',name):return None
        return (('(class|trait|interface|enum)' if cls else 'function')+
                r'[[:space:]]+&?[[:space:]]*'+name+r'([^A-Za-z0-9_]|$)')
    priority={p for e in entries if (p:=pattern(e.get('symbol')))}
    dependency=set()
    for f in source['files']:
        for row in f['observations']:
            if row['operation']!='php_callable_site':continue
            kind=row.get('call_kind')
            if kind in ('METHOD','FUNCTION','INDIRECT','REFLECTION','SUBSCRIPTION','REST_REGISTRATION','ABILITY_REGISTRATION'):
                p=pattern(row.get('literal'))
            elif kind in ('CLASS_PARENT','CLASS_TRAIT','CLASS_INTERFACE','OBJECT_TYPE'):
                p=pattern(row.get('literal'),True)
            else:continue
            if p:dependency.add(p)
    return sorted(priority),sorted(dependency-priority)


def expand_callable_dependencies(repo, source, report, cache_dir=None, *, max_rounds=4, max_files=160, max_patterns=500):
    """Bounded definition discovery; preserve original review target scope."""
    if (type(max_rounds) is not int or not 0<=max_rounds<=20 or
        type(max_files) is not int or not 1<=max_files<=5000 or
        type(max_patterns) is not int or not 1<=max_patterns<=1000):
        raise ValueError('INVALID_CALLABLE_DEPENDENCY_BUDGET')
    if source.get('scope')!='focused' or source.get('source_role')=='TEST_CANDIDATE' or source['source_commit']!=report['exact_head_sha']:
        raise ValueError('CALLABLE_DEPENDENCY_SCOPE_MISMATCH')
    commit=source['source_commit'];initial=len(source['requested_paths'])
    if initial>max_files:raise ValueError('INITIAL_DEPENDENCY_SCOPE_EXCEEDS_BUDGET')
    searched=set();rounds=[];truncated=False;pending=set();search_failures=[]
    entries=report.get('entry_candidates',[])
    placements={f['placement'] for f in source['files']}
    index=DependencySearchIndex(repo,commit,cache_dir) if cache_dir is not None else None
    entry_hits=set()
    for round_no in range(1,max_rounds+1):
        entry_patterns,dependency_patterns=callable_dependency_patterns(source,entries)
        first=[p for p in entry_patterns if p not in searched][:max_patterns]
        rest=[p for p in dependency_patterns if p not in searched][:max_patterns-len(first)]
        patterns=first+rest
        if not patterns and not pending:break
        requested=set(source['requested_paths'])
        try:
            # Resolve test entry owners ahead of unrelated lexical references.
            for group,is_entry in ((first,True),(rest,False)):
                if not group:continue
                hits=index.search(group) if index is not None else search_runtime_definition_candidates(repo,commit,group)
                searched.update(group)
                pending.update(hits-requested)
                if is_entry:entry_hits.update(hits)
        except (subprocess.TimeoutExpired,RuntimeError) as exc:
            search_failures.append({'round':round_no,'pattern_count':len(patterns),'reason':type(exc).__name__})
            truncated=True;break
        ranked=sorted(pending,key=lambda p:(p not in entry_hits,'/'.join(p.split('/')[:3]) not in placements,p))
        remaining=max_files-len(requested);selected=ranked[:remaining]
        rounds.append({'round':round_no,'patterns':len(patterns),'candidate_files':len(pending),'added_files':len(selected)})
        if not selected:
            if pending:truncated=True
            # A batch with no matches may still leave unsearched patterns.
            if not patterns or not remaining:break
            continue
        extra=inventory(repo,commit,cache_dir=cache_dir,paths=selected)
        source=merge_focused_inventory(source,extra)
        pending.difference_update(selected)
        if len(source['requested_paths'])>=max_files:break
    remaining_patterns=len(set(sum(callable_dependency_patterns(source,entries),[]))-searched)
    truncated=truncated or bool(pending or remaining_patterns)
    return source,{'initial_files':initial,'requested_files':len(source['requested_paths']),
        'added_files':len(source['requested_paths'])-initial,'rounds':rounds,
        'searched_patterns':len(searched),'remaining_search_patterns':remaining_patterns,
        'deferred_candidate_files':len(pending),'search_failures':search_failures,'truncated':truncated,
        'persistent_cache_hits':source['persistent_cache_hits'],
        'search_index':index.stats if index is not None else None,
        'coverage_complete':False,'authorizing':False}


if __name__ == '__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--repo',required=True,type=Path)
    parser.add_argument('--commit',required=True)
    parser.add_argument('--compare-base')
    parser.add_argument('--path', action='append')
    args=parser.parse_args()
    if args.compare_base and not args.path:
        parser.error('--compare-base requires a focused --path scope')
    result=inventory(args.repo,args.commit,paths=args.path)
    if args.compare_base:
        result=callable_delta(inventory(args.repo,args.compare_base,paths=args.path),result)
    print(json.dumps(result,ensure_ascii=True))
    raise SystemExit(bool(result.get('gaps',[]) or result.get('base_gaps',[]) or result.get('head_gaps',[])))
