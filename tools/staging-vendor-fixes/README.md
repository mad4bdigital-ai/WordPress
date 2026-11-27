# Staging vendor runtime boundary repairs

The live ETG search archive loses its Cairo search when pagination executes,
and permalink pagination appends `pagenum/2/` inside the final query value.
ARE renders PHP warnings from a null JetEngine block identity and an Elementor
array used as a text replacement. These candidates repair the actual bundled
vendor sources; they do not change site content or authority.

The recipes pin the full input archive and each original modified file. The
builder rejects drift, duplicate ZIP paths, traversal, and symlinks. All input
packages must match the reviewed repository bundles. It produces normalized,
installable plugin ZIPs and a SHA-256 manifest without executing WordPress.

Changes:

- JetEngine rejects invalid block identities before array access. It also normalizes the Leaflet case separator in the Maps Listings block without changing provider fall-through. Both repairs are bound to exact reviewed input bytes.
- JetElements uses colon case separators in the real Lottie render switch,
  removing PHP 8.5 deprecations without changing its local/external/default routing.
- Elementor text replacements reject arrays and non-stringable objects; the
  structured `returnType=object` branch and stringable/scalar values remain intact.
  This bounds invalid output; the offending site tag configuration still needs review.
- JetSmartFilters builds pagination paths before the query and fragment in PHP
  and JavaScript. Plain URLs retain the query; PHP sort type is initialized per argument.
- JetSearch carries the configured search parameter and three public form fields
  into JetSmartFilters AJAX `extra_props`, preserving explicit values. Arbitrary
  query parameters, array inputs, and values above 8 KiB are excluded. No site ID,
  post ID, domain, taxonomy ID, or query ID is hardcoded.

Run from the repository root with Python 3, Node.js, and PHP:

```bash
python3 tools/staging-vendor-fixes/verify.py
python3 tools/staging-vendor-fixes/build.py --source wp-content/plugins --output /tmp/mad4b-vendor-candidates
```

`verify.py` exercises actual vendor classes and the bundled pagination method,
reproduces failures against original source, checks every payload entry, rejects
archive drift, and repeats the build to verify deterministic hashes.

The candidate manifest includes the original plugin version, canonical entrypoint,
archive digest and per-file before/after digests. A matching version string alone
does not prove the installed source matches. The existing `repair-status.json` is
historical evidence from the earlier cycle, not a live readiness endpoint.

The dedicated Public response and vendor runtime boundaries workflow executes the
actual-source fixtures on PHP 7.4, 8.3 and 8.5. It rejects warnings/deprecations in
lint output, verifies that each original regression fails for the expected reason,
and publishes review-only candidate artifacts after the PHP 8.5 job succeeds.
Local validation used PHP 8.3 and Node.js. The PHP 8.5 live scenario still needs
verification after deployment. These are **uncertified Staging candidates**, not
a successful deployment or a Production release. Existing plugin versions are
retained; the candidate manifest identifies the patched bytes.

Before applying: read installed plugin versions and source digests, back up the
installed packages and relevant settings, and obtain the governed package plan
and exact operation ticket. Preserve all plugin settings. After replacement,
invalidate the affected frontend asset cache and repeat Cairo search → page 2 →
reload, ARE home rendering, image dynamic tags, sorting, and WPML navigation.
Restore exact previous packages if those checks fail. User-owned content fixes,
the broken ETG link, verification text, and form encoding are separate pending
site mutations; these packages do not claim to repair them.

For installed file-level reconciliation, pass an observed JSON object containing
`plugin`, `version` and `files` (relative installed paths mapped to SHA-256):

```bash
python3 tools/staging-vendor-fixes/build.py --source wp-content/plugins --plugin jet-engine --review-installed observed.json
```

The review compares exact pinned input and deterministic repaired file digests.
It reports matching repairs, exact input candidates, and unresolved variants
without building, downgrading, replacing files, or authorizing execution.
A matching file does not prove full package or runtime parity.


## Managed solution lifecycle

Each MAD4B-owned behavior has a stable solution ID and explicit revision in
the original recipes catalog. Vendor versions and file digests describe
implementation applicability; they do not define ownership or solution
identity. Installed review projects file evidence to those stable IDs.
A changed vendor implementation requests a behavior review of the affected
solution, not an automatic rewrite or recertification of all capabilities.
A matching implementation does not alone establish runtime acceptance or
prove that the upstream vendor has solved the problem.

