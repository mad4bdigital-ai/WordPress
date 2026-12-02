import importlib.util
import io
import pathlib
import tempfile
import unittest
import zipfile

MODULE = pathlib.Path(__file__).with_name("fetch_packages.py")
spec = importlib.util.spec_from_file_location("fetch_packages", MODULE)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class Response(io.BytesIO):
    def __init__(self, data, url):
        super().__init__(data)
        self.url = url

    def geturl(self):
        return self.url


def archive(entries):
    out = io.BytesIO()
    with zipfile.ZipFile(out, "w") as z:
        for path, content in entries.items():
            z.writestr(path, content)
    return out.getvalue()


class PackageTests(unittest.TestCase):
    def test_sha256_and_comparison(self):
        with tempfile.TemporaryDirectory() as d:
            root = pathlib.Path(d)
            local = root / "local"
            local.mkdir()
            (local / "main.php").write_bytes(b"same")
            url = "https://downloads.wordpress.org/plugin/demo.1.2.3.zip"
            data = archive({"demo/main.php": b"same", "demo/new.php": b"new"})
            result = module.fetch_zip("demo", "1.2.3", root / "download.zip",
                                      lambda req, timeout: Response(data, url))
            comparison = module.compare_files(result, local)
            self.assertEqual(comparison["changed_files"], [])
            self.assertEqual(comparison["upstream_only"], ["new.php"])
            self.assertEqual(len(result["sha256"]), 64)

    def test_reject_zip_traversal(self):
        with tempfile.TemporaryDirectory() as d:
            target = pathlib.Path(d) / "bad.zip"
            data = archive({"demo/../evil.php": b"evil"})
            with self.assertRaises(ValueError):
                module.fetch_zip("demo", "1.2.3", target,
                    lambda req, timeout: Response(data, "https://downloads.wordpress.org/plugin/demo.1.2.3.zip"))
            self.assertFalse(target.exists())

    def test_reject_duplicate_member(self):
        with tempfile.TemporaryDirectory() as d:
            out = io.BytesIO()
            with zipfile.ZipFile(out, "w") as z:
                z.writestr("demo/main.php", "one")
                z.writestr("demo/main.php", "two")
            target = pathlib.Path(d) / "duplicate.zip"
            with self.assertRaises(ValueError):
                module.fetch_zip("demo", "1.2.3", target,
                    lambda req, timeout: Response(out.getvalue(), "https://downloads.wordpress.org/plugin/demo.1.2.3.zip"))
            self.assertFalse(target.exists())

    def test_reject_redirect(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(ValueError):
                module.fetch_zip("demo", "1.2.3", pathlib.Path(d) / "bad.zip",
                    lambda req, timeout: Response(b"invalid", "https://example.org/file.zip"))


if __name__ == "__main__":
    unittest.main()
