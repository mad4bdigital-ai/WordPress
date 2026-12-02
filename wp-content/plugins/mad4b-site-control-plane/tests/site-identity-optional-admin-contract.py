#!/usr/bin/env python3
"""Regression: Site Identity UI is not an OAuth client/user allowlist editor."""
from pathlib import Path
p = Path(__file__).resolve().parents[1] / 'includes/class-mad4b-scp-site-profile-admin.php'
s = p.read_text(encoding='utf-8')
assert "'chatgpt_app_id' => MAD4B_SCP_Site_Profile::chatgpt_app_id()" in s
assert "'oauth_user_ids' => MAD4B_SCP_Site_Profile::oauth_user_ids()" in s
assert "isset( $_POST['chatgpt_app_id'] )" not in s
assert "isset( $_POST['oauth_user_ids'] )" not in s
assert 'public static function identity_display_state( array $status )' in s
assert "return 'not_configured'" in s
assert "return 'binding_unverified'" in s
assert "return 'binding_verified'" in s
assert 'Registered OAuth clients are independent of Site Identity.' in s
assert 'This status describes enrolled identity only.' in s
print('site-identity-optional-admin-contract: PASS')
