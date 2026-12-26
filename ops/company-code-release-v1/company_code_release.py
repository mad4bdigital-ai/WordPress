#!/usr/bin/env python3
"""MAD4B Company Code Release v1.

Git-backed, exact-scope company code lifecycle. The generic host executor never
creates an approval. Mutations require a separately issued, verifiable Broker
grant bound to the company, environment, site UUID and immutable release plan.
"""
from __future__ import annotations

import argparse
from contextlib import contextmanager
import base64
import datetime as dt
import fcntl
import hashlib
import json
import os
import posixpath
from pathlib import Path, PurePosixPath
import re
import secrets
import stat
import subprocess
import tempfile
from typing import Any, Callable

from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey

# File-backed companion module: also works under Original 313's pinned
# importlib file-loader (which does not put this directory on sys.path).
import importlib.util

_acceptance_path = Path(__file__).with_name("capability_acceptance.py")
_acceptance_spec = importlib.util.spec_from_file_location(
    "_mad4b_company_capability_acceptance_v1", _acceptance_path)
if _acceptance_spec is None or _acceptance_spec.loader is None:
    raise RuntimeError("CAPABILITY_ACCEPTANCE_MODULE_UNAVAILABLE")
capability_checks = importlib.util.module_from_spec(_acceptance_spec)
_acceptance_spec.loader.exec_module(capability_checks)

POLICY_PATH = Path("/etc/mad4b/company-code-release-policy.json")
AUTH_CONTRACT = "mad4b.company-code-release.authorization.v1"
PLAN_CONTRACT = "mad4b.company-code-release.plan.v1"
POLICY_CONTRACT = "mad4b.company-code-release-policy.v1"
SPEC_CONTRACT = "mad4b.company-code-release.request.v1"
RECEIPT_CONTRACT = "mad4b.company-code-release.receipt.v1"
ALLOWED_EXTENSIONS = {".php", ".css", ".js", ".json", ".txt", ".md"}
# Tests are fixed named operations. A release request cannot inject PHP,
# shell commands, arbitrary URLs or executable callbacks.
ALLOWED_ACCEPTANCE_CHECKS = ("wp_boot", "copy_coverage_readiness")
GIT_SHA = re.compile(r"^[a-f0-9]{40}$")
HEX_SHA = re.compile(r"^[a-f0-9]{64}$")
SCOPE = re.compile(r"^[a-z][a-z0-9-]{1,63}$")
NONCE = re.compile(r"^[a-zA-Z0-9_-]{16,96}$")


class Denied(Exception):
    """Policy, provenance, concurrency or runtime precondition failed."""


def canonical(data: Any) -> bytes:
    return json.dumps(data, ensure_ascii=False, sort_keys=True,
                      separators=(",", ":")).encode("utf-8")


