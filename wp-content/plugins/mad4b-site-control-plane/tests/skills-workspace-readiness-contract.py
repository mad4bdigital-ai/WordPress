#!/usr/bin/env python3
"""Verify local Skill authoring is independent of managed catalog certification."""
from pathlib import Path
import subprocess
p=Path(__file__).resolve().parents[1]/'includes/class-mad4b-scp-skills-admin-ui.php'
s=p.read_text()
for token in ("public static function workspace_readiness(","'local_authoring' =>", "'managed_catalog' =>", "'authorizing' => false", "! empty( $status['editor_enabled'] )", "! empty( $status['storage_writable'] )", "! empty( $status['catalog_enabled'] )", "! empty( $certificate['build_identity_current'] )", "current_user_can( 'manage_options' )", "if ( ! empty( $status['catalog_enabled'] ) ) self::render_reconcile_managed"):
    assert token in s,token
subprocess.run(['php','-l',str(p)],check=True,capture_output=True,text=True)
print('skills-workspace-readiness-contract: PASS')
