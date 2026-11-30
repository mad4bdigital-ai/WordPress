# Company Manager cache provider discovery
The add-on registers a private read-only WordPress Ability on its existing
central registration lifecycle. Control Plane mounts it through the existing
optional-source descriptor binding on the authenticated read server only.
The source registration object must match the original registered Ability;
same-name collisions are not mounted.

The inventory observes actual loaded classes and public method interfaces,
the current WordPress object cache instance, PHP driver presence and native
WP cache API functions. Known native provider families seed discovery;
no arbitrary PHP methods are executable via this interface. File fingerprints
are exposed without source paths. This is current-site passive inventory,
not a company-remote probe, proof of backend connectivity or a general
cache invalidation provider. Outbox delivery remains fixture-qualified only.

Tests: 17 new hermetic contract assertions, 19 existing optional-provider
catalog regression assertions, three PHP lint checks. Actual deployed MCP
tools/list and tools/call, dynamic additional provider enrollment and
release approval are not yet established.
