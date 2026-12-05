"""Project the existing native inventory into a read-only dependency graph.

A raw descriptor hash or a local label is not proof of semantic identity.
Do not export option values, execute providers, or admit writes.
"""
import hashlib
import json
import re
from collections import Counter, defaultdict
from dependency_plan import native_dependency_closure

def digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, separators=(",", ":"),
                                    ensure_ascii=True).encode()).hexdigest()

def ident(*parts):
    return json.dumps(parts, separators=(",", ":"), ensure_ascii=True)

def as_map(value):
    return value if isinstance(value,dict) else {}

def local_id(value):
    """Canonical positive provider ID shared by graph and reference review."""
    if type(value) not in (str,int):return None
    value=str(value)
    return value if re.fullmatch(r"[1-9][0-9]{0,17}",value) else None

def valid_label(value):
    return isinstance(value,str) and bool(value.strip())

def meta_box_scope(row):
    """Declared consumer scope is candidate evidence, not semantic identity."""
    coverage=as_map(row.get("coverage"))
    kind=coverage.get("object_type")
    selectors=coverage.get("declared_selectors")
    if not valid_label(kind) or not isinstance(selectors,dict) or coverage.get("field_scan_complete") is not True:
        return None
    if any(not isinstance(k,str) or not isinstance(v,list) or
           any(not valid_label(x) for x in v) for k,v in selectors.items()):
        return None
    return [kind,{k:sorted(set(v)) for k,v in selectors.items()}]

