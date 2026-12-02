# Real native render decisions fixture

Use only a synthetic WordPress installation on an internal Docker network,
with a separate database, local fixture URL and no external traffic.
Reuse the isolation contract in native-index-reconciliation/README.md.
Activate native Elementor and JetEngine, enable Dynamic Visibility using
the native module manager, and install the fixture observer. Copy the
Presentation Integrity class and its required classes to the
/fixture-code/render-observer directory. Run seed.php once with
MAD4B_ISOLATED_NATIVE_FIXTURE=1. It creates one synthetic page with three
heading widgets: unconditional, conditional on a logged-in user, and
responsive mobile-hidden.

Run test-native-render-decisions-e2e.mjs in Chromium on the internal
network. Set MAD4B_ISOLATED_NATIVE_FIXTURE=1 and, when necessary,
MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE to the browser image's package.json.
The self-signed TLS exception applies only to this fixture.

Before the cold test, reset only the synthetic page's
_elementor_element_cache metadata in the isolated fixture. The desktop
navigation is cold; the mobile navigation exercises a warm element cache.
The test verifies that the hidden dynamic widget still invokes the native
condition and records its own gate; no missing parent ancestry is invented.
The responsive widget remains in the raw HTML on both viewports but is
visually hidden on mobile. Neither cached wrappers nor local render gates
certify the complete effective ancestor or provider condition scope.

## Native dynamic field output

Run seed-fields.php once in the same isolated fixture. It creates a
second synthetic page, with native metadata value zero, a missing
field with fallback, a missing field with hide-if-empty, and an ordinary
text value. Before running test-native-field-output-e2e.mjs reset
_elementor_element_cache only on this synthetic page. The test asserts
the provider's actual output choice and the browser's synthetic content,
not just render gate parity. No production values or condition operands
are captured by the observer. Selection of fallback is not a general
proof of its visual appearance or the underlying metadata state.

## Origin response freshness
Load origin-observer.php only in the isolated fixture. Run
test-native-origin-freshness-e2e.mjs with the fixture-only environment
variables described above. Configure a disposable TLS Nginx proxy cache
for /native-field-fixture/ with a 4-second TTL and X-Fixture-Cache equal
to upstream_cache_status. Start with an empty fixture cache. Verify MISS,
then HIT with the same response digest and request start, then EXPIRED
with a later request start and different digest. This tests real cached
HTML freshness, not the production Origin purge daemon.
