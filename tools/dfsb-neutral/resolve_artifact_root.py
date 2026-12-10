#!/usr/bin/env python3
"""Locate exactly one complete evidence set in a downloaded Actions artifact."""
import argparse
import os
from pathlib import Path


def resolve(root, names):
    root = Path(root)
    if root.is_symlink() or not root.is_dir() or not names or len(set(names)) != len(names):
        raise ValueError('invalid artifact root or member set')
    if any(not name or Path(name).name != name or name in ('.', '..') for name in names):
        raise ValueError('invalid artifact member name')
    matches = {name: [] for name in names}
    for directory, dirs, files in os.walk(root, followlinks=False):
        base = Path(directory)
        # No symlinked path or extra candidate with the same expected name.
        for entry in dirs + files:
            path = base / entry
            if path.is_symlink():
                raise ValueError('unsafe symlink in downloaded artifact')
            if entry in matches:
                if not path.is_file() or not 0 < path.stat().st_size <= 64 * 1024 * 1024:
                    raise ValueError('invalid artifact member: ' + entry)
                matches[entry].append(path)
    if any(len(paths) != 1 for paths in matches.values()):
        raise ValueError('missing or ambiguous artifact members')
    parents = {paths[0].parent for paths in matches.values()}
    if len(parents) != 1:
        raise ValueError('artifact members are not co-located')
    return parents.pop()


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    parser.add_argument('names', nargs='+')
    args = parser.parse_args()
    print(resolve(args.root, args.names))
