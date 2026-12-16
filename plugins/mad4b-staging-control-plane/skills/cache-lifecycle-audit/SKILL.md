---
name: cache-lifecycle-audit
description: Audit MAD4B Cache Lifecycle read-only behavior, JetEngine Query Builder deletion observation, Query Definition Observer uncached DB verification, and Render Query Governor generation deltas without mutating live caches.
---
# Cache Lifecycle Audit

Verify MAD4B Cache Lifecycle query-deletion observation, dependency epochs, and Render Query Governor safety generation behavior in read-only mode.

## Safety Boundary

- Run `staging-control` identity checks first when inspecting Staging (`https://staging.egypttourgates.com`, environment `staging`).
- Treat provider REST success (`/jet-engine/v2/delete-query/{id}`) as an observation trigger only, never as an unverified deletion assertion.
- Do not modify live cache generations, core/vendor files, permissions, or deployment authorization from this skill.

## Audit Checklist

1. **Native REST Callback Binding**: Confirm observation hooks (`rest_request_after_callbacks`) bind strictly to JetEngine's `Delete_Query` endpoint without altering responses or permissions.
2. **Uncached Observer Verification**: Verify Query Definition Observer uses JetEngine's native `status=query` scoped uncached DB reader and requires a verified empty result before removing the last Query definition; invalid/partial reads and concurrent CAS conflicts remain unqualified.
3. **Safety Generation Delta**: Confirm the Render Query Governor's global safety generation changes only after a successfully persisted removed-definition delta while preserving durable dependency epochs and route delivery.
4. **Fixture & Readback Separation**: Confirm native REST, mutation, observer, epochs/delivery, and cache-forward fixtures pass independently, and keep live Central cache generation readback separate from source-fixture results.
