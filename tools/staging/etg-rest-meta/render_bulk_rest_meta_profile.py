#!/usr/bin/env python3
"""Render a reviewed site profile from the exact shared v1.2.2 snippet."""
import argparse
import hashlib
from pathlib import Path

SOURCE = "bulk-rest-meta-exposure-v1.2.2.snippet"
SOURCE_SHA = "2ba0d6ebcd9d451cf81c74dc903ce17150e1fb01a77a3c7fe0cc3006a3c34d49"
STRING_CONTRACT = (
    "$meta_type    = ( 'tours-and-activities' === $post_type && 'custom_extra_items' === $meta_key )\n"
    "\t\t\t\t? 'string' : $infer_meta_type( $sample_value );"
)
ARE_CONTRACT = "$meta_type    = $infer_meta_type( $sample_value );"

def render(raw: bytes, profile: str) -> bytes:
    if hashlib.sha256(raw).hexdigest() != SOURCE_SHA:
        raise ValueError("unreviewed canonical source")
    if profile == "central-etg":
        return raw
    if profile != "are":
        raise ValueError("unreviewed site profile")
    source = raw.decode("utf-8")
    if source.count(STRING_CONTRACT) != 1 or source.count("Version: 1.2.2\n") != 1:
        raise ValueError("compatibility marker not unique")
    return source.replace("Version: 1.2.2\n", "Version: 1.2.2-are.1\n", 1).replace(
        STRING_CONTRACT, ARE_CONTRACT, 1
    ).encode("utf-8")

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--profile", required=True, choices=["central-etg", "are"])
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    source = Path(__file__).with_name(SOURCE)
    payload = render(source.read_bytes(), args.profile)
    with args.output.open("xb") as out:
        out.write(payload)
    print(hashlib.sha256(payload).hexdigest())

if __name__ == "__main__":
    main()
