"""Non-authorizing source review for exact plugin trees in local Git.
This module reviews and builds unsigned candidates only; it never registers releases or claims jobs.
"""
import hashlib
import io
import zipfile
import json
import re
import subprocess
from pathlib import Path

class SourceReviewError(ValueError):
    pass

def git_bytes(repo, *args):
    try:
        return subprocess.run(["git", "-C", str(repo), *args], check=True,
                              capture_output=True, timeout=20).stdout
    except (OSError, subprocess.SubprocessError) as exc:
        raise SourceReviewError("LOCAL_GIT_QUERY_FAILED") from exc

def require(ok, reason):
    if not ok:
        raise SourceReviewError(reason)

REVIEW_MAX_FILES = 4096
BUILD_MAX_FILES = 768

def plugin_entry_candidates(contents):
    """Same bounded WordPress header discovery for source and package review."""
    return sorted(name for name, data in contents.items()
                  if re.fullmatch(r"[A-Za-z0-9_.-]+\.php", name)
                  and re.search(rb"(?mi)^\s*\*?\s*Plugin Name:", data[:8192]))


def _read_source(repo, plugin, commit, review_version=None, *, max_files=BUILD_MAX_FILES):
    require(isinstance(plugin,str) and re.fullmatch(r"[a-z0-9][a-z0-9-]{1,79}",plugin), "PLUGIN_SLUG_INVALID")
    require(isinstance(commit,str) and re.fullmatch(r"[a-f0-9]{40}",commit), "EXACT_COMMIT_REQUIRED")
    require(git_bytes(repo,"cat-file","-t",commit).strip()==b"commit", "SOURCE_NOT_COMMIT")
    if review_version is not None:
        require(re.fullmatch(r"[0-9][a-zA-Z0-9._-]{0,39}",review_version), "REVIEW_VERSION_INVALID")
        require(".." not in review_version, "REVIEW_VERSION_INVALID")
        prefix=f"review/{plugin.removeprefix('mad4b-')}-{review_version}-source-candidate/source"
    else:
        prefix=f"wp-content/plugins/{plugin}"
    raw=git_bytes(repo,"ls-tree","-r","-z",commit,"--",prefix+"/")
    records=[r for r in raw.split(b"\0") if r]
    require(0<len(records)<=max_files, "SOURCE_TREE_EMPTY_OR_OVERSIZE")
    files={}; contents={}; total=0
    for row in records:
        meta,path=row.split(b"\t",1)
        mode,kind,blob=meta.decode("ascii").split(" ")
        name=path.decode("utf-8")
        require(name.startswith(prefix+"/"),"SOURCE_PATH_MISMATCH")
        rel=name[len(prefix)+1:]
        require(re.fullmatch(r"[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*",rel) and all(p not in (".","..") for p in rel.split("/")), "SOURCE_PATH_INVALID")
        require(mode in ("100644","100755") and kind=="blob", "NON_REGULAR_SOURCE_ENTRY")
        size=int(git_bytes(repo,"cat-file","-s",blob))
        require(0<=size<=16*1024*1024 and total+size<=64*1024*1024,"SOURCE_BYTES_LIMIT")
        data=git_bytes(repo,"cat-file","blob",blob)
        require(len(data)==size,"SOURCE_BYTES_MISMATCH")
        total+=size
        files[rel]=hashlib.sha256(data).hexdigest()
        contents[rel]=data
    entries=plugin_entry_candidates(contents)
    require(bool(entries),"PLUGIN_ENTRY_MISSING")
    require(len(entries)==1,"PLUGIN_ENTRY_AMBIGUOUS")
    entry=entries[0]
    entry_data=contents[entry][:8192]
    names=re.findall(rb"(?mi)^\s*\*?\s*Plugin Name:\s*([^\r\n]+)",entry_data)
    require(len(names)==1 and bool(names[0].strip()),"PLUGIN_NAME_INVALID")
    versions=re.findall(rb"(?mi)^\s*\*?\s*Version:\s*([^\r\n]+)",entry_data)
    require(bool(versions),"PLUGIN_VERSION_MISSING")
    require(len(versions)==1,"PLUGIN_VERSION_AMBIGUOUS")
    try:
        ver=versions[0].decode("utf-8").strip()
    except UnicodeError as exc:
        raise SourceReviewError("PLUGIN_VERSION_INVALID") from exc
    require(re.fullmatch(r"[0-9A-Za-z._+-]{1,80}",ver),"PLUGIN_VERSION_INVALID")
    require(review_version is None or ver==review_version,"REVIEW_VERSION_MISMATCH")
    tree=hashlib.sha256(json.dumps(files,sort_keys=True,separators=(",",":")).encode()).hexdigest()
    result = {"contract":"mad4b.generic-plugin-source-review.v1",
            "plugin":plugin,"source_commit_sha":commit,"source_git_path":prefix,
            "source_version":ver,"source_entry_path":prefix+"/"+entry,
            "plugin_file":plugin+"/"+entry,"source_tree_sha256":tree,
            "file_count":len(files),"source_bytes":total,
            "source_kind":"review_snapshot" if review_version is not None else "plugin_tree",
            "state":"SOURCE_REVIEW_COMPLETE_NOT_CERTIFIED",
            "source_git_bytes_verified":True,"release_registered":False,
            "release_certified":False,"installation_authorized":False,
            "dispatch_performed":False,"mutation_performed":False,
            "next_native_action":"original_release_candidate_review"}


    return result, contents

