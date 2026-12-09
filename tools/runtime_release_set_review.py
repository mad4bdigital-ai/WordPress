"""Additive, non-authorizing release-set preparation from immutable local Git.
The original certified Control Plane/MCP pair contract is not changed.
"""
import hashlib,json,re,subprocess
from generic_plugin_source_review import git_bytes, require, SourceReviewError, plugin_entry_candidates

PREFIX='wp-content/plugins/'
# Asset cache revisions are independent of package headers. Keep them visible,
# but never use them to assign a package version or rewrite their values.
def is_asset_version_constant(name):
    return name == 'ASSET_VERSION' or name.endswith('_ASSET_VERSION')

def digest(value):
    return hashlib.sha256(json.dumps(value,sort_keys=True,separators=(',',':')).encode()).hexdigest()

def discover(repo, commit):
    require(re.fullmatch('[a-f0-9]{40}',commit) and git_bytes(repo,'cat-file','-t',commit).strip()==b'commit','EXACT_COMMIT_REQUIRED')
    rows=git_bytes(repo,'ls-tree','-d','-z',commit+':wp-content/plugins').split(b'\0')
    found={}
    for row in rows:
        if not row:continue
        meta,raw=row.split(b'\t',1)
        name=raw.decode()
        if not re.fullmatch(r'[a-z0-9][a-z0-9-]{1,79}',name):continue
        mode,kind,tree=meta.decode().split()
        require(mode=='040000' and kind=='tree','INVALID_COMPONENT_TREE')
        found[name]=tree
    return found

def header(repo,commit,name):
    prefix=PREFIX+name+'/'
    contents={}
    for record in git_bytes(repo,'ls-tree','-z',commit+':'+prefix.rstrip('/')).split(b'\0'):
        if not record:continue
        meta,filename=record.split(b'\t',1)
        mode,kind,_=meta.decode().split()
        f=filename.decode()
        if kind!='blob' or mode not in ('100644','100755') or not re.fullmatch(r'[A-Za-z0-9_.-]+\.php',f):continue
        contents[f]=git_bytes(repo,'show',commit+':'+prefix+f)[:8192]
    candidates=plugin_entry_candidates(contents)
    if len(candidates)!=1:return None
    entry=candidates[0]
    path=prefix+entry
    raw=contents[entry].decode(errors='replace')
    def field(key):
        matches=re.findall(r'(?mi)^\s*\*?\s*'+re.escape(key)+r':\s*([^\r\n]+)',raw)
        require(len(matches)<=1,'DUPLICATE_HEADER_FIELD')
        return matches[0].strip() if matches else ''
    title=field('Plugin Name');version=field('Version')
    if not title or not version:return None
    require(re.fullmatch(r'[0-9A-Za-z._+-]{1,80}',version),'VERSION_INVALID')
    deps=[s.strip() for s in field('Requires Plugins').split(',') if s.strip()]
    require(all(re.fullmatch(r'[a-z0-9][a-z0-9-]*',s) for s in deps) and len(set(deps))==len(deps),'DEPENDENCY_HEADER_INVALID')
    constants=re.findall(r"\bconst\s+VERSION\s*=\s*['\"]([^'\"]+)['\"]",raw)
    named=re.findall(r"""\bdefine\s*\(\s*['"]([A-Z0-9_]+_VERSION)['"]\s*,\s*['"]([^'"]+)['"]""",raw)
    assets={name:value for name,value in named if is_asset_version_constant(name)}
    require(len(assets)==sum(is_asset_version_constant(name) for name,value in named),'DUPLICATE_ASSET_VERSION_CONSTANT')
    constants.extend(value for name,value in named if not is_asset_version_constant(name))
    # Contract versions are not package versions.
    package_constants=[v for v in constants if re.fullmatch(r'\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.+-]+)?',v)]
    return {'entry':path,'version':version,'declared_dependencies':deps,'entry_version_constants':package_constants,
            'asset_version_constants':assets,
            'other_version_constants':[v for v in constants if v not in package_constants]}

def next_version(v):
    m=re.fullmatch(r'(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)',v)
    if m:return f'{m[1]}.{m[2]}.{int(m[3])+1}'
    # Legacy zero-patch RC sequences migrate to a fresh numeric successor.
    # Other prerelease families need explicit review to avoid collisions.
    m=re.fullmatch(r'(0|[1-9]\d*)\.(0|[1-9]\d*)\.0-rc\.(0|[1-9]\d*)',v)
    if m:return f'{m[1]}.{m[2]}.{int(m[3])+1}'
    return None

