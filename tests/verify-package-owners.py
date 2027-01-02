"""Check every explicit registry in versioned ZIPs, including tenant-only entries."""
import re
from pathlib import Path, PurePosixPath
from zipfile import ZipFile
import sys

NATIVE = "includes/class-mad4b-native-migrated-mu-loader.php"
SHIMS = "includes/class-mad4b-explicit-shim-registry.php"
REQUIRED = {
    "mad4b-site-control-plane": {NATIVE},
    "mad4b-platform": {NATIVE},
    "mad4b-commerce": {NATIVE, SHIMS},
}


def verify(archive):
    with ZipFile(archive) as bundle:
        files = set(bundle.namelist())
        for slug, required in REQUIRED.items():
            if archive.name.startswith(slug + "-") or any(p.startswith(slug + "/") for p in files):
                for rel in sorted(required):
                    if slug + "/" + rel not in files:
                        raise ValueError(f"Missing registry: {slug}/{rel}")
        for name in sorted(files):
            if not name.endswith(('/class-mad4b-native-migrated-mu-loader.php', '/class-mad4b-explicit-shim-registry.php')):
                continue
            slug = name.split('/')[0]
            entry = bundle.read(f'{slug}/{slug}.php').decode()
            if PurePosixPath(name).name not in entry:
                raise ValueError(f'Unreachable registry {name}')
            source = bundle.read(name).decode()
            body = re.search(r'\$modules\s*=\s*\[(.*?)\];', source, re.S)
            if not body:
                raise ValueError(f'Cannot inspect registry {name}')
            rows = re.findall(r"""['"]([^'"]+\.php)['"]""", body[1])
            # An expression or a malformed row must not silently disappear from the audit.
            literal = r"""(?:'[^']+\.php'|"[^"]+\.php")"""
            if not re.fullmatch(rf"\s*{literal}(?:\s*,\s*{literal})*\s*,?\s*", body[1]):
                raise ValueError(f"Unverified registry expression in {name}")
            if not rows or len(rows) != len(set(rows)):
                raise ValueError(f'Empty or duplicate entries in {name}')
            for row in rows:
                target = slug + '/' + row
                if target not in files or '..' in PurePosixPath(row).parts:
                    raise ValueError(f'{name}: missing {row}')
                if re.search(rb"""(?:require|include)(?:_once)?\s*\(?\s*['"]/""", bundle.read(target)):
                    raise ValueError(f'Non-portable dependency in {target}')
            print(name, len(rows), 'verified')

if __name__ == '__main__':
    for path in sys.argv[1:]:
        verify(Path(path))
