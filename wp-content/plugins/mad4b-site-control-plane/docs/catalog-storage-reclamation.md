# Catalog table storage reclamation

Catalog garbage collection deletes expired generation rows and unreferenced objects in bounded batches. InnoDB may reuse freed pages without reducing filesystem allocation. The catalog status reports per-table data, index and engine-reported free bytes. Free bytes can refer to a shared tablespace and are not a disk-recovery guarantee.

Use the existing authorized database maintenance lane, not a frontend request, cron callback or new raw SQL endpoint. Review candidate tables after the backlog has drained. The default review signal is at least 64 MiB reported free and free bytes at least one third of data plus index bytes. It is a recommendation, not admission.

Before rebuilding any catalog table: take a fresh verified backup; confirm site/database identity and tablespace type, available temporary disk and database compatibility; arrange an explicit maintenance window and drain relevant writers; use the existing maintenance coordination and authorized database operator. Recheck row counts, current and previous generation bindings, readback, indexes and allocation after each table. Do not drop noncanonical indexes solely because of their names. Do not perform DDL inside a catalog publication transaction. Do not treat the shared runtime maintenance lease alone as proof that catalog readers and writers have drained.

No automatic OPTIMIZE TABLE is performed by catalog status or GC. A separate operator-controlled rebuild may be necessary to release filesystem space in file-per-table InnoDB deployments.
