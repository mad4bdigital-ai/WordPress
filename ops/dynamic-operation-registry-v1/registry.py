#!/usr/bin/env python3
"""Root-enrolled, content-pinned MAD4B operation registry (source candidate).

The index is a *first-party installed* trust store, not a public operation
catalog. Manifests are declarative: no arbitrary shell, imports or callbacks.
Loading a manifest never issues a Job, Grant, Claim or central 313 receipt.
"""
from __future__ import annotations

import base64
import hashlib
import importlib.util
import json
from pathlib import Path, PurePosixPath
import re
import stat
from typing import Any

CONTRACT = "mad4b.dynamic-operation-registry.v1"
INDEX_CONTRACT = "mad4b.dynamic-operation-index.v1"
MANIFEST_CONTRACT = "mad4b.dynamic-operation-provider.v1"
OP = re.compile(r"^[a-z][a-z0-9_.-]{2,79}$")
SHA = re.compile(r"^[0-9a-f]{64}$")
WORD = re.compile(r"^[a-zA-Z0-9_.:-]{1,96}$")
CLI_WORD = re.compile(r"^[a-zA-Z0-9_./:-]{1,96}$")
HOOK_NAME = re.compile(r"^[a-z][a-z0-9_]{2,63}$")
HOOK_SYMBOL = re.compile(r"^[a-z][a-zA-Z0-9_]{1,95}$")
HOST_ANCHOR_OPERATIONS = frozenset((
    "company.host-authority.anchor.issue",
    "company.host-authority.anchor.revoke",
))
HOST_ANCHOR_FAMILY = "mad4b.original-host-authority-anchor.v2"
HOST_ANCHOR_FORMAT = "host.anchor.ref.v2"
DATABASE_FORMAT = "database.plan.ref.v1"
DATABASE_FAMILY = "mad4b.native-database-operations.v1"
BACKUP_OPERATION = "database.backup.capture"
BACKUP_PLAN = "mad4b.database.transactional-backup-plan.v1"

REQUIRED = ("operation_id", "provider", "version", "plan_contract",
            "handler", "verifier", "evidence_schema", "evidence", "command")


class RegistryDenied(ValueError):
    pass


def require(valid: bool, reason: str) -> None:
    if not valid:
        raise RegistryDenied(reason)


def canonical(value: Any) -> bytes:
    return json.dumps(value, sort_keys=True, ensure_ascii=False,
                      separators=(",", ":")).encode("utf-8")


def sha(value: bytes) -> str:
    return hashlib.sha256(value).hexdigest()


def bounded_relative(value: str) -> str:
    require(isinstance(value, str) and 0 < len(value) <= 220,
            "INVALID_REGISTRY_PATH")
    p = PurePosixPath(value)
    require(not p.is_absolute() and ".." not in p.parts and
            "." not in p.parts and "\\" not in value and "//" not in value
            and p.as_posix() == value, "REGISTRY_PATH_TRAVERSAL")
    return value


def protected_file(path: Path, root: Path, *, maximum: int = 250_000) -> bytes:
    # Don't resolve a user-controlled path across symlinks.
    require(path.is_relative_to(root), "REGISTRY_FILE_OUTSIDE_ROOT")
    for part in [path, *path.parents]:
        if part == root.parent:
            break
        require(not part.is_symlink(), "REGISTRY_SYMLINK_DENIED")
        owner = part.stat()
        require(owner.st_uid == 0 and not owner.st_mode & 0o022,
                "REGISTRY_ANCESTOR_NOT_TRUSTED")
    st = path.stat()
    require(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and
            not st.st_mode & 0o022 and 0 < st.st_size <= maximum,
            "REGISTRY_FILE_NOT_TRUSTED")
    return path.read_bytes()


def checked_json(path: Path, root: Path) -> dict:
    obj = json.loads(protected_file(path, root))
    require(isinstance(obj, dict), "REGISTRY_JSON_NOT_OBJECT")
    return obj


