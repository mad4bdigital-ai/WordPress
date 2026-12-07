#!/usr/bin/env python3
"""Review-only DFSB current signed source pin and historical RC15 evidence, never install authorization."""
import json
from pathlib import Path

ROOT=Path(__file__).resolve().parents[4]
reg=json.loads((ROOT/"wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json").read_text())
sources=reg["sources"]
assert reg["default_execution"]=="deny_until_exact_artifact_certified"
# The registry now contains multiple provider families. Keep global ID
# uniqueness, then enforce the exact two DFSB identities independently.
by_id={s["id"]: s for s in sources}
assert len(by_id)==len(sources), "Duplicate cross-plugin source identity"
dfsb_ids={"etg-dynamic-filter-seo-bridge","dynamic-filter-seo-bridge"}
assert dfsb_ids <= by_id.keys(), "Missing reviewed DFSB source"
assert {s["id"] for s in sources if s["provider_id"] in dfsb_ids}==dfsb_ids, "Ambiguous DFSB provider identity"
legacy=by_id["etg-dynamic-filter-seo-bridge"]
neutral=by_id["dynamic-filter-seo-bridge"]
assert legacy["review_state"]=="legacy_retirement_pending"
assert legacy["replacement_source_id"]==neutral["id"]
assert legacy["candidate_state"]=="REVIEW_ONLY_SOURCE_PINNED"
assert legacy["package_certification"]=="pending"
assert all(legacy[x]=="" for x in
   ("source_commit_sha","artifact_sha256","artifact_version","production_promotion_attestation"))
assert legacy["candidate_source_commit_sha"]=="76ef918d8485c42e92dd38b3725efd4de5471556"
assert legacy["candidate_artifact_version"]=="0.4.0-alpha.13"
assert legacy["provider_id"]=="etg-dynamic-filter-seo-bridge"
assert neutral["provider_id"]=="dynamic-filter-seo-bridge"
assert neutral["plugin_file"]=="dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php"
assert neutral["candidate_source_commit_sha"]=="cfd0469bf62420467392f61513432a8a2ed75fc1"
assert neutral["candidate_artifact_version"]=="0.4.18"
assert neutral["build_contract"]=="dfsb-release-review.v1"
assert neutral["candidate_archive_sha256"]=="7b02acefe4b2c3bfd583d6d23c1e41b13fa916117c4da92258591b4ca6d35577"
assert neutral["candidate_review_run_id"] is None
assert neutral["candidate_review_artifact_id"] is None
assert neutral["candidate_state"]=="REVIEW_ONLY_SOURCE_PINNED"
assert neutral["review_state"]=="source_reviewed_artifact_pending"
assert neutral["package_certification"]=="pending"
assert all(neutral[x]=="" for x in
   ("source_commit_sha","artifact_sha256","artifact_version","production_promotion_attestation"))
assert sorted(neutral["environments"])==["production","staging"]
assert "release" not in neutral or neutral["release"] in ("",None)
provider=json.loads((ROOT/"wp-content/plugins/mad4b-site-control-plane/config/certified-providers.json").read_text())
assert "dynamic-filter-seo-bridge" not in provider.get("providers", {})
doc=(ROOT/"docs/dfsb/rc15-signed-review-intake-20261029.md").read_text()
for token in ("40826819043","bb7ab6bf995f477d075198e766ba7b41954a0b3f0eb5fb4bef906c5ee73d9b66",
  "provider_certified=false","package_certification: pending","Staging"):
 assert token in doc,token
print("DFSB_SIGNED_REVIEW_SOURCE_PIN_PENDING_AND_LEGACY_ISOLATED: PASS")
