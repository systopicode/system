const endpoint = new URL('.', import.meta.url);
if (location.origin === endpoint.origin && location.pathname === endpoint.pathname) mount(document);

export function mount(root) {
if (window !== top) throw Error('Open approvals in your own browser window.');
const profile = root !== document;
const loginOffer = profile ? root.dataset.loginOffer : '';
const $ = id => root.querySelector('#' + (profile ? 'approval-' : '') + id);
const [account,setup,token] = (profile ? root.dataset.account : location.hash.slice(1)).split('/');
const actor=Number(account);
let ticket=setup==='setup' && /^\d+\.[0-9a-f]{64}$/.test(token||'') ? token : null;
const [,subject,email] = location.hash.slice(1).split('/');
if(subject)history.replaceState(null,'',profile?'#approvals':'#'+account);
let disposed=false;
const encode=buf=>btoa(String.fromCharCode(...new Uint8Array(buf))).replaceAll('+','-').replaceAll('/','_').replaceAll('=','');
const decode=s=>Uint8Array.from(atob(s.replaceAll('-','+').replaceAll('_','/')),c=>c.charCodeAt(0));
let local,db,busy=false,timer,until,deadline,referenceTimer;
function notice(message='',success=false){
 const el=$('note');
 el.hidden=!message;el.textContent=message;
 el.classList.toggle('success',success);
}
function report(message){
 notice(message);$('note').scrollIntoView({block:'nearest'});
}
function closeDecision(){
 if($('decision').open)$('decision').close();
 $('suffix').value='';$('decisionInfo').textContent='';$('decisionTitle').textContent='';$('proceed').textContent='';
}
function lockView(){
 clearTimeout(timer);clearTimeout(deadline);closeDecision();
 until=0;expanded.clear();cmsRequests.clear();
 for(const id of ['requests','people','devices','permissions'])$(id).replaceChildren();
 $('subject').value='';$('email').value='';$('inviteError').hidden=true;$('invitePanel').open=false;
 $('session').hidden=$('lock').hidden=$('remaining').hidden=true;
}
function decide(title,explanation,info,verify,fn){
 const d=$('decision');
 $('decisionTitle').textContent=title;
 $('decisionBody').textContent=explanation;
 $('decisionInfo').textContent=info;
 $('compare').hidden=!verify;$('suffix').disabled=!verify;$('suffix').value='';
 $('proceed').textContent=verify?'Verify with passkey':title;
 $('cancel').onclick=closeDecision;
 d.querySelector('form').onsubmit=e=>{
  e.preventDefault();
  const suffix=$('suffix').value.toLowerCase();closeDecision();fn(suffix);
 };
 d.showModal();$(verify?'suffix':'cancel').focus();
}
function wait(req){return new Promise((ok,fail)=>{req.onsuccess=()=>ok(req.result);req.onerror=()=>fail(req.error)})}
function store(){return db.transaction('devices','readwrite').objectStore('devices')}
async function post(data){
 const r=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({actor,device:local?.id||'',...data})});
 if(disposed)throw Error("Approval view closed.");
 if(!r.ok&&ticket)throw Error('Activation unavailable. Check your file and reopen Security for a fresh link.');
 if(!r.ok){
  if(data.step==='list')throw Error('Access ended. Open approvals again or ask a trusted person to check this browser.');
  if(data.offer)throw Error('Reopen Security to refresh your sign-in passkeys and check your invitation.');
  if(data.op==='enroll')throw Error('Registration unavailable. Ask a trusted person to check your invitation and account ID.');
  if(data.op==='open'&&local.pending)throw Error('This browser is waiting for approval. Ask a trusted person to verify the ID below.');
  throw Error('Could not confirm. Check the browser ID, permissions and time remaining.');
 }
 return r.json();
}
async function confirmAction(op,ref=''){
 let setup={};
 if(ticket&&op==='enroll'){
  const file=$('activation').files[0];
  if(!file||file.size!==64)throw Error('Choose the activation file from installation.');
  setup={ticket,activation:await file.text()};
 }
 const enrolling=op==='enroll';
 const reuse=enrolling&&loginOffer&&!$('separate').checked;
 const {options}=await post({op,ref,step:'begin',...setup,...(reuse?{offer:loginOffer}:{})});
 options.challenge=decode(options.challenge);
 const create=enrolling&&!reuse;
 if(create)options.user.id=decode(options.user.id);
 for(const key of ['allowCredentials','excludeCredentials'])for(const item of options[key]||[])item.id=decode(item.id);
 const credential=await navigator.credentials[create?'create':'get']({publicKey:options});
 const key=enrolling?await crypto.subtle.generateKey({name:'ECDSA',namedCurve:'P-256'},false,['sign','verify']):local.key;
 if(enrolling){
  // Check storage before activating the first browser with a non-exportable key.
  await new Promise((ok,fail)=>{
   const tx=db.transaction('devices','readwrite'),devices=tx.objectStore('devices');
   devices.put(key,'storage-check');devices.delete('storage-check');
   tx.oncomplete=ok;tx.onabort=()=>fail(Error('Allow storage in a regular browser window and try again.'));
  });
 }
 const proof=await crypto.subtle.sign({name:'ECDSA',hash:'SHA-256'},key.privateKey,options.challenge);
 const r=credential.response;
 const value=await post({step:'finish',...setup,proof:encode(proof),credential:credential.id,client:encode(r.clientDataJSON),
  ...(enrolling?{binding:encode(await crypto.subtle.exportKey('raw',key.publicKey))}:{}),
  ...(create?{attestation:encode(r.attestationObject)}:
  {auth:encode(r.authenticatorData),signature:encode(r.signature)})});
 if(enrolling){
  if(value.publicKey){
   ticket=null;$('activation').value='';
   if(profile)root.dataset.account=account;
   $('projectKey').value=value.publicKey;
   $('projectKey').onclick=()=>$('projectKey').select();
   $('key').hidden=false;
   notice('First browser approved. Save the public project key for device setup.',true);
  }
  local={key,id:value.id,label:ref,pending:value.publicKey?0:Date.now()+300000};
  await wait(store().put(local,actor));show();
 }else if(op==='open'){
  local.pending=0;await wait(store().put(local,actor));until=Date.now()+295000;
  $('access').hidden=$('unlock').hidden=$('retry').hidden=true;
  $('session').hidden=$('lock').hidden=$('remaining').hidden=false;
  showRemaining();
  clearInterval(referenceTimer);
  deadline=setTimeout(()=>{show();notice('Session ended. Open approvals again to continue.');},295000);
 }
}
function show(){
 lockView();clearInterval(referenceTimer);
 $('actions').hidden=false;
 $('new').hidden=$('register').hidden=!!local;
 $('access').hidden=$('unlock').hidden=!local;
 $('retry').hidden=true;
 if(!local)return;
 $('name').textContent=local.label;
 $('reference').textContent=local.pending?'Compare this ID with your approver. Once approved, open approvals.':'Use your passkey to review requests.';
 $('countdown').hidden=!local.pending;
 if(!local.pending)return;
 const code=document.createElement('strong');code.textContent=local.id;
 $('reference').append(' ',code);
 function remaining(){
  const seconds=Math.max(0,Math.ceil((local.pending-Date.now())/1000));
  $('countdown').textContent=seconds?'ID valid for '+Math.floor(seconds/60)+':'+String(seconds%60).padStart(2,'0'):
    'Time is up. If approved, open approvals. Otherwise start over.';
  if(!seconds){
   clearInterval(referenceTimer);
   $('retry').hidden=false;code.hidden=true;
   $('reference').firstChild.textContent='The comparison window has closed.';
  }
 }
 referenceTimer=setInterval(remaining,1000);remaining();
}
function row(area,text,actions,title='',details='',remaining=''){
 const box=document.createElement('article'),label=document.createElement('pre');
 if(profile)label.className='backupLog';
 if(title){
  const heading=document.createElement('strong');
  heading.textContent=title;box.append(heading);
  const time=document.createElement('small');
  time.dataset.expires=String(remaining);box.append(time);
 }
 label.textContent=text;box.append(label);
 if(details){
  const more=document.createElement('details'),summary=document.createElement('summary'),raw=document.createElement('pre');
  raw.className='backupLog';
  summary.textContent='Request details';raw.textContent=details;more.append(summary,raw);
  more.dataset.id=actions[0][2];more.open=expanded.has(more.dataset.id);
  more.ontoggle=()=>{if(more.isConnected){if(more.open)expanded.add(more.dataset.id);else expanded.delete(more.dataset.id)}};
  box.append(more);
 }
 for(const [title,op,id] of actions){
  const button=document.createElement('button');button.type='button';button.textContent=title;
  button.className=['revoke','deny','withdraw'].includes(op)?'button secondary':'button submit';
  button.dataset.key=op+'-'+id;
  button.onclick=()=>{
   if(op==='accept'||op==='approve'){
    decide('Verify browser','Compare the first 24 characters directly with the person. Ask for the last eight over a known channel.',text,true,suffix=>run(op,id+suffix));
    return;
   }
   if(op==='withdraw'||op==='revoke'){
    decide(title,op==='revoke'?'This browser will lose access.':'This removes the invitation or all access for this person, including pending requests.',text,false,()=>run(op,id));
    return;
   }
   run(op,id);
  };box.append(button);
 }
 $(area).append(box);
}
const expanded=new Set(),cmsRequests=new Set();
const titles=new Map(Object.entries({
 reload:'Reload page',play:'Start playback',screenshot:'Take screenshot',startDemo:'Start demo',
 endDemo:'End demo',scrollOn:'Allow scrolling',scrollOff:'Disable scrolling',label:'Change device name',
 display:'Change display settings',deliver:'Deliver content',publish:'Publish content',
 'pages.publish':'Publish page','pages.unpublish':'Unpublish page','pages.emptyTrash':'Empty trash'
}));
const permissionNames=new Map([...titles,['trust.manage','Manage trusted people']]);
function management(people,delegable){
 $('management').hidden=!people;
 if(!people)return;
 if(!$('permissions').querySelector('input')){
  for(const role of delegable){
   const label=document.createElement('label'),check=document.createElement('input');
   check.type='checkbox';check.value=role;
   label.textContent=permissionNames.get(role)||role;
   const section=role.split('.')[0];
   const category=({trust:'People and access',users:'People and access',roles:'People and access',groups:'People and access',access:'People and access',pages:'Publishing',settings:'System',backup:'System',database:'System',assets:'System',media:'System'})[section]||'Signage';
   let group=Array.from($('permissions').querySelectorAll('details')).find(el=>el.firstChild.textContent===category);
   if(!group){
    group=document.createElement('details');const title=document.createElement('summary');title.textContent=category;
    group.append(title);group.open=delegable.length<=8;$('permissions').append(group);
   }
   if(profile){
    const row=$('choice').firstElementChild.cloneNode(true);
    check.className='custom';check.id='approval-role-'+role;
    row.querySelector('input').replaceWith(check);
    row.lastElementChild.replaceWith(label);
    for(const target of row.querySelectorAll('label'))target.htmlFor=check.id;
    group.append(row);
   }else{label.prepend(check);group.append(label)}
  }
  if(subject&&/^[1-9][0-9]*$/.test(subject)&&email){
   $('subject').value=subject;$('email').value=decodeURIComponent(email||'');
   $('invitePanel').open=true;
  }
  $('invite').onclick=()=>{
   const who=Number($('subject').value);
   const roles=Array.from($('permissions').querySelectorAll('input:checked'),i=>i.value);
   if(!$('subject').reportValidity()||!$('email').reportValidity())return;
   $('inviteError').hidden=true;
   if(!Number.isSafeInteger(who)||who===actor||!roles.length){
    $('inviteError').textContent=who===actor?'You cannot invite yourself. Choose another account.':'Choose an account and at least one permission.';
    $('inviteError').hidden=false;return;
   }
   run('invite',JSON.stringify({actor:who,email:$('email').value,roles}));
  };
 }
 $('people').replaceChildren();
 for(const p of people){
  const info='Account '+p.actor+' · '+p.email+' · '+p.status+'\n'+p.roles.map(r=>permissionNames.get(r)||r).join(', ');
  const manageable=p.roles.every(role=>delegable.includes(role));
  const actions=!manageable||p.actor===actor||['expired','revoked'].includes(p.status)?[]:
    [[p.status==='pending'?'Cancel invitation':'Revoke access','withdraw',p.id]];
  row('people',info,actions);
  if(!manageable)continue;
  for(const device of p.devices||[]){
   row('people','Account '+p.actor+' · '+device.label+'\n'+device.id+'…',
       [['Verify and approve','accept',p.id+'/'+device.id]]);
  }
 }
}
function showRemaining(){
 if(!$('session').hidden){
  const seconds=Math.max(0,Math.ceil((until-Date.now())/1000));
  $('remaining').textContent='Locks in '+Math.floor(seconds/60)+':'+String(seconds%60).padStart(2,'0');
 }
 for(const time of $('requests').querySelectorAll('small[data-expires]')){
  const left=Number(time.dataset.expires)-Math.floor(Date.now()/1000);
  time.textContent=left>0?left+' s remaining':'Expired. Request this action again in the CMS.';
  if(left<=0)for(const button of time.parentElement.querySelectorAll('button'))button.disabled=true;
 }
}
const clock=setInterval(showRemaining,1000);
async function refresh(){
 if($('session').hidden)return;
 if(Date.now()>=until){show();notice('Session ended. Open approvals again.');return}
 const {devices,requests,people,delegable,labels}=await post({step:'list'});
 if($('session').hidden||Date.now()>=until)return;
 for(const [id,title] of Object.entries(labels)){titles.set(id,title);permissionNames.set(id,title)}
 management(people,delegable);
 const focused=document.activeElement.dataset.key;
 $('requests').textContent=requests.length?'':'No pending actions.';
 $('devices').replaceChildren();
 for(const d of devices){
  const own=d.id===local.id;
  const pending=d.status==='pending';
  row('devices',d.label+(own?' · This browser':pending?' · Compare ID · '+Math.max(0,d.expires-Math.floor(Date.now()/1000))+' s':'')+'\n'+(pending?d.id+'…':d.id),
      own?[]:pending?[['Approve device','approve',d.id]]:[['Revoke','revoke',d.id]]);
 }
 cmsRequests.clear();
 for(const r of requests){
  const task=JSON.parse(r.body);
  if(task.purpose==='system.action')cmsRequests.add(r.id);
  const title=titles.get(task.action) || task.action;
  const lines=[task.purpose==='system.action'?'CMS · Account '+actor:'Signage · Account '+actor];
  if(task.server)lines.push('SERVER · '+task.server);
  if(task.device)lines.push('PLAYER · fluxo-'+task.device);
  if(task.version)lines.push('Version · '+task.version);
  for(const [field,value] of Object.entries(task)){
   if(['server','device','version','actor','purpose','action','id','expires','issued','grant'].includes(field))continue;
   if(field==='target' && typeof value==='string'){
    lines.push('Target fingerprint · '+value.slice(0,12)+'…');continue;
   }
   if(field==='parameters' && JSON.stringify(value)==='{}')continue;
   if(field==='target' && value && typeof value==='object'){
    for(const [k,v] of Object.entries(value)){
     if(k==='revision')continue;
     lines.push(k.replace(/([a-z])([A-Z])/g,'$1 $2').replace(/^./,c=>c.toUpperCase())+' · '+(typeof v==='string'?v:JSON.stringify(v)));
    }
   }else lines.push(field+' · '+JSON.stringify(value));
  }
  row('requests',lines.join('\n'),[['Approve','sign',r.id],['Decline','deny',r.id]],title,
      JSON.stringify(task,null,2),r.expires);
 }
 showRemaining();
 if(focused)Array.from(root.querySelectorAll('button[data-key]')).find(el=>el.dataset.key===focused)?.focus({preventScroll:true});
 clearTimeout(timer);timer=setTimeout(()=>run('refresh'),4000);
}
async function run(op,ref){
 if(disposed||busy)return;
 if(op==='refresh'&&$('decision').open){timer=setTimeout(()=>run('refresh'),1000);return}
 busy=true;clearTimeout(timer);
 if(op!=='refresh')notice();
 if(!['open','enroll'].includes(op)&&$('session').hidden){busy=false;return}
 for(const id of ['lock','register','unlock','invite'])$(id).disabled=true;
 try{
  if(op!=='refresh')await confirmAction(op,ref);
  if(op==='sign')notice(cmsRequests.has(ref)?
   'Approved. Return to the CMS and repeat the same action before the request expires.':
   'Approved. The SERVER will collect the order. Check its status in the CMS.',true);
  if(op==='deny')notice('Declined. The action will not run.',true);
  if(op==='accept'||op==='approve')notice('Browser approved. The person can now open approvals.',true);
  if(op==='withdraw'||op==='revoke')notice('Access removed.',true);
  if(op==='invite'){
   notice('Invitation created. Ask the person to open Security in their CMS profile within 24 hours.',true);
   $('invitePanel').open=false;$('subject').value='';$('email').value='';
   $('permissions').querySelectorAll('input').forEach(i=>i.checked=false);
  }
  await refresh();
 }
 catch(e){
  if(disposed)return;
  if(op==='refresh'||op==='open')show();
  else if(!$('session').hidden)timer=setTimeout(()=>run('refresh'),4000);
  report(e.name==='NotAllowedError'?'Passkey cancelled or timed out. Try again when ready.':e.message);
 }
 finally{busy=false;for(const id of ['lock','register','unlock','invite'])$(id).disabled=false}
}
(async()=>{
 if(!window.isSecureContext||!window.PublicKeyCredential||!window.crypto?.subtle){
  report('Use a browser with passkeys and open Security over HTTPS.');return;
 }
 if(!Number.isSafeInteger(actor)||actor<1){$('launch').hidden=false;return}
 if(ticket){
  $('setup').hidden=false;$('registrationHelp').hidden=true;
  $('registerLabel').textContent='Activate this browser';
 }
 if(loginOffer){
  $('choice').hidden=false;
  $('separate').onchange=()=>{
   $('nextStep').textContent=$('separate').checked?'You’ll create a new passkey just for approvals.':
    'Your CMS passkey will be used. Approve each browser separately.';
  };
  $('separate').onchange();
 }
 // Only a suggestion for new registrations. Never change a stored browser name.
 $('label').defaultValue=(profile ? root : document.getElementById('approvals')).dataset.browserName || '';
 $('account').textContent='Account '+actor+' · '+location.hostname;
 const req=indexedDB.open('fluxo-approvals:'+endpoint.pathname,1);
 req.onupgradeneeded=()=>req.result.createObjectStore('devices');
 db=await wait(req);
 if(disposed){db.close();return}
 local=ticket ? null : await wait(store().get(actor));
 if(disposed)return;
 show();
 $('chooseFile').onclick=()=>$('activation').click();
 $('activation').onchange=()=>$('filename').textContent=$('activation').files[0]?.name||'';
 $('register').onclick=()=>{
  const name=$('label').value.trim();
  if(ticket&&!$('activation').files.length){report('Choose your activate.fluxo file first.');$('chooseFile').focus();return}
  if(!/^[\p{L}\p{N} .·_-]{1,48}$/u.test(name)){report('Name this browser using letters, numbers, spaces, dots, underscores or hyphens.');$('label').focus();return}
  run('enroll',name);
 };
 $('lock').onclick=async()=>{
  show();notice('Approvals locked.',true);
  try{await post({step:'lock'})}catch{report('View hidden. Close this window. The server session will expire in five minutes.')}
 };
 $('unlock').onclick=()=>run('open');
 $('retry').onclick=async()=>{if(local.pending&&local.pending<Date.now()){await wait(store().delete(actor));local=null;show()}};
})().catch(()=>report('Allow storage in a regular browser window, then reopen Security.'));

function hide(){
 if(!$('session').hidden){
  show();
  if(profile)fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({actor,device:local.id,step:'lock'}),keepalive:true}).catch(()=>{});
 }
}
window.addEventListener('pagehide',hide);
return ()=>{
 disposed=true;
 window.removeEventListener('pagehide',hide);
 hide();clearInterval(clock);clearInterval(referenceTimer);clearTimeout(timer);clearTimeout(deadline);
 db?.close();
};
}