def load_provider_hook(index: "Registry", operation: str, name: str,
                       *, legacy_entrypoint: str | None = None):
    """Single first-party SHA-pinned Python callback loader for every provider.

    Exactly one manifest registered in the original Root Registry controls
    which module and symbol can be imported. Legacy preclaim/finalizer
    slots remain supported for existing providers without fingerprint drift.

    Rechecking the SHA at CALL time matters: initial registry enrollment
    is not a substitute for checking current source before importing.
    """
    require(isinstance(operation,str) and OP.fullmatch(operation)
            and isinstance(name,str) and HOOK_NAME.fullmatch(name),
            "DYNAMIC_PROVIDER_HOOK_REFERENCE_INVALID")
    manifest=index.resolve(operation)
    dynamic=manifest.get("hooks",{})
    require(isinstance(dynamic,dict),"DYNAMIC_PROVIDER_HOOK_MAP_INVALID")
    if name in dynamic:
        item=dynamic[name]
        require(isinstance(item,dict)
                and set(item)=={"path","sha256","entrypoint"},
                "DYNAMIC_PROVIDER_HOOK_DECLARATION_INVALID")
        entrypoint=item.get("entrypoint")
    else:
        require(name in ("preclaim","finalizer")
                and isinstance(legacy_entrypoint,str),
                "DYNAMIC_PROVIDER_HOOK_NOT_ENROLLED")
        item=manifest.get(name)
        require(isinstance(item,dict)
                and set(item)=={"path","sha256"},
                "DYNAMIC_PROVIDER_HOOK_NOT_ENROLLED")
        entrypoint=legacy_entrypoint
    require(isinstance(entrypoint,str)
            and HOOK_SYMBOL.fullmatch(entrypoint)
            and isinstance(item.get("sha256"),str)
            and SHA.fullmatch(item["sha256"]),
            "DYNAMIC_PROVIDER_HOOK_SOURCE_INVALID")
    rel=bounded_relative(item.get("path"))
    require(rel.endswith(".py"),"DYNAMIC_PROVIDER_HOOK_NOT_PYTHON")
    path=index.root/rel
    raw=protected_file(path,index.root,maximum=2_000_000)
    require(sha(raw)==item["sha256"],"DYNAMIC_PROVIDER_HOOK_SOURCE_DRIFT")
    spec=importlib.util.spec_from_file_location(
        "_mad4b_original_provider_"+sha(
            (operation+"|"+name+"|"+item["sha256"]).encode())[:18],path)
    require(spec is not None and spec.loader is not None,
            "DYNAMIC_PROVIDER_HOOK_LOADER_UNAVAILABLE")
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    require(Path(module.__file__)==path
            and callable(getattr(module,entrypoint,None)),
            "DYNAMIC_PROVIDER_HOOK_ENTRYPOINT_INVALID")
    require(sha(protected_file(path,index.root,maximum=2_000_000))==
            item["sha256"],"DYNAMIC_PROVIDER_HOOK_CHANGED_DURING_LOAD")
    return getattr(module,entrypoint)


