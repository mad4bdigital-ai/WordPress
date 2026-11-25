# Shell execution convention — 2026-11-24

Use the enrolled `shell_access` key explicitly for permitted VPS operations. No key contents are stored in this repository. The connector reported this as its only key choice.

Verified commands: root identity, hostname, Bash syntax validation (`bash -n`), SHA-256 readback, Git status, Docker version, temporary workspace write/readback with cleanup, WordPress home readback, original signed-job priority status, and native release-router status.

Execution conventions:
- Separate observation, isolated validation, and authorized publication. Use bounded commands and read back results; syntax validity is not publication authorization.
- A connector rejection without a remote execution result is not an SSH, Bash, or WordPress error. Do not retry the rejected operation through alternate commands, encodings, credentials, or transports. The connector does not provide a detailed rejection rule.
- A returned remote error is diagnosed from its exit status and stderr. If the native operation gate denies admission, keep that gate in force and request its exact required evidence.
- A verified root connection and a successful isolated write do not establish permission for protected release publication.

Current evidence: VPS srv2030908, UID 0; Broker script SHA256 487b252375a910845dd6bcde563e860d99f1b8af219d18971ede7a054ca4eee7, syntax PASS, timer active; selected release snapshot abb035e1ce9bd8eef14211b46f46e11b9703aef9, write_authorized=false. Original305 hold remains active with automatic_retry_allowed=false. No protected file changed by these probes. This document records an operating convention, not a grant, connector configuration, or signed release verdict.
