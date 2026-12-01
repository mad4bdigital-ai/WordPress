#!/usr/bin/env python3
"""Detect recursive WordPress conditional tags in term-query callbacks.

Run: python3 tools/test_pre_get_terms_recursion_guard.py [wp-content-root ...]
No WordPress boot or database is required. Exits nonzero for unsafe callbacks.
"""
from __future__ import annotations

import pathlib
import re
import sys
import unittest

HOOK = re.compile(r"add_(?:action|filter)\s*\(\s*['\"]pre_get_terms['\"]")
UNSAFE = re.compile(r"(?<![\w$>])(?:is_tax|is_category|is_tag|is_front_page|is_home|is_archive|get_queried_object|get_queried_object_id)\s*\(")


def scan(source: str) -> list[tuple[int, str]]:
    """Inspect direct inline callbacks; external callback bodies require review."""
    findings: list[tuple[int, str]] = []
    for match in HOOK.finditer(source):
        tail = source[match.end():]
        start = re.search(r"(?:static\s+)?function\s*\([^)]*\)\s*(?::\s*\w+\s*)?\{", tail)
        if start is None or start.start() > 160:
            continue
        begin = match.end() + start.end()
        depth = 1
        end = begin
        # Conservative balanced-brace extraction, sufficient for ordinary PHP hooks.
        while end < len(source) and depth:
            if source[end] == "{":
                depth += 1
            elif source[end] == "}":
                depth -= 1
            end += 1
        body = source[begin:end-1]
        # Ignore comments while preserving offsets and line numbers.
        body = re.sub(r"/\\*.*?\\*/|//[^\\n]*|\\#[^\\n]*",
                      lambda m: re.sub(r"[^\\n]", " ", m.group()),
                      body, flags=re.DOTALL)
        for unsafe in UNSAFE.finditer(body):
            lineno = source.count("\n", 0, begin + unsafe.start()) + 1
            findings.append((lineno, unsafe.group().split("(")[0].strip()))
    return findings


def check(roots: list[pathlib.Path]) -> int:
    failures = 0
    for root in roots:
        if not root.exists():
            print(f"SKIP missing root: {root}")
            continue
        for file in sorted(root.rglob("*.php")):
            if any(x in file.parts for x in ("vendor", "node_modules", "cache")):
                continue
            try:
                source = file.read_text(encoding="utf-8")
            except (UnicodeError, OSError):
                continue
            for line, function in scan(source):
                print(f"FAIL {file}:{line}: {function}() in pre_get_terms callback")
                failures += 1
    print(f"pre_get_terms recursion guard: {failures} finding(s)")
    return 1 if failures else 0


class TestGuard(unittest.TestCase):
    def test_detects_recursive_taxonomy_conditional(self):
        source = "<?php add_action('pre_get_terms', static function ($q) { if (is_tax('destinations')) return; });"
        self.assertEqual(scan(source)[0][1], "is_tax")

    def test_detects_recursive_front_page_conditional(self):
        source = "<?php add_action('pre_get_terms', function ($q) { if (is_front_page()) return; });"
        self.assertEqual(scan(source)[0][1], "is_front_page")

    def test_allows_main_query_state(self):
        source = "<?php add_action('pre_get_terms', static function ($q) { $m=$GLOBALS['wp_the_query']; if (!empty($m->is_tax)) return; });"
        self.assertEqual(scan(source), [])


if __name__ == "__main__":
    if len(sys.argv) > 1:
        sys.exit(check([pathlib.Path(p) for p in sys.argv[1:]]))
    unittest.main()
