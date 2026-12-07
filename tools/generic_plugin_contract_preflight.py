"""Generic plugin contract preflight: pure package and state comparisons.
Inputs are observations, not signed claims. Never dispatch or authorize.
"""
import hashlib
import ast
import json
import re
from urllib.parse import urlsplit

from generic_plugin_source_review import build_candidate, git_bytes, SourceReviewError

class ContractError(ValueError):
    pass

def require(ok, code):
    if not ok:
        raise ContractError(code)

def exact_digest(value):
    return isinstance(value, str) and re.fullmatch(r"[a-f0-9]{64}", value) is not None

def validate_scope(target, uuid, resolver_result):
    require(isinstance(target, str) and re.fullmatch(r"[a-z0-9-]+:(staging|production)",target), "TARGET_INVALID")
    require(isinstance(uuid,str) and re.fullmatch(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}",uuid),"SITE_UUID_INVALID")
    require(isinstance(resolver_result,dict), "DESTINATION_OBSERVATION_INVALID")
    dest=resolver_result.get("destination")
    if dest is None:
        return None
    require(isinstance(dest,dict) and resolver_result.get("state")=="DESTINATION_VERIFIED_EXACT_RELEASE_GRANT_REQUIRED",
            "DESTINATION_OBSERVATION_UNRECOGNIZED")
    company,environment=target.split(":")
    require(dest.get("company_id")==company and dest.get("environment")==environment
            and dest.get("site_uuid")==uuid and exact_digest(dest.get("binding_fingerprint")),
            "DESTINATION_SCOPE_MISMATCH")
    origin=dest.get("canonical_origin")
    require(isinstance(origin,str), "ORIGIN_INVALID")
    u=urlsplit(origin)
    require(u.scheme=="https" and u.hostname and not u.username and not u.password
            and not u.query and not u.fragment and not u.path, "ORIGIN_INVALID")
    require(dest.get("provider") in ("registry_ssh_wpcli","docker_wpcli"), "DESTINATION_PROVIDER_UNKNOWN")
    return {k:dest.get(k) for k in ("company_id","environment","site_id","site_uuid","canonical_origin","binding_id","binding_fingerprint","provider","host_id")}

def package_preflight(repo, plugin, commit, review_version=None, archive=None):
    record, expected=build_candidate(repo,plugin,commit,review_version)
    if archive is not None:
        require(isinstance(archive,bytes) and len(archive)==len(expected),"ARCHIVE_SIZE_MISMATCH")
        require(archive==expected,"ARCHIVE_SOURCE_MISMATCH")
    return {**record,"archive_review_match":True,"stored_archive_compared":archive is not None}

def component_contract_candidate(tx, gate, plugin, environment):
    # Structural source observation only. Do not import or execute arbitrary
    # code from the selected Git commit, and do not infer runtime admission.
    def definition(tree,name):
        return next((n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name==name),None)
    def calls(node,name):
        return node is not None and any(isinstance(n,ast.Call) and isinstance(n.func,ast.Name)
                                       and n.func.id==name for n in ast.walk(node))
    contracts=[n.value.value for n in gate.body if isinstance(n,ast.Assign)
        and len(n.targets)==1 and isinstance(n.targets[0],ast.Name)
        and n.targets[0].id=='COMPONENT_CONTRACT' and isinstance(n.value,ast.Constant)]
    identity=definition(gate,'package_identity')
    admit=definition(gate,'admit_package')
    transact=definition(tx,'transact')
    stage=definition(tx,'stage_package')
    if (contracts!=['mad4b.site-code-atomic-install.plan.v2'] or identity is None
        or not calls(admit,'package_identity') or not calls(admit,'original_admit')
        or not calls(transact,'package_identity') or not calls(transact,'stage_package')
        or not calls(stage,'archive_members')):
        return None
    if not isinstance(plugin,str) or not re.fullmatch(r'[a-z0-9][a-z0-9-]{1,79}',plugin):
        return None
    return {'contract':contracts[0],'state':'VERSIONED_COMPONENT_SOURCE_CANDIDATE',
            'component':plugin,'group_id':plugin+'-package','path':'wp-content/plugins/'+plugin,
            'environment_scope_matches':environment=='staging',
            'source_structure_observed':True,'runtime_provider_registered':False,
            'original_admission_verified':False,'authorizing':False}


def observe_atomic_source_scope(repo, commit, plugin, environment):
    """Static evidence of the original implementation, not enrollment or admission."""
    observation = {"scope":"exact_git_source_only", "plugin":plugin, "environment":environment,
                   "source_scope_verified":False, "source_scope_matches":False, "authorizing":False}
    try:
        transaction = git_bytes(repo,"show",commit+":ops/native-atomic-package-v1/package_transaction.py")
        admission = git_bytes(repo,"show",commit+":ops/native-atomic-package-v1/package_admission.py")
        tx = ast.parse(transaction)
        gate = ast.parse(admission)
        names = [n.value.value for n in tx.body if isinstance(n,ast.Assign)
                 and len(n.targets)==1 and isinstance(n.targets[0],ast.Name) and n.targets[0].id=="PLUGIN"
                 and isinstance(n.value,ast.Constant) and isinstance(n.value.value,str)]
        envs = [n.comparators[0].value for n in ast.walk(gate) if isinstance(n,ast.Compare)
                and len(n.ops)==1 and isinstance(n.ops[0],ast.Eq) and len(n.comparators)==1
                and isinstance(n.comparators[0],ast.Constant) and isinstance(n.comparators[0].value,str)
                and isinstance(n.left,ast.Call) and isinstance(n.left.func,ast.Attribute)
                and isinstance(n.left.func.value,ast.Name) and n.left.func.value.id=="plan"
                and n.left.func.attr=="get" and len(n.left.args)==1
                and isinstance(n.left.args[0],ast.Constant) and n.left.args[0].value=="environment"]
        candidate=component_contract_candidate(tx,gate,plugin,environment)
        if candidate is not None:
            observation['versioned_component_candidate']=candidate
        if len(names)==1 and len(envs)==1:
            observation.update(source_scope_verified=True,declared_plugin=names[0],declared_environment=envs[0],
                               source_scope_matches=(plugin==names[0] and environment==envs[0]),
                               transaction_source_sha256=hashlib.sha256(transaction).hexdigest(),
                               admission_source_sha256=hashlib.sha256(admission).hexdigest())
    except (SourceReviewError,SyntaxError,ValueError,TypeError):
        pass
    return observation


def review_binding(package, target, uuid, destination):
    """Content-addressed review observation only, not a signed execution plan."""
    require(package.get("release_registered") is False and package.get("installation_authorized") is False,
            "REVIEW_PACKAGE_NOT_UNSIGNED")
    require(exact_digest(package.get("archive_sha256")) and exact_digest(package.get("source_tree_sha256")),
            "REVIEW_PACKAGE_IDENTITY_INVALID")
    body = {"contract":"mad4b.generic-package-target-review.v1", "plugin":package["plugin"],
            "version":package["source_version"], "source_commit_sha":package["source_commit_sha"],
            "source_tree_sha256":package["source_tree_sha256"], "archive_sha256":package["archive_sha256"],
            "archive_bytes":package["archive_bytes"], "target":target, "site_uuid":uuid,
            "destination":destination, "destination_observed":destination is not None,
            "source_review_only":True, "execution_authorized":False, "authorizing":False}
    return {**body,"review_sha256":hashlib.sha256(json.dumps(body,sort_keys=True,ensure_ascii=False,separators=(",",":")).encode()).hexdigest()}


def contract_preflight(repo, plugin, commit, review_version, target, uuid, resolver_result, archive=None):
    package=package_preflight(repo,plugin,commit,review_version,archive)
    destination=validate_scope(target,uuid,resolver_result)
    atomic_scope=observe_atomic_source_scope(repo,commit,plugin,target.split(":",1)[1])
    scope_blockers=(["ORIGINAL_ATOMIC_SOURCE_SCOPE_UNVERIFIED"] if not atomic_scope["source_scope_verified"] else
                    ([] if atomic_scope["source_scope_matches"] else ["ORIGINAL_ATOMIC_SOURCE_SCOPE_MISMATCH"]))
    candidate=atomic_scope.get("versioned_component_candidate")
    # Keep the legacy V1 mismatch intact. Surface the specific V2 enrollment
    # requirement rather than mistaking technical compatibility for a grant.
    if candidate and candidate["environment_scope_matches"]:
        scope_blockers.append("ORIGINAL_ATOMIC_V2_PROVIDER_ADMISSION_NOT_VERIFIED")
    return {"contract":"mad4b.generic-plugin-install-preflight.v1",
            "state":"PACKAGE_REVIEW_MATCHED_NOT_ADMITTED",
            "package":package,"target":target,"site_uuid":uuid,"destination":destination,
            "destination_observation_state":resolver_result.get("state","UNKNOWN"),
            "atomic_source_scope":atomic_scope,
            "package_target_review":review_binding(package,target,uuid,destination),
            "blockers":(["ORIGINAL_DESTINATION_NOT_ESTABLISHED"] if destination is None else [])+scope_blockers+
              ["ORIGINAL_RELEASE_REGISTRATION_REQUIRED","ORIGINAL_EXECUTION_AUTHORIZATION_REQUIRED",
               "ORIGINAL_INDEPENDENT_READBACK_REQUIRED"],
            "release_registered":False,"execution_authorized":False,"job_verified":False,
            "original_313_certified":False,"mutation_performed":False,"dispatch_performed":False}

def compare_plugin_state(expected, observed):
    """Compare supplied pre/post state observations; does not authenticate their origin.
    Supports restoring an installed plugin or an originally absent plugin.
    """
    fields={"site_uuid","canonical_origin","environment","binding_fingerprint","plugin_slug",
            "status","version","tree_sha256","plugin_directory_exists"}
    def valid(row):
        if not isinstance(row,dict) or set(row)!=fields: return False
        if not exact_digest(row["binding_fingerprint"]): return False
        if row["status"]=="not_installed":
            return row["version"]=="" and row["tree_sha256"]=="" and row["plugin_directory_exists"] is False
        return (row["status"] in ("active","inactive") and isinstance(row["version"],str)
                and bool(row["version"]) and exact_digest(row["tree_sha256"])
                and row["plugin_directory_exists"] is True)
    require(valid(expected) and valid(observed),"PLUGIN_STATE_OBSERVATION_INVALID")
    differences=sorted(k for k in fields if expected[k]!=observed[k])
    return {"contract":"mad4b.generic-plugin-state-comparison.v1",
            "state":"OBSERVATIONS_MATCH" if not differences else "OBSERVATIONS_DIFFER",
            "different_fields":differences,"comparison_only":True,
            "independent_observation_authenticated":False,"database_restoration_verified":False,
            "original_313_certified":False,"execution_authorized":False}
