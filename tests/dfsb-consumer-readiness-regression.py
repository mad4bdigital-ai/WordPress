"""CI-only entrypoint for the native provider consumer compatibility suite."""
from pathlib import Path
import runpy
import sys

suite = Path(__file__).resolve().parents[1] / "ops" / "provider-source-transition" / "test_consumer_readiness.py"
if not suite.is_file():
    raise SystemExit("consumer readiness regression suite missing")
sys.path.insert(0, str(suite.parent))
runpy.run_path(str(suite), run_name="__main__")
