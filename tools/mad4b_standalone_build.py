#!/usr/bin/env python3
"""Deterministic, CI-independent MAD4B source builder. Never certifies/releases/deploys.

A pinned clean git checkout and locally available *certified* MCP Adapter bytes
are required. Reuses the canonical package builder; does not call WordPress,
GitHub Actions, a shell interpreter, or the offline Ed25519 publisher.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

PLUGIN = Path("wp-content/plugins/mad4b-site-control-plane")
CANONICAL_BUILDER = PLUGIN / "tests/build-deterministic-control-plane-package.py"
POLICY = PLUGIN / "config/runtime-release-policy.json"
PROFILES = PLUGIN / "config/certified-provider-profiles.json"
CONTRACT = "mad4b.standalone-source-build.v1"
MAX_STAGING_PACKAGE_BYTES = 24 * 1024 * 1024
SHA40 = re.compile(r"^[0-9a-f]{40}$")
VERSION = re.compile(r"^ \* Version: ([0-9A-Za-z._-]+)", re.MULTILINE)
PHP_COMPAT_VERSION = "8.3"
PHP_COMPAT_IMAGE = "sha256:9e2a4e9b1704c05cc469fddbf9b0f0f205e2bb13efd249bbad177289ebdc5c7c"
PHP_LINT_BATCH = 64
TESTS = (
    "admin-surface-coverage-runtime.php",
    "admin-operation-profiles-runtime.php",
    "manual-workflow-bridge-policy-runtime.php",
    "manual-workflow-bridge-apply-runtime.php",
    "plugin-update-recovery-runtime.php",
    "plugin-update-evidence-runtime.php",
    "ci-outage-attestation-runtime.php",
    "ci-outage-selected-head-runtime.php",
    "local-git-package-route-runtime.php",
    "local-git-selected-head-router-runtime.php",
    "local-git-native-update-router-runtime.php",
    "gateway-singular-preparation-runtime.php",
)


class BuildBlocked(Exception):
    pass


class BuildDeferred(BuildBlocked):
    """Temporary original admission refusal; the caller may reschedule."""
    pass


def sha(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for part in iter(lambda: f.read(1048576), b""):
            h.update(part)
    return h.hexdigest()


def command(argv: list[str], cwd: Path, timeout: int = 120) -> subprocess.CompletedProcess:
    return subprocess.run(argv, cwd=str(cwd), text=True, capture_output=True,
                          timeout=timeout, check=False)


def require(condition: bool, reason: str) -> None:
    if not condition:
        raise BuildBlocked(reason)


def source_identity(root: Path, expected: str) -> None:
    require(SHA40.fullmatch(expected) is not None, "invalid_exact_source_sha")
    try:
        head = command(["git", "rev-parse", "HEAD"], root, 15)
        require(head.returncode == 0 and head.stdout.strip() == expected,
                "source_head_mismatch")
        dirty = command(["git", "status", "--porcelain", "--untracked-files=all"], root, 25)
        require(dirty.returncode == 0 and not dirty.stdout.strip(), "source_worktree_dirty")
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise BuildBlocked("git_source_check_unavailable") from exc


def certified_adapter(root: Path, archive: Path) -> tuple[str, str]:
    """Identify the certified Adapter from exact bytes, never a version floor.

    The caller supplies archive bytes, not a trusted version. Match them to
    exactly one certified Provider profile. No profile means refusal; identical
    identities registered under two versions are ambiguous and also refused.
    This is source-build validation only, not release/promotion authority.
    """
    policy = json.loads((root / POLICY).read_text(encoding="utf-8"))
    catalog = json.loads((root / PROFILES).read_text(encoding="utf-8"))
    require(policy.get("contract") == "mad4b.runtime-release-policy.v1",
            "release_policy_contract_invalid")
    require(policy.get("adapter_release_target_source") ==
            "certified_runtime_release_set.mcp_adapter",
            "certified_adapter_source_contract_mismatch")
    require("target_adapter_version" not in policy,
            "retired_adapter_version_floor_reintroduced")
    require(archive.is_file() and not archive.is_symlink(),
            "certified_adapter_archive_missing")
    observed_size = archive.stat().st_size
    observed_sha = sha(archive)
    profiles = ((catalog.get("providers") or {}).get("mcp_adapter") or {})
    require(isinstance(profiles, dict), "certified_adapter_catalog_invalid")
    matches = []
    for version, profile in profiles.items():
        if not isinstance(profile, dict) or profile.get("version") != version:
            continue
        expected_size = profile.get("archive_bytes")
        expected_sha = profile.get("archive_sha256")
        if (type(expected_size) is int and expected_size == observed_size
                and isinstance(expected_sha, str) and len(expected_sha) == 64
                and expected_sha.lower() == observed_sha):
            matches.append(version)
    require(len(matches) == 1, "certified_adapter_archive_identity_unmatched_or_ambiguous")
    try:
        with zipfile.ZipFile(archive) as z:
            require(z.testzip() is None, "certified_adapter_archive_corrupt")
    except (OSError, zipfile.BadZipFile) as exc:
        raise BuildBlocked("certified_adapter_not_zip") from exc
    return matches[0], observed_sha


def verify_zip(archive: Path, receipt: dict, source: str) -> None:
    require(receipt.get("contract") == "mad4b.deterministic-control-plane-package.v1",
            "canonical_receipt_contract_mismatch")
    require(receipt.get("source_commit_sha") == source, "receipt_source_mismatch")
    require(receipt.get("archive_compression") == "stored", "archive_compression_mismatch")
    require(receipt.get("archive_bytes") == archive.stat().st_size and
            receipt.get("archive_sha256") == sha(archive), "archive_hash_or_size_mismatch")
    with zipfile.ZipFile(archive) as z:
        items = z.infolist()
        require(len(items) == receipt.get("archive_file_count"), "archive_file_count_mismatch")
        require(len(set(row.filename.casefold() for row in items)) == len(items),
                "duplicate_casefolded_archive_path")
        for row in items:
            path = row.filename
            require(path.startswith("mad4b-site-control-plane/") and
                    not path.endswith("/") and ".." not in Path(path).parts and
                    chr(92) not in path and
                    (row.external_attr >> 16) & 0o170000 == 0o100000 and
                    row.compress_type == zipfile.ZIP_STORED, "unsafe_archive_entry")
        require(z.testzip() is None, "archive_crc_mismatch")
        provenance = json.loads(z.read("mad4b-site-control-plane/MAD4B-BUILD-PROVENANCE.json"))
        require(provenance.get("source_commit_sha") == source and
                provenance.get("build_fingerprint") == receipt.get("build_fingerprint") and
                provenance.get("package_manifest_digest") == receipt.get("package_manifest_digest"),
                "embedded_provenance_mismatch")
        # Independently recompute every file hash and the producer's canonical
        # manifest digest from ZIP bytes. A valid CRC is not source integrity.
        rows = provenance.get("package_files")
        require(isinstance(rows, list) and len(rows) == receipt.get("manifest_file_count"),
                "embedded_manifest_count_mismatch")
        expected_names = {"mad4b-site-control-plane/MAD4B-BUILD-PROVENANCE.json"}
        canonical = []
        for entry in rows:
            require(isinstance(entry, dict), "embedded_manifest_row_invalid")
            name, digest, size = entry.get("path"), entry.get("sha256"), entry.get("bytes")
            require(isinstance(name, str) and name and
                    not name.startswith("/") and ".." not in Path(name).parts and
                    isinstance(digest, str) and len(digest) == 64 and
                    isinstance(size, int) and size >= 0, "embedded_manifest_row_invalid")
            member = "mad4b-site-control-plane/" + name
            require(member not in expected_names and member in z.namelist(),
                    "embedded_manifest_member_missing_or_duplicate")
            raw = z.read(member)
            require(len(raw) == size and hashlib.sha256(raw).hexdigest() == digest,
                    "embedded_manifest_member_hash_mismatch")
            expected_names.add(member)
            canonical.append(name.encode("utf-8") + bytes([0]) + str(size).encode("ascii") + bytes([0]) + digest.encode("ascii") + bytes([10]))
        require(set(z.namelist()) == expected_names, "unexpected_archive_members")
        manifest_sha = hashlib.sha256(b"".join(canonical)).hexdigest()
        require(manifest_sha == receipt.get("package_manifest_digest"),
                "computed_manifest_digest_mismatch")


def verify_git_package_bytes(root: Path, archive: Path, source: str) -> dict:
    """Compare archive bytes to the exact committed plugin tree, not its own claims.

    Technical source observation only: no signer, grant or installation authority.
    """
    require(SHA40.fullmatch(source) is not None, "invalid_exact_source_sha")
    try:
        fmt = command(["git", "rev-parse", "--show-object-format"], root, 15)
        require(fmt.returncode == 0 and fmt.stdout.strip() == "sha1", "git_object_format_unsupported")
        tree = command(["git", "rev-parse", source + "^{tree}"], root, 15)
        require(tree.returncode == 0 and SHA40.fullmatch(tree.stdout.strip()) is not None,
                "git_source_tree_unavailable")
        prefix = PLUGIN.as_posix() + "/"
        listing = subprocess.run(["git", "ls-tree", "-r", "-z", source, "--", prefix],
                                 cwd=root, capture_output=True, timeout=25, check=False)
        require(listing.returncode == 0, "git_source_tree_unavailable")
        expected = {}
        for entry in filter(None, listing.stdout.split(bytes([0]))):
            metadata, raw_path = entry.split(bytes([9]), 1)
            mode, kind, oid = metadata.decode("ascii").split()
            path = raw_path.decode("utf-8")
            require(path.startswith(prefix), "git_source_tree_path_invalid")
            rel = path[len(prefix):]
            if rel.startswith("tests/") or rel == "MAD4B-BUILD-PROVENANCE.json":
                continue
            require(kind == "blob" and mode in ("100644", "100755")
                    and SHA40.fullmatch(oid) is not None and rel not in expected,
                    "git_source_tree_entry_invalid")
            expected[rel] = oid
        require(bool(expected), "git_source_tree_empty")
        with zipfile.ZipFile(archive) as z:
            wrapper = "mad4b-site-control-plane/"
            names = z.namelist()
            require(len(names) == len(set(names)), "git_package_duplicate_member")
            require(set(names) == {wrapper + rel for rel in expected}
                    | {wrapper + "MAD4B-BUILD-PROVENANCE.json"},
                    "git_package_membership_mismatch")
            for rel, oid in expected.items():
                raw = z.read(wrapper + rel)
                blob = hashlib.sha1(b"blob " + str(len(raw)).encode("ascii") + bytes([0]) + raw).hexdigest()
                require(blob == oid, "git_package_blob_mismatch:" + rel)
    except (OSError, ValueError, UnicodeError, subprocess.TimeoutExpired, zipfile.BadZipFile) as exc:
        raise BuildBlocked("git_package_observation_unavailable") from exc
    return {"contract": "mad4b.local-git-archive-byte-review.v1",
            "source_commit_sha": source, "git_tree": tree.stdout.strip(),
            "source_blob_matches": len(expected), "archive_sha256": sha(archive),
            "observation_only": True, "release_authorized": False,
            "deployment_performed": False}


class PHPBuildEnvironment:
    """Exact source subtree, isolated and read-only. Never mount the VPS or Git metadata."""
    def __init__(self, root: Path, php: str):
        self.root = root.resolve(strict=True)
        self.source = self.root / PLUGIN
        require(self.source.is_dir() and self.source.resolve() == self.source,
                "php_source_mount_invalid")
        require("," not in str(self.source), "php_source_mount_invalid")
        self.native = php != "auto"
        self.binary = shutil.which(php if self.native else "docker")
        require(self.binary is not None, "php83_cli_required_before_packaging" if self.native
                else "isolated_php_runner_unavailable")
        if self.native:
            self.prefix = [self.binary]
        else:
            self.prefix = [self.binary, "run", "--rm", "--pull=never", "--network=none",
                           "--read-only", "--cap-drop=ALL", "--security-opt=no-new-privileges",
                           "--user=65534:65534", "--pids-limit=32", "--memory=192m",
                           "--cpus=0.75", "--mount",
                           f"type=bind,source={self.source},target={self.source},readonly",
                           "--workdir", str(self.source), "--entrypoint", "php", PHP_COMPAT_IMAGE]

    def run(self, args: list[str], timeout: int = 120) -> subprocess.CompletedProcess:
        return command(self.prefix + args, self.root, timeout)

    def version(self) -> str:
        try:
            result = self.run(["-r", "echo PHP_MAJOR_VERSION,'.',PHP_MINOR_VERSION;"], 30)
        except (OSError, subprocess.TimeoutExpired) as exc:
            raise BuildBlocked("php83_cli_unavailable") from exc
        require(result.returncode == 0 and result.stdout.strip() == PHP_COMPAT_VERSION,
                "php83_cli_version_required")
        return result.stdout.strip()

    def evidence(self) -> dict:
        return {"mode": "explicit_native_cli" if self.native else "isolated_readonly_source",
                "image": None if self.native else PHP_COMPAT_IMAGE,
                "source_mount_readonly": not self.native,
                "network_disabled": not self.native,
                "source_path": PLUGIN.as_posix()}


def require_php_syntax(root: Path, php: str = "auto", environment=None) -> dict:
    """Fail closed before writing an installable ZIP; test actual source paths."""
    env = environment if environment is not None else PHPBuildEnvironment(root, php)
    version = env.version()
    files = sorted((root / PLUGIN).rglob("*.php"))
    require(bool(files), "php_source_tree_empty")
    for item in files:
        require(item.is_file() and not item.is_symlink() and item.resolve() == item,
                "php_source_file_unsafe")
    # PHP 8.3 supports multi-file lint. Check exit AND exact per-file output.
    for offset in range(0, len(files), PHP_LINT_BATCH):
        batch = files[offset:offset + PHP_LINT_BATCH]
        try:
            result = env.run(["-l", *map(str, batch)], 120)
        except (OSError, subprocess.TimeoutExpired) as exc:
            raise BuildBlocked("php_syntax_lint_unavailable") from exc
        expected = ["No syntax errors detected in " + str(item) for item in batch]
        require(result.returncode == 0 and result.stdout.splitlines() == expected,
                "php_syntax_invalid_or_incomplete:" + batch[0].relative_to(root).as_posix())
    return {"state": "PASS", "php_version": version, "files_checked": len(files),
            "complete_lint": True, "execution_environment": env.evidence()}


def native_checks(root: Path, php: str = "auto", environment=None, syntax=None) -> dict:
    """Observed local execution; never a signer-approved release certificate."""
    env = environment if environment is not None else PHPBuildEnvironment(root, php)
    syntax = syntax if syntax is not None else require_php_syntax(root, php, env)
    checks = [{"gate": "php83_tree_syntax", **syntax}]
    for filename in TESTS:
        f = root / PLUGIN / "tests" / filename
        state = "BLOCKED"
        if f.is_file() and not f.is_symlink() and f.resolve() == f:
            try:
                result = env.run([str(f)], 120)
                state = "PASS" if result.returncode == 0 else "FAIL"
            except (OSError, subprocess.TimeoutExpired):
                pass
        checks.append({"gate": filename, "state": state})
    return {"checks": checks,
            "local_tests_passed": all(x["state"] == "PASS" for x in checks),
            "release_certified": False, "staging_certified": False,
              "target_certification_state": "NOT_EVALUATED",
            "external_runner_trust_verified": False}


def build(root: Path, output: Path, source: str, adapter: Path,
          *, run_tests: bool = False, php: str = "auto") -> dict:
    root = root.resolve(strict=True)
    # Check symlinks BEFORE resolve(), otherwise it hides a redirected path.
    require(not output.is_symlink() and not adapter.is_symlink(),
            "symlinked_output_or_adapter_denied")
    output = output.resolve()
    adapter = adapter.resolve()
    require(not output.is_relative_to(root),
            "output_must_be_outside_source_checkout")
    source_identity(root, source)
    version, adapter_sha = certified_adapter(root, adapter)
    plugin = root / PLUGIN
    main = (plugin / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
    hit = VERSION.search(main)
    require(hit is not None, "plugin_version_missing")
    plugin_version = hit.group(1)
    require((root / CANONICAL_BUILDER).is_file(), "canonical_builder_missing")
    environment = PHPBuildEnvironment(root, php)
    syntax_check = require_php_syntax(root, php, environment)
    require(not output.exists() or not any(output.iterdir()), "output_must_be_empty")
    output.mkdir(parents=True, exist_ok=True)
    # The plugin source is never edited by the provenance producer.
    with tempfile.TemporaryDirectory(prefix="mad4b-standalone-") as tmp:
        stage = Path(tmp) / "mad4b-site-control-plane"
        shutil.copytree(plugin, stage, symlinks=True)
        shutil.rmtree(stage / "tests", ignore_errors=True)
        archive = output / ("mad4b-site-control-plane-" + source + ".zip")
        receipt_file = output / "CANONICAL-PACKAGE-RECEIPT.json"
        cmd = [sys.executable, str(root / CANONICAL_BUILDER),
               "--root", str(stage), "--output-zip", str(archive),
               "--version", plugin_version, "--source-sha", source,
               "--adapter-version", version, "--adapter-sha", adapter_sha,
               "--receipt-output", str(receipt_file),
               "--provenance-output", str(output / "MAD4B-BUILD-PROVENANCE.json"),
               "--build-fingerprint-output", str(output / "BUILD-FINGERPRINT.txt"),
               "--manifest-digest-output", str(output / "PACKAGE-MANIFEST-DIGEST.txt")]
        try:
            result = command(cmd, root, 180)
        except (OSError, subprocess.TimeoutExpired) as exc:
            raise BuildBlocked("canonical_builder_unavailable") from exc
        require(result.returncode == 0 and archive.is_file() and receipt_file.is_file(),
                "canonical_builder_failed")
        receipt = json.loads(receipt_file.read_text(encoding="utf-8"))
        verify_zip(archive, receipt, source)
        git_byte_review = verify_git_package_bytes(root, archive, source)
        require(archive.stat().st_size <= MAX_STAGING_PACKAGE_BYTES,
                "package_exceeds_staging_upload_limit")
    source_identity(root, source)
    result = {"contract": CONTRACT, "source_commit_sha": source,
              "profile": "local-checks" if run_tests else "build-only",
              "build_state": "BUILT_UNVERIFIED", "zip_filename": archive.name,
              "archive_sha256": sha(archive), "archive_bytes": archive.stat().st_size,
              "build_fingerprint": receipt["build_fingerprint"],
              "package_manifest_digest": receipt["package_manifest_digest"],
              "certified_adapter_version": version, "certified_adapter_sha256": adapter_sha,
              "canonical_package_receipt": receipt_file.name,
              "git_package_byte_review": git_byte_review,
              "php83_syntax_gate": syntax_check,
              "tests": native_checks(root, php, environment, syntax_check) if run_tests else
                  {"checks": [], "local_tests_passed": False, "release_certified": False},
              "github_ci_certified": False, "staging_certified": False,
              "target_certification_state": "NOT_EVALUATED",
              "production_authorized": False, "publish_authorized": False,
              "mcp_install_performed": False,
              "next_step": "independent_owner_review_and_source_bound_evidence"}
    (output / "STANDALONE-BUILD-REPORT.json").write_text(
        json.dumps(result, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    return result


def resume_unsigned_build(root, output, source, adapter):
    """Recheck an existing exact local build; no mandatory gate is reused."""
    from mad4b_standalone_evidence import build_evidence_reuse_review
    require(output.is_dir() and not output.is_symlink() and output.resolve()==output.absolute()
            and not output.resolve().is_relative_to(root), "resume_output_invalid")
    receipt_path = output / "CANONICAL-PACKAGE-RECEIPT.json"
    report_path = output / "STANDALONE-BUILD-REPORT.json"
    archive = output / ("mad4b-site-control-plane-" + source + ".zip")
    for path in (receipt_path, report_path, archive):
        require(path.is_file() and not path.is_symlink(), "resume_build_artifact_missing")
    require(receipt_path.stat().st_size <= 65536 and report_path.stat().st_size <= 65536
            and archive.stat().st_size <= MAX_STAGING_PACKAGE_BYTES, "resume_artifact_budget_exceeded")
    receipt = json.loads(receipt_path.read_text())
    verify_zip(archive, receipt, source)
    verify_git_package_bytes(root, archive, source)
    prior = build_evidence_reuse_review(root, source, archive, receipt)
    require(prior["state"] == "EXACT_LOCAL_BUILD_OBSERVATIONS_MATCHED", "resume_build_observation_invalid")
    report = json.loads(report_path.read_text())
    version, digest = certified_adapter(root, adapter)
    require(report.get("certified_adapter_version") == version and
            report.get("certified_adapter_sha256") == digest, "resume_adapter_changed")
    require(prior["report_sha256"] == sha(report_path), "resume_build_report_changed")
    source_identity(root, source)
    return report


def retained_qualification_observation(root, output, report):
    """Read an existing exact evidence bundle without reissuing any verdict."""
    from mad4b_standalone_evidence import CONTRACT as EVIDENCE_CONTRACT, GATES, qualification
    source = report["source_commit_sha"]
    source_identity(root, source)
    archive = output / ("mad4b-site-control-plane-" + source + ".zip")
    receipt_path = output / "CANONICAL-PACKAGE-RECEIPT.json"
    dest = output / "technical-evidence"
    path = dest / "NATIVE-TEST-EVIDENCE-BUNDLE.json"
    gates_path = dest / "GATE-RESULTS.json"
    require(dest.is_dir() and not dest.is_symlink(), "retained_evidence_directory_invalid")
    for f,limit in ((path,2*1024*1024),(gates_path,65536),(receipt_path,65536),(archive,MAX_STAGING_PACKAGE_BYTES)):
        require(f.is_file() and not f.is_symlink() and 0 < f.stat().st_size <= limit,
                "retained_evidence_artifact_invalid")
    receipt = json.loads(receipt_path.read_text())
    verify_zip(archive, receipt, source)
    raw = path.read_bytes()
    notes = json.loads(raw)
    gates = json.loads(gates_path.read_text())
    review = qualification(gates, notes)
    require(notes.get("contract") == EVIDENCE_CONTRACT and
            notes.get("evidence_state") == "OBSERVED_NOT_SIGNED" and
            notes.get("source_commit_sha") == source and
            notes.get("archive_sha256") == report["archive_sha256"] == sha(archive) and
            all(notes.get(k) == receipt.get(k) == report.get(k)
                for k in ("build_fingerprint", "package_manifest_digest")) and
            all(notes.get(k) is False for k in ("trusted_signer_verified", "github_ci_certified",
                "staging_certified", "production_authorized", "authorizing")) and
            set(gates) == set(GATES) and notes.get("gate_results") == gates and
            review["exact_gate_contract_verified"] is True and
            notes.get("technical_release_review") == review,
            "retained_evidence_identity_mismatch")
    source_identity(root, source)
    return {"state": "RETAINED_TECHNICAL_OBSERVATION",
            "previous_state": review["state"], "source_commit_sha": source,
            "archive_sha256": report["archive_sha256"], "gate_results": gates,
            "evidence_bundle_sha256": hashlib.sha256(raw).hexdigest(),
            "fresh_qualification_performed": False,
            "mandatory_gate_reuse_authorized": False, "release_registered": False,
            "release_certified": False, "authorizing": False}


def qualify_unsigned_build(root, output, report, *, php74=None):
    """Execute the original technical evidence CLI; never register or publish."""
    source = report["source_commit_sha"]
    source_identity(root, source)
    archive = output / ("mad4b-site-control-plane-" + source + ".zip")
    receipt = output / "CANONICAL-PACKAGE-RECEIPT.json"
    require(archive.is_file() and not archive.is_symlink() and
            receipt.is_file() and not receipt.is_symlink(), "qualification_build_artifacts_missing")
    require(sha(archive) == report["archive_sha256"], "qualification_archive_changed")
    verify_zip(archive, json.loads(receipt.read_text()), source)
    dest = output / "technical-evidence"
    require(not dest.is_symlink() and (not dest.exists() or
            (dest.is_dir() and not any(dest.iterdir()))), "qualification_output_must_be_empty")
    argv = [sys.executable, "-B", str(Path(__file__).resolve().with_name("mad4b_standalone_evidence.py")),
            "--repo-root", str(root), "--expected-head", source, "--zip", str(archive),
            "--receipt", str(receipt), "--output-dir", str(dest)]
    if php74 is not None:
        argv.extend(["--php74", php74])
    try:
        result = command(argv, root, 1800)
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise BuildBlocked("original_technical_evidence_unavailable") from exc
    path = dest / "NATIVE-TEST-EVIDENCE-BUNDLE.json"
    require(result.returncode in (0, 2) and path.is_file() and not path.is_symlink()
            and 0 < path.stat().st_size <= 2*1024*1024, "original_technical_evidence_missing")
    notes = json.loads(path.read_text())
    from mad4b_standalone_evidence import qualification
    gates = notes.get("gate_results", {})
    review = qualification(gates, notes)
    require(notes.get("source_commit_sha") == source and
            notes.get("archive_sha256") == report["archive_sha256"] and
            notes.get("technical_release_review") == review and
            (result.returncode == 0) == review["eligible_for_independent_release_review"],
            "original_technical_evidence_identity_mismatch")
    source_identity(root, source)
    return {"state": review["state"], "source_commit_sha": source,
            "archive_sha256": report["archive_sha256"], "gate_results": gates,
            "evidence_bundle_sha256": sha(path), "release_registered": False,
            "release_certified": False, "authorizing": False}


def selected_build(root: Path, output: Path, adapter: Path, *,
                   run_tests: bool = False, php: str = "auto", read_selection=None, resume=False, qualify_local=False, php74=None) -> dict:
    """Use the original central source reader for an explicit unsigned build.

    The caller supplies a clean, exact checkout. Do not update the live
    selection, register a release candidate, or authorize installation.
    """
    from mad4b_local_release_router import selected_source_status, RouteBlocked
    reader = read_selection or selected_source_status
    try:
        selected = reader()
    except RouteBlocked as exc:
        if str(exc) == "central_source_observation_deferred":
            raise BuildDeferred("selected_source_read_deferred") from exc
        raise BuildBlocked("original_selected_source_unavailable:" + str(exc)) from exc
    except (OSError, ValueError, KeyError, subprocess.SubprocessError) as exc:
        raise BuildBlocked("original_selected_source_unavailable") from exc
    source = selected.get("source_commit_sha", "")
    require(selected.get("contract") == "mad4b.selected-control-plane-source-status.v1"
            and isinstance(source, str) and SHA40.fullmatch(source) is not None
            and selected.get("observation_only") is True
            and all(selected.get(k) is False for k in ("authorizing", "write_authorized", "release_certified")),
            "original_selected_source_invalid")
    source_identity(root, source)
    if resume:
        require(run_tests and php == "auto", "resume_requires_original_isolated_local_checks")
        report = resume_unsigned_build(root, output, source, adapter)
    else:
        report = build(root, output, source, adapter, run_tests=run_tests, php=php)
    local_review = None
    if qualify_local:
        dest = output / "technical-evidence"
        if resume and (dest.exists() or dest.is_symlink()):
            local_review = retained_qualification_observation(root, output, report)
        else:
            local_review = qualify_unsigned_build(root, output, report, php74=php74)
    try:
        current = reader()
    except RouteBlocked as exc:
        if str(exc) == "central_source_observation_deferred":
            raise BuildDeferred("selected_source_recheck_deferred_unsigned_build_retained") from exc
        raise BuildBlocked("selected_source_recheck_unavailable_unsigned_build_only:" + str(exc)) from exc
    except (OSError, ValueError, KeyError, subprocess.SubprocessError) as exc:
        raise BuildBlocked("selected_source_recheck_unavailable_unsigned_build_only") from exc
    require(current == selected, "selected_source_changed_during_build_unsigned_build_only")
    # The original build report remains unchanged. This observation binds
    # its exact archive to the selection, without conferring any authority.
    observation = {"contract": "mad4b.selected-source-build-observation.v1",
                   "source_commit_sha": source, "source_generation": selected["source_generation"],
                   "selected_ref": selected["selected_ref"], "archive_sha256": report["archive_sha256"],
                   "build_report_sha256": sha(output / "STANDALONE-BUILD-REPORT.json"),
                   "state": "EXACT_SELECTED_SOURCE_BUILT_UNVERIFIED",
                   "release_registered": False, "release_certified": False,
                   "installation_authorized": False, "authorizing": False}
    (output / "SELECTED-SOURCE-BUILD-OBSERVATION.json").write_text(
        json.dumps(observation, sort_keys=True, indent=2) + "\n", encoding="utf-8")
    result = {**report, "selected_source_build_observation": observation}
    if local_review is not None:
        result["local_technical_qualification"] = local_review
    return result


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--repo-root", type=Path, required=True)
    mode = p.add_mutually_exclusive_group(required=True)
    mode.add_argument("--expected-head")
    mode.add_argument("--selected-source", action="store_true", help="Resolve exact current central selection before and after unsigned build")
    p.add_argument("--qualify-local", action="store_true", help="Run the original local technical evidence engine after an unsigned build")
    p.add_argument("--php74", help="Explicit trusted PHP 7.4 CLI for local technical evidence")
    p.add_argument("--resume-selected-build", action="store_true", help="Reverify an existing exact unsigned local-checks build after a deferred selection recheck")
    p.add_argument("--adapter-archive", type=Path, required=True)
    p.add_argument("--output-dir", type=Path, required=True)
    p.add_argument("--profile", choices=("build-only", "local-checks"), default="build-only")
    p.add_argument("--php", default="auto", help="Pinned local isolated PHP 8.3; explicit trusted CLI override")
    args = p.parse_args()
    try:
        require(not args.resume_selected_build or args.selected_source, "resume_requires_selected_source")
        if args.selected_source:
            report = selected_build(args.repo_root.resolve(strict=True), args.output_dir,
                                    args.adapter_archive, run_tests=args.profile == "local-checks",
                                    php=args.php, resume=args.resume_selected_build,
                                    qualify_local=args.qualify_local, php74=args.php74)
        else:
            report = build(args.repo_root, args.output_dir, args.expected_head,
                           args.adapter_archive, run_tests=args.profile == "local-checks",
                           php=args.php)
            if args.qualify_local:
                report["local_technical_qualification"] = qualify_unsigned_build(
                    args.repo_root.resolve(strict=True), args.output_dir, report, php74=args.php74)
    except BuildDeferred as exc:
        print("DEFERRED: " + str(exc), file=sys.stderr)
        return 75
    except (BuildBlocked, FileNotFoundError, ValueError, json.JSONDecodeError,
            KeyError, zipfile.BadZipFile, OSError) as exc:
        print("BLOCKED: " + (str(exc) if isinstance(exc, BuildBlocked)
                             else type(exc).__name__), file=sys.stderr)
        return 2
    print(json.dumps(report, indent=2, sort_keys=True))
    if args.qualify_local and report["local_technical_qualification"]["state"] != "TECHNICALLY_VALIDATED":
        return 2
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
