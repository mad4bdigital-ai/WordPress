# Cairo WPML hierarchy fix — All Royal Staging

Executed 2026-11-30 through scoped WP-CLI `wp_update_term`, with WPML language switched for each update.

## Confirmed root cause

- English Cairo term 2384 has parent English Egypt 2396.
- Arabic Cairo 2823 and Italian Cairo 2745 had parent `0` in their own language context; earlier English-context `get_ancestors` masked this.
- The correct translated Egypt parent terms are Arabic 2833 and Italian 2761; both belong to Egypt WPML TRID 638573.
- Arabic and Italian translated Egypt terms have empty `destination_type` metadata, despite being valid Egypt translations. This is a separate metadata parity gap; do not silently overwrite it.

## Applied

- Arabic Cairo 2823: parent `0` -> `2833`.
- Italian Cairo 2745: parent `0` -> `2761`.
- Updates were made with WordPress term API, not direct SQL. WordPress triggered cache purges during the updates.

## Readback

- en 2384 -> 2396
- ar 2823 -> 2833
- fr 2680 -> 2710
- de 2684 -> 2711
- es 2626 -> 2634
- it 2745 -> 2761

All six language-context `get_ancestors` results matched their localized Egypt parent immediately after updates.

## Follow-up

Check canonical and hreflang, full translated metadata parity, FAQ template/listing configuration and MU consolidation. No WPML/permalink/Memcached settings were changed.
