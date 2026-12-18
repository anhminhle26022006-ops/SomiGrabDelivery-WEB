import json,subprocess as sp,tempfile,zipfile
from pathlib import Path
base=Path('tests/.runtime')
a,b=[json.loads((base/(r+'.json')).read_text()) for r in ['70b95e7','1d5cc39']]
assert a[0]==b[0]
print(a[0])
for rev,d in zip(['70b95e7','1d5cc39'],[a,b]):
 with tempfile.TemporaryDirectory() as td:
  z=Path(td)/'s.zip'
  sp.check_call(['git','archive','--format=zip','-o',str(z),rev,*d[0]])
  zipfile.ZipFile(z).extractall(td)
  print(sp.check_output(['php','-r',"""$seen=[];$dup=$total=$cc=0;
foreach(array_slice($argv,1) as $f){
$t=[];$cc++;
foreach(token_get_all(file_get_contents($f)) as $v){
if(is_array($v)){
 if(in_array($v[0],[T_COMMENT,T_DOC_COMMENT,T_WHITESPACE]))continue;
 if(in_array($v[0],[T_IF,T_ELSEIF,T_FOR,T_FOREACH,T_WHILE,T_CASE,T_CATCH,T_BOOLEAN_AND,T_BOOLEAN_OR]))$cc++;
 $v=$v[1];
}
$t[]=$v;
}
for($i=0;$i<=count($t)-50;$i++){
 $k=implode(chr(0),array_slice($t,$i,50));$total++;
 if(isset($seen[$k]))$dup++;
 $seen[$k]=1;
}
}
echo "$cc $dup $total";""",*d[0]],cwd=td).decode())
 print(sum(v>0 for f,k,v in d[1] if not f.endswith('/login.php')),sum(not f.endswith('/login.php') for f,k,v in d[1]))
