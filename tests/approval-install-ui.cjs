// Run only against a disposable MySQL socket. No existing database is selected.
const {chromium}=require('playwright'), assert=require('node:assert/strict'), fs=require('fs'), cp=require('child_process');
const root=fs.mkdtempSync(require('path').join(require('os').tmpdir(),'fluxo-approval-'));
const socket=process.env.FLUXO_TEST_SOCKET;
assert(socket && fs.statSync(socket).isSocket());
const db='fluxo_test_setup_'+require('crypto').randomBytes(6).toString('hex');
const sql=query=>cp.execFileSync('mysql',['--no-defaults','--socket='+socket,'--user=root','-N','-e',query],{encoding:'utf8'}).trim();
sql('CREATE DATABASE '+db+' CHARACTER SET utf8mb4');
console.log(root);
for(const dir of ['var','config','public'])fs.mkdirSync(root+'/'+dir);
fs.writeFileSync(root+'/var/setup.account','1');
fs.writeFileSync(root+'/config/config.json',JSON.stringify({packages:{system:{instance:'DEV.test'},db:{connections:{main:{name:db,host:'localhost',user:'root',pass:''}}}}}));
fs.writeFileSync(root+'/public/index.php',`<?php
require getenv('FLUXO_WEBAUTHN_AUTOLOAD');
require ${JSON.stringify(process.cwd()+'/tests/bootstrap.php')};
$project=dirname(__DIR__);
$_SERVER['HTTPS']='on';
$_SERVER['SCRIPT_NAME']='/project/public/index.php';
\\Systopic\\Db\\Schema\\Schema::setDefaultTablePrefix('cms');
\\Systopic\\System\\Auth\\LocalApprovals::boot($project);
\\Systopic\\System\\Config\\Config::boot($project.'/config',$_SERVER,$project);
if(\\Systopic\\System\\Setup\\Setup::accountPending($project))
    \\Systopic\\System\\Setup\\Setup::run($project,$_SERVER,null);
echo 'Setup complete';
`);
const port=19823;
const server=cp.spawn('php',['-d','pdo_mysql.default_socket='+socket,'-S','127.0.0.1:'+port,'-t',root+'/public',root+'/public/index.php']);
let log='';
server.stderr.on('data',v=>log+=v);
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try {
  const page=await browser.newPage({hasTouch:true});
  page.setDefaultTimeout(6000);
  const errors=[];
  page.on('pageerror',e=>errors.push(String(e)));
  await page.route('https://setup.test/**',async route=>{
   const req=route.request();
   const res=await new Promise((ok,fail)=>{
    const call=require('http').request({host:'127.0.0.1',port,path:new URL(req.url()).pathname,method:req.method(),headers:{...req.headers(),host:'setup.test'}},r=>{
     const chunks=[];r.on('data',v=>chunks.push(v));r.on('end',()=>ok({status:r.statusCode,headers:r.headers,body:Buffer.concat(chunks)}));
    });call.on('error',fail);call.end(req.postData());
   });
   await route.fulfill(res);
  });
  const url='https://setup.test/project/public/';
  await page.goto(url);
  for(const w of [1366,820,390]){
   await page.setViewportSize({width:w,height:820});
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth && document.querySelectorAll('h1').length===1));
   await page.waitForTimeout(120);
   await page.screenshot({path:root+'/setup'+w+'.png'});
  }
  await page.fill('[name=name]','example');
  await page.fill('[name=email]','user@example.invalid');
  for(const field of ['password','password1'])await page.fill('[name='+field+']','Q7!sampleFixture139');
  await Promise.all([page.waitForNavigation(),page.locator('button').first().tap()]);
  if(!await page.locator('[download]').count())throw Error((await page.innerText('body')).slice(0,600));
  for(const w of [1366,820,390]){
   await page.setViewportSize({width:w,height:820});
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth && document.querySelectorAll('h1').length===1));
   await page.waitForTimeout(120);
   await page.screenshot({path:root+'/download'+w+'.png'});
  }
  const [file]=await Promise.all([page.waitForEvent('download'),page.locator('[download]').tap()]);
  const config=JSON.parse(fs.readFileSync(root+'/config/approvals.setup.json'));
  assert.equal(file.suggestedFilename(),'activate.fluxo');
  assert.equal(config.digest,require('crypto').createHash('sha256').update(fs.readFileSync(await file.path())).digest('hex'));
  assert.equal(config.url,'https://setup.test/project/public/fluxo-approvals/');
  assert.equal(config.email,'user@example.invalid');
  assert.equal(config.actor,2);
  assert.equal(sql('SELECT user_email FROM '+db+'.usm_users WHERE user_id=2'),config.email);
  assert(!fs.existsSync(root+'/var/setup.account'));
  assert(!fs.existsSync(root+'/public/activate.fluxo'));
  await page.goto(url);
  assert.equal(await page.innerText('body'),'Setup complete');
  const ticket=cp.execFileSync('php',['-r',
    'require "approvals/Installation.php"; echo Systopic\\System\\Approvals\\Installation::pending($argv[1])->ticket(time()+300);',root],{encoding:'utf8'});
  const c=await page.context().newCDPSession(page);
  await c.send('WebAuthn.enable');
  await c.send('WebAuthn.addVirtualAuthenticator',{options:{protocol:'ctap2',transport:'internal',hasResidentKey:true,hasUserVerification:true,isUserVerified:true,automaticPresenceSimulation:true}});
  await page.goto(config.url+'#2/setup/'+ticket);
  await page.setInputFiles('#activation',{name:'activate.fluxo',mimeType:'application/octet-stream',buffer:fs.readFileSync(await file.path())});
  await page.click('#register');
  await page.locator('#projectKey').waitFor();
  assert.equal(await page.inputValue('#projectKey'),fs.readFileSync(root+'/.authority.approvals/public.key','utf8'));
  assert(fs.existsSync(root+'/config/approvals.required'));
  assert(!fs.existsSync(root+'/config/approvals.setup.json'));
  assert.deepEqual(errors,[]);
  assert(!/PHP (Fatal|Warning|Deprecated)/.test(log));
  console.log('PASS new administrator, activation download, matching digest and single setup');
 }finally{await browser.close()}
})().catch(e=>{console.error(e,log.slice(-900));process.exitCode=1}).finally(()=>{server.kill();sql('DROP DATABASE '+db)});
