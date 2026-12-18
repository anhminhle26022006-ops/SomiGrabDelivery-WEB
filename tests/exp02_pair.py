"""Run from repository root with a disposable local PostgreSQL instance."""
import os, subprocess as sp, sys, zipfile, tempfile, re, json
from pathlib import Path
assert os.environ['SOMI_DB_HOST']=='127.0.0.1' and os.environ['SOMI_DB_PORT']=='56527'
post='1d5cc396ed6cbe528ee2a07c9074000742a75250'
def git(*args):
    return sp.check_output(['git',*args])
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
 try:locked_login_regression()
 except AssertionError:pass
 print(current['http'],flush=True)
"""+s[s.rindex('finally:'):]
        router=root/'tests/module_http_fixture.php'
        probe="""if ($path==='/public/api/auth/login.php') {
 xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
 register_shutdown_function(static function(){
  $target=realpath(__DIR__.'/../public/api/auth/login.php');
  file_put_contents(__DIR__.'/hits.jsonl',json_encode(xdebug_get_code_coverage()[$target]??[]).PHP_EOL,FILE_APPEND);
 });
}
"""
        marker="require __DIR__.'/..'.$path;"
        router.write_text(router.read_text(encoding='utf8').replace(marker,probe+marker),encoding='utf8')
        s=s.replace("Popen([PHP,", "Popen([PHP,'-d','zend_extension='+os.environ['EXP02_XDEBUG'],'-d','xdebug.mode=coverage',")
        p.write_text(s.replace('stderr=subprocess.PIPE','stderr=None'),encoding='utf8')
        result=sp.run([sys.executable,str(p)],cwd=root,env=dict(os.environ,SOMI_CASE_OUTPUT=str(root/'results')))
        summary=json.loads((root/'results/summary.json').read_text(encoding='utf8'))
        assert summary['fixture_schema_cleaned'] and summary['passed']==3
        assert summary['locked_login']==('PASS' if rev==post else 'FAIL')
        traces=[json.loads(line) for line in (root/'tests/hits.jsonl').read_text().splitlines()]
        assert len(traces)==2 and all(traces)
        print('login.php lines',len({k for t in traces for k,v in t.items() if v>0}),len({k for t in traces for k,v in t.items() if v!=-2}),flush=True)
        if result.returncode and not (root/'results/BUG-03.json').exists():raise RuntimeError('Fixture failed')

