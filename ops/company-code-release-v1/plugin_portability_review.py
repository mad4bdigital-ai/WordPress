"""Read-only immutable Git plugin coverage review. No grants or manifest writes."""
import argparse, hashlib, json, re, subprocess
from pathlib import Path, PurePosixPath
from collections import Counter

CATALOG="ops/company-code-release-v1/catalog/mad4b-release-components.json"
ADDONS="wp-content/plugins/mad4b-site-control-plane/config/wordpress-addon-catalog.json"
SLUG=re.compile(r"[a-z][a-z0-9-]{2,95}\Z")
HEADER=re.compile(r"(?mi)^[ \t/*#@]*([A-Za-z][A-Za-z -]+):[ \t]*(.*?)\s*$")
FIELDS={"Plugin Name","Version","Requires Plugins","Requires PHP","Requires at least","Text Domain"}

def inspect(repo,commit):
    def git(*args):
        return subprocess.check_output(["git","-C",str(repo),*args],timeout=30)
    if not re.fullmatch(r"[a-f0-9]{40}",commit):
        raise ValueError("EXACT_COMMIT_REQUIRED")
    if git("rev-parse",commit+"^{commit}").decode().strip()!=commit:
        raise ValueError("EXACT_COMMIT_REQUIRED")
    raw=git("ls-tree","-r","-z",commit,"--","wp-content/plugins")
    blobs={}
    for line in raw.split(b"\0"):
        if not line:continue
        meta,name=line.decode().split("\t",1)
        mode,kind,oid=meta.split()
        if kind=="blob" and mode in ("100644","100755"):
            blobs[name]=oid
    def read(path):
        if path not in blobs and path not in (CATALOG,ADDONS):
            raise ValueError("SOURCE_BLOB_MISSING:"+path)
        return git("show",commit+":"+path)
    catalog=json.loads(read(CATALOG))
    if catalog.get("contract")!="mad4b.company-release-components.v1":
        raise ValueError("RELEASE_CATALOG_INVALID")
    addon=json.loads(read(ADDONS))
    if addon.get("contract")!="mad4b.wordpress-addon-catalog.v1":
        raise ValueError("ADDON_CATALOG_INVALID")
    pairs={}
    base_providers={}
    for kind in ("addons","pending_addon_candidates"):
        for item in addon.get(kind,[]):
            file=item.get("plugin_file")
            if isinstance(file,str) and "/" in file:
                pairs.setdefault(file.split("/")[0],[]).append({"id":item.get("addon_id"),"registry_state":kind,"state":item.get("state"),"active_catalog_member":item.get("active_catalog_member")})
            base=item.get("base_provider_plugin_file")
            if isinstance(base,str) and "/" in base:
                base_providers.setdefault(base.split("/")[0],[]).append(item.get("addon_id"))
    components={}
    for c in catalog["components"]:
        for path in c["files"]:
            parts=PurePosixPath(path).parts
            if len(parts)>=4 and parts[:2]==("wp-content","plugins"):
                components.setdefault(parts[2],[]).append({"id":c["id"],"file":path,"capabilities":c.get("capabilities",[])})
    groups={}
    for path in blobs:
        parts=PurePosixPath(path).parts
        if len(parts)>=4 and SLUG.fullmatch(parts[2]):
            groups.setdefault(parts[2],[]).append(path)
    rows=[]
    for slug,paths in sorted(groups.items()):
        prefix="wp-content/plugins/"+slug+"/"
        headers=[]
        for path in sorted(paths):
            if len(PurePosixPath(path).parts)!=4 or not path.endswith(".php"):continue
            body=read(path)
            fields={k:v.removesuffix("*/").strip() for k,v in HEADER.findall(body[:8192].decode("utf-8","replace")) if k in FIELDS}
            if fields.get("Plugin Name"):
                headers.append({"file":path,"git_blob":blobs[path],"sha256":hashlib.sha256(body).hexdigest(),"headers":fields})
        profile_path=prefix+"mad4b-portability.json"
        profile=None
        if profile_path in blobs:
            data=read(profile_path)
            try:
                obj=json.loads(data)
                if (not isinstance(obj,dict) or obj.get("contract")!="mad4b.plugin-portability-profile.v1" or obj.get("plugin")!=slug):
                    raise ValueError("profile identity")
                profile={"state":"IDENTITY_MATCH","scope":obj.get("scope"),"features":obj.get("features",[]),
                    "sha256":hashlib.sha256(data).hexdigest(),"exact_release_files":obj.get("release_files",[]),
                    "ownership_claims":obj.get("ownership_claims",[]),
                    "legacy_replacements":obj.get("company_specific_legacy_mu_replacements",[]),
                    "tenant_portable_declared":obj.get("scope")=="tenant-portable",
                    "sensitive_central_authority_not_included":obj.get("sensitive_central_authority_not_included"),
                    "financial_or_customer_data_automatic_write":obj.get("financial_or_customer_data_automatic_write")}
            except (ValueError,TypeError):
                profile={"state":"INVALID_PROFILE","sha256":hashlib.sha256(data).hexdigest()}
        files=components.get(slug,[])
        addon_rows=pairs.get(slug,[])
        if addon_rows:state="ADDON_PAIR_REVIEW"
        elif slug in base_providers:state="BASE_PROVIDER_REVIEW"
        elif profile is None:state="PROFILE_REVIEW_REQUIRED"
        elif profile["state"]!="IDENTITY_MATCH":state="PROFILE_INVALID"
        elif not profile["tenant_portable_declared"]:state="NONPORTABLE_DECLARED"
        elif not files:state="PORTABLE_PROFILE_NO_RELEASE_COMPONENT"
        else:state="PORTABLE_COMPONENT_DECLARED"
        deps=sorted({d.strip() for h in headers for d in
                     h["headers"].get("Requires Plugins","").split(",") if d.strip()})
        rows.append({"plugin":slug,"tracked_file_count":len(paths),"entrypoints":headers,
            "declared_dependencies":[{"plugin":d,"present_in_git":d in groups} for d in deps],
            "base_provider_for":sorted(x for x in base_providers.get(slug,[]) if isinstance(x,str)),
            "profile":profile,"release_components":files,"addon_pairs":addon_rows,
            "review_state":state,"activation_observed":False,"execution_authorized":False})
    return {"contract":"mad4b.company.plugin-portability-review.v1","source_commit":commit,
        "counts":dict(sorted(Counter(r["review_state"] for r in rows).items())),
        "plugin_count":len(rows),"profile_count":sum(r["profile"] is not None for r in rows),
        "rows":rows,"read_only":True,"execution_authorized":False,"live_runtime_certified":False}

if __name__=="__main__":
    ap=argparse.ArgumentParser()
    ap.add_argument("--repo",required=True,type=Path)
    ap.add_argument("--commit",required=True)
    args=ap.parse_args()
    print(json.dumps(inspect(args.repo,args.commit),indent=2,ensure_ascii=False))
