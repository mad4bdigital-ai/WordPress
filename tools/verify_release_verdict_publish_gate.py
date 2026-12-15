#!/usr/bin/env python3
from pathlib import Path
import re

workflow = Path(".github/workflows/mad4b-release-verdict.yml")
text = workflow.read_text(encoding="utf-8")
errors = []

def require(condition: bool, message: str) -> None:
    if not condition:
        errors.append(message)

require(
    "artifact_required: ${{ steps.emit_verdict.outputs.artifact_required }}" in text,
    "verdict job must expose artifact_required from emit_verdict",
)
require(
    re.search(
        r"(?ms)^      - name: Emit machine-readable release verdict\n"
        r"        id: emit_verdict\n",
        text,
    ) is not None,
    "machine-readable verdict step must have id=emit_verdict",
)
require(
    "fh.write('artifact_required=' + ('true' if artifact_required else 'false') + '\\n')" in text,
    "verdict step must publish artifact_required to GITHUB_OUTPUT",
)

marker = "  publish-control-plane-update-channel:\n"
require(text.count(marker) == 1, "publish-control-plane-update-channel job must exist exactly once")
publish = text.split(marker, 1)[1] if marker in text else ""

for required in (
    "needs:\n      - verdict",
    "github.event_name == 'push'",
    "github.ref == 'refs/heads/master'",
    "needs.verdict.result == 'success'",
    "needs.verdict.outputs.artifact_required == 'true'",
):
    require(required in publish, f"publish job missing gate: {required}")

require(
    "Resolve exact successful canonical package run" in publish,
    "artifact-required publish path must retain exact package discovery",
)

component_marker = "  attest-master-component-evidence:\n"
require(text.count(component_marker) == 1, "component evidence job must exist exactly once")
component = text.split(component_marker, 1)[1].split("\n  publish-master-component-evidence:", 1)[0] if component_marker in text else ""
for required in (
    "needs: verdict", "github.event_name == 'push'",
    "github.ref == 'refs/heads/master'", "needs.verdict.result == 'success'",
    "ref: ${{ github.event.pull_request.head.sha || github.sha }}",
    "persist-credentials: false", "--retrieve-original-packages",
    "actions/attest-build-provenance@v2", "gh attestation verify",
    "--source-ref refs/heads/master", '--signer-digest "$SOURCE_SHA"',
    "--deny-self-hosted-runners", "if-no-files-found: error",
):
    require(required in component, f"component evidence gate missing: {required}")
require("contents: write" not in component, "evidence job must not have release write authority")
require("gh release upload" not in component, "evidence job must not publish an unqualified release")

distribution_marker = "  publish-master-component-evidence:\n"
require(text.count(distribution_marker) == 1, "component publication job must exist exactly once")
distribution = text.split(distribution_marker, 1)[1].split("\n  attest-historical-master-components:", 1)[0] if distribution_marker in text else ""
for required in (
    "needs: attest-master-component-evidence", "github.event_name == 'push'",
    "github.ref == 'refs/heads/master'", "needs.attest-master-component-evidence.result == 'success'",
    "needs.attest-master-component-evidence.outputs.count != '0'",
    "UPDATE_TAG: mad4b-site-control-plane-update-channel",
    "--attested-evidence", "--attestation-bundle", "--distribution-dir",
    "gh release upload", "gh release download", 'cmp "$out/$name" "$readback/$name"',
    "git/ref/heads/master", "persist-credentials: false",
):
    require(required in distribution, f"component distribution gate missing: {required}")
require("--clobber" not in distribution, "component distribution must not overwrite prior assets")
require("gh release create" not in distribution, "component distribution must reuse existing channel")

historical_marker = "  attest-historical-master-components:\n"
historical_publish_marker = "  publish-historical-master-components:\n"
require(text.count(historical_marker) == 1, "historical attestation job must exist exactly once")
require(text.count(historical_publish_marker) == 1, "historical publication job must exist exactly once")
historical = text.split(historical_marker, 1)[1].split(historical_publish_marker, 1)[0] if historical_marker in text else ""
historical_publish = text.split(historical_publish_marker, 1)[1].split("\n  attest-first-party-dfsb:", 1)[0] if historical_publish_marker in text else ""
for required in (
    "needs: verdict", "github.event_name == 'push'", "github.ref == 'refs/heads/master'",
    "needs.verdict.result == 'success'", "persist-credentials: false",
    "--historical-intake", "--historical-export-dir", '--master "$SOURCE_SHA"',
    "actions/attest-build-provenance@v2", "historical-receipt.json",
    "MAD4B-RELEASE-VERDICT.json", "if-no-files-found: error",
):
    require(required in historical, f"historical evidence gate missing: {required}")
