"""Model ownership of exact synthetic files without requiring privileged CI.
Real file type, symlinks, mode, size and contents remain observable.
"""
from pathlib import Path
from unittest.mock import patch

class FixtureStat:
    def __init__(self, original, uid):
        self._original=original
        self.st_uid=uid
    def __getattr__(self,name):
        return getattr(self._original,name)

def fixture_owner(paths, uid=0):
    expected={Path(path) for path in paths}
    real_stat=Path.stat
    def read(path,*args,**kwargs):
        actual=real_stat(path,*args,**kwargs)
        return FixtureStat(actual,uid) if path in expected else actual
    return patch.object(Path,'stat',read)
