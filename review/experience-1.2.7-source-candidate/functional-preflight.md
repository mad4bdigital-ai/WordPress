# MAD4B Experience 1.2.7 functional release preflight — 2026-11-24

Review candidate: local Git 7c67bc4, review/experience-1.2.7-source-candidate.
Status: OBSERVED_SOURCE_REVIEWED_NOT_RELEASE_CERTIFIED.

## Runtime source review
- 45 runtime source files per site, 43 byte-identical, 2 different, no missing files.
- Source runtime tree SHA256: 3d859165c81e1ce408aa7575a16ce2f3003bfa8f3141dd164b532708cfc4902f.
- Wayfatours runtime tree SHA256: b5f4213d087a106f951c49c7ee6b91403760536e80b61053105da3c44c262041.
- Source PHP syntax checks: 26/26 passed in the live central PHP container.

## Site scope behavior
Isolated fixture execution using the actual installed PHP class, not a WordPress authorization test.
Nine cases each, 18/18 executions completed; seven equal outcomes and two differences.
HTTPS staging and production: both true.
HTTP staging: source false, target true.
HTTP production: both false.
Explicit environment mismatch: source true, target false.
Origin mismatch, home query, UUID mismatch: both false.
UUID match: both true.
Do not blindly overwrite either site-scope implementation. Preserve existing safeguards pending original site-binding policy review. No authority inference from the presentation scope.

## Footer
Source has an additional 49-line v2 block, absent on target. Later v3/v4 rules supersede the old grid track declarations. The source still contains selectors for legacy contact-list styling and social items lacking links; the shared footer module still generates legacy contact markup. The block cannot be classified entirely as dead code. Real rendered desktop/mobile and contact/social/RTL/WPML tests remain outstanding. No CSS replacement performed.

## Original lifecycle readback
Latest native plugin-install capability service journal reports INSTALLED_NEWER_PLAN_SUPERSEDED_UNCERTIFIED, installed 1.2.7, plan 1.2.5, capability_signature_issued=false, original_313_certified=false, new_grants=0, job_created=false.
The observed Git candidate is not a registered signed release. No new qualification signature, grant, job or installation. Original registry and production unchanged. This record is review evidence only.
