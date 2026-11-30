import hashlib, io, json, sys, unittest, zipfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parent))
from artifact_readback_review import artifact_review_context, compare_observed_readback

class ReviewTest(unittest.TestCase):
    def setUp(self):
        self.slug="fixture-plugin"
        data=b"<?php\n/*\nPlugin Name: Fixture\nVersion: 2.0\n*/"
        b=io.BytesIO()
        with zipfile.ZipFile(b,"w") as z:z.writestr(self.slug+"/"+self.slug+".php",data)
        self.raw=b.getvalue()
        h=hashlib.sha256(data).hexdigest()
        self.files={self.slug+"/"+self.slug+".php":h}
        self.r={"contract":"mad4b.generic-plugin-unsigned-build.v1","plugin":self.slug,"source_version":"2.0","source_commit_sha":"a"*40,
          "archive_sha256":hashlib.sha256(self.raw).hexdigest(),"archive_bytes":len(self.raw),"file_count":1,
          "source_tree_sha256":hashlib.sha256(json.dumps({self.slug+".php":h},sort_keys=True,separators=(",",":")).encode()).hexdigest(),
          "release_registered":False,"release_certified":False}
        self.dest={"site_uuid":"e5e64bca-ed62-48d2-b2b3-dff693cd702a","environment":"staging","canonical_origin":"https://example.test"}
        self.obs={**self.dest,"contract":"mad4b.generic-plugin-wordpress-observation.v1","observation_only":True,
          "plugin_slug":self.slug,"version":"2.0","status":"active","plugin_directory_exists":True,"file_hashes":self.files}
    def test_exact_match_not_certificate(self):
        c=artifact_review_context(self.r,self.raw)
        out=compare_observed_readback(c,self.dest,self.obs)
        self.assertEqual(out["state"],"OBSERVED_PACKAGE_TREE_MATCH")
        self.assertFalse(out["original_313_certified"])
        self.assertFalse(out["execution_authorized"])
    def test_extra_and_changed_files(self):
        c=artifact_review_context(self.r,self.raw)
        o={**self.obs,"file_hashes":{**self.files,self.slug+"/extra.php":"b"*64}}
        self.assertEqual(compare_observed_readback(c,self.dest,o)["extra_files"],[self.slug+"/extra.php"])
        o["file_hashes"][self.slug+"/"+self.slug+".php"]="c"*64
        self.assertEqual(compare_observed_readback(c,self.dest,o)["changed_files"],[self.slug+"/"+self.slug+".php"])
    def test_target_mismatch(self):
        c=artifact_review_context(self.r,self.raw)
        with self.assertRaisesRegex(ValueError,"OBSERVED_TARGET_SCOPE_MISMATCH"):
            compare_observed_readback(c,self.dest,{**self.obs,"environment":"production"})
    def test_mismatched_digest(self):
        with self.assertRaisesRegex(ValueError,"SOURCE_TREE_REVIEW_MISMATCH"):
            artifact_review_context({**self.r,"source_tree_sha256":"d"*64},self.raw)
    def test_registration_not_inferred(self):
        with self.assertRaisesRegex(ValueError,"UNSIGNED_REVIEW_ONLY"):
            artifact_review_context({**self.r,"release_registered":True},self.raw)
if __name__=="__main__":unittest.main()
