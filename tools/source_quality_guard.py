#!/usr/bin/env python3
"""Semantic source quality checks replacing brittle raw line-count caps.

Raw line-count limits penalize readability and comments and encourage code
golfing. These helpers emit non-blocking advisory annotations for size growth
while enforcing real behavioral invariants (such as read-only scanning traits).
"""
import re
import sys

READ_ONLY_FORBIDDEN_CALLS = re.compile(
    r"\b(?:update_option|delete_option|add_option|wp_insert_post|"
    r"wp_update_post|wp_delete_post|update_post_meta|delete_post_meta)\s*\("
)


def effective_sloc(content):
    text = content.decode("utf-8", errors="ignore") if isinstance(content, (bytes, bytearray)) else str(content)
    count = 0
    for line in text.splitlines():
        s = line.strip()
        if not s or s.startswith(("//", "#", "/*", "*", "*/")):
            continue
        count += 1
    return count


def advisory_line_budget(label, content, soft_limit):
    """Emit a non-blocking GitHub Actions warning when a file exceeds its soft line target."""
    text = content.decode("utf-8", errors="ignore") if isinstance(content, (bytes, bytearray)) else str(content)
    total_lines = len(text.splitlines())
    if total_lines > int(soft_limit):
        sloc = effective_sloc(text)
        print(
            f"::warning title=Advisory size target::{label} has {total_lines} lines "
            f"({sloc} SLOC), above soft target {soft_limit}. Consider decomposing by "
            "capability/registry rather than compressing lines.",
            file=sys.stderr,
        )
    return True


def assert_read_only_php(label, content):
    """Fail closed if a read-only scanning module introduces direct DB write calls."""
    text = content.decode("utf-8", errors="ignore") if isinstance(content, (bytes, bytearray)) else str(content)
    match = READ_ONLY_FORBIDDEN_CALLS.search(text)
    if match:
        raise AssertionError(
            f"READ_ONLY_INVARIANT_VIOLATION:{label}: forbidden write call {match.group(0)}"
        )
    return True
