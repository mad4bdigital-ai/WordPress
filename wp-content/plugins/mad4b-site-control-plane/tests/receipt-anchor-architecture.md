# Receipt history and shared resilience anchor

Decision: do not append one scope to the shared resilience anchor for every execution receipt. The existing anchor is a bounded site-local rollback/release fence, not a general receipt archive. Its entire append-only document is capped at 524288 bytes; each commit serializes and replaces that document. Capacity failure must preserve the existing file and database high-water mirror (covered by g9-resilience-gates-runtime.php).

Keep the original canonical signed receipt in the durable execution result and the original audit projection unchanged. An independently authenticated historical checkpoint, if introduced, should cover bounded batches of receipt digests and bind site identity, key/profile identity, time and audit continuity. It must have an explicit retention and availability policy, and must not consume the existing release-fence history per operation. A local checksum or the anchor clock floor alone cannot establish an independent signing timestamp.

No historical signature acceptance, key revocation exception, new authorization, or anchor writer is introduced by this decision. The end-to-end signed receipt persistence fixture and trusted historical checkpoint source remain open qualification items.
