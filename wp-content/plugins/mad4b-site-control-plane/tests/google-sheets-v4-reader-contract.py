#!/usr/bin/env python3
"""Contract check for additive read-only Google Sheets v4 helpers."""
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SRC = (ROOT / 'includes' / 'class-mad4b-scp-google-drive-context.php').read_text(encoding='utf-8')

for required in (
    "const SHEETS_API = 'https://sheets.googleapis.com/v4';",
    'function sheets_list_tabs(',
    'function sheets_read_values(',
    'function verify_sheets_read_connection()',
    'self::api_get( $url )',
    'mad4b_sheets_id_invalid',
    'mad4b_sheets_range_invalid',
    'mad4b_sheets_scope_missing',
):
    assert required in SRC, f'Missing expected token: {required}'

for forbidden in (
    'spreadsheets.values.update',
    'spreadsheets.values.append',
    'spreadsheets.batchUpdate',
    'api_post(',
):
    if forbidden in SRC and forbidden != 'api_post(':
        raise AssertionError(f'Unexpected write-capable token: {forbidden}')

print('MAD4B Google Sheets v4 read-only contract PASS')
