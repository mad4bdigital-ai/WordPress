# Native dependency contract gate

The Predictive Dependency and PHP Parity workflow now includes repository-wide lexical discovery of tracked PHP under plugins, MU plugins and themes, using the existing immutable Git architecture tokenizer. The gate is not an authorization mechanism.

- Every discovered callable scope reports user/session, translation, configuration, field/storage, taxonomy, provider, hook, entrypoint and scheduling dependencies where recognized. Dynamic/unattributed evidence remains unresolved. No numeric site IDs or fixed list of plugins.
- Mutating scopes with actor, translation, configuration, field, taxonomy or provider dependencies are review candidates. New or changed runtime candidates fail the source gate unless a review declaration is bound to the exact reported signature and references tracked test evidence.
- Historical candidates are retained as review debt rather than silently labelled compliant. CI fails extraction gaps; test/vendor paths are inventoried but not treated as first-party runtime candidates.
- A declaration in native-dependency-reviews.json maps a reported signature to scope (web_only, trusted_cli or shared_runtime), reason and tests (tracked test paths). The gate executes supported hermetic PHP fixtures at the exact candidate HEAD and fails unsuccessful or changed fixtures. Passing fixtures are not proof of full runtime behavior or caller authority.
- For a trusted CLI operation use the existing operation-specific authorization and exact target binding. Do not treat WP_CLI, CI success or absence of a WordPress user as an authorization grant. Web/REST/AJAX checks remain intact.
- For migration, dependency contracts must be resolved by the native owner before data is written: schema, translation policies, glossary/query definitions, native relationships and provider compatibility. The static inventory does not compare live sites, execute migration or certify runtime coverage.
- Season Matcher bind/rollback are examples of actor-context dependencies. Remediation needs an authorized native CLI contract and regression coverage, not removal of current_user_can. 

The report includes base/head SHAs, per-file blobs, classified profiles, unresolved evidence and explicit non-authorizing flags. A green source gate never substitutes for live independent readback. Dynamic calls, data-driven configuration and non-PHP consumers require further owner/runtime evidence.

The resource inventory dependency planner accepts a separate typed native-owner observation bundle, binds it to the exact source commit and both site identities, orders dependency verification before consumers, and keeps unknown or local-only settings out of automatic copy plans. It does not execute changes.
