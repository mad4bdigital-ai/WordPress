"""Compatibility rehearsal of the original package inspector only.
The original runtime contract and signed plans are unchanged.
"""
from generic_package_inspector import inspect_package_for_review

def inspect_archive_bytes(raw: bytes) -> dict:
    return inspect_package_for_review(raw, slug="mad4b-experience", version="1.2.5")
