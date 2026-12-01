#!/usr/bin/env python3
"""Guard browser impact candidates and generation-bound recheck acknowledgement."""
from pathlib import Path
import subprocess
source = Path(__file__).resolve().parents[1] / 'includes/class-mad4b-scp-content-readiness-alerts.php'
s = source.read_text(encoding='utf-8')
for token in (
    "private static function ack_browser_recheck(array $input):bool",
    "($item['generation']??'')!==$r['generation']",
    "strtotime($input['captured_at'])<strtotime($item['requested_at'])",
    "($check['kind']??'')==='page_probe_complete'",
    "($check['status']??'')==='passed'",
    "public static function browser_impact_candidates($id):array",
    "'display_conditions_not_exhaustively_verified'",
    "'complete'=>false",
    "current_user_can('manage_options')",
    "'recheck_acknowledged'=>(",
):
    if token == "'recheck_acknowledged'=>(":
        assert "['recheck_acknowledged']=self::ack_browser_recheck($input)" in s
    else:
        assert token in s, token
subprocess.run(['php', '-l', str(source)], check=True, capture_output=True, text=True)
print('browser-recheck-impact-contract: PASS')
