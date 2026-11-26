# Native action and data-store registration observations

Extend the original Resource Registry and progressive catalog with
JetFormBuilder action objects from the existing action manager and
WooCommerce data-store declarations from the original class defaults
and registration filter. Reflect loaded handler entrypoints and source
fingerprints without cloning, invoking action handlers, loading store
classes or constructing stores. Registration inventory reuses existing
paging; truncation/errors are explicit and incomplete inventories are
rejected rather than represented as complete. No form settings,
submission content, order values, or credentials are collected.

Semantic effect hints derive from identifiers only, not call-graph or
physical effects evidence. External delivery, commercial effect and
mutation hints can coexist. Unknown transitive effects remain explicit.
WooCommerce registration filtering is not per-object runtime resolution:
HPOS, overridden stores, sync mode and selected tables remain unverified.
The original registration filter is invoked and may itself contain
third-party callbacks; no blanket side-effect-free guarantee is made.

36/36 isolated catalog and 67/67 disposable real-engine checks passed.
The fixture used Central JetFormBuilder 3.6.7 code and actual
WooCommerce WC_Data_Store class source (not a bootstrapped WooCommerce
runtime). 14 registered actions and 20 native store defaults plus one
synthetic extension were observed. JFB emitted two style-manager
warnings in the minimal theme-less fixture; checks still passed.
No actions executed or Woo stores instantiated for discovery.
No actual mutation tracing, atomic writer admission, live deployment
or data changes. Existing CAS shared-cache hold and authority unchanged.
