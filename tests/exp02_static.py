"""Run from the repository root. Compare first-party PHP in app and public/api."""
import sys, tempfile, json, subprocess as sp, zipfile
from pathlib import Path
tools=Path('tests/.runtime/exp02tools').resolve()
sys.path.insert(0,str(tools))
import lizard
cli=tools/'node_modules/jscpd/bin/jscpd'
from importlib.metadata import version
print(version('lizard'), json.loads((cli.parent.parent/'package.json').read_text(encoding='utf8'))['version'],flush=True)
for rev in ['70b95e73b21687653482056936a25df9d3be2284','1d5cc396ed6cbe528ee2a07c9074000742a75250']:
 with tempfile.TemporaryDirectory(dir=Path.cwd()) as tmp:
  base=Path(tmp)
  root=base/'src'
  z=base/'source.zip'
  sp.check_call(['git','archive','--format=zip','-o',str(z),rev,'app','public/api'])
  with zipfile.ZipFile(z) as f:
   f.extractall(root,[x for x in f.namelist() if x.endswith('.php')])
  files=sorted(root.rglob('*.php'))
  funcs=[(fn.cyclomatic_complexity,p.relative_to(root).as_posix(),fn.name,fn.start_line) for p in files for fn in lizard.analyze_file(str(p)).function_list]
  assert funcs
  print(rev,len(files),len(funcs),sum(x[0] for x in funcs),sum(x[0]>15 for x in funcs),sorted(funcs,reverse=True)[:3],flush=True)
  sp.run(['node',str(cli),'--silent','--min-lines','5','--min-tokens','50','--mode','mild','--format','php','--reporters','json','--output','report','src'],cwd=base,check=True)
  print(list((base/'report').glob('*')), flush=True)
  report=json.loads((base/'report/jscpd-report.json').read_text(encoding='utf8'))
  print(report['statistics']['total'],flush=True)
  Path('tests/.runtime/'+rev[:7]+'-static.json').write_text(json.dumps([funcs,report]))

