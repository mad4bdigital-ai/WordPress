# Archive asset source reconciliation

Recovered the live Feature 009 loader from historical `69048403b4`; its two existing assets and taxonomy FAQ script already match the historical blobs at their canonical Platform locations. Use the existing native navigation asset resolver via a relative-path helper; do not add duplicate asset files. Mobile CSS/JS must resolve to the same directory and both be present. FAQ retains its single-tour server-render path. Content fingerprints version these assets. The existing Feature 009 selectors remain unchanged and require browser acceptance on each template family.

The older archive epoch hook is not reactivated: it would overwrite DFSB's native content-hash version, and the original optimizer-exclusion behavior still needs reconciliation with the current DFSB runtime. The historical static CSS bypass is not reactivated because two current implementations already intercept the same native JetEngine hook. These are unresolved semantic reviews, not claims of retirement or release certification.

Isolated PHP checks: ten. This change records source only; no live asset files, plugin activations, settings or caches were changed.
