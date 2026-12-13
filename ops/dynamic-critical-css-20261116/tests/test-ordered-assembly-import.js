'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const directory=fs.mkdtempSync(path.join(os.tmpdir(),'ordered-assembly-'));
try {
 process.env.MAD4B_OUTPUT=directory;
 const {assemble}=require('../tools/assemble.js');
 assert.equal(typeof assemble,'function');
 assert.deepEqual(fs.readdirSync(directory),[]);
 const source='.used{color:red}.unused{color:blue}';
 const result=assemble(source,[{start:0,end:16}]);
 assert.equal(result.css,'.used{color:red}');
 assert.equal(result.stats.failed,0);
 assert.deepEqual(fs.readdirSync(directory),[]);
 const guard='.e-con.e-parent:not(.e-lazyloaded):not(.e-no-lazyload){background-image:none!important}';
 assert.equal(assemble(guard,[]).css,guard);
 assert.equal(assemble('.unused{color:blue}',[]).css,'');
 console.log('PASS shared CSS assembly import, coverage selection, Elementor guard, zero side effects');
} finally {fs.rmSync(directory,{recursive:true,force:true});}
