"""Compare committed provider descriptors to an enrolled index without modifying either."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess


def git(*args):
    return subprocess.check_output(["git", *args])


def audit(revision, root):
    commit = git("rev-parse", "--verify", revision + "^{commit}").decode().strip()
    contract = "mad4b.dynamic-operation-provider.v1"
    search = subprocess.run(
        ["git", "grep", "-lzF", contract, commit, "--", "*.json"], capture_output=True
    )
    if search.returncode not in (0, 1):
        search.check_returncode()
    source = {}
    for entry in filter(None, search.stdout.split(b"\0")):
        ref = entry.decode()
        data = git("show", ref)
        doc = json.loads(data)
        if isinstance(doc, dict) and doc.get("contract") == contract:
            source.setdefault(doc["operation_id"], {})[ref.split(":", 1)[1]] = hashlib.sha256(data).hexdigest()

    live = {}
    for row in json.loads((root / "index.json").read_bytes())["providers"]:
        path = (root / row["manifest"]).resolve()
        if not path.is_relative_to(root):
            raise ValueError("Manifest outside enrolled directory")
        data = path.read_bytes()
        digest = hashlib.sha256(data).hexdigest()
        if digest != row["sha256"]:
            raise ValueError(f"Index digest mismatch for {path.name}")
        doc = json.loads(data)
        key = doc["operation_id"]
        if doc.get("contract") != contract or key in live:
            raise ValueError(f"Invalid enrolled descriptor for {key}")
        live[key] = digest

    results = {}
    for key in sorted(source.keys() | live.keys()):
        variants = source.get(key, {})
        if key not in live:
            state = "source_only"
        elif not variants:
            state = "enrolled_only"
        elif live[key] in variants.values():
            state = "matched"
        else:
            state = "different"
        results[key] = dict(state=state, source=variants, enrolled=live.get(key))
    return dict(commit=commit, operations=results)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("revision")
    parser.add_argument("enrolled", type=Path)
    args = parser.parse_args()
    print(json.dumps(audit(args.revision, args.enrolled.resolve()), indent=2))
