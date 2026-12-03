# Plugin release preflight

Use the existing release version synchronizer before committing plugin source.
The tracked hook runs the same staged check as the release tooling. It only
checks; it does not edit files, stage changes, commit, fetch, push, package or
authorize a release.

For a dedicated development clone with no existing custom hooks, activate with
`git config --local core.hooksPath .githooks`. Review existing hooks before
activation. For linked worktrees this setting is shared by default: do not
change it globally merely to enable the hook in one worktree. Where per-worktree
configuration is already enabled, a deliberately selected worktree can use
`git config --worktree core.hooksPath .githooks`.

Keep the local origin/master reference current through normal source
synchronization. If it is missing, the hook reports the missing baseline rather
than guessing it. The check compares the entire staged candidate with that
baseline, matching release gate scope; it does not increment the version for
each individual commit.

If the hook reports inconsistent version metadata, run:

```sh
python3 tools/plugin_auto_version.py --base refs/remotes/origin/master --staged --apply
```

Review the changed release declarations, stage the intended files and retry the
commit. A conflict with unstaged edits requires review before synchronization.
The hook is not a substitute for the exact-head release gate, package parity
verification or separate release authorization. Git API commits do not invoke
local hooks; run the same preflight in their source preparation workflow.
