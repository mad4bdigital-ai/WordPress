#!/usr/bin/env python3
"""Offline, non-authorizing dependency planner for localized listing documents."""
import argparse
import json
import re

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
    args = parser.parse_args()
    with open(args.bundle, encoding="utf-8") as handle:
        result = plan(json.load(handle))
    print(json.dumps(result, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
