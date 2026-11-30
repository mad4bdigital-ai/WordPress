import io,tarfile,unittest,hashlib
from prepare_batches import work_groups,read_bundle
P='wp-content/plugins/example/main.php';DATA=b'example';H=hashlib.sha256(DATA).hexdigest()
def archive(entries):
 b=io.BytesIO()
 with tarfile.open(fileobj=b,mode='w') as t:
  for name,data,kind in entries:
   m=tarfile.TarInfo(name);m.type=kind;m.size=len(data);t.addfile(m,io.BytesIO(data))
 return b.getvalue()
def row():return {'scope':'expanded','action':'PLAN_CANONICAL_PACKAGE_INSTALL','component':'example','path':P,'source_sha256':H,'sites':{'wayfa':{'live_sha256':None,'difference':'source_only'}}}
class Tests(unittest.TestCase):
 def test_exact(self):self.assertEqual(read_bundle(archive([(P,DATA,tarfile.REGTYPE)]),'example',[row()])[P]['sha256'],H)
 def test_wrong_bytes(self):self.assertRaises(ValueError,read_bundle,archive([(P,b'bad',tarfile.REGTYPE)]),'example',[row()])
 def test_traversal(self):self.assertRaises(ValueError,read_bundle,archive([('wp-content/plugins/example/../evil',DATA,tarfile.REGTYPE)]),'example',[row()])
 def test_symlink(self):self.assertRaises(ValueError,read_bundle,archive([(P,b'',tarfile.SYMTYPE)]),'example',[row()])
 def test_duplicate(self):self.assertRaises(ValueError,read_bundle,archive([(P,DATA,tarfile.REGTYPE)]*2),'example',[row()])
 def test_cross_component(self):self.assertRaises(ValueError,read_bundle,archive([('wp-content/plugins/other/main.php',DATA,tarfile.REGTYPE)]),'example',[row()])
 def test_selection(self):r=row();x=dict(r,action='RECONCILE_ORIGINAL_CONTRACT_REVIEW');self.assertEqual(work_groups({'worklist':[r,x]}),{'example':[r]})
 def test_not_missing(self):r=row();r['sites']['wayfa']['live_sha256']=H;self.assertRaises(ValueError,work_groups,{'worklist':[r]})
 def test_wrong_component(self):r=row();r['component']='other';self.assertRaises(ValueError,work_groups,{'worklist':[r]})
if __name__=='__main__':unittest.main(verbosity=2)
