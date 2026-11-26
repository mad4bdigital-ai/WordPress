# Native metadata delayed fill and generation binding experiment

The original isolated engine runner now has native-generation-race mode.
The baseline case uses unchanged WordPress metadata cache-aside behavior:
a repeatable-read snapshot on one DB connection, independent committed
row update on a second connection, postcommit native cache deletion, and
the old reader's delayed core get_post_meta/update_meta_cache fill. A
fresh PHP process sees the old metadata despite the committed new row.
The experiment demonstrates the race with overlapping database snapshots;
it does not measure frequency in ordinary autocommit frontend requests.

A second case uses a test-only seam in the copied LiteSpeed wrapper key
function, gated by exact reviewed wrapper source digest and fixture
identity. No native vendor file is committed, edited in either live site,
or changed in the original vendor source tree. The fixture reads an
indexed synthetic generation option from the same database snapshot and
binds only one synthetic resource to its generation per PHP process.
The independent writer advances source and generation in one transaction.
An old core cache fill remains in generation one; a fresh process reads
generation two and the new value, with an unrelated resource still warm.

Both original vendor variants passed 32/32 checks each across five PHP
processes. The unchanged native-absence mode also passed 15/15 on the
Wayfa source. All databases, cache keys, configuration, and source seam
changes are isolated to the fixture. No new runtime hook, cache key
scheme, generation table or provider admission has been introduced.

Next production design must qualify an original provider key/binding
interface and an authoritative indexed per-resource generation head,
including atomic participation in the existing source transaction.
All native read, add, set, delete, multi-key, blog and normal WordPress
write paths must agree on namespace semantics. In particular, a request
with an old binding that performs a legitimate write must not invalidate
only an old namespace; old namespace lifetime, in-flight readers,
database outage/reconnect behavior, deployment transitions and provider
fingerprint qualification require explicit design and tests. A fixture
generation suffix is not a drop-in production implementation or proof
of global cache coherence. The existing shared-cache executor hold,
signed operation scope and commercial exclusions remain unchanged.
