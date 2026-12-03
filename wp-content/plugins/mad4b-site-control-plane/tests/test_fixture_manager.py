"""Reusable, test-only filesystem fixtures with verified interpreter visibility."""
from contextlib import contextmanager, ExitStack
from pathlib import Path
import hashlib
import shutil
import subprocess
import tempfile

def php_visibility(directory, *, relative=False):
    p = directory / 'visibility.php'
    p.write_text('<?php echo "MAD4B_FIXTURE_VISIBLE";')
    try:
        # Match the actual consumer's invocation context; a container-backed
        # interpreter may mount the working directory rather than the host path.
        result = subprocess.run(['php', p.name if relative else str(p)],
                                cwd=directory if relative else None,
                                capture_output=True, text=True, timeout=10)
        if result.returncode == 0 and result.stdout == 'MAD4B_FIXTURE_VISIBLE':
            return True
        if result.returncode == 1 and p.is_file() and 'Could not open input file:' in result.stderr:
            return False
        raise RuntimeError('FIXTURE_INTERPRETER_PROBE_FAILED')
    finally:
        p.unlink()

def runtime_visibility(*runtimes):
    """Return a probe requiring visibility to each named interpreter."""
    supported = {'php', 'node', 'shell'}
    if not runtimes or any(name not in supported for name in runtimes):
        raise ValueError('FIXTURE_RUNTIME_UNSUPPORTED')
    names = tuple(dict.fromkeys(runtimes))

    def probe(directory):
        if 'php' in names and not php_visibility(directory):
            return False
        marker = directory / 'visibility.txt'
        marker.write_text('MAD4B_FIXTURE_VISIBLE')
        try:
            commands = {
                'node': ['node', '-e',
                    'try { process.stdout.write(require("fs").readFileSync(process.argv[1],"utf8")) } catch(e) { if(e.code==="ENOENT") process.exit(3); throw e; }',
                    str(marker)],
                'shell': ['sh', '-c', 'if [ ! -f "$1" ]; then exit 3; fi; cat "$1"', 'fixture', str(marker)],
            }
            for name in names:
                if name == 'php':
                    continue
                result = subprocess.run(commands[name], capture_output=True, text=True, timeout=10)
                if result.returncode == 3 and marker.is_file():
                    return False
                if result.returncode != 0 or result.stdout != 'MAD4B_FIXTURE_VISIBLE':
                    raise RuntimeError('FIXTURE_INTERPRETER_PROBE_FAILED:' + name)
            return True
        finally:
            marker.unlink()
    return probe


def inventory(root):
    result = {}
    for p in sorted(root.rglob('*')):
        if p.is_symlink():
            raise ValueError('FIXTURE_SYMLINK')
        if p.is_file():
            result[str(p.relative_to(root))] = hashlib.sha256(p.read_bytes()).hexdigest()
        elif p.is_dir():
            result[str(p.relative_to(root)) + '/'] = 'directory'
        else:
            raise ValueError('FIXTURE_SPECIAL_FILE')
    return result

class FixtureManager:
    """Complete trees or declared members; shared read-only or fresh per case."""
    def __init__(self, source, *, directories=('includes','config','tests'),
                 members=None, location='auto', probe=php_visibility):
        self.source = Path(source).resolve(strict=True)
        self.directories = tuple(directories)
        if not self.directories or len(set(self.directories)) != len(self.directories) or any(
                not isinstance(name, str) or name in ('', '.', '..') or Path(name).name != name
                for name in self.directories):
            raise ValueError('FIXTURE_DIRECTORY_SCOPE')
        self.members = None if members is None else tuple(members)
        self.location = location
        self.probe = probe
        self.stack = ExitStack()
        self.shared = None
        self.shared_inventory = None
        self.root = None
        self.selected = None

    def __enter__(self):
        if self.root is not None:
            raise RuntimeError('FIXTURE_MANAGER_ALREADY_OPEN')
        choices = {'auto':('system','workspace'), 'system':('system',),
                   'workspace':('workspace',)}[self.location]
        try:
            for mode in choices:
                context = tempfile.TemporaryDirectory(prefix='mad4b-fixture-', dir=None if mode=='system' else self.source)
                path = Path(context.name)
                try:
                    visible = self.probe(path)
                except BaseException:
                    context.cleanup()
                    raise
                if visible:
                    self.stack.enter_context(context)
                    self.root, self.selected = path, mode
                    return self
                context.cleanup()
            raise RuntimeError('FIXTURE_LOCATION_NOT_VISIBLE')
        except BaseException:
            self.stack.close()
            raise

    def __exit__(self, *exc):
        try:
            return self.stack.__exit__(*exc)
        finally:
            self.root = None
            self.shared = None
            self.shared_inventory = None

    def _source_path(self, name):
        relative = Path(name)
        if relative.is_absolute() or '..' in relative.parts or not relative.parts or relative.parts[0] not in self.directories:
            raise ValueError('FIXTURE_MEMBER_SCOPE')
        p = self.source / relative
        for q in (p, *p.parents):
            if q == self.source:
                break
            if q.is_symlink():
                raise ValueError('FIXTURE_SYMLINK')
        return p

    def _populate(self, target):
        if self.members is None:
            for name in self.directories:
                src = self._source_path(name)
                inventory(src)
                shutil.copytree(src, target/name, ignore=shutil.ignore_patterns('__pycache__'))
        else:
            for name in sorted(set(self.members)):
                src = self._source_path(name)
                if not src.is_file():
                    raise ValueError('FIXTURE_MEMBER_MISSING')
                dest = target / name
                dest.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(src, dest)

    @contextmanager
    def case(self, *, isolation='isolated'):
        if self.root is None:
            raise RuntimeError('FIXTURE_MANAGER_NOT_OPEN')
        if isolation == 'shared':
            if self.shared is None:
                candidate = Path(tempfile.mkdtemp(prefix='shared-', dir=self.root))
                self._populate(candidate)
                self.shared_inventory = inventory(candidate)
                self.shared = candidate
            target = self.shared
            expected = self.shared_inventory
            try:
                if inventory(target) != expected:
                    raise RuntimeError('SHARED_FIXTURE_CHANGED')
                yield target
                if inventory(target) != expected:
                    raise RuntimeError('SHARED_FIXTURE_CHANGED')
            except BaseException:
                # Never reuse a failed or modified fixture. Its private run
                # directory remains owned by this manager for final cleanup.
                self.shared = None
                self.shared_inventory = None
                raise
        elif isolation == 'isolated':
            with tempfile.TemporaryDirectory(prefix='case-', dir=self.root) as path:
                target = Path(path)
                self._populate(target)
                yield target
        else:
            raise ValueError('UNKNOWN_FIXTURE_ISOLATION')
