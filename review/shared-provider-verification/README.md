# Shared Registry byte verifier — source review only

Anchor issue/revoke already share handler, verifier, preclaim, finalizer and dependencies. This candidate consolidates six repeated pinned-byte reads in the existing Registry, preserving type-specific validation, size limits, failure codes and independent signers. Not enrolled or approved; no live Registry changes.
