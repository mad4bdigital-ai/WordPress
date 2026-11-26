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
