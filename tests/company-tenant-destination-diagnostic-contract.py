#!/usr/bin/env python3
"""Regression: tenant readiness reports canonical destination taxonomy, not legacy location_jet."""
from pathlib import Path
source = Path(__file__).resolve().parents[1] / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-company-tenant-migration.php'
code = source.read_text()
assert "'location_taxonomy_registered'=>taxonomy_exists('destinations')" in code
assert "'location_taxonomy'=>'destinations'" in code
assert "taxonomy_exists('location_jet')" not in code
print('company-tenant-destination-diagnostic-contract: PASS')
