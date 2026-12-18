const {chromium}=require('playwright'),assert=require('node:assert/strict'),fs=require('fs'),cp=require('child_process');
const root=fs.mkdtempSync(require('path').join(require('os').tmpdir(),'fluxo-approval-'));
const origin='https://approval.test';
const integrated=process.argv.includes('--local'),base=integrated?'/project/fluxo-approvals/':'/';
const env={...process.env};
const setup=process.argv.includes('--activate');
const pairing=process.argv.includes('--connection');
let firstLink;
if(!integrated)Object.assign(env,{FLUXO_AUTHORITY_DIR:root,FLUXO_AUTHORITY_ORIGIN:origin});
const cli=(...args)=>cp.execFileSync('php',[process.cwd()+'/approvals/office.php',...args],{cwd:root,env,encoding:'utf8'});
let serverArgs=['-t','approvals/public'];
if(integrated){
 for(const folder of ['public','config','vendor'])fs.mkdirSync(root+'/'+folder);
 fs.writeFileSync(root+'/vendor/autoload.php','<?php require '+JSON.stringify(process.env.FLUXO_WEBAUTHN_AUTOLOAD)+';require_once '+JSON.stringify(process.cwd()+'/src/Auth/LocalApprovals.php')+';');
 fs.writeFileSync(root+'/public/index.php','<?php require '+JSON.stringify(process.cwd()+'/index.php')+';');
 if(setup){
  const office=root+'/office';fs.mkdirSync(office);
  cp.execFileSync('php',[process.cwd()+'/approvals/office.php','prepare',origin+'/project/',5,'admin@example.invalid'],{cwd:office,env});
  fs.copyFileSync(office+'/approvals.setup.json',root+'/config/approvals.setup.json');
  firstLink=JSON.parse(cp.execFileSync('php',[process.cwd()+'/tests/local-approval-fixture.php'],{env,cwd:root,input:'{"profile":true}',encoding:'utf8'})).url;
  assert(firstLink.startsWith(origin+base+'#5/setup/'));
 }else cli('setup',origin+'/project/',5,'admin@example.invalid');
 if(pairing){
  const fixture=require('path').resolve('../signage/server/tests/smoke_connection.php');
  fs.writeFileSync(root+'/public/router.php',`<?php
   if($_SERVER['REQUEST_URI']==='/project/admin/signage/devices/createPairingLink'){
    define('APPROVAL_TEST_ROOT',dirname(__DIR__));
    require ${JSON.stringify(fixture)};
   }
   require __DIR__.'/index.php';`);
 }
 serverArgs=['-t',root+'/public',root+'/public/'+(pairing?'router.php':'index.php')];
}else{
fs.writeFileSync(root+'/rights.json',JSON.stringify({5:['reload','trust.manage','pages.publish']}));
env.FLUXO_APPROVAL_TOKEN='a'.repeat(64);
cli('init');}
console.log(root);
const server=cp.spawn('php',['-S','127.0.0.1:19813',...serverArgs],{env});
let log='';server.stderr.on('data',v=>log+=v);
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try {
 const errors=[];
 async function page(width,account=5){
  const p=await browser.newPage({viewport:{width,height:900},hasTouch:width<1000||process.argv.includes('--profile')});
  p.setDefaultTimeout(4500);
  p.on('pageerror',e=>errors.push(String(e)));
  const c=await p.context().newCDPSession(p);
  await c.send('WebAuthn.enable');
  const {authenticatorId}=await c.send('WebAuthn.addVirtualAuthenticator',{options:{protocol:'ctap2',transport:'internal',hasResidentKey:true,hasUserVerification:true,isUserVerified:true,automaticPresenceSimulation:true}});
  await p.route(origin+'/**',async route=>{
   const request=route.request(),headers=await request.allHeaders();
   const res=await new Promise((ok,fail)=>{
    const call=require('http').request({host:'127.0.0.1',port:19813,path:new URL(request.url()).pathname+new URL(request.url()).search,method:request.method(),headers:{...headers,host:'approval.test','accept-encoding':'identity'}},r=>{
      const chunks=[];r.on('data',v=>chunks.push(v));r.on('end',()=>ok({status:r.statusCode,headers:{...r.headers,'set-cookie':(r.headers['set-cookie']||[]).join('\n')},body:Buffer.concat(chunks)}));
    });call.on('error',fail);call.end(request.postData());
   });
   await route.fulfill(res);
  });
  if(integrated)await p.route(origin+'/project/admin/user/security/approvalCandidates',async route=>{
   const data=Object.fromEntries(new URLSearchParams(route.request().postData()));
   const body=cp.execFileSync('php',[process.cwd()+'/tests/local-approval-fixture.php'],{env,cwd:root,input:JSON.stringify(data),encoding:'utf8'});
   await route.fulfill({contentType:'application/json',body});
  });
  if(firstLink && process.argv.includes('--profile')){
   const url=origin+'/project/admin/user/security/';
   let html='';
   const style=fs.readdirSync('public/css').filter(f=>f.endsWith('.css')).map(f=>fs.readFileSync('public/css/'+f,'utf8')).concat(fs.readFileSync('panels/admin/user/profile.css','utf8')).join('\n').replace(/url\("\.\.\/icons\/tabler\/([\w-]+)\.svg"\)|url\([^)]*\)/g,(_,name)=>
    ['x','shield-check','folder-open','lock-open','lock','check','user-key','password','user-scan','plus','trash','chevron-down','chevron-right','key','device-desktop','circle-check','user','download','link','copy','refresh','exclamation-circle'].includes(name)
      ? 'url(data:image/svg+xml;base64,'+fs.readFileSync('public/icons/tabler/'+name+'.svg').toString('base64')+')':'none');
   const loader=fs.readFileSync('public/js/gui/approvals.js','utf8');
   const profileRoute=r=>r.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>'+style+'</style><body class="cms"><div class="cmsMobileHeader"></div><section class="cms profile"><div class="profileGrid" data-account-area="security">'+html+'</div></section><script>'+loader+'</script>'});
   await p.route(url,profileRoute);
   await p.context().addCookies([{url:origin,name:'SIDfixture',value:'cms-session',httpOnly:true,secure:true}]);
   await p.goto(url);
   const login=await p.evaluate(async()=>{
    const k=await navigator.credentials.create({publicKey:{challenge:crypto.getRandomValues(new Uint8Array(32)),rp:{name:'Fluxo'},user:{id:new Uint8Array([5]),name:'test',displayName:'Test'},pubKeyCredParams:[{alg:-7,type:'public-key'}],authenticatorSelection:{userVerification:'required',residentKey:'required'}}});
    return {id:k.id,der:Array.from(new Uint8Array(k.response.getPublicKey()))};
   });
   login.pem=require('crypto').createPublicKey({type:'spki',format:'der',key:Buffer.from(login.der)}).export({format:'pem',type:'spki'});
   const agent='Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15) Firefox/130.0';
   const profile=async()=>{
    html=JSON.parse(cp.execFileSync('php',[process.cwd()+'/tests/local-approval-fixture.php'],{env,cwd:root,input:JSON.stringify({profile:true,login,agent}),encoding:'utf8'})).html;
    await p.reload();
   };
   await profile();
   assert.equal(await p.locator('iframe').count(),0);
   await p.locator('#approval-choice').waitFor();
   assert(await p.locator('#approval-registrationHelp').isHidden());
   assert(await p.locator('#approval-note').isHidden());
   for(const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    await p.evaluate(w=>document.documentElement.dataset.mode=w===820?'dark':'light',width);
    assert.equal(await p.inputValue('#approval-label'),'Mac · Firefox');
    const box=p.getByRole('checkbox',{name:'Create a separate passkey'});
    const caption=p.locator('#approval-choice label').last();
    if(width<1000)await caption.tap();else await caption.click();
    assert(await box.isChecked());
    assert.match(await p.innerText('#approval-nextStep'),/new passkey/);
    await p.screenshot({path:root+'/checked'+width+'.png'});
    await box.press('Space');
    assert(!await box.isChecked());
    assert.match(await p.innerText('#approval-nextStep'),/CMS passkey/);
    await p.waitForTimeout(200);
    await p.locator('body').evaluate(()=>document.fonts.ready);
    assert(await p.locator('body').evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    await p.screenshot({path:root+'/profile'+width+'.png'});
   }
   await p.locator('#approval-label').fill('Office Mac');
   const [chooser]=await Promise.all([p.waitForEvent('filechooser'),p.click('#approval-chooseFile')]);
   await chooser.setFiles(root+'/office/activate.fluxo');
   assert.equal(await p.locator('#approval-filename').innerText(),'activate.fluxo');
   const drop=bytes=>p.evaluate(bytes=>{
    const dt=new DataTransfer();
    dt.items.add(new File([bytes],'activate.fluxo'));
    const button=document.querySelector('#approval-chooseFile');
    for(const type of ['dragover','drop'])if(button.dispatchEvent(new DragEvent(type,{bubbles:true,cancelable:true,dataTransfer:dt})))throw Error(type);
   },bytes);
   await drop('wrong');
   assert.equal(await p.innerText('#approval-filename'),'');
   await drop(fs.readFileSync(root+'/office/activate.fluxo','utf8'));
   for(const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    await p.evaluate(w=>document.documentElement.dataset.mode=w===820?'dark':'light',width);
    assert.equal(await p.innerText('#approval-filename'),'activate.fluxo');
    assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    await p.screenshot({path:root+'/drop'+width+'.png'});
   }
   await p.locator('#approval-register').click();
   await p.locator('#approval-reference').waitFor();
   assert((await p.locator('#approval-projectKey').inputValue()).includes(fs.readFileSync(root+'/.authority.approvals/public.key','utf8')));
   const credentials=async()=>(await c.send('WebAuthn.getCredentials',{authenticatorId})).credentials;
   assert.equal((await credentials()).length,1);
   assert(await p.locator('#approval-unlock').isVisible());
   if(pairing){
    const area=origin+'/project/admin/signage/devices/';
    await p.route(area,r=>r.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>'+style+'</style><body class="cms"><div class="cmsMobileHeader"></div><section class="cms profile"></section><footer class="cmsStatusbar"><span class="cmsSaveState" hidden></span></footer><script>'+loader+'</script>'}));
    await p.goto(area);
    await p.evaluate(()=>window.$=()=>({keydown(){}}));
    await p.addScriptTag({path:'public/js/gui/ui.js'});
    const bad='5.'+'0'.repeat(64)+'.'+'1'.repeat(64)+'.retry';
    assert.equal(await p.evaluate(value=>window.fluxoReview(value),bad),false);
    const alert=p.locator('[data-client-action-messages] > .error');
    await alert.waitFor();
    assert.match(await alert.innerText(),/Could not confirm approval/);
    assert.match(await alert.locator('a').getAttribute('href'),/admin\/user\/security\/#approvals/);
    await p.screenshot({path:root+'/error.png'});
   }
   await p.evaluate(()=>{
    window.sys={core:{},http:{path2pathStr:()=>'',diffUrl:url=>url}};
    window.obj={extend:Object.assign,getQueryString:()=>''};
    window.l=()=>{};
   });
   await p.addScriptTag({path:'public/js/core/server/server.js'});
   if(pairing){
    await p.addScriptTag({path:'public/js/core/server/server.command.js'});
    await p.evaluate(async()=>{
     const view=document.querySelector('.profile');
     const [{data}]=await (await fetch('./createPairingLink')).json();
     view.innerHTML=data.html;
     view.onclick=e=>{
      const button=e.target.closest('button[data-on_click=createPairingLink]');
      if(!button)return;
      const call=new sys.core.server.call({method:'put'});
      call.event={type:'click',target:button,element:button,data:{dataset:{...button.closest('.widget').dataset}}};
      call.send({path:[],action:button.dataset.on_click}).done(result=>{view.innerHTML=result.error||result.html});
     };
    });
    const button=p.getByRole('button',{name:'Get connection link'});
    const grant=root+'/var/signage/pairing/1.json';
    const sent=[];
    p.on('response',resp=>{if(resp.url().endsWith('/createPairingLink'))sent.push(resp)});
    for(const width of [1366,820,390]){
     await p.setViewportSize({width,height:900});
     await p.evaluate(w=>document.documentElement.dataset.mode=w===820?'dark':'light',width);
     await p.screenshot({path:root+'/connect'+width+'.png'});
     if(width===1366)await button.click();else await button.tap();
     await p.locator('#inline-decision[open]').waitFor();
     assert.match(await p.innerText('#inline-decision'),/fluxo-1001/);
     assert(!/fingerprint|createPairingLink|fixture-only/.test(await p.innerText('#inline-decision')));
     assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
     await p.screenshot({path:root+'/review'+width+'.png'});
     await p.click('#inline-cancel');
     await p.waitForFunction(()=>sys.core.server.inFlight===0);
     assert(!fs.existsSync(grant));
     assert.equal(await p.locator('[data-client-action-messages] > .error').count(),0);
     assert.equal(await button.getAttribute('data-save-state'),null);
     assert(!/Not saved yet|new tab/.test(await sent.at(-1).text()));
    }
    await button.click();
    await p.click('#inline-proceed');
    await p.getByText('Copy connection link',{exact:true}).waitFor();
    assert.equal(sent.length,5);
    assert.deepEqual(await Promise.all(sent.map(async r=>!!(await r.request().headerValue('X-Fluxo-Approval-Retry')))),[false,false,false,false,true]);
    const link=await p.getByLabel('Connection link',{exact:true}).inputValue();
    const record=JSON.parse(fs.readFileSync(grant));
    assert.equal(require('crypto').createHash('sha256').update(link.split('#1-')[1]).digest('hex'),record.hash);
    assert.equal(await p.locator('[data-copy]').getAttribute('data-copy'),link);
    assert.equal(p.context().pages().length,1);
    for(const width of [1366,820,390]){
     await p.setViewportSize({width,height:900});
     await p.evaluate(w=>document.documentElement.dataset.mode=w===820?'dark':'light',width);
     assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
     assert(!/cancelled|new tab|Not saved yet/.test(await p.innerText('body')));
     await p.screenshot({path:root+'/link'+width+'.png',mask:[p.locator('[readonly]')]});
    }
    await p.getByText('Use a code instead').click();
    assert.match(await p.getByLabel('One-time code').inputValue(),/^1-\d{12}$/);
    assert.deepEqual(errors,[]);
    assert(!/PHP (Fatal|Warning|Deprecated)/.test(log));
    console.log('PASS Signage connection widget, three cancellations, one approved link, one tab');
    return;
   }
   const direct=data=>JSON.parse(cp.execFileSync('php',[process.cwd()+'/tests/local-approval-fixture.php'],
    {env,cwd:root,input:JSON.stringify(data),encoding:'utf8'}));
   if(process.argv.includes('--maintenance')){
    const submit=(action,parameters,currentMode)=>{
     const issued=Math.floor(Date.now()/1000);
     const payload=Buffer.from(JSON.stringify({purpose:'signage.maintenance',actor:5,action,parameters,
      issued,expires:issued+40,id:require('crypto').randomBytes(16).toString('hex'),server:2,
      device:'1002',target:'a'.repeat(64),grant:'b'.repeat(32)})).toString('base64');
     const {request}=direct({submit:payload,currentMode});
     assert(request);
     return {request,proof:()=>direct({payload}).signature};
    };
    const review=request=>p.evaluate(r=>window.fluxoReview(r),request);
    if(process.argv.includes('--legacy-pointer')){
     const file=root+'/.authority.approvals/rights.json';
     const roles=JSON.parse(fs.readFileSync(file));
     roles[5]=roles[5].filter(x=>!['pointerOn','pointerOff'].includes(x));
     fs.writeFileSync(file,JSON.stringify(roles));
     cli('sign-rights');
     const allowed=()=>cp.spawnSync('php',['-r',
      'require '+JSON.stringify(process.cwd()+'/approvals/Authority.php')+'; (new Systopic\\System\\Approvals\\Authority(".authority.approvals"))->allowed(5,"pointerOn");'
     ],{cwd:root}).status===0;
     assert(!allowed(),'explicit revocation must remain effective');
     const old=()=>fs.utimesSync(root+'/.authority.approvals/rights.sig',1797500000,1797500000);
     old();
     assert(allowed(),'legacy install');
     fs.writeFileSync(file,JSON.stringify({5:['scrollOn','scrollOff','trust.manage']}));
     cli('sign-rights');old();
     assert(!allowed(),'limited role');
     fs.writeFileSync(file,JSON.stringify(roles));
     cli('sign-rights');old();
    }
    const signal='1920x1080:60000';
    const count=async()=>(await credentials())[0].signCount;
    const before=await count();
    for(const width of [390,820,1366]){
     await p.setViewportSize({width,height:900});
     for(const item of [submit('screenshot',{}),submit('scrollOn',{}),submit('scrollOff',{}),
                        submit('pointerOn',{}),submit('pointerOff',{}),
                        submit('startDemo',{}),submit('endDemo',{}),submit('play',{}),submit('reload',{}),submit('display',{mode:'auto',rotation:'1'},'auto'),
                        submit('display',{mode:signal,rotation:'2'},signal),submit('display',{mode:'auto'},'auto')]){
      assert.equal(item.proof(),null);
      assert.equal(await review(item.request),true);
      assert.equal(item.proof().length,128);
      assert.equal(await review(item.request),false);
     }
    }
    assert.equal(await count(),before);
    assert(cli('audit').includes('browser.proof'));
    const shot=submit('screenshot',{});
    const [,ref,tag]=shot.request.split('.');
    const attempt=await p.evaluate(async ({base,ref,tag})=>{
     const db=await new Promise(ok=>{const r=indexedDB.open('fluxo-approvals:'+base);r.onsuccess=()=>ok(r.result)});
     const device=await new Promise(ok=>{const r=db.transaction('devices').objectStore('devices').get(5);r.onsuccess=()=>ok(r.result.id)});
     db.close();
     const post=data=>fetch(base,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({actor:5,device,...data})});
     const begin=await post({op:'direct',ref,tag,step:'begin'});
     const finish=await post({step:'finish',direct:ref,proof:'A'.repeat(86)});
     return [begin.status,finish.status,(await post({step:'list'})).status];
    },{base,ref,tag});
    assert.deepEqual(attempt,[200,403,403]);
    assert.equal(shot.proof(),null);
    for(const item of [submit('display',{mode:signal,rotation:'1',confirmation:'passkey'},signal),
                       submit('display',{mode:signal,rotation:'1'},'auto'),submit('display',{mode:'auto',rotation:'4'},'auto'),
                       submit('display',{mode:'auto',rotation:'1',extra:true},'auto'),submit('label',{name:'Screen'})]){
     assert.equal(await review(item.request.replace(item.request.split('.')[2],tag)),false);
     const result=review(item.request);
     await p.locator('#inline-decision[open]').waitFor();
     assert.equal(item.proof(),null);
     await p.click('#inline-proceed');
     assert.equal(await result,true);
     assert.equal(item.proof().length,128);
    }
    assert.equal(await count(),before+5);
    for(const role of ['PLAYER','SERVER']){
     const operation='Remove and disconnect '+role;
     const item=submit('signage.remove',{role:'SERVER',operation,...(role==='PLAYER'?{player:'1003',fingerprint:'d'.repeat(64)}:{})});
     const result=review(item.request);
     const dialog=p.locator('#inline-decision[open]');
     await dialog.waitFor();
     assert((await dialog.innerText()).includes('Remove and disconnect'));
     assert((await dialog.innerText()).includes('Disconnect this '+role));
     if(role==='PLAYER')assert((await dialog.innerText()).includes('fluxo-1003'));
     for(const width of [390,820,1366]){
      await p.setViewportSize({width,height:900});
      await p.waitForTimeout(500);
      await dialog.screenshot({path:root+'/disconnect'+role+width+'.png'});
      assert(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
     }
     assert.equal(item.proof(),null);
     await p.click('#inline-proceed');
     assert.equal(await result,true);
     assert.equal(item.proof().length,128);
    }
    assert.equal(await count(),before+7);
    assert.deepEqual(errors,[]);
    assert(!/PHP (Fatal|Warning|Deprecated)/.test(log));
    console.log('PASS trusted screenshot and rotation, no passkey, binding, replay, tag, management isolation and 7 step-ups including both disconnects');
    return;
   }
   let attempts=0,writes=0,request;
   await p.route(url+'block',async route=>{
    const req=route.request(),headers=req.headers();
    const retry=headers['x-fluxo-approval-retry'];
    const r=direct({direct:req.postDataJSON().user,retry});
    attempts++;
    if(r.allowed)writes++;
    if(!retry)request=r.request;
    await route.fulfill({contentType:'application/json',headers:r.request?{'X-Fluxo-Approval':request}:{},body:'[]'});
   });
   const trigger=()=>p.evaluate(()=>{
    const call=new sys.core.server.call({method:'put',user:8});
    call.send({path:[],action:'block'}).done(()=>window.completed=true);
   });
   for(const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    await trigger();
    await p.locator('#inline-decision[open]').waitFor();
    assert.match(await p.innerText('#inline-decision'),/Block a user/);
    assert(await p.evaluate(()=>document.querySelector('#inline-decision').scrollWidth<=document.querySelector('#inline-decision').clientWidth));
    await p.screenshot({path:root+'/inline'+width+'.png'});
    await p.click('#inline-cancel');
    await p.waitForFunction(()=>sys.core.server.inFlight===0);
    assert.equal(writes,0);
   }
   assert.equal(direct({direct:9,retry:request.split('.')[1]}).allowed,false);
   await trigger();
   await p.click('#inline-proceed');
   await p.waitForFunction(()=>window.completed&&sys.core.server.inFlight===0);
   assert.equal(attempts,5);
   assert.equal(writes,1);
   assert.equal(direct({direct:8,retry:request.split('.')[1]}).allowed,false);
   assert.equal(await p.evaluate(request=>window.fluxoReview(request),request),false);
   assert(cli('audit').includes('cms.users.blockUser'));
   const sample=direct({submit:Buffer.from(JSON.stringify({purpose:'system.action',actor:5,action:'signage.manage',
    target:{change:'Add a verified PLAYER',serverName:'fluxo-1001 (#2)',playerName:'Insel 02',device:'fluxo-1002',revision:'a'.repeat(64)},
    id:'8'.repeat(32),issued:Math.floor(Date.now()/1000),expires:Math.floor(Date.now()/1000)+118})).toString('base64')});
   for (const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    await p.evaluate(request=>{window.fluxoReview(request.replace('.queued','.retry'))},sample.request);
    const dialog=p.locator('#inline-decision[open]');
    await dialog.waitFor();
    assert.match(await dialog.innerText(),/SERVER Config/);
    assert.match(await dialog.innerText(),/fluxo-1002/);
    assert(!/revision|aaaaaaa|addManagedPlayer/.test(await dialog.innerText()));
    assert(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth));
    await p.screenshot({path:root+'/player'+width+'.png'});
    if(width===820)await p.keyboard.press('Escape');
    else await p.click(width===1366?'#inline-proceed':'#inline-cancel');
    await dialog.waitFor({state:'detached'});
   }
   const now=Math.floor(Date.now()/1000);
   const usb=direct({submit:Buffer.from(JSON.stringify({purpose:'signage.maintenance',actor:5,action:'signage.manage',
    target:'a'.repeat(64),server:2,device:'1002',grant:'b'.repeat(32),parameters:{operation:'Allow USB input',role:'PLAYER',
      model:'abcd:1234',port:'2-1.3',instance:'e'.repeat(64)},id:'d'.repeat(32),issued:now,expires:now+40})).toString('base64')});
   await p.evaluate(request=>{window.usbReview=window.fluxoReview(request)},usb.request);
   const usbDialog=p.locator('#inline-decision[open]');
   await usbDialog.waitFor();
   for(const expected of ['Allow USB input','fluxo-1002','2-1.3','abcd:1234'])assert((await usbDialog.innerText()).includes(expected));
   for(const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    assert(await usbDialog.locator('section').evaluate(el=>el.scrollWidth<=el.clientWidth));
    await p.waitForTimeout(450);
    await p.screenshot({path:root+'/usb'+width+'.png'});
   }
   await p.click('#inline-proceed');
   await usbDialog.waitFor({state:'detached'});
   await p.evaluate(()=>window.usbReview);
   console.log('PASS USB device, model, port and passkey');
   const issued=Math.floor(Date.now()/1000);
   const revoke=direct({submit:Buffer.from(JSON.stringify({purpose:'signage.maintenance',actor:5,action:'signage.manage',
    target:'a'.repeat(64),server:2,device:'1001',grant:'b'.repeat(32),parameters:{role:'SERVER',operation:'Disable remote control'},
    id:'f'.repeat(32),issued,expires:issued+40})).toString('base64')});
   await p.evaluate(request=>{window.revokeReview=window.fluxoReview(request)},revoke.request);
   await usbDialog.waitFor();
   assert.match(await usbDialog.innerText(),/Disable remote control/);
   assert.match(await usbDialog.innerText(),/Device ID\s*fluxo-1001/);
   assert.doesNotMatch(await usbDialog.innerText(),/USB|undefined/);
   for(const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    await p.waitForTimeout(500);
    assert(await usbDialog.locator('section').evaluate(el=>el.scrollWidth<=el.clientWidth));
    await p.screenshot({path:root+'/revoke'+width+'.png'});
   }
   await p.click('#inline-proceed');
   await usbDialog.waitFor({state:'detached'});
   await p.evaluate(()=>window.revokeReview);
   console.log('PASS disable remote control with SERVER identity and passkey');
   const start=Math.floor(Date.now()/1000);
   const website=direct({submit:Buffer.from(JSON.stringify({purpose:'signage.maintenance',actor:5,action:'signage.manage',
    target:'a'.repeat(64),server:2,device:'1001',grant:'b'.repeat(32),
    parameters:{role:'SERVER',operation:'Set PLAYER website',player:'1003',url:'https://gallery.example.org/',hosts:'images.example.org',fingerprint:'c'.repeat(64)},
    id:'1'.repeat(32),issued:start,expires:start+40}).replaceAll('/','\\/')).toString('base64')});
   await p.evaluate(request=>{window.siteReview=window.fluxoReview(request)},website.request);
   await usbDialog.waitFor();
   for(const expected of ['Set PLAYER website','fluxo-1003','https://gallery.example.org/','images.example.org'])assert((await usbDialog.innerText()).includes(expected));
   for(const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    await p.waitForTimeout(300);
    assert(await usbDialog.locator('section').evaluate(el=>el.scrollWidth<=el.clientWidth));
    await p.screenshot({path:root+'/website'+width+'.png'});
   }
   await p.click('#inline-proceed');
   await usbDialog.waitFor({state:'detached'});
   await p.evaluate(()=>window.siteReview);
   console.log('PASS approved website, PLAYER identity and hosts');
   const publication=op=>JSON.parse(cp.execFileSync('php',[require('path').resolve('../signage/server/tests/publication-fixture.php'),op],
    {env,cwd:root,encoding:'utf8'}));
   for(const method of ['close','escape','passkey']){
    const item=publication('request');
    await p.evaluate(({request,method})=>{
     window.refreshes=0;
     const widget=document.createElement('cms-live-status');
     widget.id='cancel-widget'; widget.refresh=()=>window.refreshes++; document.body.append(widget);
     if(method==='passkey')navigator.credentials.get=async()=>{throw new DOMException('Cancelled','NotAllowedError')};
     window.result=window.fluxoReview(request);
    },{request:item.request,method});
    await p.locator('#inline-decision[open]').waitFor();
    if(method==='escape')await p.keyboard.press('Escape');
    else await p.click(method==='passkey'?'#inline-proceed':'#inline-cancel');
    assert.equal(await p.evaluate(()=>window.result),false);
    assert.equal(await p.evaluate(()=>{delete navigator.credentials.get;document.querySelector('#cancel-widget').remove();return window.refreshes}),1);
    const cancelled=publication('read');
    assert.equal(cancelled.status,'cancelled');
    assert.equal(cancelled.proof,null);assert.equal(cancelled.activate,null);assert.equal(cancelled.deliver,null);
   }
   console.log('PASS close, Escape and cancelled passkey withdraw publication without delivery');
   const queued=publication('request');
   assert.equal(queued.status,'pending');
   assert.equal(queued.activate,null);
   assert.equal(queued.deliver,null);
   let sent=0;
   await p.route(url+'deliver',async route=>{
    sent++;
    await route.fulfill({contentType:'application/json',headers:{'X-Fluxo-Approval':queued.request},body:'[]'});
   });
   await p.evaluate(()=>{new sys.core.server.call({method:'put'}).send({path:[],action:'deliver'})});
   await p.locator('#inline-decision[open]').waitFor();
   assert.match(await p.innerText('#inline-decision'),/Version\s+4/);
   const review=p.locator('#inline-decision');
   assert.equal(await review.locator('header .barmenu button[aria-label="Close"] .cmsIcon-xmark').count(),1);
   assert.equal(await review.locator('footer button').count(),1);
   assert.equal(await review.locator('footer button .cmsIcon-user-key').count(),1);
   assert.match(await p.innerText('#inline-decision'),/fluxo-1001/);
   for(const width of [390,820,1920]){
    await p.setViewportSize({width,height:900});
    assert(await review.locator('section').evaluate(el=>el.offsetWidth<= (innerWidth<=1024 ? innerWidth : 38*parseFloat(getComputedStyle(document.documentElement).fontSize)+1) && el.scrollWidth<=el.clientWidth));
    await p.waitForTimeout(400);
    await p.screenshot({path:root+'/publish'+width+'.png'});
   }
   await p.setViewportSize({width:1366,height:900});
   await p.click('#inline-proceed');
   await p.locator('#inline-decision').waitFor({state:'detached'});
   const approved=publication('read');
   assert.equal(approved.status,'approved');
   assert.equal(approved.proof.length,128);
   assert.equal(approved.activate,4);
   assert.equal(approved.deliver,4);
   for(const failure of ['wrong-key','changed']){
    const refused=publication(failure);
    assert.equal(refused.proof,null);
    assert.equal(refused.activate,null);
    assert.equal(refused.deliver,null);
   }
   assert.equal(sent,1);
   login.pem=login.pem.replace('MFk','AAk');
   await profile();
   await p.locator('#approval-name').waitFor();
   assert.equal(await p.textContent('#approval-name'),'Office Mac');
   await p.locator('#approval-unlock').click();
   await p.locator('#approval-devices article').first().waitFor();
   assert.equal((await credentials()).length,1);
   assert.match(await p.innerText('#approval-remaining'),/^Locks in 4:/);
   const profilePage=p;
   const views=async (name,p=profilePage)=>{
    for(const width of [1366,820,390]){
     await p.setViewportSize({width,height:900});
     await p.evaluate(w=>{document.documentElement.dataset.mode=w===820?'dark':'light';document.querySelector('.profile').scrollTop=0;window.scrollTo(0,0)},width);
     await p.waitForTimeout(160);
     assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),name+' fits '+width);
     await p.screenshot({path:root+'/'+name+width+'.png',fullPage:true});
    }
   };
   await p.locator('#approval-empty').waitFor();
   assert(await p.locator('#approval-account').isHidden());
   assert(await p.locator('#approval-pending').isHidden());
   await views('open');
   const idle=[];
   const record=r=>{if(r.method()==='POST')idle.push(r.url())};
   p.on('request',record);
   await p.waitForTimeout(4600);
   p.off('request',record);
   assert.deepEqual(idle,[],'no automatic approval list requests while idle');
   await p.locator('#approval-devices summary').first().tap();
   await p.locator('#approval-devices code').first().waitFor();
   await p.locator('#approval-key summary').tap();
   const [keyDownload]=await Promise.all([p.waitForEvent('download'),p.click('#approval-downloadKey')]);
   assert.equal(fs.readFileSync(await keyDownload.path(),'utf8'),fs.readFileSync(root+'/.authority.approvals/public.key','utf8'));
   await p.screenshot({path:root+'/profile-open.png'});
   await p.locator('#approval-key summary').tap();
   await p.locator('#approval-devices summary').first().tap();
   await p.click('#approval-invitePanel > summary');
   const choices=p.locator('#approval-candidates button:visible');
   await choices.first().waitFor();
   assert.equal(await choices.count(),2);
   assert(await p.locator('#approval-subject').isHidden());
   await views('picker');
   await p.fill('#approval-search','no matching name');
   assert.equal(await choices.count(),0);
   assert(await p.locator('#approval-noMatch').isVisible());
   await p.fill('#approval-search','BRANDT');
   await choices.first().tap();
   assert.equal(await p.innerText('#approval-personName'),'Ben <Brandt>');
   await p.click('#approval-changePerson');
   await p.fill('#approval-search','editor@');
   assert.equal(await choices.count(),1);
   await choices.first().tap();
   assert.equal(await p.innerText('#approval-personName'),'Anna Keller');
   assert(await p.locator('#approval-invite').isDisabled());
   await p.getByText('Signage',{exact:true}).click();
   await p.locator('#approval-permissions label[for="approval-role-reload"]').first().click();
   assert(await p.locator('#approval-permissions input[value=reload]').isChecked());
   assert(await p.locator('#approval-invite').isEnabled());
   await views('invite');
   await p.getByText('Signage',{exact:true}).click();
   await views('selection');
   await p.click('#approval-invite');
   await p.locator('#approval-people article').first().waitFor();
   const pending=direct({direct:11});
   assert(pending.request);
   await p.tap('#approval-refreshApprovals');
   await p.locator('#approval-requests article').first().waitFor({timeout:8500});
   assert(await p.locator('#approval-empty').isHidden());
   await views('pending');
   await p.getByText('Decline',{exact:true}).click();
   await p.locator('#approval-empty').waitFor();
   for(const width of [1366,820,390]){
    await p.setViewportSize({width,height:900});
    await p.evaluate(w=>document.documentElement.dataset.mode=w===820?'dark':'light',width);
    await p.getByText('Cancel invitation',{exact:true}).first().click();
    await p.locator('dialog.cmslightbox[open]').waitFor();
    assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    await p.screenshot({path:root+'/decision'+width+'.png'});
    await p.click('#approval-cancel');
   }
   firstLink=null;
   const other=await page(390);
   const otherId=await other.textContent('#browserCode');
   assert.match(otherId,/^[a-f0-9]{32}$/);
   await other.route(url,profileRoute);
   await other.goto(url);
   await other.locator('#approval-checkStatus').tap();
   await other.getByText('Still waiting for approval.').waitFor();
   assert(await other.locator('#approval-unlock').isHidden());
   assert(await other.locator('#approval-note').isHidden());
   assert.equal(await other.textContent('#approval-browserCode'),otherId);
   await views('waiting',other);
   const lockedStatus=p.waitForResponse(r=>r.request().method()==='POST'&&r.request().postDataJSON().step==='status'&&r.request().postDataJSON().proof);
   await p.click('#approval-lock');
   const checked=await lockedStatus;
   assert.deepEqual(await checked.json(),{pending:true});
   const signed=checked.request().postDataJSON();
   const sendCheck=data=>p.evaluate(async({base,data})=>(await fetch(base,{
    method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)
   })).status,{base,data});
   assert.equal(await sendCheck(signed),403,'status nonce is single use');
   const fresh=await p.evaluate(async({base,device})=>(await fetch(base,{
    method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({actor:5,device,step:'status'})
   })).json(),{base,device:signed.device});
   assert.equal(await sendCheck({...signed,...fresh}),403,'proof must match the specific challenge');
   assert.equal(await sendCheck({actor:5,device:signed.device,step:'list'}),403,'status does not unlock');
   await p.reload();
   await p.getByText('Pending approvals',{exact:true}).waitFor();
   assert.equal(await p.locator('#approval-devices article').count(),0);
   assert(!(await p.innerText('body')).includes(otherId.slice(0,24)));
   await views('lockedPending');
   await p.tap('#approval-unlock');
   await p.getByText('Approve device',{exact:true}).waitFor({timeout:8500});
   assert(await p.locator('#approval-empty').isHidden());
   const comparison=await p.innerText('#approval-devices');
   assert(comparison.includes(otherId.slice(0,24).match(/.{8}/g).join(' ')));
   assert(!comparison.replaceAll(' ','').includes(otherId));
   await views('devices');
   assert(await p.getByRole('button',{name:'Approve device'}).locator('.cmsIcon-check').isVisible());
   const decline=p.getByRole('button',{name:'Decline browser request'});
   assert(await decline.locator('.cmsIcon-xmark').isVisible());
   const approveRect=await p.getByText('Approve device',{exact:true}).boundingBox();
   const declineRect=await decline.boundingBox();
   assert(declineRect.x>=approveRect.x+approveRect.width && Math.abs(approveRect.y-declineRect.y)<5);
   await p.getByText('Approve device',{exact:true}).click();
   assert(await p.locator('#approval-proceed .cmsIcon-user-key').isVisible());
   await p.fill('#approval-suffix',otherId.slice(-8));
   await p.click('#approval-proceed');
   await p.getByText('Revoke',{exact:true}).waitFor();
   await other.tap('#approval-checkStatus');
   await other.locator('#approval-unlock').waitFor();
   assert(await other.locator('#approval-comparison').isHidden());
   assert.equal(await other.textContent('#approval-browserCode'),'');
   assert(await other.locator('#approval-session').isHidden());
   await views('approved',other);
   const rejected=await page(390);
   await p.tap('#approval-refreshApprovals');
   await decline.waitFor({timeout:8500});
   await decline.tap();
   await p.getByText('Browser request declined. No access was granted.').waitFor();
   await rejected.tap('#checkStatus');
   await rejected.getByText('Request declined',{exact:true}).waitFor();
   assert(await rejected.locator('#comparison').isHidden());
   assert(await rejected.locator('#unlock').isHidden());
   await rejected.tap('#retry');
   await rejected.locator('#register').waitFor();
   assert(await other.locator('#approval-indicator').isHidden());
   const clear=p.waitForResponse(r=>r.request().method()==='POST'&&r.request().postDataJSON().step==='status'&&r.request().postDataJSON().proof);
   await p.click('#approval-lock');
   assert.deepEqual(await (await clear).json(),{pending:false});
   assert(await p.locator('#approval-indicator').isHidden());
   await p.click('#approval-unlock');
   await p.getByText('Revoke',{exact:true}).waitFor();
   await p.getByText('Revoke',{exact:true}).click();
   await p.click('#approval-proceed');
   await p.getByText('Revoke',{exact:true}).waitFor({state:'hidden'});
   const approvalCookie=async()=>(await p.context().cookies()).find(c=>c.name.startsWith('__Host-fluxoapproval'));
   const cookie=await approvalCookie();
   assert(cookie && cookie.secure && cookie.httpOnly && cookie.sameSite==='Strict');
   const locked=p.waitForResponse(r=>r.request().method()==='POST'&&r.request().postDataJSON().step==='lock');
   await p.locator('#approval-lock').click();
   const device=(await locked).request().postDataJSON().device;
   assert(await p.locator('#approval-remaining').isHidden());
   const list=()=>p.evaluate(async({base,device})=>(await fetch(base,{
    method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({actor:5,device,step:'list'})
   })).status,{base,device});
   assert.equal(await list(),403,'lock ends access');
   assert((await p.context().cookies()).some(c=>c.name==='SIDfixture'&&c.value==='cms-session'));
   await p.click('#approval-unlock');
   await p.locator('#approval-devices article').first().waitFor();
   assert.notEqual((await approvalCookie()).value,cookie.value);
   assert.equal(await list(),200);
   await p.context().clearCookies({name:cookie.name});
   assert.equal(await list(),403,'CMS cookie alone cannot list approvals');
   await p.click('#approval-lock');
   await p.locator('#approval-access').waitFor();
   const editUrl=origin+'/project/admin/access/users/edit/general/?user_id=8';
   const edit=direct({editor:true});
   const editCss=fs.readFileSync('panels/admin/080_access/010_users/edit/user.css','utf8').replace(/^@import.*$/m,'');
   await p.route(editUrl,r=>r.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>'+style+editCss+'</style><body class="cms"><div class="cmsMobileHeader"></div><div class="cms cmslightbox userEdit" data-size="2"><section>'+edit.html+'</section></div><script>'+loader+'</script>'}));
   await p.goto(editUrl);
   await p.click('#approval-unlock');
   await p.locator('#approval-selected').waitFor();
   assert.equal(await p.innerText('#approval-personName'),'Ben <Brandt>');
   assert(await p.locator('#approval-changePerson').isHidden());
   assert(await p.locator('#approval-key').isHidden());
   assert(!/editor@example/.test(await p.innerText('body')));
   for(const width of [1366,820,390]){
    await p.setViewportSize({width,height:900});
    await p.evaluate(w=>{document.documentElement.dataset.mode=w===820?'dark':'light';document.querySelector('main.userEdit').scrollTop=9999},width);
    await p.waitForTimeout(200);
    assert(await p.evaluate(()=>[document.documentElement,document.querySelector('main.userEdit')].every(e=>e.scrollWidth<=e.clientWidth)));
    await p.screenshot({path:root+'/editor'+width+'.png'});
   }
   await p.getByText('Signage',{exact:true}).tap();
   await p.locator('#approval-permissions label[for="approval-role-reload"]').last().tap();
   await p.tap('#approval-invite');
   await p.locator('#approval-people article').first().waitFor();
   assert.match(await p.innerText('#approval-people'),/person8@example.invalid/);
   assert(!/editor@example/.test(await p.innerText('body')));
   await p.getByText('Cancel invitation',{exact:true}).click();
   await p.click('#approval-proceed');
   await p.locator('#approval-selected').waitFor();
   assert.equal(await p.innerText('#approval-personName'),'Ben <Brandt>');
   await p.click('#approval-lock');
   assert.equal(await p.locator('#approval-candidates button').count(),0);
   assert.deepEqual(errors,[]);
   assert(!/PHP (Fatal|Warning|Deprecated)/.test(log));
   console.log('PASS directory, invite from Access, withdraw, profile, one existing passkey, approved key retained after login record changed');
   return;
  }
  await p.goto(firstLink||origin+base+'#'+account);
  await p.locator('#label').waitFor();
  const suggestion=await p.inputValue('#label');
  assert.match(suggestion,/^.+ · Chrome$/);
  if(firstLink){
   await p.locator('#chooseFile').waitFor();
   for(const width of [390,820,1366]){
    await p.setViewportSize({width,height:900});
    assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    await p.evaluate(()=>document.fonts.ready);
    await p.waitForTimeout(200);
    assert.equal(await p.locator('body > header').count(),1);
    await p.screenshot({path:root+'/activation'+width+'.png'});
   }
   await p.setInputFiles('#activation',{name:'wrong.fluxo',mimeType:'application/octet-stream',buffer:Buffer.alloc(64,97)});
   await p.click('#register');await p.locator('#note').getByText(/unavailable/).waitFor();
   assert(!fs.existsSync(root+'/.authority.approvals'));
   await p.setInputFiles('#activation',root+'/office/activate.fluxo');
   firstLink=null;
  }
  const name=width===1366 ? suggestion : 'Test '+width;
  if(width!==1366)await p.fill('#label',name);
  await p.click('#register');
  await p.locator('#reference').waitFor();
  assert.equal(await p.textContent('#name'),name);
  assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  await p.screenshot({path:root+'/'+width+'.png'});
  return p;
 }
 const a=await page(1366);
 if(!a)return;
 const id=async p=>p.textContent('#browserCode');
 if(setup){
  assert(fs.existsSync(root+'/config/approvals.required'));
  assert(!fs.existsSync(root+'/config/approvals.setup.json'));
  assert((await a.inputValue('#projectKey')).includes(fs.readFileSync(root+'/.authority.approvals/public.key','utf8')));
 }else {cli('first','5',await id(a));await a.click('#checkStatus')}
 await a.click('#unlock');await a.locator('#devices article').waitFor();
 let payload;
 const exchange=data=>integrated?JSON.parse(cp.execFileSync('php',[process.cwd()+'/tests/local-approval-fixture.php'],{env,cwd:root,input:JSON.stringify(data.submit?data:{payload}),encoding:'utf8'})):new Promise((yes,no)=>{
   const call=require('http').request({host:'127.0.0.1',port:19813,path:'/',method:'POST',headers:{host:'approval.test',authorization:'Bearer '+env.FLUXO_APPROVAL_TOKEN}},r=>{
     const items=[];r.on('data',v=>items.push(v));r.on('end',()=>yes(JSON.parse(Buffer.concat(items))));
   });call.on('error',no);call.end(JSON.stringify(data));
 });
 const issued=Math.floor(Date.now()/1000);
 const submit=action=>exchange({submit:payload=Buffer.from(JSON.stringify({purpose:'signage.maintenance',actor:5,action,issued,expires:issued+40,id:'a'.repeat(32),server:1,device:'1002',target:'b'.repeat(64),grant:'c'.repeat(32),parameters:{}})).toString('base64')});
 assert((await submit('shell')).error);
 const request=await submit('reload');assert(request.id);
 await a.click('#refreshApprovals');
 await a.getByText('Approve',{exact:true}).waitFor({timeout:8000});
 await a.screenshot({path:root+'/command.png',fullPage:true});
 await a.setViewportSize({width:390,height:844});
 assert(await a.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 await a.getByText('Request details').click();
 await a.locator('details[open] pre').waitFor();
 await a.screenshot({path:root+'/narrow-command.png',fullPage:true});
 await a.setViewportSize({width:1366,height:900});
 await a.getByText('Approve',{exact:true}).click();
 await a.getByText('No pending actions.').waitFor();
 assert.equal((await exchange({read:request.id})).signature.length,128);
 assert((await a.innerText('#note')).includes('SERVER'));
 const now=Math.floor(Date.now()/1000);
 const systemOrder={purpose:'system.action',actor:5,action:'pages.publish',target:{node:12,page:10},id:'e'.repeat(32),issued:now,expires:now+120};
 const denied=await exchange({submit:payload=Buffer.from(JSON.stringify(systemOrder)).toString('base64')});
 assert(denied.id);
 await a.click('#refreshApprovals');
 await a.getByText('Decline',{exact:true}).click({timeout:8500});
 await a.getByText('No pending actions.').waitFor();
 const rejected=await exchange({read:denied.id});
 assert.equal(rejected.signature,null);
 assert.equal(rejected.declined,true);
 const retry={...systemOrder,id:'f'.repeat(32)};
 const accepted=await exchange({submit:payload=Buffer.from(JSON.stringify(retry)).toString('base64')});
 assert(accepted.id && accepted.id!==denied.id);
 await a.click('#refreshApprovals');
 await a.getByText('Approve',{exact:true}).click({timeout:8500});
 await a.getByText('No pending actions.').waitFor();
 assert.equal((await exchange({read:accepted.id})).signature.length,128);
 await a.click('#invitePanel summary');
 if(integrated){await a.locator('#candidates button').first().click()}else{
 await a.fill('#subject','5');await a.fill('#email','admin@example.invalid');
 await a.click('#invite');await a.locator('#inviteError').waitFor();
 assert((await a.innerText('#inviteError')).includes('yourself'));
 await a.fill('#subject','7');await a.fill('#email','editor@example.invalid');
 }
 if(integrated)await a.getByText('Signage',{exact:true}).click();
 await a.check('#permissions input[value=reload]');
 await a.click('#invite');
 await a.locator('#people article').waitFor();
 const firstAttempt=await page(390,7);
 await a.click('#refreshApprovals');
 const decline=a.getByRole('button',{name:'Decline browser request'});
 await decline.waitFor({timeout:8500});
 assert(await decline.locator('svg').isVisible());
 await decline.click();
 await a.getByText('Browser request declined. No access was granted.').waitFor();
 await firstAttempt.tap('#checkStatus');
 await firstAttempt.getByText('Request declined',{exact:true}).waitFor();
 const invited=await page(390,7),ref=await id(invited);
 await a.click('#refreshApprovals');
 await a.getByText('Verify and approve').waitFor({timeout:8000});
 assert(await a.getByRole('button',{name:'Verify and approve'}).locator('.cmsIcon-check svg').isVisible());
 for(const width of [1366,820,390]){
  await a.setViewportSize({width,height:900});
  assert(await a.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  await a.setViewportSize({width,height:Math.max(900,await a.evaluate(()=>document.documentElement.scrollHeight))});
  await a.waitForTimeout(180);
  assert.equal(await a.locator('body > header').count(),1);
  await a.screenshot({path:root+'/people'+width+'.png'});
 }
 assert(!await a.evaluate(ref=>document.body.innerHTML.includes(ref),ref));
 await a.getByText('Verify and approve').click();
 assert(await a.locator('#proceed .cmsIcon-user-key svg').isVisible());
 await a.click('#cancel');
 await a.getByText('Verify and approve').click();
 for(const width of [1366,820,390]){
  await a.setViewportSize({width,height:820});
  await a.waitForTimeout(200);
  assert(await a.evaluate(()=>document.querySelector('dialog').scrollWidth<=document.querySelector('dialog').clientWidth));
  await a.screenshot({path:root+'/verify'+width+'.png'});
 }
 await a.fill('#suffix',ref.endsWith('00000000')?'ffffffff':'00000000');await a.click('#proceed');
 await a.locator('#note').getByText(/Could not confirm/).waitFor();
 await a.getByText('Verify and approve').click();
 await a.fill('#suffix',ref.slice(-8));await a.click('#proceed');
 await a.getByText('Revoke access').waitFor();
 await invited.tap('#checkStatus');
 await invited.click('#unlock');await invited.locator('#devices article').waitFor();
 assert(await invited.locator('#management').isHidden());
 await a.getByText('Revoke access').click();
 await a.click('#proceed');
 await a.locator('#people').getByText(/revoked/).waitFor();
 await invited.tap('#refreshApprovals');
 await invited.locator('#session').waitFor({state:'hidden',timeout:8500});
 assert(await invited.locator('#note').isVisible());
 await a.setViewportSize({width:1366,height:900});
 const b=await page(390);
 await a.click('#refreshApprovals');
 await a.getByText('Approve device').waitFor({timeout:8000});
 assert(await a.getByRole('button',{name:'Approve device'}).locator('.cmsIcon-check svg').isVisible());
 await a.screenshot({path:root+'/pending.png'});
 const secondId=await id(b);
 await a.getByText('Approve device').click();
 await a.fill('#suffix',secondId.slice(-8));await a.click('#proceed');
 await a.getByText('Revoke',{exact:true}).waitFor();
 await b.evaluate(()=>window.dispatchEvent(new Event('focus')));
 await b.click('#unlock');await b.locator('#devices article').first().waitFor();
 await b.screenshot({path:root+'/mobile.png',fullPage:true});
 const tablet=await page(820);
 await tablet.clock.install();
 await tablet.clock.fastForward(301000);
 await tablet.locator('#retry').waitFor();
 assert(await tablet.locator('#comparison').isHidden());
 assert.equal(await tablet.textContent('#browserCode'),'');
 await tablet.tap('#retry');
 await tablet.locator('#register').waitFor();
 await a.getByText('Revoke',{exact:true}).click();
 await a.click('#proceed');
 await a.locator('#devices').getByText('Revoke',{exact:true}).waitFor({state:'hidden'});
 const locked=a.waitForResponse(r=>r.request().method()==='POST'&&r.request().postDataJSON().step==='lock');
 await a.click('#lock');
 assert((await locked).ok());
 const device=(await locked).request().postDataJSON().device;
 assert.equal(await a.evaluate(async device=>(await fetch(location.pathname,{
  method:'POST',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({actor:5,device,step:'begin',op:'invite',ref:''})
 })).status,device),403);
 await a.locator('#access').waitFor();
 assert.equal(await a.locator('#people article').count(),0);
 await a.clock.install();
 await a.click('#unlock');await a.locator('#session').waitFor();
 await a.locator('#devices article').first().waitFor();
 await a.clock.fastForward(301000);
 await a.locator('#access').waitFor();
 assert.equal(await a.locator('#requests article').count(),0);
 assert.deepEqual(errors,[]);
 assert(!/PHP (Fatal|Warning|Deprecated)/.test(log));
 console.log(cli('audit').slice(0,320),'PASS');
 }finally{await browser.close()}
})().catch(e=>{console.error(e,log.slice(-1400));process.exitCode=1}).finally(()=>server.kill())
