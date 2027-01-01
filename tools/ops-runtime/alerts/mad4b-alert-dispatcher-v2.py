#!/usr/bin/env python3
import hashlib
import fcntl
import os
import pathlib
import re
import smtplib
import ssl
import sys
import time
from email.message import EmailMessage

CONFIG = pathlib.Path("/etc/mad4b/alerts.env")
CREDENTIALS = pathlib.Path("/etc/mad4b/alerts.credentials")
STATE = pathlib.Path("/var/lib/mad4b-alerts")
COOLDOWN = 900

def read_config(path):
    import stat

    if path.is_symlink() or not path.is_file():
        raise ValueError("CONFIG_FILE_INVALID")

    st = path.stat()

    if st.st_uid != 0 or stat.S_IMODE(st.st_mode) != 0o600:
        raise ValueError("CONFIG_PERMISSIONS_INVALID")

    result = {}

    for line in path.read_text(encoding="utf-8").splitlines():
        if not line or line.startswith("#"):
            continue

        if "=" not in line:
            raise ValueError("CONFIG_FORMAT_INVALID")

        key, value = line.split("=", 1)

        if key in result:
            raise ValueError("DUPLICATE_CONFIG_KEY")

        result[key] = value

    return result


def main():
    if os.geteuid() != 0:
        raise ValueError("ROOT_REQUIRED")

    args = sys.argv[1:]
    if args == ["check"]:
        mode, unit = "check", None
    elif args == ["send-test"]:
        mode, unit = "send-test", None
    elif len(args) == 2 and args[0] == "failure":
        mode, unit = "failure", args[1]
        if not re.fullmatch(r"[A-Za-z0-9_.@-]{1,180}\.service", unit):
            raise ValueError("INVALID_SYSTEMD_UNIT")
    else:
        raise ValueError("INVALID_ARGUMENTS")

    config = read_config(CONFIG)
    credentials = read_config(CREDENTIALS)

    if (config.get("MAD4B_ALERT_SMTP_HOST") != "smtp.resend.com"
        or config.get("MAD4B_ALERT_SMTP_PORT") != "465"
        or config.get("MAD4B_ALERT_SMTP_SECURITY") != "implicit_tls"):
        raise ValueError("SMTP_CONFIGURATION_INVALID")

    sender = config.get("MAD4B_ALERT_FROM", "")
    recipient = config.get("MAD4B_ALERT_TO", "")
    username = credentials.get("MAD4B_ALERT_SMTP_USERNAME", "")
    password = credentials.get("MAD4B_ALERT_SMTP_PASSWORD", "")

    if (not sender or not recipient or not username or not password
        or any(c in sender + recipient for c in "\r\n")):
        raise ValueError("ALERT_CONFIGURATION_INCOMPLETE")

    if mode == "check":
        print("ALERT_DISPATCHER_V2_CHECK=PASS")
        print("EMAIL_SENT=NO")
        return

    if config.get("MAD4B_ALERT_ENABLED") != "true":
        print("ALERT_DISPATCH_DISABLED")
        return

    if mode == "failure":
        key = hashlib.sha256(unit.encode()).hexdigest()
        marker = STATE / (key + ".sent")
        now = time.time()
        if marker.exists():
            if marker.is_symlink() or not marker.is_file():
                raise ValueError("INVALID_COOLDOWN_MARKER")
            if now - marker.stat().st_mtime < COOLDOWN:
                print("ALERT_SUPPRESSED=COOLDOWN")
                return
        subject = "[MAD4B] Backup Service Failure"
        body = (
            "MAD4B Infrastructure Alert\n\n"
            "Status: SYSTEMD_SERVICE_FAILED\n"
            f"Unit: {unit}\n"
            "Review the service journal on the VPS.\n"
        )
    else:
        marker = None
        subject = "[MAD4B] Alert Dispatcher v2 Test"
        body = "MAD4B Alert Dispatcher v2\nStatus: TEST ONLY\n"

    message = EmailMessage()
    message["From"] = sender
    message["To"] = recipient
    message["Subject"] = subject
    message.set_content(body)

    with smtplib.SMTP_SSL(
        config["MAD4B_ALERT_SMTP_HOST"],
        465,
        context=ssl.create_default_context(),
        timeout=20,
    ) as smtp:
        smtp.login(username, password)
        smtp.send_message(message)

    if marker is not None:
        fd = os.open(
            marker,
            os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW,
            0o600,
        )
        with os.fdopen(fd, "w") as output:
            output.write(str(int(time.time())) + "\n")

    print("ALERT_DISPATCHER_V2_SEND=PASS")

if __name__ == "__main__":
    try:
        lock_path = STATE / "dispatcher.lock"
        if not STATE.is_dir() or STATE.is_symlink():
            raise ValueError("STATE_DIRECTORY_INVALID")
        st = STATE.stat()
        if st.st_uid != 0 or (st.st_mode & 0o777) != 0o700:
            raise ValueError("STATE_DIRECTORY_PERMISSIONS_INVALID")
        fd = os.open(
            lock_path,
            os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW,
            0o600,
        )
        with os.fdopen(fd, "r+") as lock:
            fcntl.flock(lock.fileno(), fcntl.LOCK_EX)
            main()
    except Exception as exc:
        print("ALERT_DISPATCHER_ERROR=" + type(exc).__name__, file=sys.stderr)
        sys.exit(1)
