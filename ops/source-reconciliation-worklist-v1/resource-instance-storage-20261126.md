# Native resource instance storage observation

The existing Resource Registry physical storage observation now includes
registered CCT factory DB objects, active relation edge and metadata DB
objects, and already registered native Custom Tables Meta_Storage
objects identified through the actual WordPress metadata update hooks.
It resolves table identities through the native base DB table interface,
not by guessing a table from a definition slug. Existing exact site
prefix checks, per-discovery physical metadata memo and catalog
projection are reused. Relation identity distinguishes shared stores.
Instance discovery is bounded to 100 owners per family and metadata
hook examination to 500 callbacks; physical observations retain the
existing 64-table query bound. No instance creation, inventory record
reads, metadata callback execution or mutation is performed.

31/31 isolated catalog checks and 58/58 disposable real WordPress,
MariaDB and Central JetEngine checks passed. The fixture registers
one synthetic CCT factory, shared and dedicated relation instances
and a native custom metadata hook object, with six physical tables.
Discovery itself performs zero observed DML/DDL. Tests establish
physical existence and native binding, not complete effect closure.

This is observation of registered objects, not all possible definitions
or all hooks. The fixture does not prove coverage for all live instances;
the custom post hook was tested, while term/user hooks have not been
independently exercised. Legacy relations, absent/unregistered instances,
WooCommerce, JetFormBuilder, full row identity/index and mutation trace
coverage remain unresolved. The runtime does not qualify any writer
or grant execution; no live data, deployment, authority or cache
configuration changed. Existing CAS shared-cache hold remains.