def review(repo, plugin, commit, review_version=None):
    return _read_source(repo, plugin, commit, review_version, max_files=REVIEW_MAX_FILES)[0]

# Trusted local review renderers only. No code, path or command is selected
# from an unreviewed plugin or a supplied manifest. These do not admit installs.
NATIVE_REVIEW_RENDERERS = {"dynamic-filter-seo-bridge": "dfsb_manifest_v1"}


def render_native_review(repo, plugin, commit, result, contents):
    profile = NATIVE_REVIEW_RENDERERS.get(plugin)
    if profile is None:
        return None
    require(result["source_kind"] == "plugin_tree", "NATIVE_REVIEW_SNAPSHOT_UNSUPPORTED")
    if profile == "dfsb_manifest_v1":
        import importlib.util
        path = Path(__file__).resolve().parent / "dfsb-neutral/build_candidate.py"
        spec = importlib.util.spec_from_file_location("dfsb_original_review_renderer", path)
        require(spec is not None and spec.loader is not None, "NATIVE_REVIEW_RENDERER_UNAVAILABLE")
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        tree = git_bytes(repo, "rev-parse", commit+"^{tree}").decode().strip()
        try:
            package, version = module.render_package(contents, commit, tree,
                release_review="-local." not in result["source_version"])
        except (RuntimeError, ValueError) as exc:
            raise SourceReviewError("NATIVE_REVIEW_BUILD_FAILED") from exc
        require(version == result["source_version"], "NATIVE_REVIEW_VERSION_MISMATCH")
        generated = {"build-identity.json", "installed-content-manifest.json"}
        with zipfile.ZipFile(io.BytesIO(package)) as archive:
            expected = [plugin+"/"+name for name in sorted(set(contents)|generated)]
            require(archive.namelist() == expected and archive.testzip() is None, "NATIVE_REVIEW_ARCHIVE_MISMATCH")
            for name,data in contents.items():
                require(archive.read(plugin+"/"+name) == data, "NATIVE_REVIEW_SOURCE_MISMATCH")
            identity = json.loads(archive.read(plugin+"/build-identity.json"))
            manifest = json.loads(archive.read(plugin+"/installed-content-manifest.json"))
            require(identity == {"contract":"etg.dfsb.embedded-build-identity.v1","git_sha":commit,"tree_sha":tree,"plugin_version":version}, "NATIVE_REVIEW_IDENTITY_MISMATCH")
            require(manifest == {"contract":"etg.dfsb.installed-content-manifest.v1","algorithm":"sha256","files":{name:hashlib.sha256(data).hexdigest() for name,data in contents.items()}}, "NATIVE_REVIEW_MANIFEST_MISMATCH")
        return package, sorted(generated), profile
    raise SourceReviewError("NATIVE_REVIEW_RENDERER_UNSUPPORTED")


def build_candidate(repo, plugin, commit, review_version=None):
    """Build a reproducible source ZIP in memory; no native registration."""
    result, contents = _read_source(repo, plugin, commit, review_version)
    native = render_native_review(repo,plugin,commit,result,contents)
    if native is not None:
        package, generated, profile = native
        require(len(package) <= 24*1024*1024, "CANDIDATE_ARCHIVE_LIMIT")
        result.update(contract="mad4b.generic-plugin-unsigned-build.v1",state="CANDIDATE_BUILT_UNCERTIFIED",
                      archive_sha256=hashlib.sha256(package).hexdigest(),archive_bytes=len(package),
                      archive_source_match=True,archive_layout="single_plugin_root",review_build_profile=profile,
                      generated_review_entries=generated,next_native_action="original_release_candidate_review")
        return result, package
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, "w", compression=zipfile.ZIP_STORED) as archive:
        for name, data in sorted(contents.items()):
            entry = zipfile.ZipInfo(plugin + "/" + name, (1980,1,1,0,0,0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            entry.compress_type = zipfile.ZIP_STORED
            archive.writestr(entry, data)
    package = buffer.getvalue()
    require(len(package) <= 24*1024*1024, "CANDIDATE_ARCHIVE_LIMIT")
    with zipfile.ZipFile(io.BytesIO(package), "r") as archive:
        require(archive.namelist() == [plugin+"/"+k for k in sorted(contents)], "ARCHIVE_ENTRIES_MISMATCH")
        require(archive.testzip() is None, "ARCHIVE_CORRUPT")
        for name, data in contents.items():
            require(archive.read(plugin+"/"+name) == data, "ARCHIVE_CONTENT_MISMATCH")
    result.update(contract="mad4b.generic-plugin-unsigned-build.v1",
                  state="CANDIDATE_BUILT_UNCERTIFIED",
                  archive_sha256=hashlib.sha256(package).hexdigest(),
                  archive_bytes=len(package),
                  archive_source_match=True,
                  archive_layout="single_plugin_root",
                  next_native_action="original_release_candidate_review")
    return result, package
