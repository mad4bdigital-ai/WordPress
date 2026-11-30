# Shell execution convention — 2026-11-24

Use the enrolled `shell_access` key explicitly for permitted VPS operations. No key contents are stored in this repository. The connector reported this as its only key choice.

Verified commands: root identity, hostname, Bash syntax validation (`bash -n`), SHA-256 readback, Git status, Docker version, temporary workspace write/readback with cleanup, WordPress home readback, original signed-job priority status, and native release-router status.

Execution conventions:
- Separate observation, isolated validation, and authorized publication. Use bounded commands and read back results; syntax validity is not publication authorization.
- A connector rejection without a remote execution result is not an SSH, Bash, or WordPress error. Do not retry the rejected operation through alternate commands, encodings, credentials, or transports. The connector does not provide a detailed rejection rule.
- A returned remote error is diagnosed from its exit status and stderr. If the native operation gate denies admission, keep that gate in force and request its exact required evidence.
- A verified root connection and a successful isolated write do not establish permission for protected release publication.

Current evidence: VPS srv2030908, UID 0; Broker script SHA256 487b252375a910845dd6bcde563e860d99f1b8af219d18971ede7a054ca4eee7, syntax PASS, timer active; selected release snapshot abb035e1ce9bd8eef14211b46f46e11b9703aef9, write_authorized=false. Original305 hold remains active with automatic_retry_allowed=false. No protected file changed by these probes. This document records an operating convention, not a grant, connector configuration, or signed release verdict.

## Command granularity and failure triage — 2026-11-27

- Default to one explicit command per connector call, with an absolute path or a native working-directory argument such as `git -C`. Keep observation, editing, validation, commit and publication separately verifiable. Avoid unnecessary chained commands, nested interpreters and opaque generated shell payloads.
- Record the intended operation, target, tool result, exit code, stderr and whether execution actually occurred. Never record credentials or private signing material.
- Classify a pre-execution connector refusal as `CONNECTOR_REFUSED`; do not infer a syntax error from it. If the refusal is not explained, record the reason as unknown. Do not split, re-encode or reroute the refused operation to make it pass. Independent permitted observations may continue.
- Classify a returned shell syntax error as `SHELL_SYNTAX_ERROR`; correct the specific syntax and validate with `bash -n` where appropriate. For other remote failures, use the actual exit status and stderr.
- Classify native authorization denial as `NATIVE_AUTHORIZATION_DENIED`; preserve the gate and obtain the required original evidence or approval. A timeout is `OUTCOME_UNKNOWN` until independent readback establishes the result; never blindly repeat a mutation.
- Verify success with readback and targeted tests. For shared Git integration, check the current HEAD and clean status before applying a reviewed change; stop on concurrent conflicts.
- Evidence from 2026-11-27: separate Git status, revision lookup and isolated test commands succeeded. The earlier refused integration patch did not execute; the underlying connector rule was not disclosed. These successful commands do not establish that the refused patch is authorized.

This convention does not modify the connector, native grants, owner approvals or release policy.
