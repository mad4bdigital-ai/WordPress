#!/usr/bin/env python3
"""Own a single pinned Registry module graph without leaking sys.modules."""
import importlib
import contextlib
import importlib.util
import os
from pathlib import Path
import stat
import sys
import threading

_LOCK=threading.RLock()
_NAMES=('registry','admission','worker_adapter')

def load(root):
    """Load the Registry graph from one directory inode, fail closed on conflicts."""
    with _LOCK:
        fd=os.open(root,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        pinned='/proc/self/fd/'+str(fd)
        old_path=list(sys.path)
        previous={name:sys.modules.get(name) for name in _NAMES}
        try:
            info=os.fstat(fd)
            if info.st_uid!=0 or info.st_mode&0o077 or not stat.S_ISDIR(info.st_mode):
                raise ValueError('REGISTRY_ROOT_NOT_PRIVATE')
            # Never override unrelated pre-existing modules. The caller must
            # use a fresh dedicated worker interpreter when this is true.
            if any(value is not None for value in previous.values()):
                raise ValueError('REGISTRY_MODULE_NAMESPACE_OCCUPIED')
            sys.path.insert(0,pinned)
            registry=importlib.import_module('registry')
            admission=importlib.import_module('admission')
            adapter=importlib.import_module('worker_adapter')
            if admission.registry is not registry or adapter.registry is not registry or adapter.admission is not admission:
                raise ValueError('REGISTRY_MODULE_GRAPH_MISMATCH')
            # Registry explicitly rejects proc-fd symlink roots. Use its trusted
            # canonical root only if it still resolves to our pinned inode.
            root_info=os.stat(root,follow_symlinks=False)
            if (root_info.st_dev,root_info.st_ino)!=(info.st_dev,info.st_ino):
                raise ValueError('REGISTRY_DIRECTORY_EXCHANGED_DURING_LOAD')
            index=registry.Registry(Path(root))
            root_info=os.stat(root,follow_symlinks=False)
            if (root_info.st_dev,root_info.st_ino)!=(info.st_dev,info.st_ino):
                raise ValueError('REGISTRY_DIRECTORY_EXCHANGED_DURING_VALIDATION')
            # Leave the fd and modules owned by this interpreter for its whole
            # lifetime; the caller must close the fd at process termination.
            return index,adapter.digest_table,adapter.execute_claimed,fd
        except BaseException:
            for name in _NAMES:
                if previous[name] is None:sys.modules.pop(name,None)
            os.close(fd)
            raise
        finally:
            sys.path[:]=old_path

class RegistrySession:
    """Single-use context for a dedicated, short-lived worker interpreter.

    A successful load owns process-global module names. Do not create another
    session in the same interpreter; use a fresh process for the next version.
    """
    def __init__(self,root):
        self.root=Path(root)
        self.fd=None
        self.provider=None
        self._used=False
        self.identity=None

    def __enter__(self):
        if self._used:
            raise RuntimeError('REGISTRY_SESSION_ALREADY_USED')
        self._used=True
        index,digest,execute,fd=load(self.root)
        self.fd=fd
        self.provider=(index,digest,execute)
        info=os.fstat(fd)
        self.identity=(info.st_dev,info.st_ino)
        return self.provider

    def verify_active(self):
        """Reject an exchanged live root before any external worker action."""
        if self.fd is None or self.provider is None:
            raise RuntimeError('REGISTRY_SESSION_NOT_ACTIVE')
        pinned=os.fstat(self.fd)
        if (pinned.st_dev,pinned.st_ino)!=self.identity:
            raise RuntimeError('REGISTRY_PINNED_INODE_CHANGED')
        try:
            active=os.stat(self.root,follow_symlinks=False)
        except OSError as exc:
            raise RuntimeError('REGISTRY_ACTIVE_ROOT_UNAVAILABLE') from exc
        if (active.st_dev,active.st_ino)!=self.identity:
            raise RuntimeError('REGISTRY_ACTIVE_ROOT_EXCHANGED')
        return True

    def run_checked(self,callback,*args,**kwargs):
        """Run a non-mutating callback only while the enrolled root is stable.

        This does not authorize external side effects. Mutating callbacks
        require a separate transaction/lease fence against concurrent swaps.
        """
        self.verify_active()
        if not callable(callback):
            raise TypeError('REGISTRY_CALLBACK_NOT_CALLABLE')
        result=callback(*args,**kwargs)
        self.verify_active()
        return result

    def __exit__(self,exc_type,exc,tb):
        if self.fd is not None:
            os.close(self.fd)
            self.fd=None
        # Deliberately retain sys.modules. Removing modules would leave
        # references held by provider functions and other imports dangling.
        self.provider=None
        self.identity=None
        return False


def assert_recovery_clear(root):
    """Block worker startup until the publisher resolves any durable journal."""
    recovery_record=Path(root).parent/'registry-recovery.json'
    try:recovery_record.lstat()
    except FileNotFoundError:return True
    raise RuntimeError('REGISTRY_RECOVERY_PENDING_WORKERS_BLOCKED')

@contextlib.contextmanager
def fenced_session(root,lock_path):
    """Pin the Registry while holding the cooperative shared swap fence.

    Swap publishers MUST take the same exclusive fence; otherwise no
    cross-process consistency guarantee is possible.
    """
    source=Path(__file__).with_name('registry_swap_fence.py')
    spec=importlib.util.spec_from_file_location('_mad4b_registry_swap_fence',source)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    recovery_record=Path(root).parent/'registry-recovery.json'
    # Startup recovery runs before importing any Registry provider. It uses
    # the same exclusive fence as publishers; ambiguity is fail-closed.
    with module.fence(lock_path,exclusive=True):
        try:recovery_record.lstat()
        except FileNotFoundError:pending_recovery=False
        else:pending_recovery=True
        if pending_recovery:
            base=Path(__file__).resolve().parent
            journal_spec=importlib.util.spec_from_file_location('_registry_startup_recovery',base/'registry_recovery_journal.py')
            journal=importlib.util.module_from_spec(journal_spec);journal_spec.loader.exec_module(journal)
            exchange_spec=importlib.util.spec_from_file_location('_registry_startup_exchange',base/'rehearse_registry_directory_exchange.py')
            exchange=importlib.util.module_from_spec(exchange_spec);exchange_spec.loader.exec_module(exchange)
            journal.recover_exchange(recovery_record,Path(root),None,exchange.exchange)
    with module.fence(lock_path):
        # A publisher may have started between the exclusive recovery lease
        # and this shared lease. Recheck after acquiring the worker lease.
        assert_recovery_clear(root)
        session=RegistrySession(root)
        with session as provider:
            session.verify_active()
            yield session,provider
            session.verify_active()
