'use strict';
const $=id=>document.getElementById(id);
const [account,subject,email]=location.hash.slice(1).split('/');
const actor=Number(account);
let ticket=subject==='setup' && /^\d+\.[0-9a-f]{64}$/.test(email||'')?email:null;
if(subject)history.replaceState(null,'','#'+account);
const encode=buf=>btoa(String.fromCharCode(...new Uint8Array(buf))).replaceAll('+','-').replaceAll('/','_').replaceAll('=','');
const decode=s=>Uint8Array.from(atob(s.replaceAll('-','+').replaceAll('_','/')),c=>c.charCodeAt(0));
let local,db,busy=false,timer,until;
function wait(req){return new Promise((ok,fail)=>{req.onsuccess=()=>ok(req.result);req.onerror=()=>fail(req.error)})}
function store(){return db.transaction('devices','readwrite').objectStore('devices')}
async function post(data){
 const r=await fetch('./',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({actor,device:local?.id||'',...data})});
 if(!r.ok&&ticket)throw Error('Activation unavailable. Check your file and reopen Security for a fresh link.');
 if(!r.ok)throw Error('Approval unavailable. Check registration and try again.');
 return r.json();
}
async function confirmAction(op,ref=''){
 let setup={};
 if(ticket&&op==='enroll'){
  const file=$('activation').files[0];
  if(!file||file.size!==64)throw Error('Choose the activation file from installation.');
  setup={ticket,activation:await file.text()};
 }
 const {options}=await post({op,ref,step:'begin',...setup});
 options.challenge=decode(options.challenge);
 const create=op==='enroll';
 if(create)options.user.id=decode(options.user.id);
 for(const key of ['allowCredentials','excludeCredentials'])for(const item of options[key]||[])item.id=decode(item.id);
 const credential=await navigator.credentials[create?'create':'get']({publicKey:options});
 const key=create?await crypto.subtle.generateKey({name:'ECDSA',namedCurve:'P-256'},false,['sign','verify']):local.key;
 const proof=await crypto.subtle.sign({name:'ECDSA',hash:'SHA-256'},key.privateKey,options.challenge);
 const r=credential.response;
 const value=await post({step:'finish',...setup,proof:encode(proof),credential:credential.id,client:encode(r.clientDataJSON),
  ...(create?{binding:encode(await crypto.subtle.exportKey('raw',key.publicKey)),attestation:encode(r.attestationObject)}:
  {auth:encode(r.authenticatorData),signature:encode(r.signature)})});
 if(create){
  if(value.publicKey){
   ticket=null;$('activation').value='';
   $('note').textContent='First browser approved. Save the public project key for device setup. '+value.publicKey;
  }
  local={key,id:value.id,label:ref,pending:value.publicKey?0:Date.now()+300000};
  await wait(store().put(local,actor));show();
 }else if(op==='open'){
  local.pending=0;await wait(store().put(local,actor));until=Date.now()+295000;
  $('access').hidden=true;$('session').hidden=false;
 }
}
function show(){
 $('new').hidden=!!local;$('access').hidden=!local;$('session').hidden=true;
 if(!local)return;
 $('name').textContent=local.label;
 $('reference').textContent=local.pending?'Compare this ID with your approver or an approved browser within five minutes. '+local.id:'Confirm your identity to continue.';
 $('retry').hidden=!local.pending||Date.now()<local.pending;
 if(local.pending && $('retry').hidden)setTimeout(()=>{if(local?.pending)show()},local.pending-Date.now()+100);
}
function row(area,text,actions,title='',details='',remaining=''){
 const box=document.createElement('article'),label=document.createElement('pre');
 if(title){
  const heading=document.createElement('strong');
  heading.textContent=title;box.append(heading);
  const time=document.createElement('small');
  time.textContent=remaining+' s remaining';box.append(time);
 }
 label.textContent=text;box.append(label);
 if(details){
  const more=document.createElement('details'),summary=document.createElement('summary'),raw=document.createElement('pre');
  summary.textContent='Request details';raw.textContent=details;more.append(summary,raw);
  more.dataset.id=actions[0][2];more.open=expanded.has(more.dataset.id);
  more.ontoggle=()=>{if(more.isConnected){if(more.open)expanded.add(more.dataset.id);else expanded.delete(more.dataset.id)}};
  box.append(more);
 }
 for(const [title,op,id] of actions){
  const button=document.createElement('button');button.textContent=title;
  if(['revoke','deny','withdraw'].includes(op))button.className='secondary';
  button.dataset.key=op+'-'+id;
  button.onclick=()=>{
   if(op==='accept'||op==='approve'){
    const suffix=prompt('Ask the person for the last eight characters of the browser ID over a known channel.');
    if(suffix===null)return;
    if(suffix.trim().toLowerCase()!==id.slice(-8)){alert('Browser ID does not match.');return}
   }
   if(op==='withdraw'&&!confirm('Withdraw this invitation or revoke all devices and pending actions for this account?'))return;
   run(op,id);
  };box.append(button);
 }
 $(area).append(box);
}
const expanded=new Set();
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
   label.append(check,permissionNames.get(role)||role);const section=role.split('.')[0];
   const category=({trust:'People and access',users:'People and access',roles:'People and access',groups:'People and access',access:'People and access',pages:'Publishing',backup:'System',database:'System',assets:'System',media:'System'})[section]||'Signage';
   let group=Array.from($('permissions').querySelectorAll('details')).find(el=>el.firstChild.textContent===category);
   if(!group){
    group=document.createElement('details');const title=document.createElement('summary');title.textContent=category;
    group.append(title);group.open=delegable.length<=8;$('permissions').append(group);
   }
   group.append(label);
  }
  if(subject&&subject!=='setup'){
   $('subject').value=subject;$('email').value=decodeURIComponent(email||'');
   $('invitePanel').open=true;
  }
  $('invite').onclick=()=>{
   const who=Number($('subject').value);
   const roles=Array.from($('permissions').querySelectorAll('input:checked'),i=>i.value);
   if(!$('subject').reportValidity()||!$('email').reportValidity())return;
   if(!Number.isSafeInteger(who)||who===actor||!roles.length){alert('Select another account and at least one permission.');return}
   run('invite',JSON.stringify({actor:who,email:$('email').value,roles}));
  };
 }
 $('people').replaceChildren();
 for(const p of people){
  const info='Account '+p.actor+' · '+p.email+' · '+p.status+'\n'+p.roles.map(r=>permissionNames.get(r)||r).join(', ');
  const actions=p.actor===actor||['expired','revoked'].includes(p.status)?[]:
    [[p.status==='pending'?'Cancel invitation':'Revoke access','withdraw',p.id]];
  row('people',info,actions);
  for(const device of p.devices||[]){
   row('people','Account '+p.actor+' · '+device.label+' · '+device.id.slice(0,-8)+'…\nCompare the full ID before approval.',
       [['Verify and approve','accept',p.id+'/'+device.id]]);
  }
 }
}
async function refresh(){
 if($('session').hidden)return;
 if(Date.now()>until){show();return}
 const {devices,requests,people,delegable,labels}=await post({step:'list'});
 for(const [id,title] of Object.entries(labels)){titles.set(id,title);permissionNames.set(id,title)}
 management(people,delegable);
 const focused=document.activeElement.dataset.key;
 $('requests').textContent=requests.length?'':'No pending actions.';
 $('devices').replaceChildren();
 for(const d of devices){
  const own=d.id===local.id;
  const pending=d.status==='pending';
  row('devices',d.label+(own?' · This browser':pending?' · Compare ID · '+Math.max(0,d.expires-Math.floor(Date.now()/1000))+' s':'')+'\n'+(pending?d.id.slice(0,-8)+'…':d.id),
      own?[]:pending?[['Approve device','approve',d.id]]:[['Revoke','revoke',d.id]]);
 }
 for(const r of requests){
  const task=JSON.parse(r.body);
  const title=titles.get(task.action) || task.action;
  const lines=[];
  if(task.server)lines.push('SERVER · '+task.server);
  if(task.device)lines.push('PLAYER · '+task.device);
  if(task.version)lines.push('Version · '+task.version);
  for(const [field,value] of Object.entries(task)){
   if(['server','device','version','actor','purpose','action','id','expires','issued','grant'].includes(field))continue;
   if(field==='target' && task.device && typeof value==='string'){
    lines.push('Target fingerprint · '+value);continue;
   }
   if(field==='parameters' && JSON.stringify(value)==='{}')continue;
   if(field==='target' && value && typeof value==='object'){
    for(const [k,v] of Object.entries(value))lines.push(k.replace(/([a-z])([A-Z])/g,'$1 $2').replace(/^./,c=>c.toUpperCase())+' · '+(typeof v==='string'?v:JSON.stringify(v)));
   }else lines.push(field+' · '+JSON.stringify(value));
  }
  row('requests',lines.join('\n'),[['Approve','sign',r.id],['Decline','deny',r.id]],title,
      JSON.stringify(task,null,2),Math.max(0,r.expires-Math.floor(Date.now()/1000)));
 }
 if(focused)Array.from(document.querySelectorAll('button[data-key]')).find(el=>el.dataset.key===focused)?.focus({preventScroll:true});
 clearTimeout(timer);timer=setTimeout(()=>run('refresh'),4000);
}
async function run(op,ref){
 if(busy)return;
 busy=true;clearTimeout(timer);$('note').textContent='';
 try{
  if(op!=='refresh')await confirmAction(op,ref);
  if(op==='invite'){
   $('invitePanel').open=false;$('subject').value='';$('email').value='';
   $('permissions').querySelectorAll('input').forEach(i=>i.checked=false);
  }
  await refresh();
 }
 catch(e){$('note').textContent=e.message;show()}
 finally{busy=false}
}
(async()=>{
 if(!Number.isSafeInteger(actor)||actor<1)throw Error('Open this page from your security profile.');
 if(ticket){
  $('registrationTitle').textContent='Set up approvals';
  $('setup').hidden=false;$('registrationHelp').hidden=true;
  $('register').textContent='Activate this browser';
 }
 $('account').textContent='Account '+actor+' · '+location.hostname;
 const req=indexedDB.open('fluxo-approvals:'+location.pathname,1);
 req.onupgradeneeded=()=>req.result.createObjectStore('devices');
 db=await wait(req);local=await wait(store().get(actor));show();
 $('register').onclick=()=>{const name=$('label').value.trim();if(name)run('enroll',name)};
 $('unlock').onclick=()=>run('open');
 $('retry').onclick=async()=>{if(local.pending&&local.pending<Date.now()){await wait(store().delete(actor));local=null;show()}};
})().catch(e=>$('note').textContent=e.message);
