# Unified Native Metadata Resolver 1.4.0 — candidate slice 1

This additive candidate starts from the merged 1.3.0 source. The generic post and term metadata scanner now preserves existing subtype and global registrations, including native callbacks and deliberately non-REST registrations. Explicit Elementor registration and the reviewed edit-only optional-extra repeater contract remain unchanged. The grouped SQL prefilter and legacy fallback inference for unregistered allowlisted keys remain unchanged.

The 2026-12-13 saved inventory contains 349 declared/registered fields and 19 observed type differences (Central 8, ARE 5, ETG 6). A provider type difference alone does not prove an error. In particular, changing a stored multi-value array to a provider string schema may break consumers. This slice prevents generic overwrites; it does not establish that every existing provider schema is semantically correct or that all 19 differences are resolved.

Verification: the native repeater, bulk exposure, prefilter and unified resolver standalone PHP fixtures pass. Candidate SHA-256: bc134fb202044b0ade796ebaa3b5d65b9518e54a4e8a57d98a157b95f7dcdec8.

Remaining qualification before deployment: capture provider definitions, registration order, multiplicity settings, full storage shape counts and consumer expectations; compare candidate versus baseline registered schemas and authorized REST response shapes on all three sites; verify anonymous response privacy, object-level authorization, and SQL query parity. Correct provider mismatches only when the observed field contract warrants it. No site-specific profile or stored data migration is included. This candidate has not been installed on a live site.
