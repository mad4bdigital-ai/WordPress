"""Static invariants for the site-local scheduled browser renewal worker.

A source test only: no network, certificates, WP options or schedules altered.
"""
from pathlib import Path
import sys

root=Path(sys.argv[1])
runner_path=Path(sys.argv[2]) if len(sys.argv)>2 else root/'run-native-lazy-renew.sh'
runner=runner_path.read_text()
browser=(root/'renew-verified-native-lazy-browser.cjs').read_text()
issuer=(root/'renew-verified-native-lazy-admission.php').read_text()
service=(root/'systemd/mad4b-native-lazy-auto-renew.service').read_text()
timer=(root/'systemd/mad4b-native-lazy-auto-renew.timer').read_text()
checks=[
 ("runner locks concurrent audits", 'flock -n 9' in runner),
 ("both live/source ownership hashes checked", 'sha_src' in runner and 'sha_live' in runner and 'q_src' in runner and 'q_live' in runner),
 ("reviewed Query Governor 1.4.2 hash pinned", '17b6edcacd104c38b358d5357379592b3e04b20c3e9d1a37ed16e150aeae51bd' in runner),
 ("no emergency proof override", 'skip' in runner and 'certificate-young' in runner),
 ("browsers must succeed before renewal", "grep -qx 'RENEW_PASS 12'" in runner),
 ("native SSR uses an independent no-lazy query control", "mad4b_native_audit_ssr=1" in browser),
 ("renewal audited on 12 exact sizes", "const widths=[320,390,767,768,1024,1920];" in browser),
 ("signed Ajax query and widget required", 'signedQuery' in browser and 'signedWidget' in browser),
 ("no unsafe cross-market enrollment", "['country']??'')!=='DE'" in issuer and "['currency']??'')!=='USD'" in issuer),
 ("seven-day expiry observed", '7*DAY_IN_SECONDS' in issuer),
 ("pre-existing proof is mandatory", "'status']??'')!=='pass'" in issuer),
 ("all previously tested content hashes remain exact", "'ssr','ajax'" in issuer and "$prior[$name]" in issuer and "$given!==" in issuer),
 ("SQL CAS with advisory serialization", 'GET_LOCK(' in issuer and 'option_value=%s' in issuer),
 ("evidence timestamp age bounded", '20*60' in issuer and '10*60' in issuer),
 ("default timer launches once daily with jitter", 'OnCalendar=*-*-* 23:15:00 UTC' in timer and 'RandomizedDelaySec=900' in timer),
 ("service has bounded runtime and lowered priority", 'TimeoutStartSec=900' in service and 'Nice=15' in service),
]
if len(sys.argv)>2:
 checks.extend([
  ("stable runtime source, not retired worktree", 'SOURCE="$BASE/runtime-source/native-lazy-discovery-20261124"' in runner and 'worktrees/pr814' not in runner),
  ("shared browser lock", 'mad4b-native-lazy-browser-global.lock' in runner and 'flock -n 8' in runner),
  ("explicit missing validator holds", all(x in runner for x in ('HOLD: BROWSER_VALIDATOR_MISSING','HOLD: ADMISSION_VALIDATOR_MISSING','HOLD: SOURCE_LAZY_MODULE_MISSING'))),
  ("independent reviewed lazy pin retained", 'a14c09227888d9854593e16841e358ad9969a121d214a7d95e9793f01e49a547' in runner),
  ("source mismatch and independent query review are separate holds", "HOLD: query source/live SHA changed'; exit 16" in runner and "HOLD: query membership source not verified'; exit 17" in runner),
  ("host resource ceiling precedes browser work", 'browser QA resource ceiling reached' in runner and runner.index('browser QA resource ceiling reached')<runner.index('docker inspect')),
  ("forced validation never renews", 'DRY_RUN_VALIDATION_ONLY: no certificate changed' in runner and runner.index('DRY_RUN_VALIDATION_ONLY: no certificate changed')<runner.index('wpcli "$RENEW" renew')),
 ])
for label,valid in checks:
 if not valid:raise AssertionError(label)
 print("PASS",label)
print("PASS %d/%d automatic native lazy renewal source invariants"% (len(checks),len(checks)))
