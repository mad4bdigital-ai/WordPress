# Native WooCommerce store selection observation

The existing resource registry observes original product and order
selection filters after WooCommerce initialization, using native
registered store declarations. It does not explicitly construct an
arbitrary selected store or execute CRUD. Known CPT stores map core
posts/postmeta; the exact native HPOS object supplies four table names
through get_all_table_names. Existing physical table observation and
catalog projection are reused. Unknown overrides remain unmapped.
Filter callbacks can have side effects; this is selection observation,
not a side-effect-free guarantee or authority grant.

36/36 offline catalog and 85/85 real-engine fixture checks passed.
Actual Central WooCommerce 11.2.1 booted in isolated WordPress/MariaDB,
with schema installed there. CPT and HPOS observations matched
WC_Data_Store::load, with physical InnoDB tables. An unknown order
store override remained unmapped; removing it restored native HPOS.
No orders or payments created. Minimal readonly fixture emitted
JFB style and Woo filesystem/log warnings; all assertions passed.

Primary tables are not a complete effect graph. Order items, notes,
lookup/analytics tables, synchronization/backfill, refunds, customers,
stock and payment effects need separate qualification. A class string
or filter return is not proof of successful live store instantiation.
No actual CRUD trace, atomic writer certification, execution admission
or deployment. Original CAS shared-cache hold unchanged.
Parallel f6236bb9bd changed release CI and unrelated media fixture;
reviewed separately and preserved without changing tested dependencies.
