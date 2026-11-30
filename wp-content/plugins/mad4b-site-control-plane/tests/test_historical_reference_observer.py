import importlib.util
from pathlib import Path
import unittest

spec=importlib.util.spec_from_file_location('historical',Path(__file__).resolve().parents[1]/'tools/historical-reference-observer.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class HistoricalReferenceTests(unittest.TestCase):
    def test_literal(self):
        self.assertEqual(m.parse_row("(12,'a\\'b',NULL,'x\\ny');"),['12',"a'b",None,'x\ny'])
    def test_unsupported(self):
        for row in ["(1,'x'),(2,'y');","(1,NOW());","(1,'x\\q');","(1,'x'"]:
            with self.assertRaises(ValueError):m.parse_row(row)
    def fixture(self):
        lines=[]
        for table,cols in m.SCHEMAS.items():
            lines.append('CREATE TABLE `wp_'+table+'` (\n')
            lines.extend('  `'+col+'` text,\n' for col in cols)
            lines.append(') ENGINE=InnoDB;\n')
        lines+=["INSERT INTO `wp_jet_post_types` VALUES\n","(322,NULL,'glossary','labels','args','fields');\n"]
        return lines
    def test_typed_identity(self):
        r=m.observe(self.fixture(),'wp_',{'322'},set(),set())
        self.assertEqual(r['observations'][0]['status'],'glossary')
        self.assertNotIn('args',r['observations'][0])
        self.assertFalse(r['authorizing'])
    def test_no_match(self):
        self.assertEqual(m.observe(self.fixture(),'wp_',{'93'},set(),set())['observations'],[])
    def test_missing_schema(self):
        with self.assertRaises(ValueError):m.observe([], 'wp_',{'93'},set(),set())
    def test_truncation(self):
        lines=self.fixture();lines[-1]=lines[-1].replace(';',',')
        with self.assertRaises(ValueError):m.observe(lines,'wp_',{'322'},set(),set())
if __name__=='__main__':unittest.main()
