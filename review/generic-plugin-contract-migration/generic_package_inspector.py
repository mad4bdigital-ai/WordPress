"""Source-review-only generic ZIP inspector extracted from original v1.
No plan authority, grants, dispatch or certification.
"""
import hashlib, io, re, stat, zipfile
from pathlib import PurePosixPath
MAX_ZIP_SIZE = 20 * 1024 * 1024
MAX_UNCOMPRESSED_SIZE = 60 * 1024 * 1024
MAX_ITEMS = 2048

def inspect_package_for_review(raw: bytes, *, slug: str, version: str) -> dict:
    if not isinstance(slug,str) or not re.fullmatch(r"[a-z0-9][a-z0-9-]{1,79}",slug):
        raise ValueError("PLUGIN_SLUG_INVALID")
    if not isinstance(version,str) or not re.fullmatch(r"[0-9A-Za-z._+-]{1,80}",version):
        raise ValueError("PLUGIN_VERSION_INVALID")
    if not isinstance(raw, bytes) or len(raw) < 100 or len(raw) > MAX_ZIP_SIZE:
        raise ValueError("PACKAGE_BYTES_LIMIT")
    if not zipfile.is_zipfile(io.BytesIO(raw)):
        raise ValueError("NOT_A_ZIP_ARCHIVE")
    file_count = 0
    total_size = 0
    seen = set()
    file_hashes = {}
    with zipfile.ZipFile(io.BytesIO(raw)) as z:
        entries = z.infolist()
        if len(entries) > MAX_ITEMS:
            raise ValueError("ZIP_ENTRY_COUNT_LIMIT")
        for item in entries:
            name = item.filename
            parts = PurePosixPath(name).parts
            if (not name or name.startswith("/") or "\\" in name
                or "." in parts or ".." in parts or not parts
                or parts[0] != slug or name in seen or "\x00" in name):
                raise ValueError("ARCHIVE_PATH_NOT_ALLOWED")
            seen.add(name)
            kind = (item.external_attr >> 16) & 0o170000
            if kind not in (0, stat.S_IFREG, stat.S_IFDIR):
                raise ValueError("ZIP_SYMLINK_OR_SPECIAL_FILE")
            if item.flag_bits & 0x1:
                raise ValueError("ENCRYPTED_ARCHIVE_FORBIDDEN")
            if item.file_size > MAX_UNCOMPRESSED_SIZE:
                raise ValueError("ENTRY_EXCEEDS_EXPANSION_LIMIT")
            total_size += item.file_size
            if total_size > MAX_UNCOMPRESSED_SIZE:
                raise ValueError("ZIP_EXPANSION_LIMIT")
            if not item.is_dir():
                file_count += 1
                file_hashes[name] = hashlib.sha256(z.read(item)).hexdigest()
        plugin_entry = slug + "/" + slug + ".php"
        if plugin_entry not in seen:
            raise ValueError("MAIN_PLUGIN_FILE_MISSING")
        # CRC validation is not a signature, only package-integrity hygiene.
        if z.testzip() is not None:
            raise ValueError("ZIP_CRC_FAILURE")
        header = z.read(plugin_entry, pwd=None)[:32768].decode("utf-8", "replace")
        if "Plugin Name:" not in header or not re.search(r"(?m)^\s*\*?\s*Version:\s*" + re.escape(version) + r"[ \t]*\r?$", header):
            raise ValueError("PLUGIN_METADATA_MISMATCH")
    return {"archive_sha256": hashlib.sha256(raw).hexdigest(),
            "file_count": file_count, "uncompressed_bytes": total_size,
            "archive_file_hashes": dict(sorted(file_hashes.items()))}

