#!/usr/bin/env python3
"""Fail-closed source contract for the canonical DFSB writer transition."""
import json
import re
from pathlib import Path
root = Path(__file__).resolve().parents[1]
base = root / 'includes/adapters'
read = (base / 'class-mad4b-scp-dfsb-adapter.php').read_text()
write = (base / 'class-mad4b-scp-dfsb-write-adapter.php').read_text()
boot = (root / 'mad4b-site-control-plane.php').read_text()
policy = json.loads((root / 'config/adapter-registration-policy.json').read_text())
certified = json.loads((root / 'config/certified-providers.json').read_text())['providers']
provider=(root.parent/'dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php').read_text()
version=re.search(r"define\( 'DFSB_VERSION', '([^']+)' \);",provider).group(1)
# Both the compatibility gate and advertised status must describe the same
# exact, reviewed release set. In particular, accepting a successor must not
# silently drop an existing supported release or accept an unknown version.
version_constants = dict(re.findall(r"const\s+(\w*SUPPORTED_VERSION)\s*=\s*'([^']+)'\s*;", read))
gate = re.search(r"return in_array\( \(string\) \$version, array\( ([^)]*) \), true \);", read)
advertised = re.search(r"\$status\['supported_neutral_versions'\] = array\( ([^)]*) \);", read)
def resolve_versions(match):
    if match is None:
        return []
    names = [part.strip() for part in match.group(1).split(',')]
    return [version_constants.get(name.removeprefix('self::')) for name in names]
gate_versions = resolve_versions(gate)
status_versions = resolve_versions(advertised)
reviewed_versions = ['0.4.30', '0.4.29', '0.4.28', '0.4.25', '0.4.24', '0.4.19']
checks = {
    'exact supported successor and predecessors': gate_versions == reviewed_versions,
    'advertised versions match strict compatibility gate': status_versions == gate_versions,
    'unknown releases remain unqualified': all(v not in gate_versions for v in ('0.4.26', '0.4.27', '0.4.31')),
    'canonical read boot': 'class-mad4b-scp-dfsb-adapter.php' in boot,
    'canonical write boot': 'class-mad4b-scp-dfsb-write-adapter.php' in boot,
    'no legacy write boot': "'includes/adapters/class-mad4b-scp-etg-dfsb-write-adapter.php'" not in boot,
    'reviewed read class': 'MAD4B_SCP_DFSB_Adapter' in policy['approved_classes'],
    'reviewed write class': 'MAD4B_SCP_DFSB_Write_Adapter' in policy['approved_classes'],
    'reviewed write hook': 'MAD4B_SCP_DFSB_Write_Adapter' in policy['registered_hook_classes'],
    'canonical runtime version': f"const SUPPORTED_VERSION = '{version}';" in read and "MAD4B_SCP_DFSB_Adapter::supports_neutral_version(DFSB_VERSION)" in write,
    'canonical namespace': r'\DynamicFilterSEOBridge\Config\Configuration' in write,
    'no staging hard gate': "'staging'===wp_get_environment_type()" not in write,
    'central reversible context': 'MAD4B_SCP_Reversible_Adapter_Mutations::current_mutation_context()' in write,
    'central undo': 'mad4b/mutation-undo' in write,
    'mutation certification mandatory': 'protected function mutation_requires_certification(){return true;}' in write,
    'no production authorization claim': "$result['production_allowed']=false;" in write,
    'no uncertified canonical write': 'dfsb' not in certified,
    'no legacy write registration': 'MAD4B_SCP_ETG_DFSB_Write_Adapter' not in policy['approved_classes'],
    'legacy read ability preserved': "'etg-dfsb/' . $suffix" in read,
}
for name, ok in checks.items():
    print(('PASS' if ok else 'FAIL') + ' ' + name)
if not all(checks.values()):
    raise SystemExit(1)