def project(inv):
    nodes = {}
    issues = []
    requested = []
    def add(key, owner, value=None, deps=(), policy="native_projection"):
        if key in nodes:
            raise ValueError("DUPLICATE_NATIVE_RESOURCE_IDENTITY")
        nodes[key] = {"identity":key,"owner":owner,
                      "fingerprint":None if value is None else digest(value),
                      "dependencies":sorted(set(deps)),"policy":policy}
        return key
    def unknown(key,reason,owner="unresolved_native_owner"):
        if key not in nodes:
            add(key,owner)
        issues.append({"identity":key,"reason":reason})
        return key

    languages=inv.get("languages")
    default=inv.get("default_language")
    lang=add(ident("wpml","languages"),"wpml",
             [default,sorted(languages)] if isinstance(languages,list) and default in languages else None,
             policy="reference_only")
    policies=as_map(inv.get("wpml_translation_policy"))
    def translation(kind,name):
        key=ident("wpml",kind,name)
        if key not in nodes:
            raw=as_map(policies.get(kind)).get(name)
            domain=range(4) if kind=="custom_fields_translation" else range(3)
            value=int(raw) if type(raw) in (int,str) and str(raw).isdigit() and int(raw) in domain else None
            add(key,"wpml",value,[lang])
            if value is None:issues.append({"identity":key,"reason":"EXPLICIT_TRANSLATION_POLICY_NOT_OBSERVED"})
        return key
    schemas={}
    for kind,mapname,policyname in (("post_type","post_types","custom_posts_sync_option"),
                                   ("taxonomy","taxonomies","taxonomies_sync_option")):
        for name,desc in sorted(as_map(inv.get(mapname)).items()):
            if not isinstance(desc,dict):continue
            key=ident("registered_schema",kind,name)
            schemas[(kind,name)]=add(key,"wordpress",desc,[translation(policyname,name)],policy="reference_only")
            requested.append(key)
    # Stable definition families are separated from registration to avoid
    # treating a field reference to its own registered CPT as a dependency cycle.
    families=as_map(inv.get("jet_definition_families"))
    catalogs=defaultdict(list)
    for family in ("query","glossary","relation"):
        for row in families.get(family) or []:
            if not isinstance(row,dict):continue
            local=local_id(row.get("local_id"))
            if local is not None:catalogs[(family,local)].append(row)
    label_counts=Counter((family,r.get("identity")) for family in ("query","glossary","relation")
                         for r in families.get(family) or [] if isinstance(r,dict) and isinstance(r.get("identity"),str))
    def candidate(family,local,consumer):
        normalized=local_id(local)
        hits=catalogs.get((family,normalized),[]) if normalized is not None else []
        if len(hits)==1 and valid_label(hits[0].get("identity")) and label_counts[(family,hits[0]["identity"])]==1:
            key=ident("native_candidate",family,hits[0]["identity"])
            return unknown(key,"LABEL_ONLY_REQUIRES_SEMANTIC_PROVIDER_PROOF","jetengine")
        # No cross-site numeric-ID matching. This unresolved key belongs to
        # the stable consumer and its field path, not the numeric reference.
        return unknown(ident("unresolved_option_reference",family,consumer),"LOCAL_REFERENCE_NOT_UNIQUE","jetengine")

    def definition(kind,name,row):
        key=ident("jet_definition",kind,name)
        if key in nodes:
            issues.append({"identity":key,"reason":"DUPLICATE_DEFINITION"})
            nodes[key]["fingerprint"]=None
            return
        deps=[]
        if kind in ("post_type","taxonomy"):
            deps.append(schemas.get((kind,name)) or unknown(ident("registered_schema",kind,name),"REGISTERED_SCHEMA_MISSING","wordpress"))
        if kind=="meta_box":
            deps.append(unknown(ident("meta_box_scope",name),"META_BOX_OWNER_SCOPE_REQUIRES_NATIVE_PROOF","jetengine"))
        types=row.get("field_types")
        sources=row.get("option_sources")
        if isinstance(types,dict):
            for path in sorted(types):
                # Nested paths require storage/translation-owner evidence; only
                # top-level exact field names can index the existing WPML map.
                if "/" not in path and kind in ("post_type","taxonomy"):
                    deps.append(translation("custom_fields_translation",path))
        else:
            deps.append(unknown(ident("field_inventory",kind,name),"FIELD_TYPES_NOT_OBSERVED","jetengine"))
        if isinstance(sources,dict) or sources == []:
            for path,option in sorted(as_map(sources).items()):
                consumer=ident(kind,name,path)
                if not isinstance(option,dict):
                    deps.append(unknown(ident("option_source",consumer),"OPTION_SOURCE_INVALID","jetengine"));continue
                field_deps=[]
                for family in ("query","glossary"):
                    local=option.get(family+"_id")
                    if local is not None or option.get("source")==family:
                        field_deps.append(candidate(family,local,consumer))
                tax=option.get("taxonomy")
                if isinstance(tax,str) and tax:
                    field_deps.append(schemas.get(("taxonomy",tax)) or unknown(ident("registered_schema","taxonomy",tax),"TAXONOMY_REFERENCE_MISSING","wordpress"))
                # The inventory intentionally does not evaluate providers or
                # capture effective option values. Even manual options need
                # native descriptor proof before a transfer.
                fkey=add(ident("field_option_contract",consumer),"jetengine",None,field_deps)
                issues.append({"identity":fkey,"reason":"EFFECTIVE_OPTION_DOMAIN_NOT_VERIFIED"})
                deps.append(fkey)
        else:
            deps.append(unknown(ident("option_inventory",kind,name),"OPTION_SOURCE_INVENTORY_MISSING","jetengine"))
        raw=row.get("definition_sha256")
        value=raw if isinstance(raw,str) and re.fullmatch("[a-f0-9]{64}",raw) else None
        # Raw equality is only a reference comparison, never projection
        # eligibility. Owner-normalized complete descriptors are still needed.
        add(key,"jetengine",value,deps,policy="reference_only")
        requested.append(key)

    for kind in ("post_type","options_page","content_type"):
        for row in families.get(kind) or []:
            if isinstance(row,dict) and isinstance(row.get("identity"),str) and row["identity"]:
                definition(kind,row["identity"],row)
    for row in as_map(inv.get("jet_definitions")).get("jet_taxonomies") or []:
        if isinstance(row,dict) and isinstance(row.get("slug"),str) and row["slug"]:
            definition("taxonomy",row["slug"],row)
    boxes=inv.get("jet_meta_boxes")
    if not isinstance(boxes,list):
        issues.append({"family":"meta_box","reason":"META_BOX_INVENTORY_NOT_OBSERVED"})
    else:
        for row in boxes:
            if isinstance(row,dict) and valid_label(row.get("identity")):
                definition("meta_box",row["identity"],row)
            else:
                issues.append({"family":"meta_box","reason":"UNRESOLVED_DEFINITION_IDENTITY"})
    # A definition with an unobserved identity must never disappear from coverage.
    for family,rows in families.items():
        if not isinstance(rows,list):continue
        if family not in ("post_type","options_page","content_type"):
            issues.append({"family":family,"count":len(rows),"reason":"OWNER_IDENTITY_DISCOVERY_REQUIRED"})
        elif any(not isinstance(r,dict) or not r.get("identity") for r in rows):
            issues.append({"family":family,"reason":"UNRESOLVED_DEFINITION_IDENTITY"})
    if not isinstance(inv.get("jet_definition_families"),dict):
        issues.append({"reason":"JETENGINE_DEFINITION_FAMILIES_NOT_OBSERVED"})
    return list(nodes.values()),sorted(set(requested)),issues

