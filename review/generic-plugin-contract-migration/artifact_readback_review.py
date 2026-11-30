"""Migration review only: compare package evidence with a WordPress observation.
This does not authenticate a 313 receipt or operate a native worker.
"""
import re
import hashlib
import json

from generic_package_inspector import inspect_package_for_review

def artifact_review_context(release, raw):
    if not isinstance(release,dict):
        raise ValueError("RELEASE_REVIEW_MISSING")
    if release.get("contract")!="mad4b.generic-plugin-unsigned-build.v1":
        raise ValueError("RELEASE_REVIEW_CONTRACT_INVALID")
    if release.get("release_registered") is not False or release.get("release_certified") is not False:
        raise ValueError("UNSIGNED_REVIEW_ONLY")
    for key in ("archive_sha256","source_tree_sha256"):
        if not re.fullmatch(r"[a-f0-9]{64}",str(release.get(key,""))):
            raise ValueError("REVIEW_DIGEST_INVALID")
    if not re.fullmatch(r"[a-f0-9]{40}",str(release.get("source_commit_sha",""))):
        raise ValueError("REVIEW_COMMIT_INVALID")
    package=inspect_package_for_review(raw,slug=release.get("plugin"),version=release.get("source_version"))
    if package["archive_sha256"]!=release["archive_sha256"] or len(raw)!=release.get("archive_bytes") or package["file_count"]!=release.get("file_count"):
        raise ValueError("PACKAGE_REVIEW_MISMATCH")
    prefix=release["plugin"]+"/"
    files={k[len(prefix):]:v for k,v in package["archive_file_hashes"].items()}
    digest=hashlib.sha256(json.dumps(files,sort_keys=True,separators=(",",":")).encode()).hexdigest()
    if digest!=release["source_tree_sha256"]:
        raise ValueError("SOURCE_TREE_REVIEW_MISMATCH")
    return {"contract":"mad4b.plugin-artifact-review-context.v1",
            "plugin":release["plugin"],"version":release["source_version"],
            "source_commit_sha":release["source_commit_sha"],"source_tree_sha256":digest,
            "package":package,"review_only":True,"release_certified":False,"execution_authorized":False}

def compare_observed_readback(context, destination, observation):
    if context.get("contract")!="mad4b.plugin-artifact-review-context.v1" or context.get("review_only") is not True:
        raise ValueError("REVIEW_CONTEXT_REQUIRED")
    if observation.get("contract")!="mad4b.generic-plugin-wordpress-observation.v1" or observation.get("observation_only") is not True:
        raise ValueError("READ_ONLY_OBSERVATION_REQUIRED")
    keys=("site_uuid","canonical_origin","environment")
    if not all(destination.get(k) and destination[k]==observation.get(k) for k in keys):
        raise ValueError("OBSERVED_TARGET_SCOPE_MISMATCH")
    if observation.get("plugin_slug")!=context["plugin"]:
        raise ValueError("OBSERVED_PLUGIN_MISMATCH")
    expected=context["package"]["archive_file_hashes"]
    observed=observation.get("file_hashes")
    if not isinstance(observed,dict) or any(not isinstance(k,str) or not k.startswith(context["plugin"]+"/") or not re.fullmatch(r"[a-f0-9]{64}",str(v)) for k,v in observed.items()):
        raise ValueError("OBSERVED_FILE_HASHES_INVALID")
    missing=sorted(expected.keys()-observed.keys())
    extra=sorted(observed.keys()-expected.keys())
    changed=sorted(k for k in expected.keys()&observed.keys() if expected[k]!=observed[k])
    version_match=observation.get("version")==context["version"]
    status_match=observation.get("status")=="active" and observation.get("plugin_directory_exists") is True
    return {"contract":"mad4b.generic-plugin-readback-comparison.v1",
            "state":"OBSERVED_PACKAGE_TREE_MATCH" if version_match and status_match and not (missing or extra or changed) else "OBSERVED_PACKAGE_TREE_DIFFERENT",
            "version_match":version_match,"active_state_match":status_match,
            "matched_files":len(expected)-len(missing)-len(changed),
            "missing_files":missing,"extra_files":extra,"changed_files":changed,
            "observation_only":True,"independent_observation_authenticated":False,
            "original_313_certified":False,"execution_authorized":False}