def digest(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def fail_if(condition: bool, reason: str) -> None:
    if condition:
        raise Denied(reason)


def no_link(path: Path) -> None:
    """Reject symlinks along existing path components, not just at the leaf."""
    for parent in [path, *path.parents]:
        fail_if(parent.is_symlink(), "SYMLINK_PATH_DENIED")


def exact_relative(value: Any) -> str:
    fail_if(not isinstance(value, str) or not value or len(value) > 240,
            "INVALID_FILE_PATH")
    path = PurePosixPath(value)
    fail_if(path.is_absolute() or ".." in path.parts or "." in path.parts or
            "\\" in value or "//" in value or "\x00" in value,
            "UNSAFE_FILE_PATH")
    fail_if(path.as_posix() != value or
            path.suffix.lower() not in ALLOWED_EXTENSIONS,
            "NONCANONICAL_FILE_PATH")
    return value


# Naming is structural, not an authority assertion. Nonstandard slugs
# require the exact immutable profile file scope + catalog + host enrollment.
def plugin_slug_shape(slug: str) -> bool:
    return bool(re.fullmatch(r"[a-z][a-z0-9-]{2,95}", slug))


def first_party_plugin_slug(slug: str) -> bool:
    # Historical classification only; never proof of release authorization.
    return bool(re.fullmatch(r"mad4b-[a-z0-9-]{3,90}", slug))


def catalog_plugin_path(relative: str) -> bool:
    parts = PurePosixPath(relative).parts
    return (len(parts) >= 4 and parts[:2] == ("wp-content", "plugins")
            and plugin_slug_shape(parts[2])
            and PurePosixPath(relative).suffix in ALLOWED_EXTENSIONS
            and all(re.fullmatch(r"[A-Za-z0-9_-][A-Za-z0-9_.-]*", p)
                    and p not in ("vendor", "node_modules", "tests", "uploads")
                    for p in parts[3:]))


def requires_exact_plugin_catalog(relative: str) -> bool:
    parts = PurePosixPath(relative).parts
    return (len(parts) >= 4 and parts[:2] == ("wp-content", "plugins")
            and not parts[2].startswith(("mad4b-", "etg-")))


def permitted_target(relative: str) -> bool:
    parts = PurePosixPath(relative).parts
    if len(parts) < 3 or parts[:2] not in (
            ("wp-content", "plugins"), ("wp-content", "mu-plugins")):
        return False
    if parts[1] == "mu-plugins":
        return len(parts) >= 3
    return len(parts) >= 4 and parts[2].startswith(("mad4b-", "etg-"))


def eligible_release_target(relative: str, allowlist: set[str]) -> bool:
    return relative in allowlist and (
        permitted_target(relative) or
        (requires_exact_plugin_catalog(relative) and catalog_plugin_path(relative)))


def profile_exact_release_files(plugin: str, profile: dict) -> set[str]:
    files = profile.get("release_files")
    fail_if(not isinstance(files, list) or not 1 <= len(files) <= 250
            or any(not isinstance(f, str) for f in files),
            "PORTABLE_PLUGIN_EXACT_FILES_REQUIRED")
    prefix = "wp-content/plugins/" + plugin + "/"
    full = [exact_relative(prefix + f) for f in files]
    fail_if(len(set(full)) != len(full) or
            any(not catalog_plugin_path(f) for f in full),
            "PORTABLE_PLUGIN_EXACT_FILES_INVALID")
    return set(full)


def safe_regular(path: Path, *, max_size: int = 4_000_000) -> bytes:
    no_link(path)
    # Open without following the leaf symlink, then validate the opened inode.
    # Bounded reads prevent growth after stat() from bypassing memory limits.
    try:
        fd = os.open(path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    except (OSError, ValueError) as exc:
        raise Denied("MISSING_REGULAR_FILE") from exc
    try:
        opened = os.fstat(fd)
        fail_if(not stat.S_ISREG(opened.st_mode), "MISSING_REGULAR_FILE")
        fail_if(opened.st_size > max_size, "FILE_SIZE_LIMIT")
        with os.fdopen(fd, "rb", closefd=False) as stream:
            content = stream.read(max_size + 1)
        fail_if(len(content) > max_size, "FILE_SIZE_LIMIT")
        return content
    finally:
        os.close(fd)


def digest_regular_stream(path: Path, *, max_size: int) -> tuple[str, int]:
    """Hash a bounded regular file without materializing its full contents."""
    no_link(path)
    try:
        fd = os.open(path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    except (OSError, ValueError) as exc:
        raise Denied("MISSING_REGULAR_FILE") from exc
    try:
        opened = os.fstat(fd)
        fail_if(not stat.S_ISREG(opened.st_mode), "MISSING_REGULAR_FILE")
        fail_if(opened.st_size > max_size, "FILE_SIZE_LIMIT")
        h = hashlib.sha256()
        total = 0
        with os.fdopen(fd, "rb", closefd=False) as stream:
            while True:
                chunk = stream.read(min(1_048_576, max_size - total + 1))
                if not chunk:
                    break
                total += len(chunk)
                fail_if(total > max_size, "FILE_SIZE_LIMIT")
                h.update(chunk)
        after = os.fstat(fd)
        try:
            current = path.lstat()
        except FileNotFoundError as exc:
            raise Denied("FILE_READ_CONCURRENT_DRIFT") from exc
        identity = lambda st: (st.st_dev, st.st_ino, st.st_size,
                               st.st_mtime_ns, st.st_ctime_ns,
                               st.st_mode, st.st_uid, st.st_gid)
        fail_if(total != opened.st_size or identity(opened) != identity(after)
                or (current.st_dev, current.st_ino, current.st_mode,
                    current.st_uid, current.st_gid) !=
                (opened.st_dev, opened.st_ino, opened.st_mode,
                 opened.st_uid, opened.st_gid), "FILE_READ_CONCURRENT_DRIFT")
        return h.hexdigest(), total
    finally:
        os.close(fd)


def trusted_config(path: Path) -> dict:
    # The running executor can only read this fixed policy file.
    fail_if(path.resolve() != POLICY_PATH, "POLICY_LOCATION_NOT_PINNED")
    no_link(path)
    st = path.stat()
    fail_if(st.st_uid != 0 or stat.S_IMODE(st.st_mode) & 0o022,
            "POLICY_NOT_ROOT_OWNED_READONLY")
    policy = json.loads(safe_regular(path, max_size=200_000))
    fail_if(policy.get("contract") != POLICY_CONTRACT, "POLICY_CONTRACT_INVALID")
    return policy


def checked_policy(policy: dict) -> None:
    fail_if(not isinstance(policy, dict) or policy.get("contract") != POLICY_CONTRACT,
            "POLICY_CONTRACT_INVALID")
    fail_if(not isinstance(policy.get("targets"), dict), "NO_TARGET_REGISTRY")
    fail_if(not isinstance(policy.get("source_git_root"), str), "NO_GIT_ROOT")


def run(command: list[str], timeout: int = 15) -> bytes:
    process = subprocess.run(command, stdout=subprocess.PIPE,
                             stderr=subprocess.PIPE, timeout=timeout, check=False)
    fail_if(process.returncode != 0,
            "SUBPROCESS_FAILED:" + command[0] + ":" +
            process.stderr.decode(errors="replace")[-160:])
    return process.stdout


def git_bytes(repo: Path, commit: str, relative: str) -> bytes:
    fail_if(not GIT_SHA.fullmatch(commit), "COMMIT_MUST_BE_FULL_SHA")
    rel = exact_relative(relative)
    # Git object, not mutable working-tree contents, is the source of truth.
    run(["git", "-C", str(repo), "cat-file", "-e", commit + "^{commit}"])
    tree_line = run(["git", "-C", str(repo), "ls-tree", commit, "--", rel]).decode()
    fail_if(not tree_line.startswith(("100644 blob ", "100755 blob ")),
            "GIT_SOURCE_MUST_BE_REGULAR_FILE")
    # Query immutable Git object size before loading its bytes into memory.
    size = int(run(["git", "-C", str(repo), "cat-file", "-s",
                    commit + ":" + rel]).strip())
    fail_if(size > 4_000_000, "SOURCE_ARTIFACT_TOO_LARGE")
    data = run(["git", "-C", str(repo), "show", commit + ":" + rel])
    fail_if(len(data) != size, "SOURCE_ARTIFACT_SIZE_DRIFT")
    return data


def native_mad4b_mu_root_loader(name: str) -> bool:
    """WordPress loads root MU PHP filenames, including numbered MAD4B owners.

    Keep numbered + canonical single-file owners inside the exact reviewed
    catalog AND the independent per-tenant allowlist. A prefix alone never
    creates a release grant. This excludes nested PHP and arbitrary filenames.
    """
    return isinstance(name,str) and re.fullmatch(
        r"(?:[0-9]{3}-)?mad4b-[a-z0-9][a-z0-9-]{2,100}\.php",name
    ) is not None


def registered_component_files(component: dict) -> list[str]:
    """Validate one reviewed MU-plugin component, including owned JS/CSS.

    A nested asset is legal only if that *same* immutable component contains
    a matching root-level MAD4B PHP loader. Arbitrary mu-plugins assets,
    unrelated folders, and nested executable PHP are never admitted.
    """
    fail_if(not isinstance(component, dict) or
            sorted(component) != ["files", "id"] or
            not isinstance(component["id"], str) or
            not re.fullmatch(r"mad4b-[a-z0-9-]{3,90}", component["id"]),
            "RELEASE_COMPONENT_INVALID")
    files = component["files"]
    fail_if(not isinstance(files, list) or not files or
            any(not isinstance(x, str) for x in files),
            "RELEASE_COMPONENT_FILES_INVALID")
    files = [exact_relative(x) for x in files]
    fail_if(len(set(files)) != len(files), "RELEASE_COMPONENT_DUPLICATE_PATH")
    def is_migrated_mu_module_php(parts: tuple[str, ...]) -> bool:
        return (
            len(parts) == 6 and
            parts[:4] == ("wp-content", "plugins", "mad4b-platform", "modules") and
            re.fullmatch(r"[a-z][a-z0-9-]{1,40}", parts[4]) is not None and
            native_mad4b_mu_root_loader(parts[5])
        )
    loaders = {
        PurePosixPath(x).name[:-4]
        for x in files
        if (
            (len(PurePosixPath(x).parts) == 3 and
             PurePosixPath(x).parts[:2] == ("wp-content", "mu-plugins") and
             native_mad4b_mu_root_loader(PurePosixPath(x).name))
            or is_migrated_mu_module_php(PurePosixPath(x).parts)
        )
    }
    fail_if(not loaders, "RELEASE_COMPONENT_NO_ROOT_PHP_LOADER")
    for target in files:
        parts = PurePosixPath(target).parts
        if is_migrated_mu_module_php(parts) and permitted_target(target):
            continue
        fail_if(not permitted_target(target) or
                parts[:2] != ("wp-content", "mu-plugins") or
                not (native_mad4b_mu_root_loader(parts[2])
                     if len(parts)==3 else parts[2].startswith("mad4b-")),
                "RELEASE_COMPONENT_SCOPE_INVALID")
        if len(parts) == 3 and target.endswith(".php"):
            continue
        # Direct child assets of a same-component native MU PHP loader.
        # No .php, .json, .txt, .md or deeper nested payloads admitted.
        asset_dir = parts[2]
        owned = any(loader == asset_dir or
                    re.fullmatch(re.escape(asset_dir) + r"-v[0-9]+", loader)
                    for loader in loaders)
        fail_if(len(parts) != 4 or not owned or
                PurePosixPath(target).suffix not in (".js", ".css"),
                "RELEASE_COMPONENT_SCOPE_INVALID")
    return files


def bound_source_root(entry: dict, policy: dict) -> Path:
    """Resolve a target's immutable source repository, falling back globally.

    A per-target override is configuration, not authority: it must be a
    root-owned, non-writable Git worktree whose exact commit is later pinned
    into the plan. Canonical central-source mode remains single-root only.
    """
    configured = entry.get("source_git_root", policy.get("source_git_root"))
    fail_if(not isinstance(configured, str) or not configured.startswith("/"),
            "TARGET_SOURCE_GIT_ROOT_INVALID")
    path = Path(configured)
    no_link(path)
    info = path.stat()
    fail_if(not path.is_dir() or info.st_uid != 0 or info.st_mode & 0o022,
            "TARGET_SOURCE_GIT_ROOT_NOT_TRUSTED")
    resolved = path.resolve(strict=True)
    actual = Path(run(["git", "-C", str(resolved), "rev-parse", "--show-toplevel"],
                      timeout=15).decode().strip()).resolve()
    fail_if(actual != resolved, "TARGET_SOURCE_GIT_ROOT_NOT_REPOSITORY_ROOT")
    if policy.get("source_identity_mode") is not None:
        fail_if(resolved != Path(policy["source_git_root"]).resolve(),
                "TARGET_SOURCE_ROOT_CONFLICTS_WITH_CENTRAL_SOURCE_IDENTITY")
    return resolved


def registered_release_targets(policy: dict, entry: dict, commit: str,
                               source_repo: Path | None = None) -> set[str]:
    """Resolve per-company deployable modules from a Git-committed catalog.

    Merely being under mu-plugins is not authority: each target must be explicitly
    catalogued at the immutable requested commit and scoped by the bound policy.
    """
    static = set(entry["allowed_targets"])
    # A legacy non-prefixed plugin needs both catalog membership and explicit
    # per-tenant host enrollment; neither alone is sufficient.
    exact_enrolled = {f for f in static if requires_exact_plugin_catalog(f)}
    static -= exact_enrolled
    catalog_path = entry.get("release_catalog")
    if catalog_path is None:
        return static
    fail_if(not isinstance(catalog_path, str) or
            catalog_path != "ops/company-code-release-v1/catalog/mad4b-release-components.json",
            "RELEASE_CATALOG_NOT_CANONICAL")
    source_repo = source_repo or bound_source_root(entry, policy)
    catalog = json.loads(git_bytes(source_repo, commit, catalog_path))
    fail_if(not isinstance(catalog, dict) or
            catalog.get("contract") != "mad4b.company-release-components.v1" or
            sorted(catalog) != ["components", "contract"],
            "RELEASE_CATALOG_INVALID")
    components = catalog.get("components")
    fail_if(not isinstance(components, list) or not 1 <= len(components) <= 500,
            "RELEASE_CATALOG_COMPONENTS_INVALID")
    registered_components: set[str] = set()
    catalog_files: set[str] = set()
    portable_plugins: dict[str, dict] = {}
    for component in components:
        fail_if(not isinstance(component, dict) or
                not isinstance(component.get("id"), str) or
                not re.fullmatch(r"mad4b-[a-z0-9-]{3,90}", component["id"]),
                "RELEASE_COMPONENT_INVALID")
        fail_if(component["id"] in registered_components,
                "DUPLICATE_RELEASE_COMPONENT")
        registered_components.add(component["id"])
        files = component.get("files")
        fail_if(not isinstance(files, list) or not files,
                "RELEASE_COMPONENT_FILES_INVALID")
        # First-party registered MU components may own direct child JS/CSS,
        # but only after checking an exact matching root PHP loader inside the
        # same immutable component. Portable plugins retain their separate
        # capability and manifest ownership checks below.
        mu_only = set(component) == {"id", "files"} and all(
            isinstance(value, str) and (
                value.startswith("wp-content/mu-plugins/") or (
                    len(PurePosixPath(value).parts) == 6
                    and PurePosixPath(value).parts[:4] == ("wp-content", "plugins", "mad4b-platform", "modules")
                    and re.fullmatch(r"[a-z][a-z0-9-]{1,40}", PurePosixPath(value).parts[4]) is not None
                    and native_mad4b_mu_root_loader(PurePosixPath(value).parts[5])
                )
            )
            for value in files
        )
        if mu_only:
            files = registered_component_files(component)
        capabilities = component.get("capabilities")
        plugin_ids: set[str] = set()
        for value in files:
            fail_if(not isinstance(value, str), "RELEASE_COMPONENT_PATH_INVALID")
            target = exact_relative(value)
            fail_if(not (permitted_target(target) or catalog_plugin_path(target)) or target in catalog_files,
                    "RELEASE_COMPONENT_SCOPE_OR_DUPLICATE_INVALID")
            parts = PurePosixPath(target).parts
            if parts[1] == "mu-plugins":
                # Nested JS/CSS assets were already validated against an
                # exact root PHP loader by registered_component_files().
                # Mixed Plugin/MU components retain their historical stricter
                # root PHP-only MU boundary; no fallback grants new paths.
                fail_if(not (native_mad4b_mu_root_loader(parts[2])
                             if len(parts)==3 else parts[2].startswith("mad4b-")) or
                        (not mu_only and
                         (len(parts) != 3 or not target.endswith(".php"))),
                        "RELEASE_COMPONENT_MU_SCOPE_INVALID")
            else:
                plugin = parts[2]
                fail_if(not plugin_slug_shape(plugin) or
                        not target.endswith((".php", ".css", ".js", ".json", ".md", ".txt")) or
                        any(part in ("vendor", "node_modules", "tests", ".git", "uploads")
                            for part in parts[3:]),
                        "RELEASE_COMPONENT_PLUGIN_SCOPE_INVALID")
                fail_if(not first_party_plugin_slug(plugin) and
                        not requires_exact_plugin_catalog(target),
                        "RELEASE_COMPONENT_PLUGIN_SCOPE_INVALID")
                if not (
                    len(parts) == 6
                    and parts[:4] == ("wp-content", "plugins", "mad4b-platform", "modules")
                    and re.fullmatch(r"[a-z][a-z0-9-]{1,40}", parts[4]) is not None
                    and native_mad4b_mu_root_loader(parts[5])
                    and set(component) == {"id", "files"}
                ):
                    plugin_ids.add(plugin)
            # The catalog is a bounded eligibility declaration, not a
            # request to read or deploy every registered component. Keep
            # unrequested components independent: each requested source blob
            # is SHA-verified in make_plan and rechecked before signed Apply.
            # No caller may select a target not present in catalog_files.
            catalog_files.add(target)
        if plugin_ids:
            fail_if(len(plugin_ids) != 1,
                    "RELEASE_COMPONENT_CROSSES_PLUGIN_OWNERS")
            fail_if(set(component) != {"id", "files", "capabilities"} or
                    not isinstance(capabilities, list) or not 1 <= len(capabilities) <= 40 or
                    len(capabilities) != len(set(map(str,capabilities))) or
                    any(not isinstance(x,str) or
                        not re.fullmatch(r"[a-z][a-z0-9-]{1,70}", x)
                        for x in capabilities),
                    "RELEASE_PLUGIN_CAPABILITY_CONTRACT_REQUIRED")
            for plugin in sorted(plugin_ids):
                if plugin not in portable_plugins:
                    manifest_path=("wp-content/plugins/"+plugin+
                                   "/mad4b-portability.json")
                    try:
                        profile=json.loads(git_bytes(
                            source_repo, commit, manifest_path))
                    except (ValueError, TypeError) as exc:
                        raise Denied("PORTABLE_PLUGIN_PROFILE_INVALID") from exc
                    fail_if(not isinstance(profile,dict) or
                            profile.get("contract")!="mad4b.plugin-portability-profile.v1" or
                            profile.get("plugin")!=plugin or
                            profile.get("scope")!="tenant-portable" or
                            profile.get("sensitive_central_authority_not_included") is not True or
                            profile.get("financial_or_customer_data_automatic_write") is not False or
                            not isinstance(profile.get("features"),list) or
                            any(not isinstance(f, str) or
                                not re.fullmatch(r"[a-z][a-z0-9-]{1,70}", f)
                                for f in profile.get("features", [])),
                            "PORTABLE_PLUGIN_PROFILE_NOT_ELIGIBLE")
                    portable_plugins[plugin]=profile
                fail_if(not set(capabilities).issubset(
                        set(portable_plugins[plugin]["features"])),
                        "RELEASE_PLUGIN_CAPABILITY_NOT_REGISTERED")
                if not first_party_plugin_slug(plugin):
                    exact = profile_exact_release_files(plugin, portable_plugins[plugin])
                    fail_if(any(f not in exact for f in files),
                            "PORTABLE_PLUGIN_FILE_NOT_DECLARED")
        else:
            fail_if(set(component) != {"id", "files"},
                    "RELEASE_MU_COMPONENT_SCHEMA_INVALID")
        static.update(f for f in files if not requires_exact_plugin_catalog(f)
                      or f in exact_enrolled)
    return static


def capability_owner_snapshot(
    root: Path, proposed_targets: set[str], *,
    repo: Path | None = None, commit: str | None = None,
    preimages: dict[str, str | None] | None = None,
) -> dict:
    """Reconcile functional ownership from target and immutable source profiles.

    A physical MU file is NOT a permanent owner. Likewise, a replacement PHP
    file does not prove that its hooks are active or behavior is equivalent.
    The portability profile describes lineage; a separate independently
    verified owner-transition receipt is required to switch active owners.
    """
    plugins = root / "wp-content" / "plugins"
    profile_inputs: list[tuple[str, str, bytes]] = []
    source_slugs: set[str] = set()
    if repo is not None and commit is not None:
        fail_if(not GIT_SHA.fullmatch(commit), "COMMIT_MUST_BE_FULL_SHA")
        names = run(["git", "-C", str(repo), "ls-tree", "-r", "--name-only",
                     commit, "--", "wp-content/plugins"], timeout=35).decode().splitlines()
        source_profiles = sorted(path for path in names if re.fullmatch(
            r"wp-content/plugins/[a-z][a-z0-9-]{2,95}/mad4b-portability\.json", path))
        fail_if(len(source_profiles) > 250, "SOURCE_PORTABILITY_PROFILE_COUNT_EXCEEDED")
        for path in source_profiles:
            plugin = PurePosixPath(path).parent.name
            data = git_bytes(repo, commit, path)
            fail_if(len(data) > 200_000, "SOURCE_PORTABILITY_PROFILE_TOO_LARGE")
            if not first_party_plugin_slug(plugin):
                try:
                    profile = json.loads(data)
                except (ValueError, TypeError) as exc:
                    raise Denied("INVALID_PORTABILITY_MANIFEST") from exc
                if not isinstance(profile, dict) or "release_files" not in profile:
                    continue
                fail_if(profile.get("contract") != "mad4b.plugin-portability-profile.v1"
                        or profile.get("plugin") != plugin
                        or profile.get("scope") != "tenant-portable"
                        or profile.get("sensitive_central_authority_not_included") is not True
                        or profile.get("financial_or_customer_data_automatic_write") is not False,
                        "PORTABLE_PLUGIN_PROFILE_NOT_ELIGIBLE")
                profile_exact_release_files(plugin, profile)
            source_slugs.add(plugin)
            profile_inputs.append(("source", plugin, data))
    if plugins.is_dir():
        no_link(plugins)
        selected_slugs = {PurePosixPath(f).parts[2] for f in proposed_targets
                          if requires_exact_plugin_catalog(f)}
        target_profiles = sorted(p for p in plugins.glob("*/mad4b-portability.json")
                                 if first_party_plugin_slug(p.parent.name)
                                 or p.parent.name in source_slugs | selected_slugs)
        fail_if(len(target_profiles) > 250, "PORTABILITY_PROFILE_COUNT_EXCEEDED")
        for profile in target_profiles:
            no_link(profile)
            profile_inputs.append(("target", profile.parent.name,
                                   safe_regular(profile, max_size=200_000)))
    owners: dict[tuple[str, str], dict] = {}
    for origin, plugin, raw in profile_inputs:
        try:
            meta = json.loads(raw)
        except (TypeError, ValueError) as exc:
            raise Denied("INVALID_PORTABILITY_MANIFEST") from exc
        fail_if(not isinstance(meta, dict) or
                meta.get("contract") != "mad4b.plugin-portability-profile.v1" or
                meta.get("plugin") != plugin,
                "PORTABILITY_PLUGIN_IDENTITY_INVALID")
        migrations = meta.get("company_specific_legacy_mu_replacements", [])
        fail_if(not isinstance(migrations, list) or len(migrations) > 100,
                "PORTABILITY_MIGRATION_SHAPE_INVALID")
        for migration in migrations:
            fail_if(not isinstance(migration, dict),
                    "PORTABILITY_MIGRATION_ENTRY_INVALID")
            legacy = migration.get("legacy_file")
            replacement = migration.get("replacement")
            fail_if(not isinstance(legacy, str) or not isinstance(replacement, str) or
                    not re.fullmatch(r"[a-zA-Z0-9_-]{1,150}\.php", legacy),
                    "PORTABILITY_LEGACY_PATH_INVALID")
            replace_path = exact_relative(replacement)
            # Both native plugin layouts use the same manifest-bound owner fence.
            # A valid path is descriptive; no target admission or transition grant.
            fail_if(not re.fullmatch(r"(?:src|modules|legacy-mu-tree/shared-product-core/adapters)/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.php", replace_path) or
                    any(part in ("vendor", "node_modules", "tests", "uploads") for part in PurePosixPath(replace_path).parts),
                    "PORTABILITY_REPLACEMENT_PATH_INVALID")
            legacy_target = "wp-content/mu-plugins/" + legacy
            replacement_target = "wp-content/plugins/" + plugin + "/" + replace_path
            key = (legacy_target, replacement_target)
            row = owners.setdefault(key, {
                "component": plugin,
                "migration_contract": str(migration.get("reconcile_contract", "")),
                "legacy_target": legacy_target,
                "replacement_target": replacement_target,
                "source_manifest_sha256": None,
                "target_manifest_sha256": None,
                "source_migration_sha256": None,
                "target_migration_sha256": None,
            })
            marker = origin + "_manifest_sha256"
            fail_if(row["component"] != plugin or row[marker] is not None,
                    "MULTIPLE_CAPABILITY_OWNERS_IN_PORTABILITY")
            fail_if(row["migration_contract"] !=
                    str(migration.get("reconcile_contract", "")),
                    "PORTABILITY_CONTRACT_LINEAGE_CONFLICT")
            row[marker] = digest(raw)
            row[origin + "_migration_sha256"] = digest(canonical(migration))
    # Do not miss a second successor just because *its* file isn't selected.
    # One legacy owner with two canonical claimants is an ambiguous transition
    # even if the request happens to modify only one canonical PHP module.
    by_legacy: dict[str, set[str]] = {}
    by_replacement: dict[str, set[str]] = {}
    for legacy, replacement in owners:
        by_legacy.setdefault(legacy, set()).add(replacement)
        by_replacement.setdefault(replacement, set()).add(legacy)
    # Only an explicitly proposed migration relation is an admission gate;
    # no global hardcoded list of files to preserve is ever materialized.
    rows: list[dict] = []
    selected_legacy: dict[str, str] = {}
    selected_canonical: dict[str, str] = {}
    for (legacy_target, replacement_target), relation in sorted(owners.items()):
        touched = {legacy_target, replacement_target} & proposed_targets
        manifest_target = ("wp-content/plugins/" + relation["component"] +
                           "/mad4b-portability.json")
        profile_selected = manifest_target in proposed_targets
        if not touched and not profile_selected:
            continue
        fail_if(len(by_legacy[legacy_target]) != 1 or
                len(by_replacement[replacement_target]) != 1,
                "PORTABILITY_OWNER_MIGRATION_CONFLICT")
        if legacy_target in selected_legacy and selected_legacy[legacy_target] != replacement_target:
            raise Denied("PORTABILITY_OWNER_MIGRATION_CONFLICT")
        if replacement_target in selected_canonical and selected_canonical[replacement_target] != legacy_target:
            raise Denied("PORTABILITY_OWNER_MIGRATION_CONFLICT")
        selected_legacy[legacy_target] = replacement_target
        selected_canonical[replacement_target] = legacy_target
        legacy_path = root / legacy_target
        new_path = root / replacement_target
        no_link(legacy_path)
        no_link(new_path)
        fail_if((legacy_path.exists() and not legacy_path.is_file()) or
                (new_path.exists() and not new_path.is_file()),
                "OWNER_ARTIFACT_NOT_REGULAR")
        legacy_exists = legacy_path.is_file()
        replacement_exists = new_path.is_file()
        # A signed source release must never resurrect a retired MU owner.
        # Rollback of an existing one is handled by its separate lifecycle.
        fail_if(legacy_target in touched and not legacy_exists and
                (preimages is None or preimages.get(legacy_target) is None),
                "LEGACY_OWNER_REINTRODUCTION_NOT_CERTIFIED")
        if (profile_selected and legacy_exists and
                relation["source_migration_sha256"] !=
                relation["target_migration_sha256"]):
            # A new portability profile can silently reassign a live MU
            # capability just as easily as a PHP file replacement. Require
            # the original independent owner-transition certification.
            raise Denied("OWNER_PROFILE_MIGRATION_REQUIRES_PROOF")
        if touched == {legacy_target, replacement_target}:
            raise Denied("DUAL_OWNER_MIGRATION_NOT_CERTIFIED")
        if replacement_target in touched and legacy_exists:
            raise Denied("OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED")
        rows.append({**relation,
            # The selected profile file itself is checked by source Git and
            # exact CAS. Do not pin its mutable *old* digest across Apply.
            "target_manifest_sha256": (None if profile_selected else
                                       relation["target_manifest_sha256"]),
            "target_migration_sha256": (None if profile_selected else
                                        relation["target_migration_sha256"]),
            "manifest_target_selected": profile_selected,
            # Selected file postimages may be new, but its pinned CAS preimage
            # remains the same evidence at plan, apply and final readback.
            "legacy_present": (preimages.get(legacy_target) is not None
                               if preimages is not None and legacy_target in touched
                               else legacy_exists),
            "replacement_present": (preimages.get(replacement_target) is not None
                                    if preimages is not None and replacement_target in touched
                                    else replacement_exists),
            "legacy_other_sha256": (digest(safe_regular(legacy_path))
                if legacy_exists and legacy_target not in proposed_targets else None),
            "replacement_other_sha256": (digest(safe_regular(new_path))
                if replacement_exists and replacement_target not in proposed_targets else None),
            "selected_role": ("legacy" if legacy_target in touched else
                              "canonical" if replacement_target in touched else
                              "profile"),
            "runtime_owner_inferred": False,
            "retirement_authorized": False,
        })
    return {"contract": "mad4b.company-capability-owner-snapshot.v1", "relations": rows}


# Narrow, fail-closed recognition of literal __DIR__ PHP includes. Dynamic
# require expressions are explicitly outside this partial static guarantee;
# WordPress boot validation still runs after signed apply.
LITERAL_DIR_INCLUDE = re.compile(
    r"(?m)^\s*(?:require|require_once|include|include_once)\s*"
    r"\(?\s*__DIR__\s*\.\s*(['\"])([^'\"]+)\1\s*\)?\s*;"
)


def php_literal_dependency_snapshot(
    root: Path, repo: Path, commit: str, rows: list[dict],
) -> dict:
    """Pin non-release literal PHP includes and reject absent cross-file deps.

    Source code is read from Git but the resolution of __DIR__ uses the
    target tenant's path (source and target layouts need not be identical).
    """
    selected = {row["target"] for row in rows}
    dependencies: dict[str, dict] = {}
    for row in rows:
        if not row["target"].endswith(".php"):
            continue
        src = git_bytes(repo, commit, row["source"])
        # Only ASCII PHP include statements are parsed; ignoring other bytes
        # avoids treating an untrusted source blob as an executable program.
        source_text = src.decode("utf-8", errors="replace")
        for match in LITERAL_DIR_INCLUDE.finditer(source_text):
            fragment = match.group(2)
            fail_if("$" in fragment or "\\" in fragment or "\x00" in fragment,
                    "PHP_STATIC_INCLUDE_UNSAFE")
            path = posixpath.normpath(posixpath.join(
                posixpath.dirname(row["target"]), fragment.lstrip("/")))
            fail_if(not path.startswith("wp-content/") or
                    not path.endswith(".php") or not (
                        permitted_target(path) or
                        (requires_exact_plugin_catalog(row["target"])
                         and catalog_plugin_path(path)
                         and PurePosixPath(path).parts[:3] ==
                             PurePosixPath(row["target"]).parts[:3])),
                    "PHP_STATIC_INCLUDE_OUTSIDE_DEPLOY_SCOPE")
            if path in selected:
                # The included file is itself SHA-pinned by this same plan.
                continue
            dependency = root / path
            fail_if(not dependency.is_file(), "PHP_STATIC_INCLUDE_MISSING:" + path)
            dep_digest = digest(safe_regular(dependency))
            dependencies[path] = {"sha256": dep_digest}
    return {"contract": "mad4b.release-literal-php-dependencies.v1",
            "dependencies": [{"path": name, **data}
                             for name, data in sorted(dependencies.items())]}


def tenant_plugin_profile_snapshot(root: Path, rows: list[dict]) -> dict:
    """Freeze tenant plugin manifest provenance without importing demo values.

    Plugin code ownership and runtime activation are separate. A target profile
    is a company-owned input: any concurrent change invalidates the plan, but
    absence of a profile does not fabricate an active plugin installation.
    """
    selected = {row["target"]: row["expected_before_sha256"] for row in rows}
    plugins = sorted({parts[2] for row in rows
                      if (parts := PurePosixPath(row["target"]).parts)
                      and len(parts) >= 4 and parts[:2] == ("wp-content", "plugins")
                      and (first_party_plugin_slug(parts[2]) or
                           requires_exact_plugin_catalog(row["target"]))})
    records=[]
    for plugin in plugins:
        rel="wp-content/plugins/" + plugin + "/mad4b-portability.json"
        path=root/rel
        no_link(path)
        present=path.is_file()
        fail_if(path.exists() and not present,"TENANT_PORTABILITY_NOT_REGULAR")
        features=[]
        if present:
            raw=safe_regular(path,max_size=200_000)
            try:
                obj=json.loads(raw)
            except (ValueError,TypeError) as exc:
                raise Denied("TENANT_PORTABILITY_INVALID") from exc
            fail_if(not isinstance(obj,dict) or
                    obj.get("contract")!="mad4b.plugin-portability-profile.v1" or
                    obj.get("plugin")!=plugin or
                    obj.get("scope") not in (None,"tenant-portable") or
                    not isinstance(obj.get("features",[]),list),
                    "TENANT_PORTABILITY_IDENTITY_MISMATCH")
            # Older tenant profiles may predate the optional feature inventory.
            # Preserve their existing functions without pretending the newer
            # source's feature list has already been adopted at this site.
            features=sorted(set(str(f) for f in obj.get("features",[])))
        records.append({"plugin":plugin,"profile_target":rel,
                        "profile_pinned_sha256": (selected[rel] if rel in selected
                                                 else digest(raw) if present else None),
                        "profile_present_preimage": (selected[rel] is not None
                            if rel in selected else present),
                        "features_preimage": ([] if rel in selected else features),
                        "runtime_activation_inferred":False})
    return {"contract":"mad4b.tenant-plugin-profile-snapshot.v1",
            "profiles":records}


def target_binding(policy: dict, company: str, environment: str) -> dict:
    fail_if(not SCOPE.fullmatch(company) or not SCOPE.fullmatch(environment),
            "INVALID_COMPANY_ENVIRONMENT")
    entry = policy.get("targets", {}).get(company + ":" + environment)
    fail_if(not isinstance(entry, dict), "TARGET_NOT_ENROLLED")
    for field in ("site_uuid", "root", "container", "origin", "allowed_targets"):
        fail_if(not entry.get(field), "INCOMPLETE_TARGET_BINDING:" + field)
    fail_if(not re.fullmatch(r"[a-f0-9-]{36}", entry["site_uuid"]),
            "INVALID_SITE_UUID")
    fail_if(not entry["origin"].startswith("https://"),
            "UNSAFE_TARGET_ORIGIN")
    # Environment labels never confer or remove code-release authority.
    # Every environment must instead match a dedicated enrolled company:
    # environment binding, immutable Git plan, and independently signed grant.
    return entry


# Opt-in contract candidate; legacy policy retains its exact original behavior.
# No selector or observation can create a signed release grant.
SOURCE_IDENTITY_MODE = "canonical_host_v1"

# Provider-local, exact helper closure. Do not resolve an external mutable
# helper or a same-named module from another provider's sys.modules.
CANONICAL_HELPER_PINS = {'canonical_source_read.py': 'ae4d4d66ad84641b9f2bfcb3e5b02de97b751cf9c17f944ca311ea426ac59b24', 'source_preflight.py': '9bb7d5b250e1b1cc1a7701017d0debb4196674342391facd29c550d693e8c45d', 'host_worker.py': '245a30c02bcce44e476091521cd1c5f5c5e6b9e462819303905872ded89c2301', 'central_source_identity.py': '4d7aa01d6fe2c0e7df20a355366a78ca555559781428a60ce0c05b1d404e6df9', 'policy.json': '4a127da07b7ae65221b0b952952285c5d1cd02dfc9192abdb88669dd26b54838'}

def canonical_source_module(name):
    import builtins
    import types
    fail_if(name not in ('canonical_source_read','central_source_identity'), 'CANONICAL_SOURCE_MODULE_INVALID')
    folder=Path(__file__).resolve().parents[1]/'release-source-host-v1'
    sources={}
    for filename,expected in CANONICAL_HELPER_PINS.items():
        path=folder/filename
        no_link(path)
        for item in (folder,path):
            info=item.stat()
            fail_if(info.st_uid!=0 or info.st_mode&0o022,'CANONICAL_SOURCE_MODULE_UNTRUSTED')
        fail_if(not path.is_file() or path.stat().st_size>2_000_000,'CANONICAL_SOURCE_MODULE_UNTRUSTED')
        raw=safe_regular(path, max_size=2_000_000)
        fail_if(digest(raw)!=expected,'CANONICAL_SOURCE_DEPENDENCY_DRIFT:'+filename)
        sources[filename]=raw
    modules={}
    def local_import(module_name,globals=None,locals=None,fromlist=(),level=0):
        if level==0 and module_name+'.py' in CANONICAL_HELPER_PINS:
            fail_if(module_name not in modules,'CANONICAL_SOURCE_IMPORT_ORDER_INVALID')
            return modules[module_name]
        return builtins.__import__(module_name,globals,locals,fromlist,level)
    order=('canonical_source_read',) if name=='canonical_source_read' else ('canonical_source_read','source_preflight','host_worker','central_source_identity')
    for module_name in order:
        module=types.ModuleType(module_name)
        filename=module_name+'.py'
        module.__file__=str(folder/filename)
        module.__dict__['__builtins__']=dict(vars(builtins),__import__=local_import)
        exec(compile(sources[filename],module.__file__,'exec'),module.__dict__)
        modules[module_name]=module
    return modules[name]

def current_plan_source(spec,policy,entry):
    if policy.get("source_identity_mode") is None:return None
    fail_if(policy.get("source_identity_mode")!=SOURCE_IDENTITY_MODE,"SOURCE_IDENTITY_MODE_INVALID")
    source_repo=bound_source_root(entry,policy)
    observation=canonical_source_module("central_source_identity").observe()
    fail_if(observation.get("authorizing") is not False or observation.get("repository_path")!=str(source_repo) or observation.get("resolved_commit")!=spec.get("git_commit"),"CENTRAL_SOURCE_SELECTION_MISMATCH")
    return {k:observation[k] for k in ("repository_id","source_site_uuid","integration_ref","resolved_commit","git_tree_oid","source_manifest_sha256","source_generation")}

def verify_plan_source(plan,policy,entry):
    if policy.get("source_identity_mode") is None:
        fail_if("source_identity" in plan,"CANONICAL_SOURCE_POLICY_REQUIRED")
        return
    fail_if(policy.get("source_identity_mode")!=SOURCE_IDENTITY_MODE,"SOURCE_IDENTITY_MODE_INVALID")
    identity=plan.get("source_identity")
    # Old plans are not silently promoted to executable canonical plans.
    # Historical readers retain the original signed bytes; reissue/recovery
    # must follow the original independently authorized lifecycle.
    fail_if(not isinstance(identity,dict),"HISTORICAL_PLAN_REQUIRES_ORIGINAL_MIGRATION")
    reader=canonical_source_module("canonical_source_read")
    repo=reader.repository()
    expected_repo=bound_source_root(entry,policy)
    fail_if(str(repo)!=str(expected_repo) or str(repo)!=plan.get("git_root"),"CANONICAL_REPOSITORY_MISMATCH")
    fail_if(identity.get("repository_id")!=policy.get("canonical_repository_id") or identity.get("source_site_uuid")!=policy.get("canonical_source_site_uuid") or identity.get("resolved_commit")!=plan.get("git_commit"),"CANONICAL_SOURCE_IDENTITY_MISMATCH")
    fail_if(reader.git(repo,"rev-parse",plan["git_commit"]+"^{tree}").decode().strip()!=identity.get("git_tree_oid"),"CANONICAL_SOURCE_TREE_MISMATCH")
    for row in plan["files"]:
        fail_if(digest(reader.pinned_blob(repo,plan["git_commit"],row["source"]))!=row["source_sha256"],"CANONICAL_SOURCE_BLOB_MISMATCH")

def make_plan(spec: dict, policy: dict) -> dict:
    checked_policy(policy)
    fail_if(spec.get("contract") != SPEC_CONTRACT, "INVALID_REQUEST_CONTRACT")
    company, env = spec.get("company"), spec.get("environment")
    entry = target_binding(policy, company, env)
    fail_if(spec.get("site_uuid") != entry["site_uuid"], "SITE_UUID_DRIFT")
    repo = bound_source_root(entry, policy)
    selected_identity = current_plan_source(spec,policy,entry)
    root = Path(entry["root"])
    fail_if(not root.is_dir() or not repo.is_dir(), "ROOT_NOT_AVAILABLE")
    no_link(root)
    files = spec.get("files")
    # File count is constrained by signed plan and bounded journal/backup
    # capacity at apply time, not an arbitrary catalog-era count ceiling.
    fail_if(not isinstance(files, list) or not files,
            "INVALID_RELEASE_FILE_COUNT")
    allowlist = registered_release_targets(policy, entry, spec["git_commit"], repo)
    checks = spec.get("acceptance_checks", ["wp_boot"])
    fail_if(not isinstance(checks, list) or len(checks) < 1 or
            len(checks) > len(ALLOWED_ACCEPTANCE_CHECKS) or
            any(not isinstance(check, str) for check in checks) or
            len(set(checks)) != len(checks) or
            "wp_boot" not in checks or
            any(check not in ALLOWED_ACCEPTANCE_CHECKS for check in checks),
            "UNREGISTERED_ACCEPTANCE_CHECK")
    rows, seen = [], set()
    for record in files:
        fail_if(not isinstance(record, dict), "INVALID_FILE_RECORD")
        source = exact_relative(record.get("source"))
        target = exact_relative(record.get("target"))
        fail_if(not eligible_release_target(target, allowlist),
                "TARGET_FILE_NOT_ALLOWED")
        fail_if((target not in set(entry["allowed_targets"]) or
                 requires_exact_plugin_catalog(target)) and source != target,
                "CATALOG_SOURCE_TARGET_MISMATCH")
        fail_if(target in seen, "DUPLICATE_TARGET")
        seen.add(target)
        before = record.get("expected_before_sha256")
        fail_if(before is not None and
                (not isinstance(before, str) or not HEX_SHA.fullmatch(before)),
                "INVALID_PREIMAGE_DIGEST")
        src = git_bytes(repo, spec.get("git_commit"), source)
        dest = root / target
        no_link(dest)
        fail_if(dest.exists() and not dest.is_file(), "NON_FILE_TARGET")
        old = safe_regular(dest, max_size=BACKUP_MAX_BYTES) if dest.exists() else None
        old_digest = digest(old) if old is not None else None
        fail_if(before != old_digest, "TARGET_PREIMAGE_MISMATCH:" + target)
        baseline = dest.stat() if old is not None else None
        rows.append({
            "source": source, "target": target,
            "source_sha256": digest(src),
            "expected_before_sha256": before,
            # Preserve tenant-owned existing file metadata, including
            # Wayfatours' www-data ownership and group-writable mode.
            "expected_before_mode": (stat.S_IMODE(baseline.st_mode)
                                     if baseline is not None else None),
            "expected_before_uid": baseline.st_uid if baseline is not None else None,
            "expected_before_gid": baseline.st_gid if baseline is not None else None,
            "source_bytes": len(src),
            "source_mode": 0o644,  # executable scripts do not run as part of release
        })
    owner_snapshot = capability_owner_snapshot(
        root, seen, repo=repo, commit=spec["git_commit"],
        preimages={row["target"]: row["expected_before_sha256"] for row in rows})
    dependency_snapshot = php_literal_dependency_snapshot(
        root, repo, spec["git_commit"], rows)
    plugin_profiles = tenant_plugin_profile_snapshot(root, rows)
    dynamic_acceptance = capability_checks.snapshot(
        rows, policy, repo, spec["git_commit"], git_bytes, lambda f: permitted_target(f) or eligible_release_target(f, allowlist))
    payload = {
        "capability_acceptance": dynamic_acceptance,
        "tenant_plugin_profiles": plugin_profiles,
        "dependency_snapshot": dependency_snapshot,
        "owner_reconciliation": owner_snapshot,
        "contract": PLAN_CONTRACT, "company": company,
        "environment": env, "site_uuid": entry["site_uuid"],
        "origin": entry["origin"], "container": entry["container"],
        "git_commit": spec["git_commit"], "git_root": str(repo.resolve()),
        "target_root": str(root.resolve()), "files": rows,
        "acceptance_checks": checks,
        "release_catalog": entry.get("release_catalog"),
    }
    if selected_identity is not None:
        fail_if(selected_identity["repository_id"]!=policy.get("canonical_repository_id") or selected_identity["source_site_uuid"]!=policy.get("canonical_source_site_uuid"),"CANONICAL_SOURCE_IDENTITY_MISMATCH")
        payload["source_identity"]=selected_identity
    payload["plan_sha256"] = digest(canonical(payload))
    payload["changed_count"] = sum(
        x["source_sha256"] != x["expected_before_sha256"] for x in rows
    )
    return payload


def confirm_plan(plan: dict, policy: dict, *, expect_preimage: bool) -> None:
    checked_policy(policy)
    fail_if(plan.get("contract") != PLAN_CONTRACT, "PLAN_CONTRACT_INVALID")
    stored = dict(plan)
    stored.pop("plan_sha256", None)
    stored.pop("changed_count", None)
    fail_if(digest(canonical(stored)) != plan.get("plan_sha256"),
            "PLAN_TAMPERED")
    entry = target_binding(policy, plan["company"], plan["environment"])
    verify_plan_source(plan,policy,entry)
    expected_source_root = bound_source_root(entry, policy)
    fail_if(entry["site_uuid"] != plan.get("site_uuid") or
            entry["origin"] != plan.get("origin") or
            entry["container"] != plan.get("container") or
            str(Path(entry["root"]).resolve()) != plan.get("target_root") or
            str(expected_source_root) != plan.get("git_root"),
            "PLAN_SCOPE_CHANGED")
    catalog_at_plan = plan.get("release_catalog")
    # Plans signed before catalog enrollment remain limited to the explicit
    # original static paths. Never retroactively elevate a legacy plan.
    if catalog_at_plan is None:
        allowlist = {f for f in entry["allowed_targets"] if not requires_exact_plugin_catalog(f)}
    else:
        fail_if(catalog_at_plan != entry.get("release_catalog"),
                "RELEASE_CATALOG_BINDING_DRIFT")
        allowlist = registered_release_targets(policy, entry, plan["git_commit"], expected_source_root)
    if "capability_acceptance" in plan:
        expected_acceptance = capability_checks.snapshot(
            plan["files"], policy, Path(plan["git_root"]),
            plan["git_commit"], git_bytes, lambda f: permitted_target(f) or eligible_release_target(f, allowlist))
        fail_if(plan["capability_acceptance"] != expected_acceptance,
                "CAPABILITY_ACCEPTANCE_REGISTRY_DRIFT")
    else:
        # Never allow a legacy plan to bypass newly enrolled acceptance.
        fail_if(policy.get("capability_acceptance") is not None,
                "CAPABILITY_ACCEPTANCE_SNAPSHOT_REQUIRED")
    # Re-evaluate the current tenant/source functional ownership immediately
    # before execution, independently of the registered target allowlist.
    owners_now = capability_owner_snapshot(
        Path(plan["target_root"]), {row["target"] for row in plan["files"]},
        repo=Path(plan["git_root"]), commit=plan["git_commit"],
        preimages={row["target"]: row["expected_before_sha256"]
                   for row in plan["files"]})
    fail_if(plan.get("owner_reconciliation") != owners_now,
            "CAPABILITY_OWNER_STATE_DRIFT")
    dependencies_now = php_literal_dependency_snapshot(
        Path(plan["target_root"]), Path(plan["git_root"]),
        plan["git_commit"], plan["files"])
    fail_if(plan.get("dependency_snapshot") != dependencies_now,
            "PHP_LITERAL_DEPENDENCY_STATE_DRIFT")
    target_profiles_now = tenant_plugin_profile_snapshot(
        Path(plan["target_root"]), plan["files"])
    fail_if(plan.get("tenant_plugin_profiles") != target_profiles_now,
            "TENANT_PLUGIN_PROFILE_STATE_DRIFT")
    checks = plan.get("acceptance_checks", [])
    fail_if(not isinstance(checks, list) or not checks or
            any(not isinstance(check, str) for check in checks) or
            len(set(checks)) != len(checks) or
            "wp_boot" not in checks or
            any(check not in ALLOWED_ACCEPTANCE_CHECKS for check in checks),
            "PLAN_ACCEPTANCE_CHECK_NOT_ALLOWED")
    for row in plan["files"]:
        target = exact_relative(row["target"])
        fail_if(not eligible_release_target(target, allowlist),
                "PLAN_TARGET_NO_LONGER_ALLOWED")
        fail_if((target not in set(entry["allowed_targets"]) or
                 requires_exact_plugin_catalog(target)) and row["source"] != target,
                "PLAN_CATALOG_SOURCE_TARGET_MISMATCH")
        fresh = git_bytes(Path(plan["git_root"]), plan["git_commit"], row["source"])
        fail_if(digest(fresh) != row["source_sha256"], "SOURCE_COMMIT_DRIFT")
        target_file = Path(plan["target_root"]) / target
        no_link(target_file)
        actual = digest_regular_stream(target_file, max_size=BACKUP_MAX_BYTES)[0] if target_file.is_file() else None
        if expect_preimage is None:
            # Only a separately signed rollback may inspect a mixed state
            # recorded by a durable interrupted-apply intent.
            valid = actual in (row["expected_before_sha256"],
                               row["source_sha256"])
        else:
            expected = (row["expected_before_sha256"] if expect_preimage
                        else row["source_sha256"])
            valid = actual == expected
        fail_if(not valid, "TARGET_CONTENT_DRIFT:" + target)
        if row.get("expected_before_mode") is not None and target_file.is_file():
            metadata = target_file.stat()
            fail_if((stat.S_IMODE(metadata.st_mode), metadata.st_uid,
                     metadata.st_gid) !=
                    (row["expected_before_mode"], row["expected_before_uid"],
                     row["expected_before_gid"]),
                    "TARGET_METADATA_DRIFT:" + target)


def grant_message(grant: dict) -> bytes:
    signed = {k: v for k, v in grant.items() if k != "signature"}
    return (AUTH_CONTRACT + "\n").encode() + canonical(signed)


def verify_grant(plan: dict, policy: dict, grant: dict, action: str) -> None:
    fail_if(grant.get("contract") != AUTH_CONTRACT or
            grant.get("action") != action or
            grant.get("plan_sha256") != plan["plan_sha256"] or
            grant.get("company") != plan["company"] or
            grant.get("environment") != plan["environment"] or
            grant.get("site_uuid") != plan["site_uuid"],
            "BROKER_GRANT_NOT_BOUND_TO_RELEASE")
    fail_if(grant.get("issuer") != "mad4b-company-broker" or
            not isinstance(grant.get("nonce"), str) or
            not NONCE.fullmatch(grant["nonce"]), "BROKER_GRANT_INVALID")
    try:
        expiry = dt.datetime.fromisoformat(grant["expires_at"])
        now = dt.datetime.now(dt.timezone.utc)
        if expiry.tzinfo is None or not now < expiry <= now + dt.timedelta(minutes=30):
            raise ValueError("expiry out of range")
        key = Ed25519PublicKey.from_public_bytes(
            base64.b64decode(policy["broker_public_key_b64"], validate=True)
        )
        key.verify(base64.b64decode(grant["signature"], validate=True),
                   grant_message(grant))
    except (KeyError, ValueError, TypeError, Exception) as exc:
        raise Denied("BROKER_SIGNATURE_OR_EXPIRY_INVALID") from exc


def fsync_parent_directory(path: Path) -> None:
    """Make renames and newly created/deleted directory entries durable."""
    dir_fd = os.open(str(path.parent), os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(dir_fd)
    finally:
        os.close(dir_fd)


def transaction_workspace(plan: dict, receipt_dir: Path) -> Path:
    """Use only the already-validated private receipt store, outside the site."""
    no_link(receipt_dir)
    root = Path(plan["target_root"]).resolve(strict=True)
    workspace = receipt_dir.resolve(strict=True)
    fail_if(workspace == root or root in workspace.parents,
            "TRANSACTION_WORKSPACE_INSIDE_SITE")
    device = workspace.stat().st_dev
    for row in plan["files"]:
        path = root / row["target"]
        no_link(path)
        fail_if(not path.parent.is_dir() or path.parent.stat().st_dev != device,
                "TRANSACTION_WORKSPACE_DEVICE_MISMATCH")
    return workspace


def atomic_write(path: Path, data: bytes | Iterable[bytes], mode: int = 0o644,
                 *, preserve_existing_mode: bool = False,
                 workspace: Path | None = None,
                 transaction_nonce: str | None = None,
                 exclusive_create: bool = False) -> None:
    """Atomic replacement without silently changing tenant file ownership.

    Existing company-owned plugin files often belong to www-data, while the
    enrolled Host executor runs as root. A root-created temp file replacing
    one of those paths must inherit the original UID/GID. For source upgrades,
    the signed original mode is also preserved; backup restores explicitly
    pass their stored original mode. New files still use release policy mode.
    """
    no_link(path)
    fail_if(not path.parent.is_dir(), "TARGET_PARENT_NOT_PRESENT")
    fail_if(path.exists() and not path.is_file(), "NON_REGULAR_ATOMIC_TARGET")
    previous = path.stat() if path.is_file() else None
    desired_mode = (stat.S_IMODE(previous.st_mode)
                    if preserve_existing_mode and previous is not None else mode)
    stage = path.parent if workspace is None else workspace
    prefix = ".mad4b-code-release-"
    if workspace is not None:
        no_link(stage)
        fail_if(not isinstance(transaction_nonce, str) or not NONCE.fullmatch(transaction_nonce),
                "TRANSACTION_WORKSPACE_NONCE_INVALID")
        info = stage.stat()
        fail_if(not stat.S_ISDIR(info.st_mode) or info.st_uid != os.geteuid()
                or stat.S_IMODE(info.st_mode) & 0o077,
                "TRANSACTION_WORKSPACE_NOT_PRIVATE")
        fail_if(info.st_dev != path.parent.stat().st_dev,
                "TRANSACTION_WORKSPACE_DEVICE_MISMATCH")
        prefix += transaction_nonce + "-"
    fd, name = tempfile.mkstemp(prefix=prefix, dir=stage)
    try:
        with os.fdopen(fd, "wb") as stream:
            if previous is not None:
                temporary = os.fstat(stream.fileno())
                if (temporary.st_uid != previous.st_uid or
                        temporary.st_gid != previous.st_gid):
                    os.fchown(stream.fileno(), previous.st_uid, previous.st_gid)
            os.fchmod(stream.fileno(), desired_mode)
            chunks = (data,) if isinstance(data, bytes) else data
            for chunk in chunks:
                fail_if(not isinstance(chunk, bytes), "ATOMIC_WRITE_CHUNK_INVALID")
                stream.write(chunk)
            stream.flush()
            os.fsync(stream.fileno())
        if exclusive_create:
            try:
                os.link(name, path, follow_symlinks=False)
            except FileExistsError as exc:
                raise Denied("ATOMIC_TARGET_ALREADY_EXISTS") from exc
        else:
            os.replace(name, path)
        fsync_parent_directory(path)
        if stage != path.parent:
            fsync_parent_directory(Path(name))
    finally:
        if os.path.exists(name):
            os.unlink(name)
            # An exclusive publish creates and removes a second hard link.
            # Persist its removal too, not just the destination publication.
            if exclusive_create:
                fsync_parent_directory(Path(name))


def native_target_readback(company: str, environment: str) -> dict:
    """Use the existing root-owned FAORE dynamic resolver: no ad hoc aliases."""
    import importlib.util
    import sys
    root = Path("/opt/mad4b-company-transport/native-operator-v1")
    module = root / "native_operator_target.py"
    no_link(module)
    stat_info = module.stat()
    fail_if(stat_info.st_uid != 0 or stat.S_IMODE(stat_info.st_mode) & 0o022,
            "ORIGINAL_NATIVE_ADAPTER_NOT_TRUSTED")
    fail_if(not module.is_file(), "ORIGINAL_NATIVE_ADAPTER_MISSING")
    # The adapter validates the root-owned original target registry, the
    # Coolify service identity, exact WP site profile, and its database bind.
    previous = list(sys.path)
    try:
        sys.path.insert(0, str(root))
        spec = importlib.util.spec_from_file_location(
            "_mad4b_native_code_release_target", str(module)
        )
        fail_if(spec is None or spec.loader is None,
                "ORIGINAL_NATIVE_ADAPTER_LOAD_FAILED")
        adapter = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(adapter)
        return adapter.target(company, environment)
    finally:
        sys.path[:] = previous


def assert_runtime_binding(
    plan: dict, policy: dict, *,
    read_registry: Callable[[], dict] | None = None,
    read_original_target: Callable[[str, str], dict] = native_target_readback,
    read_mounts: Callable[[str], list] | None = None,
) -> None:
    """Re-verify original identity and Coolify runtime without granting writes."""
    if read_registry is None:
        file = Path(policy["runtime_registry"])
        no_link(file)
        info = file.stat()
        fail_if(info.st_uid != 0 or stat.S_IMODE(info.st_mode) & 0o077,
                "ORIGINAL_REGISTRY_PERMISSIONS_INVALID")
        registry = json.loads(safe_regular(file, max_size=100_000))
    else:
        registry = read_registry()
    fail_if(not isinstance(registry, dict) or
            registry.get("contract") !=
            "mad4b.company-native-target-runtime-bindings.v1",
            "ORIGINAL_REGISTRY_NOT_VALID")
    entry = registry.get("targets", {}).get(
        plan["company"] + ":" + plan["environment"]
    )
    fail_if(not isinstance(entry, dict) or
            entry.get("site_uuid") != plan["site_uuid"] or
            entry.get("canonical_origin") != plan["origin"],
            "ORIGINAL_TARGET_BINDING_DRIFT")
    try:
        observed = read_original_target(plan["company"], plan["environment"])
    except (RuntimeError, ValueError, KeyError, OSError,
            subprocess.TimeoutExpired) as exc:
        raise Denied("ORIGINAL_DYNAMIC_TARGET_NOT_VERIFIED") from exc
    fail_if(not isinstance(observed, dict) or
            observed.get("contract") !=
            "mad4b.faore.native-operator-dynamic-target.v1" or
            observed.get("company_id") != plan["company"] or
            observed.get("environment") != plan["environment"] or
            observed.get("site_uuid") != plan["site_uuid"] or
            observed.get("canonical_origin") != plan["origin"] or
            observed.get("read_only") is not True or
            observed.get("authorization_created") is not False or
            observed.get("native_execution_performed") is not False,
            "ORIGINAL_DYNAMIC_TARGET_IDENTITY_INVALID")
    fail_if(entry.get("coolify_service_uuid") not in
            (None, "", observed.get("coolify_service_uuid")),
            "ORIGINAL_COOLIFY_SERVICE_DRIFT")
    # The proposed plan must be regenerated after a valid container rotation:
    # an old plan can never be silently rebound to another container.
    fail_if(observed.get("target_container") != plan["container"],
            "DYNAMIC_CONTAINER_RELEASE_PLAN_DRIFT")
    if read_mounts is None:
        mounts = json.loads(run(["docker", "inspect", plan["container"],
                                 "--format", "{{json .Mounts}}"], timeout=20))
    else:
        mounts = read_mounts(plan["container"])
    matching = [row for row in mounts
                if row.get("Type") == "bind" and row.get("RW") is True
                and row.get("Destination") == "/var/www/html"]
    fail_if(len(matching) != 1 or
            str(Path(matching[0]["Source"]).resolve()) != plan["target_root"],
            "TARGET_CONTAINER_MOUNT_MISMATCH")


def preflight_candidate_php(plan: dict) -> None:
    """Lint exact immutable Git PHP bytes inside the bound PHP container.

    This runs *before any application write*. No temporary target file is
    created. WP bootstrap after apply is still mandatory, because lint does
    not prove include order, runtime dependencies or functional parity.
    """
    for row in plan["files"]:
        if not row["target"].endswith(".php"):
            continue
        data = git_bytes(Path(plan["git_root"]), plan["git_commit"], row["source"])
        fail_if(digest(data) != row["source_sha256"] or
                len(data) != row["source_bytes"],
                "CANDIDATE_SOURCE_DRIFT_BEFORE_LINT")
        result = subprocess.run(
            ["docker", "exec", "-i", plan["container"], "php", "-l"],
            input=data, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
            timeout=30, check=False,
        )
        fail_if(result.returncode != 0 or
                b"No syntax errors detected" not in result.stdout,
                "CANDIDATE_PHP_SYNTAX_NOT_PROVEN:" + row["target"])


def assert_target_preimage(root: Path, row: dict) -> None:
    """Recheck CAS immediately before each file write under the release lock.

    Original plan-level CAS alone cannot fence an independent writer between
    the first and second file of a multi-file release.
    """
    path = root / row["target"]
    no_link(path)
    fail_if(path.exists() and not path.is_file(), "JIT_TARGET_NOT_REGULAR")
    actual = digest_regular_stream(path, max_size=BACKUP_MAX_BYTES)[0] if path.is_file() else None
    fail_if(actual != row["expected_before_sha256"],
            "TARGET_JIT_PREIMAGE_DRIFT:" + row["target"])
    if row.get("expected_before_mode") is not None and path.is_file():
        metadata = path.stat()
        fail_if((stat.S_IMODE(metadata.st_mode), metadata.st_uid,
                 metadata.st_gid) !=
                (row["expected_before_mode"], row["expected_before_uid"],
                 row["expected_before_gid"]),
                "TARGET_JIT_METADATA_DRIFT:" + row["target"])


def php_lint(plan: dict) -> None:
    # Bound PHP syntax and WordPress bootstrap acceptance (no mutation).
    for row in plan["files"]:
        if row["target"].endswith(".php"):
            output = run(["docker", "exec", plan["container"], "php", "-l",
                          "/var/www/html/" + row["target"]], timeout=25)
            fail_if(b"No syntax errors detected" not in output, "PHP_LINT_NOT_PROVEN")
    output = run(["docker", "exec", "-u", "www-data", plan["container"],
                  "wp", "--path=/var/www/html", "--skip-themes", "eval",
                  "echo 'MAD4B_CODE_RELEASE_WP_BOOT_OK';"], timeout=50)
    fail_if(b"MAD4B_CODE_RELEASE_WP_BOOT_OK" not in output,
            "WORDPRESS_BOOT_NOT_PROVEN")
    if "copy_coverage_readiness" in plan.get("acceptance_checks", []):
        # Static read-only runtime acceptance, never supplied from a request.
        # An incomplete source fails release QA and triggers atomic rollback.
        code = (
            'if(!function_exists("mad4b_copy_coverage_readiness_advisories")'
            '||!has_filter("mad4b/content_readiness/external_issues",'
            '"mad4b_copy_coverage_readiness_advisories")'
            '||!class_exists("MAD4B_SCP_Content_Readiness_Alerts"))exit(2);'
            '$r=MAD4B_SCP_Content_Readiness_Alerts::discover();'
            'if(!is_array($r)||($r["contract"]??"")!=='
            '"mad4b.content-readiness.discovery.v1"'
            '||!is_array($r["issues"]??null))exit(3);'
            # The two-argument Content Readiness hook is shared by Gallery,
            # Pricing, Localization, Media Origin and Style Parity. Use an
            # Elementor-only policy to avoid duplicate full-tour scans here.
            '$advisories=apply_filters("mad4b/content_readiness/external_issues",'
            '[],["post_types"=>["elementor_library"]]);'
            'if(!is_array($advisories))exit(4);'
            'foreach($advisories as $a){'
            'if(($a["source"]??"")!=="mad4b-elementor-copy-coverage")continue;'
            'if(($a["post_type"]??"")!=="elementor_library"'
            '||!preg_match("/^elm_copy_(?:hero_static_locale|catalog_fallback_en|same_as_source|filter_week_typo)_(?:en|es|fr|de|it|ar)_[a-f0-9]{12}$/D",'
            '(string)($a["code"]??"")))exit(5);'
            '}'
            'echo "MAD4B_CODE_RELEASE_COPY_READINESS_PASS";'
        )
        outcome = run(["docker", "exec", "-u", "www-data",
                       plan["container"], "wp", "--path=/var/www/html",
                       "--skip-themes", "eval", code], timeout=60)
        fail_if(b"MAD4B_CODE_RELEASE_COPY_READINESS_PASS" not in outcome,
                "COPY_COVERAGE_RUNTIME_ACCEPTANCE_NOT_PROVEN")


def _verify_receipt_directory_owner(policy: dict, receipt_dir: Path,
                                    *, required_uid: int) -> None:
    """One invariant for both real root admission and hermetic CI fixtures."""
    bound = policy.get("receipt_dir")
    fail_if(not isinstance(bound, str) or not bound.startswith("/"),
            "RECEIPT_ROOT_NOT_CONFIGURED")
    exact = Path(bound)
    no_link(exact)
    no_link(receipt_dir)
    fail_if(receipt_dir.resolve() != exact.resolve(),
            "RECEIPT_DIRECTORY_NOT_PINNED")
    fail_if(not receipt_dir.is_dir() or
            receipt_dir.stat().st_uid != required_uid or
            stat.S_IMODE(receipt_dir.stat().st_mode) & 0o077,
            "RECEIPTS_MUST_BE_ROOT_PRIVATE")


def assert_pinned_receipt_directory(policy: dict, receipt_dir: Path) -> None:
    """Live executor always requires the original root-owned private ledger."""
    _verify_receipt_directory_owner(policy, receipt_dir, required_uid=0)


def backup_path(receipt_dir: Path, plan: dict) -> Path:
    return receipt_dir / (plan["plan_sha256"] + ".backup.json")


# Fail before allocating backup payloads or modifying targets. This keeps the
# existing 100 MB recovery reader contract intact until a streaming format lands.
BACKUP_MAX_BYTES = 100_000_000


def preflight_backup_capacity(plan: dict, receipt_dir: Path) -> int:
    root = Path(plan["target_root"])
    estimate = 256
    for row in plan["files"]:
        target = root / row["target"]
        no_link(target)
        try:
            metadata = target.lstat()
        except FileNotFoundError:
            size = 0
        else:
            fail_if(not stat.S_ISREG(metadata.st_mode),
                    "BACKUP_TARGET_NOT_REGULAR")
            size = metadata.st_size
        # Base64 expands to 4 * ceil(size / 3), plus conservative JSON metadata.
        estimate += 4 * ((size + 2) // 3) + 1024 + len(row["target"].encode())
        fail_if(estimate > BACKUP_MAX_BYTES, "BACKUP_CAPACITY_EXCEEDED")
    from shutil import disk_usage
    free = disk_usage(receipt_dir).free
    fail_if(free < estimate * 2, "BACKUP_DISK_SPACE_INSUFFICIENT")
    return estimate


def iter_regular_base64_chunks(path: Path, *, expected_sha256: str,
                               max_size: int) -> Iterable[bytes]:
    """Encode a pinned regular preimage in 3-byte-aligned bounded chunks."""
    no_link(path)
    try:
        fd = os.open(path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    except (OSError, ValueError) as exc:
        raise Denied("MISSING_REGULAR_FILE") from exc
    try:
        metadata = os.fstat(fd)
        fail_if(not stat.S_ISREG(metadata.st_mode), "MISSING_REGULAR_FILE")
        fail_if(metadata.st_size > max_size, "BACKUP_CAPACITY_EXCEEDED")
        total = 0
        hasher = hashlib.sha256()
        pending = b""
        with os.fdopen(fd, "rb", closefd=False) as source:
            while True:
                chunk = source.read(786_432)
                if not chunk:
                    break
                total += len(chunk)
                fail_if(total > max_size, "BACKUP_CAPACITY_EXCEEDED")
                hasher.update(chunk)
                aligned = pending + chunk
                complete = len(aligned) - len(aligned) % 3
                if complete:
                    yield base64.b64encode(aligned[:complete])
                pending = aligned[complete:]
        if pending:
            yield base64.b64encode(pending)
        final_meta = os.fstat(fd)
        try:
            current = path.lstat()
        except FileNotFoundError as exc:
            raise Denied("PREPARE_PREIMAGE_CHANGED") from exc
        fail_if(total != metadata.st_size or
                (current.st_dev, current.st_ino, current.st_mode,
                 current.st_uid, current.st_gid) !=
                (metadata.st_dev, metadata.st_ino, metadata.st_mode,
                 metadata.st_uid, metadata.st_gid) or
                (final_meta.st_dev, final_meta.st_ino, final_meta.st_size,
                 final_meta.st_mtime_ns, final_meta.st_ctime_ns,
                 final_meta.st_mode, final_meta.st_uid, final_meta.st_gid) !=
                (metadata.st_dev, metadata.st_ino, metadata.st_size,
                 metadata.st_mtime_ns, metadata.st_ctime_ns,
                 metadata.st_mode, metadata.st_uid, metadata.st_gid) or
                hasher.hexdigest() != expected_sha256,
                "PREPARE_PREIMAGE_CHANGED")
    finally:
        os.close(fd)


def assert_private_backup_file(path: Path) -> None:
    """Existing recovery evidence must never be readable by other users."""
    no_link(path)
    try:
        metadata = path.lstat()
    except FileNotFoundError as exc:
        raise Denied("BACKUP_READ_CONCURRENT_DRIFT") from exc
    fail_if(not stat.S_ISREG(metadata.st_mode) or
            metadata.st_uid != os.geteuid() or
            stat.S_IMODE(metadata.st_mode) & 0o077,
            "BACKUP_FILE_NOT_PRIVATE")


def prepare_backup(plan: dict, policy: dict, receipt_dir: Path,
                   *, runtime_check: Callable[[dict, dict], None] = assert_runtime_binding) -> dict:
    """Private durable recovery evidence, before any target changes."""
    assert_pinned_receipt_directory(policy, receipt_dir)
    confirm_plan(plan, policy, expect_preimage=True)
    runtime_check(plan, policy)
    estimated_backup_bytes = preflight_backup_capacity(plan, receipt_dir)
    from shutil import disk_usage
    fail_if(disk_usage(receipt_dir).free < max(estimated_backup_bytes * 2, 1),
            "BACKUP_DISK_SPACE_INSUFFICIENT")
    root = Path(plan["target_root"])
    path = backup_path(receipt_dir, plan)
    # Keep the canonical v1 JSON wire format without materializing source bytes,
    # encoded payloads, or the complete backup document in memory.
    def backup_chunks() -> Iterable[bytes]:
        yield b'{"contract":"mad4b.company-code-release.backup.v1","files":['
        for index, row in enumerate(plan["files"]):
            if index:
                yield b','
            target = root / row["target"]
            no_link(target)
            present = target.is_file()
            yield b'{"bytes_b64":'
            if present:
                yield b'"'
                yield from iter_regular_base64_chunks(
                    target, expected_sha256=row["expected_before_sha256"],
                    max_size=BACKUP_MAX_BYTES)
                yield b'"'
            else:
                fail_if(row["expected_before_sha256"] is not None,
                        "PREPARE_PREIMAGE_CHANGED")
                yield b'null'
            metadata = target.stat() if present else None
            mode = stat.S_IMODE(metadata.st_mode) if metadata is not None else None
            fail_if(mode != row["expected_before_mode"],
                    "PREPARE_PREIMAGE_CHANGED")
            if metadata is not None and row.get("expected_before_uid") is not None:
                fail_if((metadata.st_uid, metadata.st_gid) !=
                        (row["expected_before_uid"], row["expected_before_gid"]),
                        "PREPARE_PREIMAGE_CHANGED")
            yield b',"mode":' + canonical(mode)
            yield b',"sha256":' + canonical(row["expected_before_sha256"])
            yield b',"target":' + canonical(row["target"]) + b'}'
        yield b'],"plan_sha256":' + canonical(plan["plan_sha256"]) + b'}\n'

    backup_hasher = hashlib.sha256()
    backup_size = 0
    def checked_chunks() -> Iterable[bytes]:
        nonlocal backup_size
        for chunk in backup_chunks():
            backup_size += len(chunk)
            fail_if(backup_size > BACKUP_MAX_BYTES,
                    "BACKUP_CAPACITY_EXCEEDED")
            backup_hasher.update(chunk)
            yield chunk

    if path.exists():
        # Validate the would-be backup even when a prior durable copy exists.
        for _ in checked_chunks():
            pass
        assert_private_backup_file(path)
        stored_sha, stored_size = digest_regular_stream(
            path, max_size=BACKUP_MAX_BYTES)
        fail_if(stored_size != backup_size or
                stored_sha != backup_hasher.hexdigest(),
                "PREPARED_BACKUP_MISMATCH")
    else:
        try:
            atomic_write(path, checked_chunks(), 0o600, exclusive_create=True)
        except Denied as exc:
            if str(exc) != "ATOMIC_TARGET_ALREADY_EXISTS":
                raise
            # A competing publisher may have won the atomic link race.
            # Admit only byte-identical, bounded evidence; never overwrite it.
            assert_private_backup_file(path)
            stored_sha, stored_size = digest_regular_stream(
                path, max_size=BACKUP_MAX_BYTES)
            fail_if(stored_size != backup_size or
                    stored_sha != backup_hasher.hexdigest(),
                    "PREPARED_BACKUP_MISMATCH")
    return {"contract": RECEIPT_CONTRACT, "state": "PREPARED",
            "plan_sha256": plan["plan_sha256"],
            "backup_sha256": backup_hasher.hexdigest(),
            "files": len(plan["files"]), "target_mutated": False}


def iter_backup_base64_chunks(encoded: str, *,
                              expected_sha256: str | None = None) -> Iterable[bytes]:
    """Yield bounded decoded v1 backup chunks, verifying before atomic replace."""
    fail_if(not isinstance(encoded, str) or len(encoded) % 4,
            "BACKUP_ENCODING_INVALID")
    fail_if(len(encoded) > 4 * ((BACKUP_MAX_BYTES + 2) // 3),
            "BACKUP_CAPACITY_EXCEEDED")
    decoded_total = 0
    hasher = hashlib.sha256()
    for offset in range(0, len(encoded), 1_048_576):
        try:
            chunk = base64.b64decode(encoded[offset:offset + 1_048_576],
                                     validate=True)
            decoded_total += len(chunk)
            fail_if(decoded_total > BACKUP_MAX_BYTES,
                    "BACKUP_CAPACITY_EXCEEDED")
            hasher.update(chunk)
            yield chunk
        except (ValueError, TypeError, base64.binascii.Error) as exc:
            raise Denied("BACKUP_ENCODING_INVALID") from exc
    if expected_sha256 is not None:
        fail_if(hasher.hexdigest() != expected_sha256,
                "BACKUP_DIGEST_INVALID")


def digest_backup_base64_stream(encoded: str, *, max_size: int) -> str:
    """Validate and hash a v1 backup payload without decoding it all at once."""
    fail_if(not isinstance(encoded, str), "BACKUP_ENCODING_INVALID")
    # Reject impossible encoded lengths before allocating decoded chunks.
    fail_if(len(encoded) % 4 != 0, "BACKUP_ENCODING_INVALID")
    fail_if(len(encoded) > 4 * ((max_size + 2) // 3),
            "BACKUP_CAPACITY_EXCEEDED")
    hasher = hashlib.sha256()
    total = 0
    # Four-character alignment ensures each chunk can be decoded separately.
    for offset in range(0, len(encoded), 1_048_576):
        try:
            decoded = base64.b64decode(encoded[offset:offset + 1_048_576],
                                       validate=True)
        except (ValueError, TypeError, base64.binascii.Error) as exc:
            raise Denied("BACKUP_ENCODING_INVALID") from exc
        total += len(decoded)
        fail_if(total > max_size, "BACKUP_CAPACITY_EXCEEDED")
        hasher.update(decoded)
    return hasher.hexdigest()


def read_stable_backup_json(path: Path) -> bytearray:
    """Read bounded v1 JSON, refusing concurrent inode modification."""
    no_link(path)
    try:
        fd = os.open(path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    except (OSError, ValueError) as exc:
        raise Denied("MISSING_REGULAR_FILE") from exc
    try:
        before = os.fstat(fd)
        fail_if(not stat.S_ISREG(before.st_mode), "MISSING_REGULAR_FILE")
        fail_if(before.st_uid != os.geteuid() or
                stat.S_IMODE(before.st_mode) & 0o077,
                "BACKUP_FILE_NOT_PRIVATE")
        fail_if(before.st_size > BACKUP_MAX_BYTES, "FILE_SIZE_LIMIT")
        contents = bytearray()
        with os.fdopen(fd, "rb", closefd=False) as source:
            while True:
                chunk = source.read(min(1_048_576, BACKUP_MAX_BYTES - len(contents) + 1))
                if not chunk:
                    break
                fail_if(len(contents) + len(chunk) > BACKUP_MAX_BYTES,
                        "FILE_SIZE_LIMIT")
                contents.extend(chunk)
        after = os.fstat(fd)
        try:
            current = path.lstat()
        except FileNotFoundError as exc:
            raise Denied("BACKUP_READ_CONCURRENT_DRIFT") from exc
        fail_if(len(contents) != before.st_size or
                (before.st_dev, before.st_ino, before.st_size,
                 before.st_mtime_ns, before.st_ctime_ns,
                 before.st_mode, before.st_uid, before.st_gid) !=
                (after.st_dev, after.st_ino, after.st_size,
                 after.st_mtime_ns, after.st_ctime_ns,
                 after.st_mode, after.st_uid, after.st_gid) or
                (current.st_dev, current.st_ino, current.st_size,
                 current.st_mtime_ns, current.st_ctime_ns,
                 current.st_mode, current.st_uid, current.st_gid) !=
                (before.st_dev, before.st_ino, before.st_size,
                 before.st_mtime_ns, before.st_ctime_ns,
                 before.st_mode, before.st_uid, before.st_gid),
                "BACKUP_READ_CONCURRENT_DRIFT")
        return contents
    finally:
        os.close(fd)


def load_backup(plan: dict, receipt_dir: Path) -> dict:
    path = backup_path(receipt_dir, plan)
    contents = read_stable_backup_json(path)
    def reject_duplicate_json_keys(pairs: list[tuple[str, Any]]) -> dict:
        result = {}
        for key, value in pairs:
            fail_if(key in result, "BACKUP_JSON_DUPLICATE_KEY")
            result[key] = value
        return result

    def reject_nonfinite_json_number(value: str) -> None:
        raise Denied("BACKUP_JSON_NONFINITE_NUMBER")

    try:
        backup = json.loads(contents,
                            object_pairs_hook=reject_duplicate_json_keys,
                            parse_constant=reject_nonfinite_json_number)
    except (ValueError, UnicodeDecodeError, RecursionError) as exc:
        raise Denied("BACKUP_JSON_INVALID") from exc
    fail_if(not isinstance(backup, dict), "BACKUP_JSON_INVALID")
    fail_if(backup.get("contract") != "mad4b.company-code-release.backup.v1" or
            backup.get("plan_sha256") != plan["plan_sha256"],
            "BACKUP_PLAN_MISMATCH")
    entries = backup.get("files")
    fail_if(not isinstance(entries, list) or
            any(not isinstance(item, dict) or
                not isinstance(item.get("target"), str) for item in entries),
            "BACKUP_FILE_SET_MISMATCH")
    found = {item["target"]: item for item in entries}
    fail_if(len(found) != len(entries) or
            len(found) != len(plan["files"]) or
            set(found) != {x["target"] for x in plan["files"]},
            "BACKUP_FILE_SET_MISMATCH")
    for row in plan["files"]:
        b = found[row["target"]]
        fail_if(b.get("sha256") != row["expected_before_sha256"] or
                (b.get("bytes_b64") is None) !=
                (row["expected_before_sha256"] is None),
                "BACKUP_DIGEST_INVALID")
        fail_if((b.get("mode") is None) != (b.get("bytes_b64") is None) or
                (b.get("mode") is not None and
                 (not isinstance(b["mode"], int) or
                  isinstance(b["mode"], bool) or
                  not 0 <= b["mode"] <= 0o7777)),
                "BACKUP_MODE_INVALID")
        # The signed plan pins the preimage mode as well as its bytes.
        # A backup with a different valid mode must not silently restore it.
        fail_if(b.get("mode") != row.get("expected_before_mode"),
                "BACKUP_MODE_DRIFT")
        observed = (digest_backup_base64_stream(b["bytes_b64"],
                                                max_size=BACKUP_MAX_BYTES)
                    if b["bytes_b64"] is not None else None)
        fail_if(observed != row["expected_before_sha256"],
                "BACKUP_DIGEST_INVALID")
    return backup


def restore_backup(plan: dict, backup: dict, *, workspace: Path,
                   transaction_nonce: str) -> None:
    root = Path(plan["target_root"])
    records = {entry["target"]: entry for entry in backup["files"]}
    for row in plan["files"]:
        path = root / row["target"]
        no_link(path)
        actual = digest_regular_stream(path, max_size=BACKUP_MAX_BYTES)[0] if path.is_file() else None
        fail_if(actual not in (row["source_sha256"],
                               row["expected_before_sha256"]),
                "ROLLBACK_CONCURRENT_DRIFT:" + row["target"])
    for row in reversed(plan["files"]):
        backup_item = records[row["target"]]
        path = root / row["target"]
        no_link(path)
        current = digest_regular_stream(path, max_size=BACKUP_MAX_BYTES)[0] if path.is_file() else None
        fail_if(current not in (row["source_sha256"],
                                row["expected_before_sha256"]),
                "ROLLBACK_JIT_CONCURRENT_DRIFT:" + row["target"])
        if path.is_file():
            current_meta = path.stat()
            expected_mode = (row["expected_before_mode"]
                             if row["expected_before_mode"] is not None
                             else row["source_mode"])
            fail_if(stat.S_IMODE(current_meta.st_mode) != expected_mode,
                    "ROLLBACK_JIT_MODE_DRIFT:" + row["target"])
            if row["expected_before_uid"] is not None:
                fail_if((current_meta.st_uid, current_meta.st_gid) !=
                        (row["expected_before_uid"], row["expected_before_gid"]),
                        "ROLLBACK_JIT_OWNER_DRIFT:" + row["target"])
        encoded = backup_item["bytes_b64"]
        if encoded is None:
            if path.is_file():
                path.unlink()
                fsync_parent_directory(path)
        else:
            atomic_write(path, iter_backup_base64_chunks(
                encoded, expected_sha256=row["expected_before_sha256"]),
                         backup_item["mode"], workspace=workspace,
                         transaction_nonce=transaction_nonce)

# Journals can contain every target path of a large signed release.
# Keep a bounded read independent of the small registry metadata limit.
RELEASE_JOURNAL_MAX_BYTES = 2_000_000


def preflight_release_journal_capacity(plan: dict, nonce: str) -> None:
    """Size a complete prospective intent before preparing recovery evidence.

    A fixed overhead estimate can reject a valid release or underestimate a
    long identity. Use the same canonical encoder as the durable writer.
    """
    intent = {
        "contract": "mad4b.company-code-release.intent.v1",
        "state": "APPLY_STARTED", "plan_sha256": plan["plan_sha256"],
        "company": plan["company"], "environment": plan["environment"],
        "site_uuid": plan["site_uuid"], "nonce": nonce,
        "backup_sha256": "f" * 64,
        "files": [row["target"] for row in plan["files"]],
        "at": "9999-12-31T23:59:59.999999+00:00",
    }
    fail_if(len(canonical(intent)) + 1 > RELEASE_JOURNAL_MAX_BYTES,
            "RELEASE_JOURNAL_CAPACITY_EXCEEDED")


def persist_release_intent(path: Path, intent: dict) -> None:
    """Never persist a journal that the recovery scanner cannot read."""
    blob = canonical(intent) + b"\n"
    fail_if(len(blob) > RELEASE_JOURNAL_MAX_BYTES,
            "RELEASE_JOURNAL_CAPACITY_EXCEEDED")
    atomic_write(path, blob, 0o600)


def apply_intent_path(receipt_dir: Path, nonce: str) -> Path:
    fail_if(not NONCE.fullmatch(nonce), "INVALID_APPLY_NONCE")
    return receipt_dir / (nonce + ".intent.json")


def open_apply_intents(plan: dict, receipt_dir: Path) -> list[dict]:
    """Read a root-private transaction journal without quadratic receipt scans.

    A terminal failure marked ROLLBACK_UNVERIFIED remains unresolved until a
    separately signed rollback succeeds. Existing successful/recovered
    receipts are never recycled as authorization for a new apply.
    """
    possible: list[dict] = []
    for path in sorted(receipt_dir.glob("*.intent.json")):
        try:
            item = json.loads(safe_regular(path, max_size=RELEASE_JOURNAL_MAX_BYTES))
        except (TypeError, ValueError) as exc:
            raise Denied("CORRUPT_APPLY_INTENT") from exc
        if item.get("plan_sha256") != plan["plan_sha256"]:
            continue
        fail_if(item.get("contract") != "mad4b.company-code-release.intent.v1" or
                item.get("state") != "APPLY_STARTED" or
                item.get("company") != plan["company"] or
                item.get("site_uuid") != plan["site_uuid"] or
                item.get("environment") != plan["environment"] or
                item.get("files") != [row["target"] for row in plan["files"]] or
                not isinstance(item.get("nonce"), str) or
                path != apply_intent_path(receipt_dir, item["nonce"]),
                "APPLY_INTENT_IDENTITY_DRIFT")
        terminal = receipt_dir / (item["nonce"] + ".json")
        if terminal.exists():
            status = json.loads(safe_regular(terminal, max_size=RELEASE_JOURNAL_MAX_BYTES))
            fail_if(status.get("contract") != RECEIPT_CONTRACT or
                    status.get("plan_sha256") != plan["plan_sha256"] or
                    status.get("nonce") != item["nonce"],
                    "APPLY_TERMINAL_RECEIPT_DRIFT")
            if status.get("state") != "ROLLBACK_UNVERIFIED":
                continue
        possible.append(item)
    if not possible:
        return []
    # One pass over receipts for all open intents, rather than one complete
    # directory scan per intent. No source code/secret material is logged.
    recovered = set()
    for receipt_file in receipt_dir.glob("*.json"):
        if receipt_file.name.endswith((".backup.json", ".intent.json")):
            continue
        report = json.loads(safe_regular(receipt_file, max_size=RELEASE_JOURNAL_MAX_BYTES))
        if (report.get("contract") == RECEIPT_CONTRACT and
                report.get("state") == "RECOVERY_ROLLBACK_VERIFIED" and
                report.get("plan_sha256") == plan["plan_sha256"]):
            recovered.add(report.get("recovered_apply_nonce"))
    return [item for item in possible if item["nonce"] not in recovered]


def rollback_intent_path(receipt_dir: Path, nonce: str) -> Path:
    fail_if(not NONCE.fullmatch(nonce), "INVALID_ROLLBACK_NONCE")
    return receipt_dir / (nonce + ".rollback-intent.json")


def open_rollback_intents(plan: dict, receipt_dir: Path) -> list[dict]:
    """Bound, root-private recovery evidence for interrupted signed rollback."""
    possible=[]
    for path in sorted(receipt_dir.glob("*.rollback-intent.json")):
        try:
            item=json.loads(safe_regular(path,max_size=RELEASE_JOURNAL_MAX_BYTES))
        except (TypeError,ValueError) as exc:
            raise Denied("CORRUPT_ROLLBACK_INTENT") from exc
        if item.get("plan_sha256") != plan["plan_sha256"]:
            continue
        fail_if(item.get("contract") != "mad4b.company-code-release.rollback-intent.v1" or
                item.get("state") != "ROLLBACK_STARTED" or
                item.get("company") != plan["company"] or
                item.get("site_uuid") != plan["site_uuid"] or
                item.get("environment") != plan["environment"] or
                item.get("files") != [row["target"] for row in plan["files"]] or
                not isinstance(item.get("nonce"),str) or
                path != rollback_intent_path(receipt_dir,item["nonce"]),
                "ROLLBACK_INTENT_IDENTITY_DRIFT")
        terminal=receipt_dir/(item["nonce"]+".json")
        if terminal.exists():
            record=json.loads(safe_regular(terminal,max_size=RELEASE_JOURNAL_MAX_BYTES))
            fail_if(record.get("contract")!=RECEIPT_CONTRACT or
                    record.get("nonce")!=item["nonce"] or
                    record.get("plan_sha256")!=plan["plan_sha256"],
                    "ROLLBACK_TERMINAL_RECEIPT_DRIFT")
            if record.get("state") in ("ROLLBACK_VERIFIED",
                                       "RECOVERY_ROLLBACK_VERIFIED"):
                continue
        possible.append(item)
    if not possible:
        return []
    completed=set()
    for receipt_file in receipt_dir.glob("*.json"):
        if receipt_file.name.endswith((".backup.json", ".intent.json")):
            continue
        record=json.loads(safe_regular(receipt_file,max_size=RELEASE_JOURNAL_MAX_BYTES))
        if (record.get("contract")==RECEIPT_CONTRACT and
                record.get("plan_sha256")==plan["plan_sha256"] and
                record.get("state") in ("ROLLBACK_VERIFIED",
                                        "RECOVERY_ROLLBACK_VERIFIED")):
            for nonce in record.get("recovered_rollback_nonces",[]):
                completed.add(nonce)
    open_entries=[item for item in possible if item["nonce"] not in completed]
    fail_if(len(open_entries)>64,"EXCESS_OPEN_ROLLBACK_INTENTS")
    return open_entries


def overlapping_unresolved_transactions(plan: dict, receipt_dir: Path) -> list[dict]:
    """Stop a new release from overwriting an older interrupted release.

    Unfinished Apply and Rollback journals are indexed across *all* plan
    hashes for the same registered company/site; comparing only the current
    plan allows a different signed plan to replace partially written code.
    Unrelated tenants and genuinely disjoint file sets remain independent.
    This read-only journal guard runs under the original receipt-root flock.
    """
    selected = {row["target"] for row in plan["files"]}
    receipts: dict[tuple[str, str], dict] = {}
    for path in receipt_dir.glob("*.json"):
        if path.name.endswith((".backup.json", ".intent.json",
                                ".rollback-intent.json")):
            continue
        record = json.loads(safe_regular(path, max_size=RELEASE_JOURNAL_MAX_BYTES))
        nonce = record.get("nonce")
        plan_sha = record.get("plan_sha256")
        fail_if(record.get("contract") != RECEIPT_CONTRACT or
                not isinstance(nonce, str) or not NONCE.fullmatch(nonce) or
                not isinstance(plan_sha, str) or not HEX_SHA.fullmatch(plan_sha) or
                path.name != nonce + ".json",
                "RELEASE_JOURNAL_TERMINAL_IDENTITY_INVALID")
        receipts[(plan_sha, nonce)] = record
    completed_apply: set[tuple[str, str]] = set()
    completed_rollback: set[tuple[str, str]] = set()
    for (plan_sha, _), record in receipts.items():
        if record.get("state") == "RECOVERY_ROLLBACK_VERIFIED":
            nonce = record.get("recovered_apply_nonce")
            if isinstance(nonce, str):
                completed_apply.add((plan_sha, nonce))
        if record.get("state") in ("ROLLBACK_VERIFIED",
                                    "RECOVERY_ROLLBACK_VERIFIED"):
            for nonce in record.get("recovered_rollback_nonces", []):
                if isinstance(nonce, str):
                    completed_rollback.add((plan_sha, nonce))
    conflicts = []
    for kind, suffix, contract, start_state in (
        ("apply", ".intent.json", "mad4b.company-code-release.intent.v1", "APPLY_STARTED"),
        ("rollback", ".rollback-intent.json",
         "mad4b.company-code-release.rollback-intent.v1", "ROLLBACK_STARTED"),
    ):
        for path in sorted(receipt_dir.glob("*" + suffix)):
            try:
                item = json.loads(safe_regular(path, max_size=RELEASE_JOURNAL_MAX_BYTES))
            except (TypeError, ValueError) as exc:
                raise Denied("RELEASE_JOURNAL_INTENT_CORRUPT") from exc
            nonce = item.get("nonce")
            sha = item.get("plan_sha256")
            files = item.get("files")
            fail_if(item.get("contract") != contract or
                    item.get("state") != start_state or
                    not isinstance(nonce, str) or not NONCE.fullmatch(nonce) or
                    not isinstance(sha, str) or not HEX_SHA.fullmatch(sha) or
                    path.name != nonce + suffix or
                    not isinstance(files, list) or
                    not files or
                    any(not isinstance(f, str) for f in files) or
                    len(files) != len(set(files)) or
                    any(exact_relative(f) != f for f in files),
                    "RELEASE_JOURNAL_INTENT_INVALID")
            key = (sha, nonce)
            terminal = receipts.get(key)
            if terminal is not None:
                fail_if(terminal.get("company") != item.get("company") or
                        terminal.get("environment") != item.get("environment") or
                        terminal.get("site_uuid") != item.get("site_uuid"),
                        "RELEASE_JOURNAL_TERMINAL_SCOPE_DRIFT")
                if kind == "apply" and terminal.get("state") != "ROLLBACK_UNVERIFIED":
                    continue
                if kind == "rollback" and terminal.get("state") in (
                        "ROLLBACK_VERIFIED", "RECOVERY_ROLLBACK_VERIFIED"):
                    continue
            if kind == "apply" and key in completed_apply:
                continue
            if kind == "rollback" and key in completed_rollback:
                continue
            # The native site UUID is the enrolled runtime identity.
            # Company/environment labels may be aliases for the same site;
            # never let an alias override a pending overlapping transaction.
            same_site = item.get("site_uuid") == plan["site_uuid"]
            shared = sorted(selected.intersection(files)) if same_site else []
            if shared:
                conflicts.append({"operation": kind, "plan_sha256": sha,
                                  "overlap": shared})
    return conflicts


def direct_host_wp_boot_observation(plan: dict, policy: dict) -> dict:
    """Read-only native WP bootstrap observation; never an independent 313 proof."""
    checks = plan.get("acceptance_checks", [])
    fail_if(not isinstance(checks, list) or checks != ["wp_boot"],
            "DIRECT_WP_BOOT_EXACT_CHECK_REQUIRED")
    binding = target_binding(policy, plan["company"], plan["environment"])
    fail_if(binding["site_uuid"] != plan["site_uuid"] or
            binding["root"] != plan["target_root"],
            "DIRECT_WP_BOOT_TARGET_BINDING_MISMATCH")
    # The PHP expression is fixed first-party code; no plan-provided code is run.
    php = ("echo 'MAD4B_BOOT_OBSERVATION:'.wp_json_encode(array("
           "'home'=>(string)get_option('home'),"
           "'loaded'=>did_action('wp_loaded')));")
    output = run(["docker", "exec", "-u", "www-data", binding["container"],
                  "wp", "--path=/var/www/html", "--skip-themes", "eval", php],
                 timeout=60)
    prefix = b"MAD4B_BOOT_OBSERVATION:"
    rows = [line[len(prefix):] for line in output.splitlines()
            if line.startswith(prefix)]
    fail_if(len(rows) != 1, "DIRECT_WP_BOOT_OBSERVATION_MISSING")
    try:
        observed = json.loads(rows[0])
    except (ValueError, TypeError) as exc:
        raise Denied("DIRECT_WP_BOOT_OBSERVATION_INVALID") from exc
    fail_if(not isinstance(observed, dict) or
            observed.get("home", "").rstrip("/") != binding["origin"].rstrip("/") or
            type(observed.get("loaded")) is not int or observed["loaded"] < 1,
            "DIRECT_WP_BOOT_OBSERVATION_MISMATCH")
    return {"contract": "mad4b.company-code-release.direct-boot-observation.v1",
            "state": "OBSERVED", "observation_only": True,
            "independent_verification": False,
            "original_313_receipt": False,
            "evidence_sha256": digest(canonical(observed))}


@contextmanager
def exclusive_release_lock(receipt_dir: Path, *, busy_reason: str = "RELEASE_LOCK_BUSY"):
    """Use the same verified inode for every release admission and mutation."""
    lock = receipt_dir / ".company-code-release.lock"
    no_link(lock)
    try:
        fd = os.open(lock, os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW | os.O_CLOEXEC,
                     0o600)
    except OSError as exc:
        raise Denied("RELEASE_LOCK_OPEN_DENIED") from exc
    try:
        opened = os.fstat(fd)
        fail_if(not stat.S_ISREG(opened.st_mode) or opened.st_nlink != 1 or
                opened.st_uid != os.geteuid() or
                stat.S_IMODE(opened.st_mode) & 0o022,
                "RELEASE_LOCK_UNTRUSTED")
        try:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError as exc:
            raise Denied(busy_reason) from exc
        try:
            current = lock.lstat()
        except OSError as exc:
            raise Denied("RELEASE_LOCK_INODE_CHANGED") from exc
        fail_if((current.st_dev, current.st_ino) !=
                (opened.st_dev, opened.st_ino), "RELEASE_LOCK_INODE_CHANGED")
        yield
    finally:
        os.close(fd)


def direct_host_release_preflight(plan: dict, policy: dict, receipt_dir: Path,
                                  *, runtime_check: Callable[[dict, dict], None] = assert_runtime_binding,
                                  preflight_code: Callable[[dict], None] = preflight_candidate_php,
                                  producer_check: Callable = capability_checks.verify_producer_enrollment) -> dict:
    """Host-side read-only admission, never an Apply grant or 313 receipt.

    An explicit direct executor must still establish operator authority,
    lock ownership, independent evidence and the original rollback contract.
    """
    fail_if(os.geteuid() != 0, "DIRECT_HOST_ROOT_REQUIRED")
    assert_pinned_receipt_directory(policy, receipt_dir)
    # Share the exact transaction lock used by Apply and Rollback. Without it,
    # a preflight can report a clean plan during another writer's mutation.
    with exclusive_release_lock(receipt_dir, busy_reason="DIRECT_PREFLIGHT_RELEASE_LOCK_BUSY"):
        confirm_plan(plan, policy, expect_preimage=True)
        runtime_check(plan, policy)
        # Mirror Apply's backup feasibility checks before advertising readiness.
        # No backup bytes are written by this read-only preflight.
        backup_estimated_bytes = preflight_backup_capacity(plan, receipt_dir)
        # Apply uses atomic same-device renames from this private workspace.
        # Reject incompatible mount layouts before promising preflight readiness.
        transaction_workspace(plan, receipt_dir)
        # Validate immutable candidate PHP in the tenant's PHP runtime before
        # reporting preflight success, exactly as the Apply path does.
        preflight_code(plan)
        # A registered provider is not proof of signed acceptance. Check its
        # first-party enrollment before reporting readiness when required.
        if plan.get("capability_acceptance", {}).get("checks"):
            producer_check(plan, policy)
        fail_if(bool(open_apply_intents(plan, receipt_dir)), "UNRESOLVED_APPLY_INTENT")
        fail_if(bool(open_rollback_intents(plan, receipt_dir)), "UNRESOLVED_ROLLBACK_INTENT")
        fail_if(bool(overlapping_unresolved_transactions(plan, receipt_dir)),
                "OVERLAPPING_UNRESOLVED_RELEASE_TRANSACTION")
    return {"contract": "mad4b.company-code-release.direct-host-preflight.v1",
            "state": "PRECHECK_PASS", "plan_sha256": plan["plan_sha256"],
            "operation_authorized": False, "production_mutated": False,
            "backup_estimated_bytes": backup_estimated_bytes,
            "independent_acceptance_required": bool(
                plan.get("capability_acceptance", {}).get("checks")),
            "execution_blockers": (["DIRECT_HOST_EXPLICIT_REQUEST_NOT_PROVIDED"] +
                (["INDEPENDENT_CAPABILITY_ACCEPTANCE_NOT_VERIFIED"]
                 if plan.get("capability_acceptance", {}).get("checks") else [])),
            "independent_acceptance_verified": False}



def verify_direct_host_authority(plan: dict, policy: dict, action: str) -> dict:
    """Check explicit root-policy direct authority; never impersonate a Broker grant.

    This is only an admission primitive. No target write is permitted until
    a separate direct executor preserves the complete journal/rollback flow.
    """
    fail_if(os.geteuid() != 0, "DIRECT_HOST_ROOT_REQUIRED")
    fail_if(action not in ("apply", "rollback"), "DIRECT_HOST_ACTION_INVALID")
    checked_policy(policy)
    # A caller-supplied policy object cannot authorize a root-host operation.
    # The fixed root-owned policy is the sole source of direct authority.
    fail_if(policy != trusted_config(POLICY_PATH),
            "DIRECT_HOST_POLICY_NOT_PINNED")
    scope = policy.get("direct_host_release")
    fail_if(not isinstance(scope, dict) or scope.get("enabled") is not True,
            "DIRECT_HOST_AUTHORITY_NOT_ENABLED")
    target_key = plan.get("company", "") + ":" + plan.get("environment", "")
    allowed = scope.get("targets")
    fail_if(not isinstance(allowed, dict) or
            not isinstance(allowed.get(target_key), dict),
            "DIRECT_HOST_TARGET_NOT_AUTHORIZED")
    binding = allowed[target_key]
    fail_if(binding.get("site_uuid") != plan.get("site_uuid") or
            binding.get("target_root") != plan.get("target_root") or
            not isinstance(binding.get("actions"), list) or
            action not in binding["actions"],
            "DIRECT_HOST_SCOPE_MISMATCH")
    fail_if(target_key not in policy["targets"] or
            policy["targets"][target_key].get("site_uuid") != plan.get("site_uuid") or
            policy["targets"][target_key].get("root") != plan.get("target_root"),
            "DIRECT_HOST_REGISTRY_BINDING_MISMATCH")
    # Policy scope is necessary but never sufficient: bind the authority
    # observation to the immutable Git plan and current target CAS state.
    confirm_plan(plan, policy, expect_preimage=(action == "apply"))
    return {"contract": "mad4b.company-code-release.direct-authority.v1",
            "state": "HOST_POLICY_SCOPE_VERIFIED", "action": action,
            "plan_sha256": plan["plan_sha256"],
            "broker_grant_signature_verified": False,
            "original_313_receipt": False, "operation_executed": False}


def verify_release_authority(plan: dict, policy: dict, authority: dict,
                             action: str, *, route: str = "broker") -> dict:
    """Normalize the two authorities without claiming either is a 313 receipt.

    A direct route must be opted into explicitly by the caller; malformed
    Broker grants never fall back to host authority.
    """
    fail_if(not isinstance(authority, dict), "RELEASE_AUTHORITY_INVALID")
    if route == "broker":
        verify_grant(plan, policy, authority, action)
        return {"route": "broker", "nonce": authority["nonce"],
                "broker_grant_signature_verified": True,
                "original_313_receipt": False}
    fail_if(route != "direct_host", "RELEASE_AUTHORITY_ROUTE_INVALID")
    fail_if(authority.get("contract") !=
            "mad4b.company-code-release.direct-request.v1" or
            authority.get("action") != action or
            authority.get("plan_sha256") != plan.get("plan_sha256") or
            not isinstance(authority.get("nonce"), str) or
            not NONCE.fullmatch(authority["nonce"]),
            "DIRECT_HOST_REQUEST_INVALID")
    verify_direct_host_authority(plan, policy, action)
    return {"route": "direct_host", "nonce": authority["nonce"],
            "broker_grant_signature_verified": False,
            "original_313_receipt": False}


def verified_postimage_digests(plan: dict) -> dict[str, str]:
    """Bound provider evidence reads by the signed release byte contract."""
    root = Path(plan["target_root"])
    return {row["target"]: digest_regular_stream(
        root / row["target"], max_size=BACKUP_MAX_BYTES)[0]
        for row in plan["files"]}


def apply_release(plan: dict, policy: dict, grant: dict, receipt_dir: Path,
                  *, runtime_check: Callable[[dict, dict], None] = assert_runtime_binding,
                  validate_code: Callable[[dict], None] = php_lint,
                  preflight_code: Callable[[dict], None] = preflight_candidate_php,
                  validate_capabilities: Callable =
                      capability_checks.verify_evidence,
                  producer_check: Callable = capability_checks.verify_producer_enrollment,
                  produce_capabilities: Callable | None = None,
                  authority_route: str = "broker"
                  ) -> dict:
    """Apply only after explicit authority. Roll back automatically on failure."""
    authority = verify_release_authority(plan, policy, grant, "apply",
                                         route=authority_route)
    assert_pinned_receipt_directory(policy, receipt_dir)
    with exclusive_release_lock(receipt_dir):
        nonce_path = receipt_dir / (grant["nonce"] + ".json")
        intent_path = apply_intent_path(receipt_dir, grant["nonce"])
        fail_if(nonce_path.exists() or intent_path.exists(),
                "GRANT_ALREADY_USED")
        fail_if(bool(open_apply_intents(plan, receipt_dir)),
                "UNRESOLVED_APPLY_INTENT")
        fail_if(bool(open_rollback_intents(plan, receipt_dir)),
                "UNRESOLVED_ROLLBACK_INTENT")
        fail_if(bool(overlapping_unresolved_transactions(plan, receipt_dir)),
                "OVERLAPPING_UNRESOLVED_RELEASE_TRANSACTION")
        confirm_plan(plan, policy, expect_preimage=True)
        runtime_check(plan, policy)
        preflight_release_journal_capacity(plan, grant["nonce"])
        prepared = prepare_backup(plan, policy, receipt_dir,
                                  runtime_check=runtime_check)
        backup = load_backup(plan, receipt_dir)
        # A syntax error must never reach the first production target write.
        # This uses the tenant-bound PHP interpreter rather than host PHP.
        preflight_code(plan)
        # A policy entry/key is NOT a running Provider. Verify the exact
        # first-party installed dynamic producer before any target mutation.
        if plan.get("capability_acceptance", {}).get("checks"):
            producer_check(plan, policy)
            # Registration is not an execution path. A pinned first-party
            # Host adapter must supply an independently authorized Provider
            # dispatcher. Never start writing if this is not wired.
            fail_if(produce_capabilities is None,
                    "CAPABILITY_ACCEPTANCE_PRODUCER_DISPATCH_NOT_ENROLLED")
        workspace = transaction_workspace(plan, receipt_dir)
        # Durable write-ahead evidence exists *before* the first file change.
        # An interrupted process cannot be confused with a clean Apply.
        intent = {
            "contract": "mad4b.company-code-release.intent.v1",
            "state": "APPLY_STARTED", "plan_sha256": plan["plan_sha256"],
            "company": plan["company"], "environment": plan["environment"],
            "site_uuid": plan["site_uuid"], "nonce": grant["nonce"],
            "backup_sha256": prepared["backup_sha256"],
            "files": [row["target"] for row in plan["files"]],
            "at": dt.datetime.now(dt.timezone.utc).isoformat(),
        }
        persist_release_intent(intent_path, intent)
        root = Path(plan["target_root"])
        changed = []
        postimage_verified_at = None
        postimage_sha256 = None
        challenge = None
        provider_evidence_sha256 = None
        state, failure = "APPLIED_VERIFIED", None
        try:
            for row in plan["files"]:
                data = git_bytes(Path(plan["git_root"]), plan["git_commit"], row["source"])
                path = root / row["target"]
                assert_target_preimage(root, row)
                # Record the write attempt *before* atomic replace. If the
                # rename succeeded but parent fsync raised, the file may
                # already contain the new bytes even though atomic_write did
                # not return. Recovery must inspect and restore that state;
                # never claim ABORTED_NO_MUTATION after an ambiguous rename.
                changed.append(row["target"])
                atomic_write(path, data, row["source_mode"],
                             preserve_existing_mode=True, workspace=workspace,
                             transaction_nonce=grant["nonce"])
            confirm_plan(plan, policy, expect_preimage=False)
            validate_code(plan)
            # An attestation from before the complete postimage/bootstrap
            # check is stale even when signed and issued after APPLY_STARTED.
            postimage_verified_at = dt.datetime.now(dt.timezone.utc).isoformat()
            # A fresh unpredictable challenge is minted only AFTER the complete
            # postimage and boot verification. A pre-signed acceptance from a
            # previous execution is never valid for this release instance.
            if plan.get("capability_acceptance", {}).get("checks"):
                observed = verified_postimage_digests(plan)
                postimage_sha256 = capability_checks.postimage_fingerprint(
                    plan, observed)
                challenge = secrets.token_hex(32)
            # Do not issue a successful Host Apply receipt when mandatory
            # first-party capability evidence has not been independently signed.
            # This is after the write-ahead intent and before terminal success;
            # a missing/revoked/invalid proof causes the same CAS-protected
            # automatic Rollback as any other failed runtime acceptance.
            if plan.get("capability_acceptance", {}).get("checks"):
                # Callback is first-party Host code, not an operation supplied
                # by the mutable site, Git catalog, plan or Broker grant.
                produce_capabilities(
                    plan, policy, receipt_dir, grant["nonce"],
                    postimage_verified_at, challenge, postimage_sha256)
                evidence_result = validate_capabilities(
                    plan, policy, receipt_dir, grant["nonce"],
                    postimage_verified_at, challenge, postimage_sha256)
                fail_if(not isinstance(evidence_result, dict) or
                        evidence_result.get("verified_checks") != len(
                            plan["capability_acceptance"]["checks"]) or
                        not isinstance(evidence_result.get("evidence_sha256"), dict),
                        "CAPABILITY_ACCEPTANCE_RESULT_INVALID")
                provider_evidence_sha256 = evidence_result["evidence_sha256"]
                # Detect independent modifications while a Provider is observing
                # the website. JIT checks alone do not protect this later window.
                confirm_plan(plan, policy, expect_preimage=False)
                after = verified_postimage_digests(plan)
                fail_if(capability_checks.postimage_fingerprint(plan, after) !=
                        postimage_sha256,
                        "CAPABILITY_ACCEPTANCE_POSTIMAGE_CHANGED")
        except Exception as exc:
            # If the first target drifted before any of our writes, there is
            # nothing to roll back. Record the denial, not a false success.
            if not changed:
                state = "ABORTED_NO_MUTATION"
                failure = type(exc).__name__ + ":" + str(exc)[:160]
            else:
                state = "ROLLBACK_UNVERIFIED"
            # A backup's existence is not proof of a successful restore.
            # Concurrent edits can make rollback unsafe, so never overwrite
            # them and never claim ROLLED_BACK without exact CAS readback.
            if changed:
                failure = type(exc).__name__ + ":" + str(exc)[:160]
                try:
                    restore_backup(plan, backup, workspace=workspace,
                                   transaction_nonce=grant["nonce"])
                    confirm_plan(plan, policy, expect_preimage=True)
                    state = "ROLLED_BACK"
                except Exception as rollback_exc:
                    state = "ROLLBACK_UNVERIFIED"
                    failure += ";rollback=" + type(rollback_exc).__name__ + ":" + str(rollback_exc)[:120]
        receipt = {
            "contract": RECEIPT_CONTRACT, "state": state,
            "company": plan["company"], "environment": plan["environment"],
            "site_uuid": plan["site_uuid"], "git_commit": plan["git_commit"],
            "plan_sha256": plan["plan_sha256"], "nonce": grant["nonce"],
            "files": [x["target"] for x in plan["files"]],
            "failed_reason": failure,
            "postimage_verified_at": (postimage_verified_at
                                      if state == "APPLIED_VERIFIED" else None),
            "postimage_sha256": (postimage_sha256
                                 if state == "APPLIED_VERIFIED" else None),
            "acceptance_challenge": (challenge
                                     if state == "APPLIED_VERIFIED" else None),
            "capability_evidence_sha256": (
                provider_evidence_sha256 if state == "APPLIED_VERIFIED" else None),
            # Signature verification is NOT an original Broker/313 receipt.
            "broker_grant_signature_verified": authority["broker_grant_signature_verified"],
            "broker_receipt_verified": False,
            "original_313_receipt": False,
            "at": dt.datetime.now(dt.timezone.utc).isoformat(),
        }
        atomic_write(nonce_path, canonical(receipt) + b"\n", 0o600)
        return receipt



def archive_recovered_workspace(plan: dict, receipt_dir: Path, recovery: dict,
                                prior_intents: list[dict]) -> None:
    """Archive only known private staging bytes after durable verified rollback.

    Called under the original exclusive release lock, after the terminal
    receipt exists. Unknown bytes remain for review. This is not a release
    or rollback authority and never writes a target file.
    """
    allowed = {row[key] for row in plan["files"]
               for key in ("source_sha256", "expected_before_sha256")
               if isinstance(row.get(key), str)}
    for intent in prior_intents:
        nonce = intent["nonce"]
        operation = ("rollback" if intent["state"] == "ROLLBACK_STARTED" else "apply")
        for path in sorted(receipt_dir.glob(".mad4b-code-release-" + nonce + "-*")):
            try:
                if not re.fullmatch(r"\.mad4b-code-release-" + re.escape(nonce) + r"-[a-z0-9_]{8}", path.name):
                    continue
                info = path.lstat()
                if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1:
                    continue
                observed = digest_regular_stream(path, max_size=BACKUP_MAX_BYTES)[0]
                if observed not in allowed:
                    continue
                # Confirm exact original recovery linkage, not only the name.
                bound = workspace_recovery_match(receipt_dir, intent, operation,
                                                 {(operation, nonce): [recovery]})
                stable = lambda current: all(getattr(current, field) == getattr(info, field)
                    for field in ("st_dev", "st_ino", "st_mode", "st_nlink", "st_uid",
                                  "st_gid", "st_size", "st_mtime_ns", "st_ctime_ns"))
                if bound is None or not stable(path.lstat()):
                    continue
                # Unique private directory: no overwrite and no deletion of
                # evidence. Persist the archive intent before moving bytes.
                archive = Path(tempfile.mkdtemp(prefix=".workspace-archive-", dir=receipt_dir))
                fsync_parent_directory(archive)
                record = {"contract": "mad4b.company-code-release.workspace-archive.v1",
                          "source_name": path.name, "sha256": observed,
                          "plan_sha256": plan["plan_sha256"], "original_nonce": nonce,
                          "recovery_nonce": recovery["nonce"], "authorizing": False}
                atomic_write(archive / "archive-intent.json", canonical(record) + b"\n", 0o600)
                if not stable(path.lstat()):
                    continue
                destination = archive / "staged-bytes"
                os.rename(path, destination)
                fsync_parent_directory(path)
                fsync_parent_directory(destination)
                fail_if(digest_regular_stream(destination, max_size=BACKUP_MAX_BYTES)[0] != observed,
                        "WORKSPACE_ARCHIVE_READBACK_MISMATCH")
                atomic_write(archive / "archive-receipt.json",
                             canonical({**record, "state": "ARCHIVED_VERIFIED"}) + b"\n", 0o600)
            except (Denied, OSError, ValueError, TypeError, KeyError):
                # The durable original rollback receipt remains truthful.
                # Preserve remaining files/partial archive intent for review;
                # never retry a release or unlink a residue on this path.
                continue


def rollback_release(plan: dict, policy: dict, grant: dict, receipt_dir: Path,
                     *, runtime_check: Callable[[dict, dict], None] = assert_runtime_binding,
                     authority_route: str = "broker") -> dict:
    """Explicitly authorized rollback; reject a conflicting live edit."""
    authority = verify_release_authority(plan, policy, grant, "rollback",
                                         route=authority_route)
    assert_pinned_receipt_directory(policy, receipt_dir)
    with exclusive_release_lock(receipt_dir):
        nonce_path = receipt_dir / (grant["nonce"] + ".json")
        intent_path = rollback_intent_path(receipt_dir, grant["nonce"])
        fail_if(nonce_path.exists() or intent_path.exists(), "GRANT_ALREADY_USED")
        # Rollback is still a governed write: recheck source SHA, immutable
        # plan, current file catalog and live applied content before restoring.
        # Do not let an old grant override a subsequently revoked target scope.
        found_previous = False
        for path in receipt_dir.glob("*.json"):
            if path.name.endswith(".backup.json"):
                continue
            receipt = json.loads(safe_regular(path, max_size=RELEASE_JOURNAL_MAX_BYTES))
            if (receipt.get("plan_sha256") == plan["plan_sha256"] and
                    receipt.get("state") == "APPLIED_VERIFIED"):
                found_previous = True
                break
        pending = open_apply_intents(plan, receipt_dir)
        interrupted_rollbacks = open_rollback_intents(plan, receipt_dir)
        fail_if(not found_previous and not pending and not interrupted_rollbacks,
                "NO_VERIFIED_APPLY_TO_ROLLBACK")
        fail_if(len(pending) > 1, "MULTIPLE_OPEN_APPLY_INTENTS")
        if not pending and not interrupted_rollbacks:
            confirm_plan(plan, policy, expect_preimage=False)
        else:
            # The original Apply ended without a terminal success receipt.
            # only exact original/prepared or exact signed postimage bytes.
            # A foreign concurrent byte is never overwritten.
            confirm_plan(plan, policy, expect_preimage=None)
        runtime_check(plan, policy)
        backup = load_backup(plan, receipt_dir)
        if pending:
            backup_sha, _ = digest_regular_stream(
                backup_path(receipt_dir, plan), max_size=BACKUP_MAX_BYTES)
            fail_if(pending[0].get("backup_sha256") != backup_sha,
                    "APPLY_INTENT_BACKUP_CHANGED")
        workspace = transaction_workspace(plan, receipt_dir)
        # The signed rollback itself can be interrupted while restoring a
        # multi-file release. Persist a private intent before modifying any
        # target so a *fresh separately signed rollback* can resume it.
        intent={
            "contract":"mad4b.company-code-release.rollback-intent.v1",
            "state":"ROLLBACK_STARTED","plan_sha256":plan["plan_sha256"],
            "company":plan["company"],"environment":plan["environment"],
            "site_uuid":plan["site_uuid"],"nonce":grant["nonce"],
            "backup_sha256":digest_regular_stream(
                backup_path(receipt_dir,plan),max_size=BACKUP_MAX_BYTES)[0],
            "files":[row["target"] for row in plan["files"]],
            "at":dt.datetime.now(dt.timezone.utc).isoformat(),
        }
        for earlier in interrupted_rollbacks:
            fail_if(earlier.get("backup_sha256") != intent["backup_sha256"],
                    "ROLLBACK_INTENT_BACKUP_CHANGED")
        persist_release_intent(intent_path, intent)
        restore_backup(plan, backup, workspace=workspace,
                       transaction_nonce=grant["nonce"])
        confirm_plan(plan, policy, expect_preimage=True)
        result = {"contract": RECEIPT_CONTRACT,
                  "state": ("RECOVERY_ROLLBACK_VERIFIED" if pending
                            else "ROLLBACK_VERIFIED"),
                  "recovered_apply_nonce": (pending[0]["nonce"] if pending else None),
                  "recovered_rollback_nonces": [x["nonce"] for x in interrupted_rollbacks],
                  "company": plan["company"], "environment": plan["environment"],
                  "site_uuid": plan["site_uuid"],
                  "git_commit": plan["git_commit"],
                  "plan_sha256": plan["plan_sha256"], "nonce": grant["nonce"],
                  "files": [x["target"] for x in plan["files"]],
                  "broker_grant_signature_verified": authority["broker_grant_signature_verified"],
                  "original_313_receipt": False,
                  "at": dt.datetime.now(dt.timezone.utc).isoformat()}
        atomic_write(nonce_path, canonical(result) + b"\n", 0o600)
        archive_recovered_workspace(plan, receipt_dir, result, pending + interrupted_rollbacks)
        return result

def check_sha_readback(plan: dict, policy: dict) -> dict:
    confirm_plan(plan, policy, expect_preimage=False)
    return {"contract": RECEIPT_CONTRACT,
            "state": "READBACK_VERIFIED", "files": len(plan["files"]),
            "plan_sha256": plan["plan_sha256"],
            "company": plan["company"], "environment": plan["environment"]}



def workspace_recovery_index(receipt_dir: Path) -> dict:
    """Index existing terminal recovery links once; no replay or new grant."""
    index = {}
    for path in sorted(receipt_dir.glob("*.json")):
        if path.name.endswith((".backup.json", ".intent.json", ".rollback-intent.json")):
            continue
        receipt = parse_json(path, RELEASE_JOURNAL_MAX_BYTES)
        if receipt.get("contract") != RECEIPT_CONTRACT or receipt.get("state") not in (
                "ROLLBACK_VERIFIED", "RECOVERY_ROLLBACK_VERIFIED"):
            continue
        nonce = receipt.get("nonce")
        fail_if(not isinstance(nonce, str) or not NONCE.fullmatch(nonce)
                or path.name != nonce + ".json", "RECOVERY_RECEIPT_IDENTITY_INVALID")
        apply_nonce = receipt.get("recovered_apply_nonce")
        rollback_nonces = receipt.get("recovered_rollback_nonces", [])
        fail_if(not isinstance(rollback_nonces, list)
                or any(not isinstance(n, str) or not NONCE.fullmatch(n)
                       for n in rollback_nonces)
                or (apply_nonce is not None and (not isinstance(apply_nonce, str)
                    or not NONCE.fullmatch(apply_nonce))), "RECOVERY_RECEIPT_LINK_INVALID")
        links = [("rollback", n) for n in rollback_nonces]
        if receipt["state"] == "RECOVERY_ROLLBACK_VERIFIED" and apply_nonce is not None:
            links.append(("apply", apply_nonce))
        for key in links:
            index.setdefault(key, []).append(receipt)
    return index


def workspace_recovery_match(receipt_dir: Path, intent: dict, operation: str,
                             index: dict) -> dict | None:
    """Require exact scope, recovery intent and original backup before reuse."""
    scope = ("plan_sha256", "company", "environment", "site_uuid", "files")
    matched = []
    for receipt in index.get((operation, intent["nonce"]), []):
        fail_if(any(receipt.get(key) != intent.get(key) for key in scope)
                or receipt["nonce"] == intent["nonce"], "RECOVERY_RECEIPT_SCOPE_DRIFT")
        rollback = parse_json(rollback_intent_path(receipt_dir, receipt["nonce"]), RELEASE_JOURNAL_MAX_BYTES)
        fail_if(rollback.get("contract") != "mad4b.company-code-release.rollback-intent.v1"
                or rollback.get("state") != "ROLLBACK_STARTED"
                or rollback.get("nonce") != receipt["nonce"]
                or any(rollback.get(key) != intent.get(key) for key in scope)
                or rollback.get("backup_sha256") != intent.get("backup_sha256"),
                "RECOVERY_INTENT_SCOPE_DRIFT")
        backup_sha = intent.get("backup_sha256")
        fail_if(not isinstance(backup_sha, str) or not HEX_SHA.fullmatch(backup_sha)
                or digest_regular_stream(
                    receipt_dir / (intent["plan_sha256"] + ".backup.json"),
                    max_size=BACKUP_MAX_BYTES)[0] != backup_sha,
                "RECOVERY_BACKUP_IDENTITY_DRIFT")
        matched.append(receipt)
    fail_if(len(matched) > 1, "AMBIGUOUS_RECOVERY_RECEIPTS")
    return matched[0] if matched else None


def transaction_workspace_status(policy: dict, receipt_dir: Path) -> dict:
    """Read-only residue observation under the existing release journal lock."""
    assert_pinned_receipt_directory(policy, receipt_dir)
    result = {"contract": "mad4b.company-code-release.workspace-observation.v1",
              "state": "OBSERVED", "lock_state": "UNKNOWN", "residue": [],
              "observation_only": True, "authorizing": False,
              "cleanup_authorized": False, "mutation_performed": False}
    lock = receipt_dir / ".company-code-release.lock"
    no_link(lock)
    if not lock.exists():
        result["state"] = "LOCK_NOT_INITIALIZED"
        return result
    fd = os.open(lock, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    try:
        meta = os.fstat(fd)
        fail_if(not stat.S_ISREG(meta.st_mode) or meta.st_uid != os.geteuid()
                or stat.S_IMODE(meta.st_mode) & 0o022, "WORKSPACE_LOCK_UNTRUSTED")
        try:
            fcntl.flock(fd, fcntl.LOCK_SH | fcntl.LOCK_NB)
        except BlockingIOError:
            result["state"] = "RELEASE_LOCK_BUSY"
            result["lock_state"] = "BUSY"
            return result
        result["lock_state"] = "OBSERVATION_LOCK_HELD"
        # mkstemp appends eight characters from a-z, 0-9, underscore.
        pattern = re.compile(r"^\.mad4b-code-release-([A-Za-z0-9_-]{16,96})-([a-z0-9_]{8})$")
        recovery_index = None
        for path in sorted(receipt_dir.glob(".mad4b-code-release-*")):
            row = {"name": path.name, "state": "UNBOUND_RESIDUE_REVIEW",
                   "cleanup_authorized": False}
            result["residue"].append(row)
            info = path.lstat()
            if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1:
                row["state"] = "UNTRUSTED_RESIDUE_REVIEW"
                continue
            row["bytes"] = info.st_size
            match = pattern.fullmatch(path.name)
            if match is None:
                continue
            nonce = match.group(1)
            paths = [(apply_intent_path(receipt_dir, nonce),
                      "mad4b.company-code-release.intent.v1", "APPLY_STARTED",
                      ("APPLIED_VERIFIED", "ROLLED_BACK", "ABORTED_NO_MUTATION")),
                     (rollback_intent_path(receipt_dir, nonce),
                      "mad4b.company-code-release.rollback-intent.v1", "ROLLBACK_STARTED",
                      ("ROLLBACK_VERIFIED", "RECOVERY_ROLLBACK_VERIFIED"))]
            try:
                candidates = [entry for entry in paths if entry[0].exists() or entry[0].is_symlink()]
                if not candidates:
                    continue
                fail_if(len(candidates) != 1, "AMBIGUOUS_RESIDUE_INTENT")
                intent_path, contract, start, terminal_states = candidates[0]
                intent = parse_json(intent_path, RELEASE_JOURNAL_MAX_BYTES)
                keys = ("plan_sha256", "company", "environment", "site_uuid", "nonce", "files")
                files = intent.get("files")
                fail_if(intent.get("contract") != contract or intent.get("state") != start
                        or intent.get("nonce") != nonce
                        or not isinstance(intent.get("plan_sha256"), str)
                        or not HEX_SHA.fullmatch(intent["plan_sha256"])
                        or any(not isinstance(intent.get(key), str) or not intent[key]
                               for key in ("company", "environment", "site_uuid"))
                        or not isinstance(files, list) or not files
                        or any(not isinstance(f, str) for f in files)
                        or len(set(files)) != len(files)
                        or any(exact_relative(f) != f for f in files), "RESIDUE_INTENT_INVALID")
                row["plan_sha256"] = intent["plan_sha256"]
                row["operation"] = "apply" if start == "APPLY_STARTED" else "rollback"
                row["state"] = "INTERRUPTED_TRANSACTION_REVIEW"
                terminal_path = receipt_dir / (nonce + ".json")
                if terminal_path.exists() or terminal_path.is_symlink():
                    terminal = parse_json(terminal_path, RELEASE_JOURNAL_MAX_BYTES)
                    fail_if(terminal.get("contract") != RECEIPT_CONTRACT
                            or any(terminal.get(key) != intent.get(key) for key in keys),
                            "RESIDUE_TERMINAL_IDENTITY_DRIFT")
                    row["state"] = ("TERMINAL_RECEIPT_PRESENT_REVIEW"
                                    if terminal.get("state") in terminal_states
                                    else "UNRESOLVED_TERMINAL_REVIEW")
                if row["state"] in ("INTERRUPTED_TRANSACTION_REVIEW", "UNRESOLVED_TERMINAL_REVIEW"):
                    if recovery_index is None:
                        recovery_index = workspace_recovery_index(receipt_dir)
                    recovered = workspace_recovery_match(receipt_dir, intent, row["operation"],
                                                          recovery_index)
                    if recovered is not None:
                        row["state"] = "RECOVERED_BY_LATER_RECEIPT_REVIEW"
                        row["recovery_nonce"] = recovered["nonce"]
                        row["recovery_receipt_state"] = recovered["state"]
            except (Denied, OSError, ValueError, TypeError, KeyError):
                row["state"] = "JOURNAL_EVIDENCE_INVALID_REVIEW"
        result["residue_count"] = len(result["residue"])
        return result
    finally:
        os.close(fd)


def release_admission_doctor(
    plan: dict,
    preview_policy: dict,
    *,
    fixed_policy_path: Path = POLICY_PATH,
    runtime_check: Callable[[dict, dict], None] = assert_runtime_binding,
    original_broker_status: dict | None = None,
) -> dict:
    """Read-only admission evidence; cannot issue grants or authorize Apply."""
    state = {
        "contract": "mad4b.company-code-release.admission-diagnostic.v1",
        "scope": str(plan.get("company", "")) + ":" +
                 str(plan.get("environment", "")),
        "git_commit": plan.get("git_commit"),
        "plan_sha256": plan.get("plan_sha256"),
        "git_plan_verified": False,
        "original_runtime_binding_verified": False,
        "host_policy_installed_and_pinned": False,
        "dynamic_provider_manifest_registered": False,
        "dynamic_scope_plan_matched": False,
        "dynamic_scope_legacy_plan_schema": False,
        "central_313_operational_ready": False,
        "broker_dispatch_registration": "not_independently_verified",
        "broker_signed_grant_verified": False,
        "original_313_receipt_verified": False,
        "production_execution_authorized": False,
        "production_mutated": False,
        "state": "HOLD_ORIGINAL_BROKER_ENROLLMENT",
        "blockers": [],
    }
    try:
        confirm_plan(plan, preview_policy, expect_preimage=True)
        state["git_plan_verified"] = True
    except (Denied, OSError, KeyError, ValueError, subprocess.TimeoutExpired) as exc:
        state["blockers"].append("GIT_OR_TARGET_PREIMAGE_NOT_VERIFIED:" +
                                 type(exc).__name__)
    if state["git_plan_verified"]:
        try:
            runtime_check(plan, preview_policy)
            state["original_runtime_binding_verified"] = True
        except (Denied, OSError, ValueError, KeyError,
                subprocess.TimeoutExpired) as exc:
            state["blockers"].append("ORIGINAL_RUNTIME_BINDING_UNVERIFIED:" +
                                     type(exc).__name__)
    if fixed_policy_path.is_file():
        try:
            if fixed_policy_path == POLICY_PATH:
                live_policy = trusted_config(POLICY_PATH)
                # Diagnostics do not treat arbitrary caller-supplied policies
                # or pending/unregistered grants as execution authority.
                binding = target_binding(live_policy,
                                         plan["company"], plan["environment"])
                state["host_policy_installed_and_pinned"] = (
                    binding["site_uuid"] == plan.get("site_uuid") and
                    binding["root"] == plan.get("target_root") and
                    str(bound_source_root(binding, live_policy)) == plan.get("git_root")
                )
        except (Denied, OSError, KeyError, ValueError):
            pass
    if not state["host_policy_installed_and_pinned"]:
        state["blockers"].append("PINNED_HOST_RELEASE_POLICY_NOT_ENROLLED")
    if original_broker_status is not None:
        row = original_broker_status
        bound = (row.get("contract") ==
                 "mad4b.company-code-release.lifecycle-bridge.v1"
                 and row.get("company") == plan.get("company")
                 and row.get("environment") == plan.get("environment")
                 and row.get("site_uuid") == plan.get("site_uuid"))
        fail_if(not bound, "ORIGINAL_BROKER_STATUS_SCOPE_INVALID")
        state["original_305_standing_wpcli_verified"] = (
            row.get("original_305_standing_wpcli_verified") is True)
        state["original_312_verifier_registered"] = (
            row.get("original_312_verifier_registered") is True)
        state["original_313_code_release_handler_registered"] = (
            row.get("original_313_code_release_handler_registered") is True)
        state["dynamic_registry_enrolled"] = (
            row.get("dynamic_registry_enrolled") is True)
        state["dynamic_provider_manifest_registered"] = (
            row.get("dynamic_provider_manifest_registered") is True)
        state["dynamic_scope_plan_matched"] = (
            row.get("dynamic_scope_plan_matched") is True)
        state["dynamic_scope_legacy_plan_schema"] = (
            row.get("dynamic_scope_legacy_plan_schema") is True)
        state["central_313_operational_ready"] = (
            row.get("central_313_operational_ready") is True)
        state["dynamic_306_digest_registered"] = (
            row.get("dynamic_306_digest_registered") is True)
        state["dynamic_313_independent_verifier_registered"] = (
            row.get("dynamic_313_independent_verifier_registered") is True)
        state["dynamic_313_finalizer_connected"] = (
            row.get("dynamic_313_finalizer_connected") is True)
        state["broker_dispatch_registration"] = (
            "registered_not_execution_authority" if
            row.get("company_code_release_dispatch_ability_registered") is True
            else "not_registered")
        state["legacy_staging_shell_is_release_authority"] = False
        state["blockers"].extend(row.get("blockers", []))
        if (state["original_305_standing_wpcli_verified"] and
                state["original_312_verifier_registered"] and
                state["git_plan_verified"] and
                state["original_runtime_binding_verified"]):
            state["state"] = (
                "HOLD_REGISTERED_LEGACY_PLAN_SCHEMA"
                if state["dynamic_scope_legacy_plan_schema"]
                else "HOLD_EXACT_DYNAMIC_PLAN_ENROLLMENT"
                if (state["dynamic_provider_manifest_registered"] and
                    not state["dynamic_scope_plan_matched"])
                else "HOLD_DYNAMIC_ORIGINAL_313_FINALIZER"
                if (state.get("dynamic_306_digest_registered") is True and
                    state.get("dynamic_313_finalizer_connected") is not True)
                else ("AWAIT_INDEPENDENT_SIGNED_JOB_AND_313_RECEIPT"
                      if (state.get("dynamic_306_digest_registered") is True and
                          state.get("dynamic_313_finalizer_connected") is True)
                      else ("HOLD_CODE_RELEASE_OPERATION_ENROLLMENT"
                            if not state["original_313_code_release_handler_registered"] or
                            state["broker_dispatch_registration"] == "not_registered"
                            else "AWAIT_INDEPENDENT_SIGNED_JOB_AND_313_RECEIPT"))
            )
    else:
        state["blockers"].append(
            "ORIGINAL_305_312_313_LIFECYCLE_STATUS_NOT_READ")
    state["blockers"].extend((
        "EXACT_SCOPE_SIGNED_BROKER_APPLY_GRANT_NOT_PROVIDED",
        "ORIGINAL_313_RECEIPT_NOT_PROVIDED",
    ))
    # An immutable plan with stale Git or target-file preimages must take
    # precedence over provider registration/313 status. No automatic
    # replacement of concurrently changed WordPress code is permitted.
    if not state["git_plan_verified"]:
        state["state"] = "HOLD_GIT_PLAN_OR_TARGET_DRIFT"
    elif not state["original_runtime_binding_verified"]:
        state["state"] = "HOLD_ORIGINAL_RUNTIME_BINDING_DRIFT"
    # Scope the legacy HOLD and its prerequisites to the actual release
    # executor. A native user session is a separate authority context, not
    # evidence of a signed Broker grant or of a supported deployment route.
    # Direct host authority is a distinct prospective execution route, not
    # an implicit Broker grant or an Original 313 completion receipt.
    # Diagnostics never authorize or mutate; signed capability acceptance
    # remains a separate requirement when present in the immutable plan.
    direct_blockers = []
    if not state["git_plan_verified"]:
        direct_blockers.append("GIT_PLAN_OR_TARGET_PREIMAGE_UNVERIFIED")
    if not state["original_runtime_binding_verified"]:
        direct_blockers.append("RUNTIME_BINDING_UNVERIFIED")
    if not state["host_policy_installed_and_pinned"]:
        direct_blockers.append("PINNED_HOST_RELEASE_POLICY_NOT_ENROLLED")
    if plan.get("capability_acceptance", {}).get("checks"):
        direct_blockers.append("INDEPENDENT_CAPABILITY_ACCEPTANCE_REQUIRED")
    direct_blockers.append("DIRECT_HOST_EXPLICIT_REQUEST_NOT_PROVIDED")
    state["authority_contexts"] = {
        "direct_host_release": {
            "state": "HOLD_DIRECT_HOST_AUTHORITY",
            "blockers": direct_blockers,
            "broker_grant_required_by_route": False,
            "independent_acceptance_required": bool(
                plan.get("capability_acceptance", {}).get("checks")),
            "operation_authorized": False,
            "original_313_receipt_verified": False,
        },
        "native_user_release": {
            "state": "EXECUTION_PROVIDER_NOT_VERIFIED",
            "user_session_verified": False,
            "operation_authorized": False,
            "broker_enrollment_diagnostic_applicable": False,
        },
        "independent_broker_release": {
            "state": state["state"],
            "blockers": list(state["blockers"]),
            "operation_authorized": False,
        },
        "automatic_route_switch_allowed": False,
        "authorizing": False,
    }
    return state

def parse_json(file: Path, max_size: int = 2_000_000) -> dict:
    data = json.loads(safe_regular(file, max_size=max_size))
    fail_if(not isinstance(data, dict), "EXPECTED_JSON_OBJECT")
    return data


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("plan", "doctor", "prepare", "direct-preflight", "readback", "apply", "rollback", "live-staging-plan", "workspace-status"))
    parser.add_argument("--request", type=Path)
    parser.add_argument("--plan", type=Path)
    parser.add_argument("--policy", type=Path, default=POLICY_PATH)
    parser.add_argument("--grant", type=Path)
    parser.add_argument("--direct-request", type=Path)
    parser.add_argument("--authority-route", choices=("broker", "direct_host"),
                        default="broker")
    parser.add_argument("--receipts", type=Path)
    args = parser.parse_args()

    if args.action == "workspace-status":
        policy = trusted_config(POLICY_PATH)
        result = transaction_workspace_status(policy, Path(policy["receipt_dir"]))
        print(json.dumps(result, ensure_ascii=False))
        return 0
    if args.action == "live-staging-plan":
        # Additive read-only mode in original release tool; never uses caller
        # supplied preview policy or turns this preview into a v1 apply plan.
        import importlib.util
        module_path=Path(__file__).with_name("live_source_staging_preview.py")
        meta=module_path.lstat()
        fail_if(not stat.S_ISREG(meta.st_mode) or meta.st_uid != 0 or
                stat.S_IMODE(meta.st_mode) & 0o022 or
                digest_regular_stream(module_path, max_size=2_000_000)[0] != "fae30fd53b945663c28c421b8e1956a8266964116fe7101b13b49d6173295e76",
                "LIVE_SOURCE_PREVIEW_HELPER_NOT_PINNED")
        spec=importlib.util.spec_from_file_location("_mad4b_live_staging_preview",module_path)
        fail_if(spec is None or spec.loader is None, "LIVE_SOURCE_PREVIEW_UNAVAILABLE")
        module=importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        result=module.preview_from_original_pins(trusted_config(POLICY_PATH))
        print(json.dumps(result,ensure_ascii=False,sort_keys=True,indent=2))
        return 0
    if args.action == "plan":
        # A non-authorizing preview may use a supplied policy; never grants
        # write ability and does not install or alter target code.
        policy = parse_json(args.policy)
        plan = make_plan(parse_json(args.request), policy)
        print(json.dumps(plan, ensure_ascii=False, indent=2))
        return 0
    if args.action == "doctor":
        # Supply a candidate plan and preview policy for non-authorizing
        # diagnostics. This mode never calls Apply or issues a signature.
        plan = parse_json(args.plan)
        import company_lifecycle_broker
        original = company_lifecycle_broker.live_reconcile(
            plan["company"], plan["environment"], plan["plan_sha256"]
        )
        report = release_admission_doctor(
            plan, parse_json(args.policy), original_broker_status=original
        )
        print(json.dumps(report, ensure_ascii=False))
        return 0 if report["git_plan_verified"] else 3
    # Write path must always load the pinned root-owned policy.
    policy = trusted_config(POLICY_PATH)
    plan = parse_json(args.plan)
    if args.action == "readback":
        print(json.dumps(check_sha_readback(plan, policy)))
        return 0
    fail_if(os.geteuid() != 0, "HOST_OPERATOR_ROOT_REQUIRED")
    fail_if(args.receipts is None, "PRIVATE_RECEIPT_DIRECTORY_REQUIRED")
    if args.action == "direct-preflight":
        fail_if(args.grant is not None, "DIRECT_PREFLIGHT_REJECTS_BROKER_GRANT")
        result = direct_host_release_preflight(plan, policy, args.receipts)
        print(json.dumps(result, ensure_ascii=False))
        return 0
    if args.action == "prepare":
        result = prepare_backup(plan, policy, args.receipts)
        print(json.dumps(result))
        return 0
    if args.authority_route == "direct_host":
        fail_if(args.grant is not None or args.direct_request is None,
                "DIRECT_HOST_EXCLUSIVE_REQUEST_REQUIRED")
        grant = parse_json(args.direct_request)
    else:
        fail_if(args.direct_request is not None, "BROKER_REJECTS_DIRECT_REQUEST")
        fail_if(args.grant is None, "BROKER_GRANT_REQUIRED")
        grant = parse_json(args.grant)
    result = (apply_release(plan, policy, grant, args.receipts,
                            authority_route=args.authority_route)
              if args.action == "apply" else
              rollback_release(plan, policy, grant, args.receipts,
                               authority_route=args.authority_route))
    print(json.dumps(result, ensure_ascii=False))
    return 0 if result["state"] in ("APPLIED_VERIFIED", "ROLLBACK_VERIFIED") else 3


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (Denied, OSError, ValueError, KeyError, subprocess.TimeoutExpired) as exc:
        print(json.dumps({"contract": RECEIPT_CONTRACT, "state": "DENIED",
                          "error": type(exc).__name__ + ":" + str(exc)[:180]}))
        raise SystemExit(2)