def option_reference_review(source,target):
    """Compare stable consumers and local provider references, never copy IDs.

    Labels and full raw definition digests are only candidate evidence. An
    unobserved or changed native option domain requires independent readback.
    """
    def collect(inv):
        families=as_map(inv.get("jet_definition_families"))
        catalogs=defaultdict(list)
        labels=defaultdict(list)
        definitions=defaultdict(list)
        for family in ("query","glossary"):
            for row in families.get(family) or []:
                if not isinstance(row,dict):continue
                local=local_id(row.get("local_id"))
                label=row.get("identity")
                if local is not None:catalogs[(family,local)].append(row)
                if valid_label(label):labels[(family,label)].append(row)
        for family in ("post_type","options_page","content_type"):
            for row in families.get(family) or []:
                if isinstance(row,dict) and isinstance(row.get("identity"),str) and row["identity"]:
                    definitions[(family,row["identity"])].append(row)
        for row in as_map(inv.get("jet_definitions")).get("jet_taxonomies") or []:
            if isinstance(row,dict) and isinstance(row.get("slug"),str) and row["slug"]:
                definitions[("taxonomy",row["slug"])].append(row)
        for row in inv.get("jet_meta_boxes") or []:
            if isinstance(row,dict) and valid_label(row.get("identity")):
                definitions[("meta_box",row["identity"])].append(row)
        return catalogs,labels,definitions
    sc,sl,sd=collect(source)
    tc,tl,td=collect(target)
    rows=[]
    for owner in sorted(sd.keys()|td.keys()):
        left,right=sd.get(owner,[]),td.get(owner,[])
        if len(left)!=1 or len(right)!=1:
            rows.append({"consumer":list(owner),"state":"CONSUMER_NOT_UNIQUELY_MATCHED","mutation_eligible":False})
            continue
        if owner[0]=="meta_box":
            left_scope,right_scope=meta_box_scope(left[0]),meta_box_scope(right[0])
            if left_scope is None or right_scope is None or left_scope!=right_scope:
                rows.append({"consumer":list(owner),"state":"META_BOX_SCOPE_UNOBSERVED" if
                    left_scope is None or right_scope is None else "META_BOX_SCOPE_DIFFERS",
                    "mutation_eligible":False})
                continue
        a,b=left[0].get("option_sources"),right[0].get("option_sources")
        if not (isinstance(a,dict) or a==[]) or not (isinstance(b,dict) or b==[]):
            rows.append({"consumer":list(owner),"state":"OPTION_INVENTORY_UNAVAILABLE","mutation_eligible":False})
            continue
        a,b=as_map(a),as_map(b)
        for path in sorted(a.keys()|b.keys()):
            x,y=a.get(path),b.get(path)
            for family in ("query","glossary"):
                key=family+"_id"
                if not any(isinstance(v,dict) and (v.get("source")==family or v.get(key) is not None) for v in (x,y)):continue
                xs,ys=as_map(x),as_map(y)
                sid,tid=local_id(xs.get(key)),local_id(ys.get(key))
                source_hits=sc.get((family,sid),[])
                target_hits=tc.get((family,tid),[])
                row={"consumer":list(owner)+[path],"family":family,"source_local_id":sid,
                     "target_current_local_id":tid,"target_candidate_local_id":None,
                     "definition_fingerprint_matches":None,"effective_domain_verified":False,
                     "mutation_eligible":False}
                if path not in a:state="PRESERVE_TARGET_ONLY_REFERENCE"
                elif path not in b:state="TARGET_FIELD_MISSING"
                elif xs.get("source")!=family or ys.get("source")!=family:state="OPTION_SOURCE_KIND_DIFFERS"
                elif len(source_hits)!=1:state="SOURCE_REFERENCE_UNRESOLVED"
                else:
                    label=source_hits[0].get("identity")
                    matches=tl.get((family,label),[]) if valid_label(label) else []
                    if not valid_label(label) or len(sl.get((family,label),[]))!=1:
                        state="SOURCE_PROVIDER_IDENTITY_AMBIGUOUS"
                    elif not matches:state="TARGET_PROVIDER_NOT_FOUND"
                    elif len(matches)!=1:state="TARGET_PROVIDER_IDENTITY_AMBIGUOUS"
                    else:
                        target=matches[0];candidate=local_id(target.get("local_id"))
                        if candidate is None or len(tc.get((family,candidate),[]))!=1:
                            state="TARGET_PROVIDER_LOCAL_ID_AMBIGUOUS"
                        else:
                            row["target_candidate_local_id"]=candidate
                            xh,yh=source_hits[0].get("definition_sha256"),target.get("definition_sha256")
                            if all(isinstance(v,str) and re.fullmatch(r"[a-f0-9]{64}",v) for v in (xh,yh)):
                                row["definition_fingerprint_matches"]=xh==yh
                            if family=="query" and any(xs.get(k)!=ys.get(k) for k in ("query_value_field","query_label_field")):
                                state="QUERY_PROJECTION_DIFFERS"
                            elif len(target_hits)>1:state="CURRENT_TARGET_REFERENCE_AMBIGUOUS"
                            elif tid==candidate:state="CURRENT_REFERENCE_CANDIDATE_REVIEW"
                            else:state="TARGET_REFERENCE_CANDIDATE_REVIEW"
                row["state"]=state;rows.append(row)
    return {"contract":"mad4b.native-option-reference-review.v1",
            "rows":rows,"counts":dict(Counter(r["state"] for r in rows)),
            "read_only":True,"authorizing":False,"mutation_performed":False}

def review(source,target):
    left,requested,si=project(source)
    right,_,ti=project(target)
    result=native_dependency_closure(left,right,requested) if requested else None
    return {"contract":"mad4b.native-inventory-dependency-projection.v1",
            "source_inventory_sha256":digest(source),"target_inventory_sha256":digest(target),
            "source_issues":si,"target_issues":ti,"plan":result,
            "option_reference_review":option_reference_review(source,target),
            "automatic_projection_complete":False,"effective_option_domains_verified":False,
            "read_only":True,"authorizing":False,"mutation_performed":False}
