#!/usr/bin/env python3
"""Strict byte parity check for Secondary Listing MU-to-native relocation."""
import argparse
import hashlib
import json
from pathlib import Path

OLD="plugin_dir_url(__FILE__) . 'assets/mad4b-secondary-inner-native-v1.js'"
NEW="plugins_url('legacy-mu-tree/assets/mad4b-secondary-inner-native-v1.js', dirname(__DIR__, 2).'/mad4b-platform.php')"

def verify(root):
    mu=root/'mu-plugins/mad4b-secondary-listing-lazy.php'
    native=root/'plugins/mad4b-platform/modules/presentation/secondary-listing-lazy.php'
    mu_js=root/'mu-plugins/assets/mad4b-secondary-inner-native-v1.js'
    native_js=root/'plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-secondary-inner-native-v1.js'
    a=mu.read_bytes();b=native.read_bytes();old=OLD.encode();new=NEW.encode()
    if a.count(old)!=1 or b.count(new)!=1:raise ValueError('ASSET_RELOCATION_MARKER_MISSING_OR_AMBIGUOUS')
    if a.replace(old,new)!=b:raise ValueError('SECONDARY_PHP_PARITY_FAILED')
    if hashlib.sha256(mu_js.read_bytes()).digest()!=hashlib.sha256(native_js.read_bytes()).digest():raise ValueError('SECONDARY_JS_PARITY_FAILED')
    return {'php_relocation_parity':True,'js_exact_parity':True,'native_js_sha256':hashlib.sha256(native_js.read_bytes()).hexdigest(),
            'runtime_owner_verified':False,'retirement_authorized':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--root',type=Path,required=True);p.add_argument('--output',type=Path,required=True);a=p.parse_args()
    result=verify(a.root);a.output.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
if __name__=='__main__':main()
