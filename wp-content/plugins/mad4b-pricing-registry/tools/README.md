# Transport migration tools — manual WP-CLI only

These 29 scripts are retained as historical, site-bound migration and recovery tools. They are not included by the plugin bootstrap, are not WordPress activation hooks, and are not automatically discovered or executed.

Safety contract:
- Every script requires WordPress and WP-CLI; direct HTTP invocation exits.
- Apply, migrate, activate, publish, quarantine, import and rollback paths require a script-specific constant or approval flag.
- Site-bound scripts validate Tours.dev Staging or Wayfatours and may require a separate Wayfa approval constant.
- Most mutations create a named backup option or use append-only, idempotent media intake. A rollback exists only where the script defines one.
- Dry-run output is the default where documented. Do not infer that every tool is production-safe merely because it has a dry-run.
- Never run a script as part of plugin activation, source reconciliation, or catalog discovery. First inspect its exact target, current before-image, backup key, apply flag, and rollback path.

No tool in this directory was executed during this source reconciliation. The current live database, JetEngine definitions, posts, attachments, rates, prices, reservations and checkout state were not changed.

These scripts are not yet registered as dynamic MAD4B Abilities or MCP operations. Any future registration must discover and validate each script's real contract and side-effect scope; do not generate a static capability list from filenames.
