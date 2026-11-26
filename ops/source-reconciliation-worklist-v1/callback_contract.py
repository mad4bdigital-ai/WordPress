"""Static callback contract and test reference review; no execution or admission."""
import collections,re
from lineage import sha

# Only literal hook names and simple named callbacks. Ambiguous class context is
# deliberately unresolved. No evaluation of PHP or arbitrary callback bodies.
HOOK=re.compile(rb"""\b(add_action|add_filter)\s*\(\s*(['"])([A-Za-z0-9_./:-]{3,191})\2\s*,\s*(?:(['"])([A-Za-z_][A-Za-z0-9_]*)\4|\[\s*(self::class|static::class|__CLASS__|[A-Za-z_][A-Za-z0-9_]*::class|['"][A-Za-z_][A-Za-z0-9_]*['"])\s*,\s*(['"])([A-Za-z_][A-Za-z0-9_]*)\7\s*\])\s*(?:,\s*(\d+)\s*(?:,\s*(\d+)\s*)?)?\)""",re.I)
CLASS=re.compile(rb'\bclass\s+([A-Za-z_][A-Za-z0-9_]*)\s*(?:extends\b|implements\b|\{)',re.I)

def callbacks(raw):
    owners=set(CLASS.findall(raw))
    out=collections.defaultdict(set)
    for m in HOOK.finditer(raw):
        kind,hook=m.group(1).lower(),m.group(3)
        if m.group(5):
            identity=m.group(5).lower()
        else:
            owner=m.group(6)
            if owner in (b'self::class',b'static::class',b'__CLASS__'):
                if len(owners)!=1:continue
                owner=next(iter(owners))
            elif owner.endswith(b'::class'):owner=owner[:-7]
            else:owner=owner[1:-1]
            identity=owner.lower()+b'::'+m.group(8).lower()
        key=sha(kind+b'\0'+hook)
        out[key].add((sha(identity),int(m.group(9) or 10),int(m.group(10) or 1)))
    return out

def compare_callbacks(source,target):
    a,b=callbacks(source),callbacks(target)
    common=a.keys()&b.keys()
    exact=sum(a[k]==b[k] for k in common)
    return {'source_literal_hooks':len(a),'candidate_literal_hooks':len(b),
            'shared_literal_hooks':len(common),'exact_callback_contracts':exact,
            'different_callback_contracts':len(common)-exact,
            'source_only_literal_hooks':len(a.keys()-b.keys()),
            'state':'EXACT_LITERAL_CALLBACK_CANDIDATE' if exact else 'SHARED_HOOK_DIFFERENT_CALLBACK' if common else 'NO_SHARED_RESOLVED_CALLBACK',
            'behavior_verified':False,'ownership_verified':False,'retirement_eligible':False}

def test_references(path,tests):
    """Filename references are review leads only, not evidence of exercised behavior."""
    name=path.rsplit('/',1)[-1].encode()
    if not name.endswith(b'.php'):return []
    pattern=re.compile(rb'(?<![A-Za-z0-9_.-])'+re.escape(name)+rb'(?![A-Za-z0-9_.-])')
    return sorted(p for p,raw in tests.items() if pattern.search(raw))

def index_test_references(paths,tests):
    """Bulk exact basename lookup with the same boundaries as test_references.

    Scan each test body once. Names are review leads, not test execution or
    evidence of behavior. Retain the existing single-file lookup contract.
    """
    names={}
    for path in paths:
        name=path.rsplit('/',1)[-1].encode()
        if name.endswith(b'.php'):
            names.setdefault(name,set()).add(path)
    hits={name:set() for name in names}
    # Every maximal token is bounded by the original negative lookarounds.
    # Unusual filenames outside the token grammar retain the original reader.
    ordinary={name for name in names if re.fullmatch(rb'[A-Za-z0-9_.-]+',name)}
    unusual=names.keys()-ordinary
    for test,raw in tests.items():
        for token in re.finditer(rb'[A-Za-z0-9_.-]+',raw):
            name=token.group()
            if name in ordinary:hits[name].add(test)
    for name in unusual:
        path=next(iter(names[name]))
        hits[name].update(test_references(path,tests))
    return {path:sorted(hits[name]) for name,group in names.items() for path in group}

def review_batch(rows,legacy_sources,candidate_sources,tests):
    """Review exact preimage-bound pairs once; reject stale input, no mutation."""
    paths={r['path'] for r in rows}
    paths.update(c['path'] for r in rows for c in r['candidate_reviews'])
    refs=index_test_references(paths,tests)
    output=[]
    for row in rows:
        path=row['path'];raw=legacy_sources[path]
        if sha(raw)!=row['target_sha256']:raise ValueError('legacy preimage changed')
        result={'path':path,'target_sha256':row['target_sha256'],
                'legacy_test_references':refs.get(path,[]),'candidate_reviews':[],
                'authorizing':False,'retirement_eligible':False}
        for candidate in row['candidate_reviews']:
            name=candidate['path'];data=candidate_sources[name]
            if sha(data)!=candidate['source_sha256']:raise ValueError('candidate preimage changed')
            review=compare_callbacks(raw,data)
            review.update(path=name,source_sha256=candidate['source_sha256'],test_references=refs.get(name,[]))
            result['candidate_reviews'].append(review)
        result['state']='EXACT_CALLBACK_CANDIDATE' if any(x['exact_callback_contracts'] for x in result['candidate_reviews']) else 'DIFFERENT_CALLBACK_CANDIDATE' if any(x['different_callback_contracts'] for x in result['candidate_reviews']) else 'NO_RESOLVED_CALLBACK_CANDIDATE'
        output.append(result)
    return output