JetSearch search context now has a first-party WordPress hook in the existing
platform compatibility module. The old vendor recipe remains a migration
fallback for older releases. To build a review-only package without that
vendor patch, select `--native-solution jetsearch.ajax-search-context`.
The resulting manifest explicitly requires target acceptance of the central
hook before that package may replace an older patched package.
Compile-boundary fixes retain their pinned managed-patch mechanism.

### Independent behavior probes

For a reviewed candidate archive, run the existing fixture by solution. The catalog now supports six independent managed-patch probes; the JetSearch native-hook contract remains tested separately.

```bash
python3 tools/staging-vendor-fixes/verify.py --probe-archive /path/to/jet-engine.zip --solution jetengine.block-identity
python3 tools/staging-vendor-fixes/verify.py --probe-archive /path/to/jet-engine.zip --solution jetengine.maps-case-syntax
```

Use an isolated, network-disabled, unprivileged PHP test environment for candidate
vendor code. A passing result demonstrates the selected behavior on the tested
archive, not vendor provenance, full runtime acceptance, or permission to retire
a managed solution. A missing target or unrelated fixture error remains unresolved.
The full verification workflow exercises all declared independent probes against
the original and repaired archives. Pagination checks both PHP and JavaScript;
sorting is tested independently even though it shares a source file with pagination.

### Provider solution lifecycle plan

Use the existing verification command to evaluate every registered solution
for a reviewed candidate archive, including the native-hook migration path:

```bash
python3 tools/staging-vendor-fixes/verify.py --source wp-content/plugins --probe-archive /path/to/jet-engine.zip --lifecycle-provider jet-engine
```

The plan distinguishes an existing repair still required by the candidate,
an observed managed implementation, a possible upstream resolution and
an unresolved affected solution. It does not infer upstream ownership
from a passing test or authorize retirement. The original pinned package
is used only to identify known implementation bytes. No installed site
is changed.

For central grouping, pass a JSON array of lifecycle plans through the existing
Company Manager command (central administrator context required):

```bash
wp mad4b company-provider-review-plan --solution-lifecycle < lifecycle-plans.json
```

Groups use solution identity and revision, preserving archive-specific evidence
and conflicting observations. They remain source-level advisory plans until
the exact target installation and runtime acceptance are established.

The single canonical recipe catalog is now `wp-content/plugins/mad4b-site-control-plane/config/managed-compatibility-solutions.json`. Build, verification and target observation use the same bytes. Exact target file digests and native hook registration are passive observations, not behavioral acceptance.


The catalog includes derived implementation profiles for exact known solution
subsets in each file. Regenerate the reviewed evidence with
`build.py --source wp-content/plugins --implementation-profiles`; build and
review reject stale profiles. Shared files retain other managed solutions.
The Company Manager uses the same profiles to recommend only affected solution
work; an unknown digest requests a behavioral review, not a blind rewrite.

### Selective candidate and exact rollback

`build.py --source wp-content/plugins --plugin jet-smart-filters --selective-archive /path/to/reviewed-target.zip --select-solution jetsmartfilters.sort-type --output /tmp/unique-review`

The overlay contains only changed files; the rollback ZIP contains their exact
preimages. Other managed solutions in shared files remain intact. A repeated
selection produces an empty overlay when the requested solution is already
present. The provider version is not changed, and unreviewed target bytes
are rejected. This is a source-side candidate, not an installation command.
The existing company code-release executor currently limits its permitted
plugin targets to registered first-party components; vendor overlay admission
requires a separately qualified provider route, not expansion of that boundary.


Use `verify.py --source wp-content/plugins --probe-archive /path/to/reviewed-target.zip --selective-directory /tmp/unique-review --selective-provider jet-smart-filters --select-solution jetsmartfilters.sort-type` in the isolated test environment. Verification regenerates the candidate, checks before/after hashes, reconstructs a copy, verifies unchanged bytes, replays rollback preimages and tests both the requested and preserved solution behavior. It does not execute a live transaction.

The central JetSearch native hook is a registered first-party source component
in the existing company code-release catalog. Its eligibility is restricted to
the normal immutable source, target policy, plan, signed execution and runtime
acceptance flow. It is not permission to mutate vendor PHP. Selective vendor
overlays remain separate admission candidates; the existing certified full
package route is not an automatic fallback.

The existing Company Manager observation now includes per-provider exact
transition candidates. Pass the complete exported observation as
`--target-observation observation.json` to the existing selective verifier
to compare catalog identity, freshness, provider main-file digest, version,
all requested target preimages (including unchanged files) and exact changed
file transitions. This is only a consistency check of supplied evidence;
the verifier does not attest its independent provenance or admit execution.
