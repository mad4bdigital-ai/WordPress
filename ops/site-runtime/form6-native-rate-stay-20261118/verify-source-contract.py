#!/usr/bin/env python3
"""Offline exact-version + guardrail check for native Form #6 rate/stay assets."""
from pathlib import Path
import hashlib
import json

root = Path(__file__).resolve().parents[3]
import argparse

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--candidate", action="store_true", help="Verify source-only integration candidate, not historical live parity")
args = parser.parse_args()
historical_bytes = (Path(__file__).parent / "manifest.json").read_bytes()
historical = json.loads(historical_bytes)
assert historical["contract"] == "mad4b.site-runtime.form6-native-rate-stay-parity.v1"
assert historical["deployment_allowed_by_this_manifest"] is False
manifest = historical
if args.candidate:
    manifest = json.loads((Path(__file__).parent / "integration-candidate.json").read_text())
    assert manifest["contract"] == "mad4b.site-runtime.form6-native-rate-stay-candidate.v1"
    assert manifest["historical_manifest_sha256"] == hashlib.sha256(historical_bytes).hexdigest()
    assert manifest["state"] == "source-only-candidate"
    assert manifest["runtime_installed"] is False and manifest["live_parity_verified"] is False
    assert manifest["github_merge_is_release"] is False
    assert manifest["runtime_acceptance"] == "pending"
    assert set(manifest["files"]) == set(historical["files"])
    assert sorted(manifest["changed_paths"]) == sorted(p for p in manifest["files"] if manifest["files"][p] != historical["files"][p])
assert manifest["deployment_allowed_by_this_manifest"] is False
expected = manifest["files"]
assert len(expected) == 3, "Only the three scoped presentation assets are eligible for this check"
assert set(manifest["canonical_runtime_relative_paths"]) == set(expected)
base = Path(__file__).parent
def archive_sources(record):
    sources = {}
    for rel, digest in record["files"].items():
        assert rel.startswith("wp-content/mu-plugins/") and ".." not in Path(rel).parts
        assert len(digest) == 64 and all(c in "0123456789abcdef" for c in digest)
        path = base / "archive" / digest / Path(rel).name
        assert path.is_file() and not path.is_symlink(), f"HISTORICAL_ARCHIVE_MISSING: {rel}"
        data = path.read_bytes()
        assert hashlib.sha256(data).hexdigest() == digest, f"HISTORICAL_SOURCE_SHA_MISMATCH: {rel}"
        sources[Path(rel).name] = data.decode()
    return sources

historical_sources = archive_sources(historical)
sources = archive_sources(manifest)
options = sources["options.js"]
quote = sources["presentation-fluent-quote-v1.js"]
css = sources["presentation-pricing-basis-v1.css"]

for part in (
    "function soleProperty", "function reconcileFromBroker",
    "function autoSelectSoleStages", "SharedPresentationSelectionV1",
    "booking-option-selection-change", "sole_property_rate_selection",
    "is-fixed-choice", "aria-checked"
):
    assert part in options, f"SINGLE_STAY_SELECTION_REGRESSION: {part}"
for part in (
    "renderOriginalPriceChoices", "nativeTierAvailable",
    "SharedPresentationSelectionV1", "shared-stay-source-selection",
    "sole_property_form_projection", "state.occupancy.value=''",
    "setVisible(row,values.length!==1)", "setVisible(unitLabel",
    "setVisible(boardLabel", "setVisible(roomsLabel",
    "stayOptionsEndpoint", "Number of rooms"
):
    assert part in quote, f"FORM_RATE_DYNAMIC_OPTIONS_REGRESSION: {part}"
for part in (
    ".shared-stay-source-selection,.shared-stay-row,.shared-stay-field",
    ")[hidden] {display:none !important;}",
    ".mad4b-native-tier-choice[aria-pressed=",
    ".mad4b-native-tier-choice:focus-visible"
):
    assert part in css, f"FORM_OPTION_VISIBILITY_REGRESSION: {part}"