class Registry:
    def __init__(self, root: Path):
        self.root = Path(root)
        require(self.root.is_absolute() and not self.root.is_symlink(),
                "REGISTRY_ROOT_NOT_PINNED")
        st = self.root.stat()
        require(st.st_uid == 0 and stat.S_ISDIR(st.st_mode) and
                not st.st_mode & 0o022, "REGISTRY_ROOT_NOT_TRUSTED")
        index = checked_json(self.root / "index.json", self.root)
        require(index.get("contract") == INDEX_CONTRACT and
                index.get("installed_by_first_party") is True and
                isinstance(index.get("providers"), list) and
                len(index["providers"]) <= 128,
                "REGISTRY_NOT_FIRST_PARTY_ENROLLED")
        try:
            self.independent_verifier_public_key = base64.b64decode(
                index["independent_verifier_public_key_b64"], validate=True
            )
        except (KeyError, TypeError, ValueError) as exc:
            raise RegistryDenied("INDEPENDENT_SIGNING_KEY_NOT_ENROLLED") from exc
        require(len(self.independent_verifier_public_key) == 32,
                "INDEPENDENT_SIGNING_KEY_INVALID")
        # Host312 is an independently enrolled first-party signer. Its
        # absence leaves Host source release on HOLD, not on a fallback 313
        # trust path. No job payload may supply or replace this root pin.
        self.host_resource_312_public_key = None
        if "host_resource_312_public_key_b64" in index:
            try:
                key = base64.b64decode(
                    index["host_resource_312_public_key_b64"],validate=True)
            except (TypeError,ValueError) as exc:
                raise RegistryDenied("HOST312_ROOT_PIN_INVALID") from exc
            require(len(key)==32 and key!=self.independent_verifier_public_key,
                    "HOST312_SIGNER_MUST_BE_INDEPENDENT")
            self.host_resource_312_public_key = key
        # Optional first-party Original306 signed plan-association trust
        # anchor. This is not a grant, signer or operation selector. Only a
        # root-owned enrolled index can supply it. No independent authority
        # is implied by index presence.
        self.operation_association_authority = None
        config=index.get("operation_association_authority")
        if config is not None:
            require(isinstance(config,dict) and set(config)=={
                "contract","store","issuer_public_key_b64"},
                "ORIGINAL306_ASSOCIATION_AUTHORITY_SHAPE_INVALID")
            require(config["contract"]==
                    "mad4b.original306.plan-association-trust.v1" and
                    isinstance(config["store"],str),
                    "ORIGINAL306_ASSOCIATION_AUTHORITY_CONTRACT_INVALID")
            home=Path(config["store"])
            require(home.is_absolute() and not home.is_symlink() and
                    ".." not in home.parts and
                    home.as_posix()==config["store"],
                    "ORIGINAL306_ASSOCIATION_STORE_PATH_INVALID")
            try:
                public=base64.b64decode(
                    config["issuer_public_key_b64"],validate=True)
            except (TypeError,ValueError) as exc:
                raise RegistryDenied(
                    "ORIGINAL306_ASSOCIATION_ISSUER_INVALID") from exc
            require(len(public)==32 and
                    public!=self.independent_verifier_public_key,
                    "ORIGINAL306_ASSOCIATION_ISSUER_NOT_INDEPENDENT")
            self.operation_association_authority={
                "store":home,
                "issuer_public_key_b64":config["issuer_public_key_b64"]
            }
        # A Host Anchor is a distinct signed authority, not a Host-file
        # release. Its Original312 key must be explicitly enrolled in the
        # root index, purpose-separated from Host-source 312 and Original313.
        # The public key is a verifier pin, not permission to create a Job.
        self.host_anchor_312_public_key = None
        if "host_anchor_312_public_key_b64" in index:
            try:
                key = base64.b64decode(
                    index["host_anchor_312_public_key_b64"], validate=True
                )
            except (TypeError, ValueError) as exc:
                raise RegistryDenied("HOST_ANCHOR_312_PUBLIC_PIN_INVALID") from exc
            require(len(key) == 32
                    and key != self.independent_verifier_public_key
                    and key != self.host_resource_312_public_key,
                    "HOST_ANCHOR_312_SIGNER_NOT_DISTINCT")
            self.host_anchor_312_public_key = key
        # An explicit purpose binding for the existing original 312 issuer.
        # No key is generated here and no caller can provide this trust pin.
        self.database_312_public_key = None
        if "database_312_public_key_b64" in index:
            try:
                key=base64.b64decode(index["database_312_public_key_b64"],validate=True)
            except (TypeError,ValueError) as exc:
                raise RegistryDenied("DATABASE312_ROOT_PIN_INVALID") from exc
            association=self.operation_association_authority
            association_key=(base64.b64decode(association["issuer_public_key_b64"])
                             if association else None)
            require(len(key)==32 and key!=self.independent_verifier_public_key
                    and key!=association_key,
                    "DATABASE312_SIGNER_MUST_BE_INDEPENDENT")
            self.database_312_public_key=key
        self.manifests: dict[str, dict] = {}
        for row in index["providers"]:
            require(isinstance(row, dict), "REGISTRY_ENTRY_INVALID")
            rel = bounded_relative(row.get("manifest"))
            pinned = row.get("sha256")
            require(isinstance(pinned, str) and SHA.fullmatch(pinned),
                    "REGISTRY_MANIFEST_HASH_MISSING")
            raw = protected_file(self.root / rel, self.root)
            require(sha(raw) == pinned, "REGISTRY_MANIFEST_DRIFT")
            m = json.loads(raw)
            self.validate_manifest(m)
            op = m["operation_id"]
            require(op not in self.manifests,
                    "REGISTRY_DUPLICATE_OPERATION")
            self.manifests[op] = m

    def validate_manifest(self, m: dict) -> None:
        require(isinstance(m, dict) and
                m.get("contract") == MANIFEST_CONTRACT and
                all(k in m for k in REQUIRED), "PROVIDER_CONTRACT_INVALID")
        for key in ("operation_id", "provider", "evidence_schema"):
            require(isinstance(m[key], str) and OP.fullmatch(m[key]),
                    "PROVIDER_IDENTIFIER_INVALID")
        require(isinstance(m["version"], int) and 0 < m["version"] < 10_000,
                "PROVIDER_VERSION_INVALID")
        require(isinstance(m["plan_contract"], str) and
                OP.fullmatch(m["plan_contract"]),
                "PROVIDER_PLAN_CONTRACT_INVALID")
        for entry in ("handler", "verifier"):
            component = m[entry]
            require(isinstance(component, dict) and
                    isinstance(component.get("path"), str) and
                    isinstance(component.get("sha256"), str) and
                    SHA.fullmatch(component["sha256"]),
                    "PROVIDER_COMPONENT_INVALID")
            rel = bounded_relative(component["path"])
            require(rel.endswith(".py"), "PROVIDER_PYTHON_ONLY")
            blob = protected_file(self.root / rel, self.root)
            require(sha(blob) == component["sha256"],
                    "PROVIDER_COMPONENT_DRIFT:" + entry)
        # Optional workflow components are first-party, digest-pinned source
        # code just like the execution handler and independent verifier.
        # The installed Worker may call a provider-specific preclaim ONLY
        # after this registry checks its exact immutable component.
        for component_type in ("preclaim","finalizer"):
            if component_type not in m:
                continue
            component=m[component_type]
            require(isinstance(component,dict)
                    and set(component)=={"path","sha256"}
                    and isinstance(component["path"],str)
                    and isinstance(component["sha256"],str)
                    and SHA.fullmatch(component["sha256"]),
                    "DYNAMIC_PROVIDER_COMPONENT_SHAPE_INVALID:"+component_type)
            rel=bounded_relative(component["path"])
            require(rel.endswith(".py")
                    and rel not in (m["handler"]["path"],m["verifier"]["path"]),
                    "DYNAMIC_PROVIDER_COMPONENT_PATH_INVALID:"+component_type)
            blob=protected_file(self.root/rel,self.root,maximum=2_000_000)
            require(sha(blob)==component["sha256"],
                    "DYNAMIC_PROVIDER_COMPONENT_DRIFT:"+component_type)
        # Extensible trusted workflow hooks share the same root Registry
        # source checks as preclaim/finalizer/handler/verifier. These are
        # dynamic *capability names*, not operation IDs or permissions.
        # A hook cannot enroll itself via a WP option or an unsigned Job.
        hooks=m.get("hooks",{})
        require(isinstance(hooks,dict) and len(hooks)<=16,
                "DYNAMIC_PROVIDER_HOOK_MAP_INVALID")
        occupied={
            m["handler"]["path"],m["verifier"]["path"],
            *(m[k]["path"] for k in ("preclaim","finalizer") if k in m),
        }
        for name,item in hooks.items():
            require(isinstance(name,str) and HOOK_NAME.fullmatch(name)
                    and name not in ("handler","verifier","preclaim","finalizer")
                    and isinstance(item,dict)
                    and set(item)=={"path","sha256","entrypoint"}
                    and isinstance(item["path"],str)
                    and isinstance(item["sha256"],str)
                    and SHA.fullmatch(item["sha256"])
                    and isinstance(item["entrypoint"],str)
                    and HOOK_SYMBOL.fullmatch(item["entrypoint"]),
                    "DYNAMIC_PROVIDER_HOOK_DECLARATION_INVALID")
            rel=bounded_relative(item["path"])
            require(rel.endswith(".py") and rel not in occupied,
                    "DYNAMIC_PROVIDER_HOOK_COMPONENT_COLLISION")
            occupied.add(rel)
            raw=protected_file(self.root/rel,self.root,maximum=2_000_000)
            require(sha(raw)==item["sha256"],
                    "DYNAMIC_PROVIDER_HOOK_SOURCE_DRIFT:"+name)
        # A handler cannot be made immutable while its imported Python
        # dependencies are mutable. Independently content-pin every declared
        # first-party dependency before the Provider is considered enrolled.
        deps=m.get("dependencies",[])
        require(isinstance(deps,list) and len(deps)<=32,
                "PROVIDER_DEPENDENCY_LIST_INVALID")
        paths=set()
        for component in deps:
            require(isinstance(component,dict) and
                    set(component)=={"path","sha256"} and
                    isinstance(component["path"],str) and
                    isinstance(component["sha256"],str) and
                    SHA.fullmatch(component["sha256"]),
                    "PROVIDER_DEPENDENCY_SHAPE_INVALID")
            rel=bounded_relative(component["path"])
            require(rel.endswith(".py") and rel not in paths and
                    rel not in (m["handler"]["path"],m["verifier"]["path"]),
                    "PROVIDER_DEPENDENCY_PATH_INVALID")
            paths.add(rel)
            blob=protected_file(self.root/rel,self.root,maximum=2_000_000)
            require(sha(blob)==component["sha256"],
                    "PROVIDER_DEPENDENCY_DRIFT:"+rel)
        proof = m["evidence"]
        require(isinstance(proof, dict) and
                isinstance(proof.get("path"), str) and
                isinstance(proof.get("sha256"), str) and
                SHA.fullmatch(proof["sha256"]), "PROVIDER_EVIDENCE_INVALID")
        evidence_rel = bounded_relative(proof["path"])
        require(evidence_rel.endswith(".json"), "EVIDENCE_SCHEMA_PATH_INVALID")
        raw_evidence = protected_file(self.root / evidence_rel, self.root)
        require(sha(raw_evidence) == proof["sha256"],
                "EVIDENCE_SCHEMA_DIGEST_DRIFT")
        schema = json.loads(raw_evidence)
        require(isinstance(schema, dict) and
                schema.get("contract") == "mad4b.dynamic-evidence-schema.v1" and
                schema.get("schema_id") == m["evidence_schema"] and
                isinstance(schema.get("fields"), dict) and
                isinstance(schema.get("success_state"), str) and
                WORD.fullmatch(schema["success_state"]) and
                schema["fields"].get("result_status") == "string" and
                1 <= len(schema["fields"]) <= 40 and
                all(isinstance(name, str) and WORD.fullmatch(name) and
                    typ in ("string", "integer", "boolean", "sha256")
                    for name, typ in schema["fields"].items()),
                "EVIDENCE_SCHEMA_INVALID")
        command = m["command"]
        fmt=command.get("format") if isinstance(command,dict) else None
        # Host source is a different original resource family, NOT a
        # WordPress Job with an argv alias or a substitute signer.
        if fmt == DATABASE_FORMAT:
            # Source contract only: the independent database admission and
            # verifier must be installed before dispatch can be implemented.
            # Never encode a database operation as WP-CLI or shell argv.
            require(m.get("operation_id")==BACKUP_OPERATION
                    and m.get("plan_contract")==BACKUP_PLAN
                    and m.get("source_family")==DATABASE_FAMILY
                    and m.get("resource_kind")=="database_backup"
                    and m.get("target_scope")=="database"
                    and m.get("job_type")=="signed_vps_native_database"
                    and m.get("execution_enabled") is False
                    and m.get("execution_requires_signed_originals") is True
                    and m.get("preclaim") is not None
                    and m.get("finalizer") is not None
                    and len({m[k]["path"] for k in
                             ("handler","verifier","preclaim","finalizer")})==4
                    and set(command)=={"format","mode","bound_operation_id"}
                    and command.get("mode")=="plan_sha256"
                    and command.get("bound_operation_id")==BACKUP_OPERATION,
                    "DATABASE_TYPED_PROVIDER_CONTRACT_INVALID")
            return
        require(m.get("operation_id")!=BACKUP_OPERATION
                and m.get("plan_contract")!=BACKUP_PLAN
                and m.get("source_family")!=DATABASE_FAMILY,
                "DATABASE_PROVIDER_REQUIRES_NATIVE_REFERENCE")
        if fmt == HOST_ANCHOR_FORMAT:
            require(self.host_anchor_312_public_key is not None,
                    "HOST_ANCHOR_312_ROOT_SIGNER_NOT_ENROLLED")
            require(
                m.get("operation_id") in HOST_ANCHOR_OPERATIONS
                and m.get("source_family") == HOST_ANCHOR_FAMILY
                and m.get("resource_kind") == "host_anchor"
                and m.get("target_scope") == "host"
                and m.get("job_type") == "signed_remote_hostinger_wpcli_v2"
                and m.get("original312_contracts") == (
                    ["mad4b.original312.host-principal.bootstrap-issue.v1",
                     "mad4b.original312.host-principal.exact-job.v2"]
                    if m.get("operation_id") ==
                       "company.host-authority.anchor.issue" else
                    ["mad4b.original312.host-principal.exact-job.v2"]
                )
                and m.get("independent313_contract") ==
                    "mad4b.original313.host-anchor-operation-proof.v1"
                and m.get("execution_requires_signed_originals") is True
                and m.get("execution_enabled") is False
                and m.get("preclaim") is not None
                and m.get("finalizer") is not None
                and m.get("command", {}).get("bound_operation_id") ==
                    m.get("operation_id"),
                "HOST_ANCHOR_ORIGINAL_TYPED_PROVIDER_REQUIRED",
            )
            expected = (
                "mad4b.host-authority.anchor-issue.plan.v2" if
                m["operation_id"].endswith(".issue") else
                "mad4b.host-authority.anchor-revoke.plan.v2"
            )
            require(m["plan_contract"] == expected,
                    "HOST_ANCHOR_EXACT_PLAN_CONTRACT_REQUIRED")
        elif fmt == "host.source.ref.v1":
            require(self.host_resource_312_public_key is not None,
                    "HOST312_ROOT_SIGNER_NOT_ENROLLED")
            require(m.get("source_family")=="mad4b.native-host-source-release.v1"
                    and m.get("resource_kind")=="host_root_file"
                    and m.get("target_scope")=="host"
                    and m.get("job_type")=="signed_vps_host_source"
                    and m.get("operation_id")==command.get("bound_operation_id"),
                    "HOST_PROVIDER_RESOURCE_CONTRACT_INVALID")
        else:
            require(fmt=="wpcli.argv.json.v1" and
                    m.get("resource_kind","wordpress")=="wordpress"
                    and m.get("target_scope","wordpress")=="wordpress",
                    "PROVIDER_COMMAND_RESOURCE_MISMATCH")
        require(isinstance(command, dict) and
                fmt in ("wpcli.argv.json.v1","host.source.ref.v1",
                        HOST_ANCHOR_FORMAT) and
                command.get("mode") == "plan_sha256" and
                command.get("bound_operation_id") == m["operation_id"] and
                isinstance(command.get("prefix"), list) and
                2 <= len(command["prefix"]) <= 12 and
                all(isinstance(x, str) and CLI_WORD.fullmatch(x)
                    for x in command["prefix"]) and
                isinstance(command.get("flag"), str) and
                re.fullmatch(r"--[a-z][a-z0-9_-]{1,48}=", command["flag"]),
                "PROVIDER_COMMAND_INVALID")

    def qualify_resource_candidate(self, candidate: dict) -> dict:
        """Technical review of typed resource descriptors, never enrollment.

        The existing enrolled index, signer pins and command formats remain
        unchanged. Candidate qualification is independent of owner enrollment.
        No executable command, handler import, job, or receipt is generated.
        """
        kinds = {
            "shell.execute": ("shell", "host", "mad4b.shell.exact-resource-plan.v1"),
            "sql.execute": ("sql", "database", "mad4b.sql.exact-resource-plan.v1"),
            "database.schema.migrate": ("schema", "database", "mad4b.schema.exact-resource-plan.v1"),
            BACKUP_OPERATION: ("database_backup", "database", BACKUP_PLAN),
            "guard.baseline.transition": ("protected_configuration", "host", "mad4b.original-source-guard-transition-review.v1"),
            "company.code.release.scope.review": ("protected_configuration", "host", "mad4b.company-code-release.scope-review.v1"),
        }
        fields = {"contract", "operation_id", "resource_kind", "target_scope",
                  "plan_contract", "payload_sha256", "context_sha256",
                  "source_sha256", "execution_enabled"}
        require(type(candidate) is dict and set(candidate) == fields and
                candidate["contract"] == "mad4b.native-resource-provider-candidate.v1",
                "RESOURCE_CANDIDATE_SHAPE_INVALID")
        op = candidate["operation_id"]
        require(isinstance(op, str) and op in kinds and
                (candidate["resource_kind"], candidate["target_scope"],
                 candidate["plan_contract"]) == kinds[op],
                "RESOURCE_CANDIDATE_TYPE_MISMATCH")
        require(candidate["execution_enabled"] is False,
                "RESOURCE_CANDIDATE_EXECUTION_DENIED")
        require(op not in self.manifests, "RESOURCE_CANDIDATE_ALREADY_ENROLLED")
        for key in ("payload_sha256", "context_sha256", "source_sha256"):
            require(isinstance(candidate[key], str) and SHA.fullmatch(candidate[key]),
                    "RESOURCE_CANDIDATE_DIGEST_INVALID:" + key)
        return {"contract": "mad4b.native-resource-qualification.v1",
                "operation_id": op, "candidate_sha256": sha(canonical(candidate)),
                "state": "TYPED_DESCRIPTOR_VALID_SOURCE_AND_EXECUTOR_REVIEW_REQUIRED",
                "owner_registration_required_for_descriptor_review": False,
                "provider_enrolled": False, "execution_authorized": False,
                "grant_issued": False, "job_issued": False}

    def evidence_definition(self, op: str) -> dict:
        m = self.resolve(op)
        path = self.root / m["evidence"]["path"]
        raw = protected_file(path, self.root)
        require(sha(raw) == m["evidence"]["sha256"],
                "EVIDENCE_SCHEMA_DIGEST_DRIFT")
        return json.loads(raw)

    def evidence_fields(self, op: str) -> dict[str, str]:
        return self.evidence_definition(op)["fields"]

    def command_argv(self, op: str, plan_sha256: str) -> list[str]:
        manifest = self.resolve(op)
        require(isinstance(plan_sha256, str) and SHA.fullmatch(plan_sha256),
                "INVALID_JOB_PLAN_HASH")
        cmd = manifest["command"]
        require(cmd.get("format")!=DATABASE_FORMAT,
                "DATABASE_REFERENCE_IS_NOT_EXECUTABLE_ARGV")
        return [*cmd["prefix"], cmd["flag"] + plan_sha256]

    def command_sha256(self, op: str, plan_sha256: str) -> str:
        manifest=self.resolve(op)
        if manifest["command"]["format"]==DATABASE_FORMAT:
            return sha(canonical(self.database_reference(op,plan_sha256)))
        return sha(json.dumps(self.command_argv(op, plan_sha256),
                              separators=(",", ":"),
                              ensure_ascii=False).encode())

    def database_reference(self, op: str, plan_sha256: str) -> dict:
        manifest=self.resolve(op)
        require(manifest["command"]["format"]==DATABASE_FORMAT
                and manifest.get("execution_enabled") is False
                and isinstance(plan_sha256,str) and SHA.fullmatch(plan_sha256),
                "DATABASE_PLAN_REFERENCE_INVALID")
        return {"format":DATABASE_FORMAT,"operation_id":op,
                "plan_sha256":plan_sha256}

    def resolve(self, op: str) -> dict:
        require(isinstance(op, str) and op in self.manifests,
                "PROVIDER_NOT_ENROLLED")
        return self.manifests[op]

    def summary(self) -> dict:
        return {"contract": CONTRACT, "enrolled_operations":
                sorted(self.manifests), "grant_issued": False,
                "job_issued": False, "execution_performed": False,
                "central_313_receipt_issued": False}
