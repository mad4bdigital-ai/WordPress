# Shared cruise commercial providers
Commerce 0.1.29, original import d9647e7df8.
- Price fallback: master SHA256 76a80b6f85eb00817a34d98ea20e72842c7f0cc5ee04c40b045a0cacea5b516d, newer unit-relation qualification than Central live 15c17e88fb5f846054fe45aa87c3c52e948c6dc95624ec0d9d0fda0461b2cc0d. Preserve retail/cost separation and no inferred booking authority. Remove 500-rate discovery cap; prime metadata cache.
- Composer: identical GitHub and Central live SHA256 1350aab80d7d48404b9d0118f26e89cbfde38bcb52b03a13c4916a4280062f40.
- Nile editor: original live SHA256 c1a096792416ccedc60b2bf0edb3f361d1098d5f66823aa8e81cac54c7303757. Remove program and Rate discovery caps. Checklist includes original taxonomy relationships.
- Package Stage Guard: existing Commerce source SHA256 0b730a32b632c1df466b2b5cface8aa1285db6cd5e87c04f11c4f7554521052b; reused, not copied; original taxonomy capability and nonce guards retained.
- Single-owner loader selects existing providers in either operational mode, otherwise uses packaged original source. No change to runtime mode, supplier approvals, payment, inventory or rate creation.
- Fixture coverage: Commerce 22, Presentation 22, existing owners 3, runtime closure 14. Large catalog fixtures are synthetic.
- Rollout after merge: verify provider reflection, hooks and dependencies in each staging environment; retire original MU owners only after qualification. Verify layered pricing, package commercial preflight and supplier providers separately. Reconcile ARE program content and 80 draft runs only after source identity and completeness checks. No production release or commercial approvals implied.