assert all(Path(p).suffix in {".js", ".css"} for p in expected)
if args.candidate:
    for part in ("shared.form6.stay-ui.v1", "verified_catalog_only", "const visibleStages=stages.filter(needsStayDetail);", "for(const stage of visibleStages)", "if(!units.length)", "state.stayCatalog.delete(token);"):
        assert part in quote, f"FORM_RATE_VERIFIED_CATALOG_REGRESSION: {part}"
    # The v1 candidate remains immutable evidence. The current native source
    # has a separate versioned contract and still must pass all applicable
    # historical guardrails, the strict native rules, and the absence of retired shared MU copies.
    current = json.loads((base / "native-integration-candidate-v2.json").read_bytes())
    assert current["contract"] == "mad4b.site-runtime.form6-native-rate-stay-candidate.v2"
    assert current["predecessor_manifest_sha256"] == hashlib.sha256((base / "integration-candidate.json").read_bytes()).hexdigest()
    assert current["historical_manifest_sha256"] == hashlib.sha256(historical_bytes).hexdigest()
    assert current["state"] == "source-only-candidate" and current["runtime_acceptance"] == "pending"
    for field in ("runtime_installed", "live_parity_verified", "github_merge_is_release", "deployment_allowed_by_this_manifest"):
        assert current[field] is False
    native_prefix = "wp-content/plugins/mad4b-commerce/legacy-mu-tree/"
    native_paths = {rel: rel.replace("wp-content/mu-plugins/", native_prefix, 1) for rel in expected}
    assert set(current["files"]) == set(native_paths.values())
    active = {}
    for legacy, native in native_paths.items():
        path = root / native
        assert path.is_file() and not path.is_symlink()
        data = path.read_bytes()
        assert hashlib.sha256(data).hexdigest() == current["files"][native], f"NATIVE_SOURCE_SHA_MISMATCH: {native}"
        retired = root / legacy
        assert not retired.exists() and not retired.is_symlink(), f"RETIRED_MU_ASSET_REINTRODUCED: {legacy}"
        active[Path(native).name] = data.decode()
    # Exact preserved CSS/selection bytes, and the improved quote retains the
    # predecessor's behavioral markers while adding stricter native ownership.
    # Permit only the contextual label insertion and generic empty state.
    anchor = "  const fixed=enabled&&soleProperty(id);\n"
    assert options.count(anchor) == 1
    labels = "  if(!id.list.hasAttribute('data-vessel-config')&&id.list.dataset.stayCopy){\n   const copy=JSON.parse(id.list.dataset.stayCopy);\n   const words=copy.words[copy.kinds[id.optionId]]||copy.words.stay;\n   const title=item.querySelector('.mad4b-choice-title');\n   if(title){\n    let label=item.querySelector('[data-stay-action]');\n    if(!label){label=document.createElement('span');label.dataset.stayAction='';label.style.cssText='font:inherit;font-size:14px;text-decoration:underline;cursor:pointer';title.after(label)}\n    const text=active?words.remove:words.choose;\n    if(label.textContent!==text)label.textContent=text;\n    label.hidden=!enabled||fixed;\n   }\n  }\n"
    expected_options = options.replace(anchor, anchor + labels).replace("No eligible hotel options", "No eligible accommodation options")
    active_options = active["options.js"]
    for part in (
        "function resolveTourId()",
        "function owner(id)",
        "document.dispatchEvent(new CustomEvent('rate-selection-request',{detail}));",
        "if(!activeContext(id)){",
        "if(item.closest('[data-vessel-config]')){",
        "No eligible accommodation options",
        "const waitBroker=()=>{",
        "label.dataset.stayAction=''",
    ):
        assert part in active_options, f"CURRENT_OPTIONS_GUARDRAIL_MISSING: {part}"
    assert active["presentation-pricing-basis-v1.css"] == css
    active_quote = active["presentation-fluent-quote-v1.js"]
    for part in ("renderOriginalPriceChoices", "nativeTierAvailable", "SharedPresentationSelectionV1",
                 "shared-stay-source-selection", "sole_property_form_projection", "state.occupancy.value=best;",
                 "setVisible(row,true)", "const sole=values.length===1;", "promptOpt.disabled=sole;promptOpt.hidden=sole;",
                 "if(control.value!==soleVal)control.value=soleVal;", "control.setAttribute('aria-readonly','true')",
                 "row.dataset.soleIncluded='1'", "control.removeAttribute('aria-readonly')", "delete row.dataset.soleIncluded", "setVisible(unitLabel", "setVisible(boardLabel",
                 "setVisible(roomsLabel", "stayOptionsEndpoint", "Number of rooms", "shared.form6.stay-ui.v1",
                 "verified_catalog_only", "const visibleStages=stages.filter(needsStayDetail);",
                 "for(const stage of visibleStages)", "if(!units.length)", "state.stayCatalog.delete(token);",
                 "eligibleNativeRate", "nativeRateButtonsCover", "appliedDateReadyForQuote(form)",
                 "if(asRateId(broker.getSnapshot().selectedRateId)!==identity.rate)return;"):
        assert part in active_quote, f"CURRENT_NATIVE_GUARDRAIL_MISSING: {part}"
    print("FORM6_NATIVE_STAY_CANDIDATE_SOURCE_CONTRACT_PASS", len(expected), "archived v1 + current v2 verified; live parity pending")
else:
    print("FORM6_NATIVE_STAY_SOURCE_CONTRACT_PASS", len(expected), "archived historical sha256-pinned assets; not current live parity")