def version_decision(before,after,changed):
    if after is None:return 'ENTRY_OR_VERSION_REVIEW_REQUIRED',None
    version=after['version']
    if any(c!=version for c in after['entry_version_constants']):
        return 'VERSION_CONSTANT_MISMATCH',None
    if before is None:return 'NEW_COMPONENT_BASELINE_REQUIRED',None
    if not changed:return 'UNCHANGED_REUSE_VERSION',version
    if before['version']!=version:return 'EXPLICIT_VERSION_CHANGE_REVIEW_REQUIRED',version
    proposed=next_version(version)
    return ('PATCH_OR_RC_INCREMENT_PROPOSED',proposed) if proposed else ('VERSION_SCHEME_REVIEW_REQUIRED',None)

def incremental_review(rows, dependencies):
    """Separate source changes from compatibility review; never admit a release."""
    by_name={r['plugin']:r for r in rows}
    changed={n for n,r in by_name.items() if r['changed']}
    consumers={}
    for edge in dependencies['edges']:
        provider,consumer=edge['provider'],edge['consumer']
        if provider in by_name and consumer in by_name:
            consumers.setdefault(provider,set()).add(consumer)
    # Include observed class consumers, without claiming that lexical references
    # are hard dependencies or that the observed graph is complete.
    for ref in dependencies['plugin_class_observation']['references']:
        consumer=ref['consumer']
        for path in ref['declaration_paths']:
            if path.startswith(PREFIX):
                provider=path[len(PREFIX):].split('/')[0]
                if provider in by_name and consumer in by_name:
                    consumers.setdefault(provider,set()).add(consumer)
    affected=set(changed)
    pending=list(changed)
    while pending:
        for consumer in consumers.get(pending.pop(),set()):
            if consumer not in affected:
                affected.add(consumer)
                pending.append(consumer)
    blockers={r['consumer'] for r in dependencies['unresolved']}
    blockers.update(dependencies['cycle_or_cycle_dependent_components'])
    return {
        'contract':'mad4b.incremental-component-source-review.v1',
        'changed_source_components':sorted(changed),
        'historical_source_review_reused_components':sorted(n for n in changed
            if by_name[n].get('source_review_reuse', {}).get('state') == 'HISTORICAL_SOURCE_REVIEW_REUSED_CI_ONLY'),
        'new_source_review_required_components':sorted(n for n in changed
            if by_name[n].get('source_review_reuse', {}).get('state') != 'HISTORICAL_SOURCE_REVIEW_REUSED_CI_ONLY'),
        'unchanged_dependency_review_components':sorted(affected-changed),
        'unchanged_outside_observed_impact':sorted(set(by_name)-affected),
        'observed_dependency_issue_components':sorted(blockers),
        'scope':'source_comparison_only',
        'live_compatibility_verified':False,
        'existing_release_admission_required':True,
        'release_authorized':False,
    }

SOURCE_REGISTRY = PREFIX + 'mad4b-site-control-plane/config/cross-plugin-sources.json'


def historical_source_reviews(repo, baseline):
    """Use only the already recorded source reviews in the immutable baseline."""
    try:
        raw = git_bytes(repo, 'show', baseline + ':' + SOURCE_REGISTRY)
        doc = json.loads(raw)
        if doc.get('contract') != 'mad4b.cross-plugin-sources.v1' or not isinstance(doc.get('sources'), list):
            return {}
        grouped = {}
        for record in doc['sources']:
            if not isinstance(record, dict):
                return {}
            path = record.get('plugin_subdirectory', '')
            if isinstance(path, str) and re.fullmatch(r'wp-content/plugins/[a-z0-9][a-z0-9-]{1,79}', path):
                grouped.setdefault(path[len(PREFIX):], []).append(record)
        return {slug: rows[0] for slug, rows in grouped.items() if len(rows) == 1}
    except (SourceReviewError, ValueError, TypeError):
        return {}


