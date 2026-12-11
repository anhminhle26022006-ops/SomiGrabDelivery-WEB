from pathlib import Path
import json,hashlib,zipfile,datetime,subprocess
p=Path('outputs/full-retest-20261210').resolve();d=json.loads((p/'execution-results.json').read_text(encoding='utf-8'))
assert len(d['cases'])==80 and {r['case_id'] for r in d['cases']}=={f'TC-FULL-{n:03}' for n in range(1,81)}
for r in d['cases']:
 assert r['commit']==d['commit'];q=json.loads((p/r['case_log']).read_text(encoding='utf-8'));assert q['result']['status']==r['status']
 if r['status']=='PASS':assert all(a.get('pass',a.get('pass_',False)) for a in r['assertions']),r['case_id']
 for name in r['evidence']:assert (p/name).is_file(),(r['case_id'],name)
assert not subprocess.check_output(['git','status','--porcelain','--untracked-files=no'],text=True).strip()
assert subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip()==d['commit']
files=sorted(f for f in p.rglob('*') if f.is_file() and f.suffix.lower() in {'.json','.csv','.md','.log','.png','.patch','.xlsx','.py','.php','.cjs'} and not any(x in {'pgdata','sessions'} for x in f.relative_to(p).parts) and f.name!='verification.json')
(p/'MANIFEST.sha256').write_text('\n'.join(hashlib.sha256(f.read_bytes()).hexdigest()+'  '+f.relative_to(p).as_posix() for f in files)+'\n',encoding='utf-8')
v=dict(total=80,unique_ids=80,counts=d['counts'],execution_modes=d['execution_modes'],all_case_logs_present=True,evidence_paths_verified=True,pass_assertions_verified=True,tracked_source_changes=False,commit=d['commit'],workbook_blob_sha=d['workbook_blob_sha'],verified_utc=datetime.datetime.now(datetime.timezone.utc).isoformat(),packaged_files=len(files)+2,excluded=['pgdata','sessions','source.base64'])
(p/'verification.json').write_text(json.dumps(v,indent=2),encoding='utf-8');zpath=p/'SOMI-full-retest-evidence.zip'
with zipfile.ZipFile(zpath,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
 for f in files+[p/'MANIFEST.sha256',p/'verification.json']:z.write(f,f.relative_to(p).as_posix())
with zipfile.ZipFile(zpath) as z:assert z.testzip() is None
(p/'ZIP-SHA256.txt').write_text(hashlib.sha256(zpath.read_bytes()).hexdigest()+'  '+zpath.name+'\n',encoding='utf-8')
print(json.dumps(v));print('ZIP bytes',zpath.stat().st_size)
