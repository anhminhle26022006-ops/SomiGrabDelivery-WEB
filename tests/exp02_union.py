"""Pair isolated PHP unit coverage with exp02_wide.py output, when available."""
from pathlib import Path
import json,sys,os,zipfile,subprocess as sp,tempfile
base=Path('tests/.runtime')
post='1d5cc396ed6cbe528ee2a07c9074000742a75250'
tests=['tests/'+s+'.php' for s in ['domain_entities','order_schedule','voucher_input','open_meteo']]
for rev in ['70b95e73b21687653482056936a25df9d3be2284',post]:
 with tempfile.TemporaryDirectory() as td:
  root=Path(td)
  for ref,items in [(rev,['app']),(post,tests)]:
   z=root/'s.zip'
   sp.check_call(['git','archive','--format=zip','-o',str(z),ref,*items])
   zipfile.ZipFile(z).extractall(root)
  (root/'cov.php').write_text("""<?php
 xdebug_start_code_coverage(XDEBUG_CC_UNUSED|XDEBUG_CC_DEAD_CODE);
 register_shutdown_function(static function(){
  foreach(xdebug_get_code_coverage() as $f=>$h){
   $p=str_replace(chr(92),'/',substr($f,strlen(__DIR__)+1));
   if(str_starts_with($p,'app/')&&$h)file_put_contents(__DIR__.'/trace',json_encode([$p,$h]).PHP_EOL,FILE_APPEND);
  }
 });""")
  for test in tests:
   result=sp.run(['php','-d','zend_extension='+os.environ['EXP02_XDEBUG'],'-d','xdebug.mode=coverage','-d','auto_prepend_file=cov.php',test],cwd=root,capture_output=True)
   print(rev[:7],test,result.returncode,flush=True)
   if result.returncode: raise RuntimeError(result.stderr[:180])
  d={}
  for line in (root/'trace').read_text().splitlines():
   f,h=json.loads(line)
   for k,v in h.items():
    if v!=-2:d[f,k]=max(v,d.get((f,k),-1))
  (base/('unit-'+rev[:7]+'.json')).write_text(json.dumps([[f,k,v] for (f,k),v in d.items()]))
  print('unit',len(set(f for f,k in d)),sum(v>0 for v in d.values()),len(d))
  wide=base/('wide-'+rev[:7]+'.json')
  if wide.exists():
   for f,k,v in json.loads(wide.read_text())[1]:d[f,k]=max(v,d.get((f,k),-1))
   print('union',len(set(f for f,k in d)),sum(v>0 for v in d.values()),len(d))

