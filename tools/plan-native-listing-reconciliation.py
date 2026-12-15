#!/usr/bin/env python3
"""Offline, non-authorizing dependency planner for localized listing documents."""
import argparse
import json
import re
import hashlib

KINDS = {"listing", "template", "query", "filter", "term", "style"}
SHA = re.compile(r"^[0-9a-f]{64}$")


def index(rows):
    out = {}
    ids = set()
    for row in rows:
        key = (row["kind"], row["identity"], row["language"])
        if (key[0] not in KINDS or not key[1] or not key[2]
                or type(row["id"]) is not int or row["id"] <= 0
                or not SHA.fullmatch(row["semantic_sha256"])):
            raise ValueError("INVALID_IDENTITY_OR_PROJECTION")
        if (key[0], row["id"]) in ids:
            raise ValueError("DUPLICATE_LOCAL_ID")
        ids.add((key[0], row["id"]))
        out.setdefault(key, []).append(row)
    return out


def inventory_bundle(manifest, source, target):
    """Bind explicit reviewed identities to observed inventory rows.
    Inventory data hashes are deliberately not normalized semantic hashes.
    Equal document hashes yield reuse candidates only; runtime proof is separate.
    """
    def convert(side, inventory):
        expected = manifest[side + "_site"]
        if inventory["site"] != expected:
            raise ValueError("INVENTORY_SITE_MISMATCH")
        if inventory.get("complete") is not True:
            raise ValueError("INVENTORY_INCOMPLETE")
        observations = {}
        for row in inventory["rows"]:
            key = (row["kind"], row["id"])
            if key in observations:
                raise ValueError("DUPLICATE_INVENTORY_ID")
            observations[key] = row
        output = []
        for binding in manifest[side + "_bindings"]:
            key = (binding["kind"], binding["id"])
            row = observations.get(key)
            if row is None:
                raise ValueError("BOUND_INVENTORY_ROW_MISSING")
            if row["language"] != binding["observed_language"]:
                raise ValueError("INVENTORY_LANGUAGE_MISMATCH")
            if row["status"] != "publish":
                raise ValueError("INVENTORY_ROW_NOT_PUBLISHED")
            if row["document_sha256"] != binding["expected_document_sha256"]:
                raise ValueError("INVENTORY_DOCUMENT_DRIFT")
            if not SHA.fullmatch(row["document_sha256"]):
                raise ValueError("INVALID_DOCUMENT_HASH")
            if binding["language"] not in (row["language"], "shared"):
                raise ValueError("IDENTITY_LANGUAGE_MISMATCH")
            output.append(dict(kind=key[0], id=key[1],
                               identity=binding["identity"], language=binding["language"],
                               semantic_sha256=row["document_sha256"],
                               dependencies=binding.get("dependencies", [])))
        return output

    return dict(source_site=manifest["source_site"], target_site=manifest["target_site"],
                source=convert("source", source), target=convert("target", target),
                roots=manifest["roots"])


def plan_inventory(manifest, source, target):
    result = plan(inventory_bundle(manifest, source, target))
    result["comparison_basis"] = "observed_document_hash_not_semantic_parity"
    result["inventory_evidence_sha256"] = {
        side: hashlib.sha256(json.dumps(value, sort_keys=True, separators=(",", ":")).encode()).hexdigest()
        for side, value in (("source", source), ("target", target))}
    for step in result["steps"]:
        if step["action"] == "MISSING":
            step["action"] = "UNBOUND_TARGET_REVIEW"
        elif step["action"] == "REUSE_CANDIDATE":
            step["action"] = "EXACT_DOCUMENT_REUSE_CANDIDATE"
    return result


def plan(bundle):
    if bundle["source_site"] == bundle["target_site"]:
        raise ValueError("SAME_SITE")
    source, target = index(bundle["source"]), index(bundle["target"])
    visiting, done, steps = set(), set(), []

    def visit(key):
        if key in visiting:
            raise ValueError("DEPENDENCY_CYCLE:" + repr(key))
        if key in done:
            return
        candidates = source.get(key, [])
        if len(candidates) != 1:
            raise ValueError("SOURCE_IDENTITY_NOT_UNIQUE:" + repr(key))
        visiting.add(key)
        row = candidates[0]
        for dep in row.get("dependencies", []):
            visit(tuple(dep))
        visiting.remove(key)
        matches = target.get(key, [])
        if len(matches) > 1:
            action, local = "AMBIGUOUS", None
        elif not matches:
            action, local = "MISSING", None
        else:
            local = matches[0]["id"]
            action = ("REUSE_CANDIDATE" if
                      matches[0]["semantic_sha256"] == row["semantic_sha256"]
                      else "REVIEW_DRIFT")
        steps.append({"key": list(key), "source_id": row["id"],
                      "target_id": local, "action": action,
                      "dependencies": row.get("dependencies", [])})
        done.add(key)

    for root in bundle["roots"]:
        visit(tuple(root))
    return {"contract": "mad4b.native-listing-dependency-plan.v1",
            "source_site": bundle["source_site"], "target_site": bundle["target_site"],
            "steps": steps, "authorizing": False, "mutation_performed": False,
            "live_verification_required": True}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("bundle", help="JSON with explicit semantic identities and normalized projection hashes")
    parser.add_argument("--source-inventory")
    parser.add_argument("--target-inventory")
    args = parser.parse_args()
    if bool(args.source_inventory) != bool(args.target_inventory):
        parser.error("both inventories are required")
    with open(args.bundle, encoding="utf-8") as handle:
        bundle = json.load(handle)
    if args.source_inventory:
        with open(args.source_inventory, encoding="utf-8") as handle:
            source = json.load(handle)
        with open(args.target_inventory, encoding="utf-8") as handle:
            target = json.load(handle)
        result = plan_inventory(bundle, source, target)
    else:
        result = plan(bundle)
    print(json.dumps(result, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