def inherit_source_review(repo, baseline, commit, slug, after, historical):
    """Derive a CI-only source review reference from the original pinned tree.

    This is not an artifact certificate: the new archive, current tests,
    dependencies and original release admission must still be verified.
    """
    if after is None or not isinstance(historical, dict):
        return None
    if (historical.get('repository') != 'mad4bdigital-ai/WordPress'
            or historical.get('review_state') not in ('source_reviewed_artifact_pending',
                                                        'source_reviewed_artifact_certified')
            or historical.get('plugin_subdirectory') != PREFIX + slug
            or historical.get('plugin_file') != after['entry'][len(PREFIX):]):
        return None
    # Use the reviewed candidate identity, never an arbitrary caller-provided
    # SHA. A certified record may instead carry its original reviewed source.
    if historical.get('review_state') == 'source_reviewed_artifact_pending':
        prior = historical.get('candidate_source_commit_sha')
        version = historical.get('candidate_artifact_version')
        if historical.get('candidate_state') != 'REVIEW_ONLY_SOURCE_PINNED':
            return None
    else:
        prior = historical.get('source_commit_sha')
        version = historical.get('artifact_version')
    if not isinstance(prior, str) or not re.fullmatch(r'[a-f0-9]{40}', prior):
        return None
    try:
        git_bytes(repo, 'merge-base', '--is-ancestor', prior, baseline)
        before = header(repo, prior, slug)
        if not before or before['version'] != version or before['entry'] != after['entry']:
            return None
        if before['declared_dependencies'] != after['declared_dependencies']:
            return None
        # Reuse the shared whole-tree classifier, but accept only package-owned
        # version literals here. An equal-looking dependency/asset revision is
        # not proof of an unchanged source contract.
        from plugin_release_gate import (plugin_change_impact, release_declarations,
                                         ENTRY_RELEASE)
        old_text = git_bytes(repo, 'show', prior + ':' + before['entry']).decode('utf-8')
        new_text = git_bytes(repo, 'show', commit + ':' + after['entry']).decode('utf-8')
        old_fields = release_declarations(old_text, ENTRY_RELEASE)
        new_fields = release_declarations(new_text, ENTRY_RELEASE)
        owner = slug.upper().replace('-', '_') + '_VERSION'
        owners = {owner}
        if slug == 'dynamic-filter-seo-bridge':
            owners.add('DFSB_VERSION')
        if any(name not in owners and name in new_fields and value != new_fields[name][0]
               for name, (value, _) in old_fields.items()):
            return None
        impact = plugin_change_impact(prior, commit, slug, version, after['version'],
                                      after['entry'], repo=repo)
        if impact['classification'] != 'VERSION_DECLARATIONS_ONLY':
            return None
        return {'state': 'HISTORICAL_SOURCE_REVIEW_REUSED_CI_ONLY',
                'prior_source_commit': prior, 'prior_version': version,
                'source_commit': commit, 'source_version': after['version'],
                'review_source_id': historical.get('id'),
                'metadata_paths': impact['metadata_paths'],
                'current_regression_tests_required': True,
                'current_artifact_verification_required': True,
                'dependency_review_required': True,
                'release_admission_required': True,
                'release_certified': False, 'authorizing': False}
    except (SourceReviewError, UnicodeError, ValueError, TypeError, KeyError):
        return None


def prepare(repo,baseline,commit):
    old=discover(repo,baseline);new=discover(repo,commit)
    try:git_bytes(repo,'merge-base','--is-ancestor',baseline,commit)
    except SourceReviewError:raise SourceReviewError('BASELINE_NOT_ANCESTOR')
    rows=[]
    historical = historical_source_reviews(repo, baseline)
    for name in sorted(set(old)|set(new)):
        before=header(repo,baseline,name) if name in old else None
        after=header(repo,commit,name) if name in new else None
        changed=old.get(name)!=new.get(name)
        state,proposed=version_decision(before,after,changed)
        if name not in new:state,proposed='REMOVAL_REVIEW_REQUIRED',None
        row={'plugin':name,'baseline_tree':old.get(name),'source_tree':new.get(name),
             'changed':changed,'entry_path':after['entry'] if after else None,'ownership_verified':False,'baseline_version':before['version'] if before else None,
             'source_version':after['version'] if after else None,'proposed_version':proposed,
             'state':state,'declared_dependencies':after['declared_dependencies'] if after else [],
             'entry_version_constants':after['entry_version_constants'] if after else [],
             'asset_version_constants':after['asset_version_constants'] if after else {},
             'other_version_constants':after['other_version_constants'] if after else [],
             'dependency_certified':False,'release_authorized':False}
        if changed and state == 'EXPLICIT_VERSION_CHANGE_REVIEW_REQUIRED':
            inherited = inherit_source_review(repo, baseline, commit, name, after, historical.get(name))
            if inherited is not None:
                row['source_review_reuse'] = inherited
                row['state'] = 'VERSION_CHANGE_SOURCE_REVIEW_REUSED'
        rows.append(row)
    # Preserve the separately protected original Control Plane + Adapter pair.
    adapter_path=PREFIX+'mcp-adapter.zip'
    try:adapter=git_bytes(repo,'show',commit+':'+adapter_path)
    except SourceReviewError:adapter=None
    from runtime_release_dependencies import graph
    dependencies=graph(repo,commit,rows)
    identity={'baseline_commit':baseline,'source_commit':commit,'components':rows,'mcp_adapter_archive_sha256':hashlib.sha256(adapter).hexdigest() if adapter else None,'dependency_observation':dependencies,'incremental_review':incremental_review(rows,dependencies)}
    return {'contract':'mad4b.runtime-release-set-component-review.v1','baseline_certified':False,**identity,'candidate_set_sha256':digest(identity),
      'discovery_scope':'all canonical plugin directories; source candidates only, first-party ownership and admission not inferred',
      'dependency_scope':dependencies['coverage'],
      'version_assignment_state':'ORIGINAL_CERTIFIED_COMPONENT_BASELINE_REQUIRED',
      'version_assignment_authorized':False,
      'original_pair_certification_required':True,'release_registered':False,'release_certified':False,
      'installation_authorized':False,'mutation_performed':False}
