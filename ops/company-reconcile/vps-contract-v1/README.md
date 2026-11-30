# VPS reconciliation execution contract v1

This is a **standalone Python standard-library contract**, not a WordPress plugin and not a replacement for existing VPS scripts.

- `execution_contract.py` validates portable job envelopes and matching execution receipts.
- It does not run SSH, WP-CLI, SQL, migrations, or WordPress PHP.
- It does not issue grants or treat a matching receipt as independent authorization.
- Company, environment, site UUID, origin, resource provider/type/key are runtime inputs.
- Apply and rollback require a preimage digest and structured change request.
- Completed receipts require a readback digest and exact job/target binding.
- Transport adapters remain responsible for independent authorization, safe command construction, concurrency control, execution, and readback.

Run locally: `cd ops/company-reconcile/vps-contract-v1 && python3 -m unittest -v`

## Integration phases

1. Inventory existing VPS script interfaces and normalize their output *without changing execution behavior*.
2. Adapt the native SSH broker and schema planner to accept validated job envelopes.
3. Adapt code reconciliation and late-native evidence handling as separate capabilities; historical late-native reconciliation must never be repurposed as a general executor.
4. Expose the same contract to WordPress Company Manager through a thin adapter, without importing Python code into the plugin.
5. Test both entrypoints against identical fixtures, then run target-specific preview/readback before any live mutation.

The contract is an initial transport boundary, **not a claim of feature parity or live deployment**.
