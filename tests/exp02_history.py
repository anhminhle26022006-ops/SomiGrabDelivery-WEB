import subprocess as sp, tempfile, re
from pathlib import Path
def src(r,p):return sp.check_output(['git','show',r+':'+p]).decode()
def run(*cmd):return sp.check_output(cmd).decode().strip()
for rev in ('ebc4a58','5cc6a88','31fc297','fbc17d6','2d1a96a','a15067b'):
 print(rev,run('git','log','-1','--format=%h %p %ad','--date=short',rev))
 if rev in ('2d1a96a','a15067b'):
  s=src(rev,'app/Services/OrderQuoteService.php')
  fmt=re.search(r"\$now->format\(([^)]+)\)",s[s.index('SELECT * FROM pricing_policies'):])[1]
  print('B08',run('php','-r',"$now=new DateTimeImmutable('2026-12-01T10:00:00.750000Z');echo $now->format("+fmt+");"))
  continue
 js=src(rev,'public/assets/js/admin-vouchers.js')
 if rev in ('31fc297','fbc17d6'):
  money=js[js.index('const money ='):].split('\n\n')[0]
  print('B05',run('node','-e',money+'\nconsole.log(money("9007199254740993","VND").replace(/[^0-9]/g,""))'))
  continue
 with tempfile.TemporaryDirectory() as td:
  for f in ('DeliveryInput.php','DeliveryApiError.php'):
   (Path(td)/f).write_bytes(src(rev,'app/Services/'+f).encode())
  api=src(rev,'public/api/admin/vouchers.php')
  for var,key,x in [('startsAt','starts_at','not-a-date'),('startsAt','starts_at','2026-02-30T10:00:00Z'),('perCustomer','per_customer_limit','2147483648')]:
   expr=re.search(r'\$'+var+r' = (.*?);',api,re.S)[1]
   print(run('php','-r',"""require $argv[1];$input=['%s'=>'%s'];try{$z=%s;echo 'accepted';}catch(Throwable $e){echo get_class($e).' '.($e->errorCode??'');}"""%(key,x,expr),str(Path(td)/'DeliveryInput.php')))
 expr=re.search(r'\$\{(.*?discount_value.*?)\}% ',js)[1]
 print('B04',run('node','-e','const item={discount_value:1275};console.log('+expr+')'))
 a=src(rev,'public/assets/js/customer/assistant.js')
 guard=re.search(r'if \((typeof data.answer .*?)\) \{',a)
 print('B06 blank rejected',run('node','-e',"const data={answer:'   '};console.log("+ (guard[1] if guard else 'false')+")"))
 service=src(rev,'app/Services/GeminiSupportService.php')
 logs=[x.strip() for x in service.splitlines() if 'error_log(' in x and 'HTTP ' in x]
 assert len(logs)==1
 result=sp.run(['php','-d','error_log=','-r',"""$status=503;$response='EXP02_TEST_MARKER';"""+logs[0]],capture_output=True,check=True)
 assert b'503' in result.stderr
 print('B07 synthetic marker in log',b'EXP02_TEST_MARKER' in result.stderr)
