"""Run from repository root with a disposable local PostgreSQL instance."""
import os, subprocess as sp, sys, zipfile, tempfile, re, json
from pathlib import Path
assert os.environ['SOMI_DB_HOST']=='127.0.0.1' and os.environ['SOMI_DB_PORT']=='56527'
post='1d5cc396ed6cbe528ee2a07c9074000742a75250'
def git(*args):
    return sp.check_output(['git',*args])
Path('tests/.runtime').mkdir(exist_ok=True)
for rev in ['70b95e73b21687653482056936a25df9d3be2284',post]:
    with tempfile.TemporaryDirectory(dir=Path('tests/.runtime').resolve()) as tmp:
        root=Path(tmp)
        for ref,paths in [(rev,['app','public/api','database/migrations']),(post,['tests/qa_case_fixture.php','tests/module_http_fixture.php','tests/qa_case_execution.py','tests/fixtures/qa-cases.json'])]:
            z=root/'src.zip'
            sp.check_call(['git','archive','--format=zip','-o',str(z),ref,*paths])
            with zipfile.ZipFile(z) as f: f.extractall(root)
        lines=(root/'public/api/auth/login.php').read_text().splitlines()
        print(rev,len(lines),sum(1 for l in lines if re.search(r'\b(if|while|for|foreach|case|catch)\b',l))+1,
              sum(tuple(lines[i:i+6]) in {tuple(lines[j:j+6]) for j in range(i)} for i in range(len(lines)-5)),flush=True)
        p=root/'tests/qa_case_execution.py'
        s=p.read_text(encoding='utf8')
        s=s[:s.index(' for n in range(1,24):run')]+""" run('TC-V-001',lambda:admin_case(1))
 run('TC-R-001',lambda:rating_case(1))
 run('TC-C-012',lambda:chat_case(12))
 run('TC-V-002',lambda:admin_case(2))
 run('TC-R-002',lambda:rating_case(2))
 run('TC-C-013',lambda:chat_case(13))
 for n in [3,4,21]:run(f'TC-V-{n:03}',lambda:admin_case(n))
 for n in [3,4,5]:run(f'TC-R-{n:03}',lambda:rating_case(n))
 for n in [14,15,16]:run(f'TC-C-{n:03}',lambda:chat_case(n))
 try:locked_login_regression()
 except AssertionError:pass
 print(current['http'],flush=True)
"""+s[s.rindex('finally:'):]
        router=root/'tests/module_http_fixture.php'
        probe="""if (true) {
 xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
 register_shutdown_function(static function(){
  $base=realpath(__DIR__.'/..');
  $out=[];
  foreach(xdebug_get_code_coverage() as $file=>$hits){
    $rel=str_replace(chr(92),'/',substr($file,strlen($base)+1));
    if(str_starts_with($rel,'app/')||str_starts_with($rel,'public/api/')) $out[$rel]=$hits;
  }
  file_put_contents(__DIR__.'/hits.jsonl',json_encode($out).PHP_EOL,FILE_APPEND);
 });
}
"""
        marker="require __DIR__.'/..'.$path;"
        router.write_text(router.read_text(encoding='utf8').replace(marker,probe+marker),encoding='utf8')
        s=s.replace("Popen([PHP,", "Popen([PHP,'-d','zend_extension='+os.environ['EXP02_XDEBUG'],'-d','xdebug.mode=coverage',")
        p.write_text(s.replace('stderr=subprocess.PIPE','stderr=None'),encoding='utf8')
        result=sp.run([sys.executable,str(p)],cwd=root,env=dict(os.environ,SOMI_CASE_OUTPUT=str(root/'results')))
        summary=json.loads((root/'results/summary.json').read_text(encoding='utf8'))
        assert summary['fixture_schema_cleaned'] and summary['total']==15
        assert summary['locked_login']==('PASS' if rev==post else 'FAIL')
        traces=[json.loads(line) for line in (root/'tests/hits.jsonl').read_text().splitlines()]
        cov={}
        for t in traces:
            for f,h in t.items():
                if not h: continue
                for k,v in h.items():
                    if v!=-2:cov[f,k]=max(v,cov.get((f,k),-1))
        print('FILES',len(set(f for f,k in cov)),sum(v>0 for v in cov.values()),len(cov),flush=True)
        Path('tests/.runtime/wide-'+rev[:7]+'.json').write_text(json.dumps([sorted(set(f for f,k in cov)),[ [f,k,v] for (f,k),v in cov.items()]]))