require("contents: write" not in historical and "gh release upload" not in historical,
        "historical attestation must not write release assets")
for required in (
    "needs: attest-historical-master-components", "github.event_name == 'push'",
    "github.ref == 'refs/heads/master'", "needs.attest-historical-master-components.result == 'success'",
    "needs.attest-historical-master-components.outputs.count != '0'",
    "UPDATE_TAG: mad4b-site-control-plane-update-channel", "--historical-distribution-input",
    "--attestation-bundle", "--distribution-dir", "git/ref/heads/master", "persist-credentials: false",
    "--published-historical-evidence", "--published-assets-dir", ".signature_verified == true",
    ".deployment_authorized == false", ".provider_certificate_issued == false",
    "gh release upload", "gh release download", 'cmp "$out/$name" "$readback/$name"',
):
    require(required in historical_publish, f"historical publication gate missing: {required}")
require("--clobber" not in historical_publish and "gh release create" not in historical_publish,
        "historical publication must preserve immutable release assets")
require("id-token: write" not in historical_publish and "attestations: write" not in historical_publish,
        "historical publisher cannot issue new attestation")

if errors:
    raise SystemExit("\n".join(f"release verdict publish-gate contract: FAIL: {e}" for e in errors))

print("release verdict publish-gate contract: PASS")

# Execute the exact embedded adapter validation, never the publication steps.
import hashlib
import json
import tempfile
import textwrap
import zipfile

start = "          # The already verified exact Control Plane ZIP binds the reviewed"
end = "          runtime_release_set = {"
block = text.split(start, 1)[1].split(end, 1)[0]
block = compile(textwrap.dedent(start + block), "<adapter-artifact-gate>", "exec")
config = Path("wp-content/plugins/mad4b-site-control-plane/config")
catalog = json.loads((config / "certified-provider-profiles.json").read_text())
policy = json.loads((config / "runtime-release-policy.json").read_text())

def scenario(version, url, mutation=None):
    with tempfile.TemporaryDirectory(prefix="mad4b-adapter-gate-") as temp:
        root = Path(temp)
        control = root / "control.zip"
        data = b"isolated adapter artifact for release gate regression"
        archive = root / f"mcp-adapter-{version}.zip"
        archive.write_bytes(data)
        digest = hashlib.sha256(data).hexdigest()
        cat = json.loads(json.dumps(catalog))
        pol = json.loads(json.dumps(policy))
        prof = cat["providers"]["mcp_adapter"][version]
        prof.update(version=version, archive_sha256=digest, archive_bytes=len(data), package_url=url)
        env = dict(root=root, control=control, adapter_version=version,
                   adapter_sha=digest, adapter_bytes=len(data), adapter_url=url,
                   hashlib=hashlib, json=json)
        if mutation:
            mutation(cat, pol, prof, env, archive)
        with zipfile.ZipFile(control, "w") as z:
            base = "mad4b-site-control-plane/config/"
            z.writestr(base + "certified-provider-profiles.json", json.dumps(cat))
            z.writestr(base + "runtime-release-policy.json", json.dumps(pol))
        exec(block, env)

urls = {v: p["package_url"] for v, p in catalog["providers"]["mcp_adapter"].items()}
for v in ("0.7.0", "0.7.1"):
    scenario(v, urls[v])
    print("PASS certified source shape " + v)
cases = [
    ("unreviewed URL", lambda c,p,r,e,a: e.update(adapter_url="https://example.invalid/plugin.zip")),
    ("catalog digest mismatch", lambda c,p,r,e,a: r.update(archive_sha256="0"*64)),
    ("catalog size mismatch", lambda c,p,r,e,a: r.update(archive_bytes=e["adapter_bytes"]+1)),
    ("catalog policy mismatch", lambda c,p,r,e,a: p.update(provider="unknown")),
    ("unknown profile", lambda c,p,r,e,a: c["providers"]["mcp_adapter"].pop(e["adapter_version"])),
    ("tampered package", lambda c,p,r,e,a: a.write_bytes(b"x"*e["adapter_bytes"])),
    ("missing package", lambda c,p,r,e,a: a.unlink()),
    ("arbitrary catalog URL", lambda c,p,r,e,a: (r.update(package_url="https://example.invalid/plugin.zip"),e.update(adapter_url="https://example.invalid/plugin.zip"))),
]
for name, mutation in cases:
    try:
        scenario("0.7.1", urls["0.7.1"], mutation)
    except SystemExit:
        print("PASS rejected " + name)
    else:
        raise SystemExit("FAIL adapter gate accepted " + name)
