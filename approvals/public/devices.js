const endpoint = new URL('.', import.meta.url);
if (location.origin === endpoint.origin && location.pathname === endpoint.pathname) mount(document);

const encode=buf=>btoa(String.fromCharCode(...new Uint8Array(buf))).replaceAll('+','-').replaceAll('/','_').replaceAll('=','');
const decode=s=>Uint8Array.from(atob(s.replaceAll('-','+').replaceAll('_','/')),c=>c.charCodeAt(0));
function wait(req){return new Promise((ok,fail)=>{req.onsuccess=()=>ok(req.result);req.onerror=()=>fail(req.error)})}
function summary(task,actor){
 const lines=[task.purpose==='system.action'?'CMS · Account '+actor:'Signage · Account '+actor];
  if(task.server)lines.push('SERVER · '+(task.serverName?task.serverName+' (#'+task.server+')':'#'+task.server));
  if(task.device)lines.push((task.parameters?.role==='SERVER'?'Device ID':'PLAYER')+' · fluxo-'+task.device);
  if(task.version)lines.push('Version · '+task.version);
  for(const [field,value] of Object.entries(task)){
   if(['server','serverName','device','version','actor','purpose','action','id','expires','issued','grant'].includes(field))continue;
   if(field==='target' && typeof value==='string'){
    lines.push('Target fingerprint · '+value);continue;
   }
   if(field==='parameters' && JSON.stringify(value)==='{}')continue;
   if(field==='parameters' && task.purpose==='signage.maintenance' && task.action==='label'){
    lines.push('Device name · '+value.name);
    continue;
   }
   if(field==='parameters' && task.purpose==='signage.maintenance' && task.action==='display'){
    lines.push('Output mode · '+(value.mode==='auto'?'Automatic':value.mode));
    if(Object.hasOwn(value,'rotation'))lines.push('Rotation · '+Number(value.rotation)*90+'°');
    continue;
   }
   if(field==='parameters' && ['signage.manage','signage.remove'].includes(task.action)){
    lines.push('Action · '+value.operation);
    for(const [key,label] of Object.entries({name:'Name',player:'PLAYER',url:'URL',minutes:'Refresh (minutes)',hosts:'Additional hosts',address:'IPv4 address',window:'Window fingerprint',fingerprint:'PLAYER fingerprint'})){
     if(Object.hasOwn(value,key))lines.push(label+' · '+(key==='player'?'fluxo-':'')+(value[key]||'—'));
    }
    if(value.address)lines.push('Device fingerprint · '+value.instance);
    if(value.port)lines.push('USB port · '+value.port,'USB model · '+value.model,'Attachment fingerprint · '+value.instance);
    continue;
   }
   if(field==='target' && value && typeof value==='object'){
    for(const [k,v] of Object.entries(value)){
     if(k==='revision')continue;
     lines.push(k.replace(/([a-z])([A-Z])/g,'$1 $2').replace(/^./,c=>c.toUpperCase())+' · '+(typeof v==='string'?v:JSON.stringify(v)));
    }
   }else lines.push(field+' · '+(typeof value==='string'?value:JSON.stringify(value)));
  }
 return lines.join('\n');
}
async function storage(){
 const req=indexedDB.open('fluxo-approvals:'+endpoint.pathname,1);
 req.onupgradeneeded=()=>req.result.createObjectStore('devices');
 return wait(req);
}
async function browserProof(key,challenge){
 return encode(await crypto.subtle.sign({name:'ECDSA',hash:'SHA-256'},key.privateKey,challenge));
}
async function verify(options,local,enrolling,create,db,post,setup){
 options.challenge=decode(options.challenge);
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
 const proof=await browserProof(key,options.challenge);
 const r=credential.response;
 const value=await post({step:'finish',...setup,proof,credential:credential.id,client:encode(r.clientDataJSON),
  ...(enrolling?{binding:encode(await crypto.subtle.exportKey('raw',key.publicKey))}:{}),
  ...(create?{attestation:encode(r.attestationObject)}:
  {auth:encode(r.authenticatorData),signature:encode(r.signature)})});
 return {key,value};
}

// A direct approval signs one request. It never opens the management session.
export async function review(actor,ref,tag,onCancelled){
 if(window!==top || !isSecureContext || !window.PublicKeyCredential)throw Error();
 const db=await storage();
 let local;
 try{local=await wait(db.transaction('devices').objectStore('devices').get(actor))}
 finally{db.close()}
 if(!local)throw Error();
 const post=async data=>{
  const response=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({actor,device:local.id,...data})});
  if(!response.ok)throw Error();
  return response.json();
 };
 const {options,order,title,browserOnly}=await post({op:'direct',ref,tag,step:'begin'});
 if(browserOnly){
  const proof=await browserProof(local.key,decode(options.challenge));
  const result=await post({step:'finish',direct:ref,proof});
  return result.ok===true;
 }
 // Use the same CMS decision dialog as the profile. No project data is parsed as HTML.
 const template=await fetch(endpoint,{credentials:'omit'});
 if(!template.ok)throw Error();
 const dialog=new DOMParser().parseFromString(await template.text(),'text/html').querySelector('#decision');
 const el=id=>dialog.querySelector('#'+id);
 const target=order.purpose==='system.action'?order.target:{};
 const maintenance=order.purpose==='signage.maintenance'&&['signage.manage','signage.remove'].includes(order.action);
 const revoke=maintenance&&order.parameters.operation==='Disable remote control';
 const managing=['signage.manage','signage.remove'].includes(order.action);
 const pairing=managing&&target.change==='Create connection link';
 const publishing=order.purpose==='signage.publication';
 el('decisionTitle').textContent=maintenance&&order.action==='signage.remove'?'Remove and disconnect':maintenance?order.parameters.operation:pairing?'Get connection link':managing&&target.change?target.change:title;
 const details=document.createElement('div');
 details.id='decisionInfo';
 details.className='fieldGrid is-stack';
 const field=(label,value)=>{
  const row=document.createElement('div'),key=document.createElement('span'),text=document.createElement('bdi');
  row.className='field';key.textContent=label;text.textContent=value;
  row.append(key,text);details.append(row);
 };
 const context=document.createElement('p');
 context.className='cmsHint';
 context.textContent=location.hostname+' · Account '+actor;
 if(pairing){
  const name=document.createElement('strong');
  name.textContent=target.serverName;
  el('decisionBody').replaceChildren('Create a one-time link for ',name,'?');
  context.textContent+=' · SERVER ID '+target.serverId;
 }else{
  el('decisionBody').textContent=publishing
   ? order.action==='publish'?'This updates all assigned screens on this SERVER. Check the version and SERVER in Signage → Devices.':'Send this version to the SERVER without switching playback.'
   : maintenance&&order.action==='signage.remove'?(order.parameters.player
     ? 'Disconnect this PLAYER from the SERVER and delete its CMS assignment. Cached playback may continue.'
     : 'Disconnect this SERVER from the CMS and delete its entry. Local content will remain on the SERVER.')
   : revoke?'Stop CMS remote control for this SERVER and all its PLAYERS, including extended access. Publishing and playback continue. Re-enable in SERVER Config with the SERVER password.'
   : maintenance&&!order.parameters.port?'Check the SERVER, the operation and its destination. This changes the device immediately. Cancel if you did not request it.'
   : maintenance?'Compare the device ID, USB port and model. This changes access for the attached input device until it is unplugged.'
   : managing&&target.playerName?'Compare the PLAYER name and device ID with the list in SERVER Config → PLAYERS. This adds the PLAYER to Signage.'
   : managing?'Compare the device details with Signage → Devices. Cancel if you did not request this change.'
   :'Check the request against the change you made in the CMS. Cancel if you did not request it.';
  const technical=[];
  for(const line of summary(order,actor).split('\n').slice(1)){
   const [label,...rest]=line.split(' · '),value=rest.join(' · ');
   if(!value||label==='Change'&&managing||maintenance&&label==='Action')continue;
   if(/fingerprint|hash/i.test(label)||/^[a-f0-9]{64}$/.test(value)){technical.push(line);continue}
   field(({'Server Name':'SERVER','Player Name':'PLAYER',Device:'Device ID'})[label]||label,value);
  }
  if(technical.length){
   const more=document.createElement('details'),caption=document.createElement('summary'),text=document.createElement('p');
   more.className='cmsBox';caption.textContent='Technical details';text.className='cmsBoxBody';text.style.overflowWrap='anywhere';
   text.textContent=technical.join(' · ');more.append(caption,text);details.append(more);
  }
 }
 details.append(context);
 el('decisionInfo').replaceWith(details);
 el('compare').hidden=el('suffix').disabled=true;
 dialog.dataset.feedback='none';
 for(const item of dialog.querySelectorAll('[id]'))item.id='inline-'+item.id;
 dialog.id='inline-decision';
 dialog.setAttribute('aria-labelledby','inline-decisionTitle');
 dialog.querySelector('[form]').setAttribute('form','inline-decisionForm');
 document.body.append(dialog);
 const challenge=decode(options.challenge);
 let approved;
 try{
  approved=await new Promise((resolve,reject)=>{
   const cancel=dialog.querySelector('#inline-cancel');
   cancel.onclick=()=>resolve(false);
   dialog.oncancel=e=>{e.preventDefault();resolve(false)};
   const timeout=setTimeout(()=>reject(new DOMException('Approval expired','TimeoutError')),Math.max(0,order.expires*1000-Date.now()));
   dialog.onclose=()=>{clearTimeout(timeout);if(!cancel.disabled)resolve(false)};
   dialog.querySelector('form').onsubmit=async e=>{
    e.preventDefault();e.stopPropagation();
    if(cancel.disabled)return;
    cancel.disabled=dialog.querySelector('[form]').disabled=true;
    clearTimeout(timeout);
    dialog.oncancel=e=>e.preventDefault();
    try{
     await verify(options,local,false,false,null,post,{direct:ref});
     resolve(true);
    }catch(error){reject(error)}
   };
   dialog.showModal();cancel.focus();
  });
 }catch(error){
  if(!publishing || error.name!=='NotAllowedError')throw error;
  approved=false;
 }finally{dialog.close();dialog.remove()}
 if(!approved && publishing){
  if(Date.now()>=order.expires*1000)throw new DOMException('Approval expired','TimeoutError');
  const prefix=new TextEncoder().encode('fluxo-cancel-publication-v1\n');
  const proof=await browserProof(local.key,new Uint8Array([...prefix,...challenge]));
  const result=await post({step:'finish',direct:ref,cancelPublication:true,proof});
  if(result.cancelled!==true)throw Error();
  onCancelled?.(order.action);
 }
 return approved;
}

export function mount(root) {
if (window !== top) throw Error('Open approvals in your own browser window.');
const profile = root !== document;
// Standalone approvals use the same Tabler SVGs without loading CMS styles.
const artwork = new Map();
if (!profile) {
 for(const {dataset,content} of document.querySelectorAll('template[data-approval-icon]')){
  artwork.set(dataset.approvalIcon,content);
  for(const slot of document.querySelectorAll('.cmsIcon-'+dataset.approvalIcon))slot.replaceChildren(content.cloneNode(true));
 }
}
const loginOffer = profile ? root.dataset.loginOffer : '';
const $ = id => root.querySelector('#' + (profile ? 'approval-' : '') + id);
const [account,setup,token] = (profile ? root.dataset.account : location.hash.slice(1)).split('/');
const actor=Number(account);
let ticket=setup==='setup' && /^\d+\.[0-9a-f]{64}$/.test(token||'') ? token : null;
const fixed=profile?Number(root.dataset.recipient||0):0;
const [,subject,email] = profile?[]:location.hash.slice(1).split('/');
if(subject)history.replaceState(null,'',profile?'#approvals':'#'+account);
let disposed=false;
let activationFile,local,db,busy=false,until,deadline,referenceTimer;
function notice(message='',success=false){
 const el=$('note');
 el.hidden=!message;
 el.replaceChildren();
 if(message)item(el,'div',success?'confirm':'error',message);
 el.classList.toggle('success',success);
}
function report(message){
 notice(message);$('note').scrollIntoView({block:'nearest'});
}
function closeDecision(){
 if($('decision').open)$('decision').close();
 $('suffix').value='';$('decisionInfo').textContent='';$('decisionTitle').textContent='';$('proceed').querySelector('span').textContent='';
}
function lockView(){
 clearTimeout(deadline);closeDecision();
 until=0;expanded.clear();cmsRequests.clear();
 directory=accounts=recipient=null;members.clear();
 for(const group of $('permissions').querySelectorAll('details'))group.remove();
 for(const id of ['requests','people','devices','candidates','personName','personEmail'])$(id).replaceChildren();
 $('subject').value='';$('email').value='';$('inviteError').hidden=true;$('invitePanel').open=false;
 $('account').hidden=false;
 $('key').querySelector('details').open=false;
 $('session').hidden=$('refreshApprovals').hidden=$('lock').hidden=$('remaining').hidden=true;
}
function decide(title,explanation,info,verify,fn){
 const d=$('decision');
 $('decisionTitle').textContent=title;
 $('decisionBody').textContent=explanation;
 $('decisionInfo').textContent=info;
 $('compare').hidden=!verify;$('suffix').disabled=!verify;$('suffix').value='';
 $('proceed').querySelector('span').textContent=verify?'Verify with passkey':title;
 $('cancel').onclick=closeDecision;
 d.querySelector('form').onsubmit=e=>{
  e.preventDefault();
  const suffix=$('suffix').value.toLowerCase();closeDecision();fn(suffix);
 };
 d.showModal();$(verify?'suffix':'cancel').focus();
}
function store(){return db.transaction('devices','readwrite').objectStore('devices')}
async function post(data){
 const r=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({actor,device:local?.id||'',...data})});
 if(disposed)throw Error("Approval view closed.");
 if(!r.ok&&ticket)throw Error('Activation unavailable. Check your file and reopen Security for a fresh link.');
 if(!r.ok){
  if(data.step==='list')throw Error('Access ended. Open approvals again or ask a trusted person to check this browser.');
  if(data.offer)throw Error('Reopen Security to refresh your sign-in passkeys and check your invitation.');
  if(data.op==='enroll')throw Error('Registration unavailable. Ask a trusted person to check your invitation and account ID.');
  throw Error('Could not confirm. Check the browser ID, permissions and time remaining.');
 }
 return r.json();
}
async function confirmAction(op,ref=''){
 let setup={};
 if(ticket&&op==='enroll'){
  const file=activationFile;
  if(!file||file.size!==64)throw Error('Choose the activation file from installation.');
  setup={ticket,activation:await file.text()};
 }
 const enrolling=op==='enroll';
 const reuse=enrolling&&loginOffer&&!$('separate').checked;
 const recipientOffer=op==='invite'?recipient?.offer:undefined;
 const {options}=await post({op,ref,step:'begin',recipientOffer,...setup,...(reuse?{offer:loginOffer}:{})});
 const {key,value}=await verify(options,local,enrolling,enrolling&&!reuse,db,post,setup);
 if(/^[a-f0-9]{64}$/.test(value.publicKey||'')){
  const input=$('projectKey');
  input.value=value.publicKey;
  input.onclick=()=>input.select();
  $('downloadKey').onclick=()=>{
   const link=document.createElement('a');
   link.download='fluxo-project-public.key';
   link.href=URL.createObjectURL(new Blob([value.publicKey],{type:'text/plain'}));
   link.click();
   setTimeout(()=>URL.revokeObjectURL(link.href),30000);
  };
  $('key').hidden=!!fixed;
 }
 if(enrolling){
  if(value.publicKey){
   ticket=null;activationFile=null;$('activation').value='';
   if(profile)root.dataset.account=account;
   notice('First browser approved. Your activation file has been used.',true);
  }
  local={key,id:value.id,label:ref,pending:value.publicKey?0:Date.now()+300000};
  await wait(store().put(local,actor));show();
  $('key').querySelector('details').open=!!value.publicKey;
 }else if(op==='open'){
  $('key').querySelector('details').open=false;
  local.pending=0;await wait(store().put(local,actor));until=Date.now()+295000;
  $('access').hidden=$('unlock').hidden=$('retry').hidden=true;
  $('session').hidden=$('refreshApprovals').hidden=$('lock').hidden=$('remaining').hidden=false;
  showRemaining();
  clearInterval(referenceTimer);
  deadline=setTimeout(()=>{show();notice('Session ended. Open approvals again to continue.');},295000);
 }
}
let checking=false;
function statusHint(text=''){
 $('statusHint').hidden=!text;
 $('statusHint').textContent=text;
}
function indicator(text=''){
 $('indicator').hidden=!text;
 $('indicator').textContent=text;
}
function comparisonPrefix(id){
 return id.match(/.{8}/g).join(' ')+' …';
}
function remaining(){
 const seconds=Math.max(0,Math.ceil((local.pending-Date.now())/1000));
 $('countdown').textContent='Expires in '+Math.floor(seconds/60)+':'+String(seconds%60).padStart(2,'0');
 if(!seconds){
  clearInterval(referenceTimer);
  statusHint();
  $('retry').hidden=false;
  $('comparison').hidden=true;
  $('browserCode').replaceChildren();
  indicator('ID expired');
  $('reference').textContent='Check whether this browser was approved before the ID expired. If it wasn’t, start over.';
 }
}
async function checkStatus(manual=false){
 if(disposed||checking||!local||$('access').hidden||(fixed&&!local.pending))return;
 checking=true;
 $('retry').disabled=$('checkStatus').disabled=true;
 const browser=local;
 try{
  const {challenge}=await post({step:'status'});
  const proof=await browserProof(browser.key,new TextEncoder().encode('fluxo-approval-status-v1\n'+challenge));
  const result=await post({step:'status',challenge,proof});
  if(disposed||browser!==local||$('access').hidden)return;
  statusHint();
  if(browser.pending&&result.declined===true){
   clearInterval(referenceTimer);
   browser.pending=Date.now();
   $('checkStatus').hidden=$('comparison').hidden=true;
   $('browserCode').replaceChildren();
   $('retry').hidden=false;
   indicator('Request declined');
   $('reference').textContent='This browser was not approved. Start over to send a new request.';
  }else if(typeof result.pending==='boolean'){
   if(browser.pending){
    await wait(store().put({...browser,pending:0},actor));
    browser.pending=0;
    if(disposed||browser!==local||$('access').hidden)return;
    show(false);
    notice('Browser approved. You can now open approvals.',true);
   }
   if(!fixed)indicator(result.pending?'Pending approvals':'');
  }else if(browser.pending&&Number.isInteger(result.remaining)){
   browser.pending=Math.min(browser.pending,Date.now()+result.remaining*1000);
   remaining();
   if(manual)statusHint(result.remaining?'Still waiting for approval.':'This ID has expired. Start over to request a new one.');
  }
 }catch{
  if(!disposed&&browser===local&&!$('access').hidden){
   if(!browser.pending)indicator();
   statusHint(browser.pending?'Could not check the approval status. Try again.':'Status unavailable. Open approvals to check for requests.');
  }
 }finally{
  checking=false;
  $('retry').disabled=$('checkStatus').disabled=false;
 }
}
function show(check=true){
 lockView();clearInterval(referenceTimer);
 $('actions').hidden=false;
 $('new').hidden=$('register').hidden=!!local;
 $('access').hidden=!local;
 $('unlock').hidden=!local||!!local.pending;
 $('checkStatus').hidden=$('comparison').hidden=!local?.pending;
 $('browserCode').replaceChildren();
 $('retry').hidden=true;
 indicator();statusHint();
 if(fixed){
  $('account').hidden=true;
  if(!local){
   $('new').hidden=$('actions').hidden=true;
   notice('Register this browser in your profile under Sign-in & Security first.');
   return;
  }
 }
 if(!local)return;
 $('name').textContent=local.label;
 if(local.pending){
  indicator('Waiting for approval');
  $('reference').textContent='Open approvals in a trusted browser or ask your approver. Compare the ID and enter the last 8 characters there.';
  for(const half of local.id.match(/.{16}/g)){
   const pair=item($('browserCode'),'span','');
   for(const group of half.match(/.{8}/g))item(pair,'span','',group);
  }
  referenceTimer=setInterval(remaining,1000);remaining();
 }else{
  $('reference').textContent=fixed?'Use your passkey to review this person’s access or create an invitation.':'Use your passkey to review requests and manage trusted browsers.';
 }
 if(check)checkStatus();
}
function item(parent,tag,style,text){
 const node=document.createElement(tag);
 node.className=style;
 if(text!==undefined)node.textContent=text;
 parent.append(node);
 return node;
}
function icon(parent,name){
 const slot=item(parent,'i','cmsIcon cmsIcon-'+name);
 slot.setAttribute('aria-hidden','true');
 if(artwork.has(name))slot.append(artwork.get(name).cloneNode(true));
}
function row(area,title,subtitle,actions,{detail='',key='',expires=0}={}){
 const box=item($(area),'article','');
 const browser=area==='devices'&&detail;
 const container=browser?item(box,'details','passkeyItem'):box;
 const head=item(container,browser?'summary':'div','passkeyItemHead');
 icon(head,area==='devices'?'desktop':area==='people'?'user':'shield-check');
 const label=item(head,'span','passkeyItemLabel');
 item(label,'strong','',title);
 if(subtitle)item(label,'small','',subtitle);
 if(expires)item(label,'small','').dataset.expires=String(expires);
 if(detail){
  const more=browser?container:item(box,'details','');
  if(browser){
   icon(head,'chevron-down');
   const field=item(more,'div','passkeyItemFields');
   item(field,'small','','Browser ID');
   item(field,'code','',detail);
  }else{
   item(more,'summary','','Request details');
   item(more,'pre','backupLog',detail);
  }
  more.querySelector('summary').dataset.key='expand-'+key;
  more.dataset.id=key;more.open=expanded.has(key);
  more.ontoggle=()=>{if(more.isConnected){if(more.open)expanded.add(key);else expanded.delete(key)}};
 }
 const buttons=actions.length?item(box,'div','passkeyButtons'):null;
 const text=[title,subtitle,detail].filter(Boolean).join('\n');
 for(const [title,op,id] of actions){
  const button=document.createElement('button');button.type='button';
  button.className=['revoke','deny','withdraw'].includes(op)?'button secondary':'button submit';
  if(op==='declineBrowser'||op==='declineInvitedBrowser'){
   button.className='button secondary icononly';
   button.title=title;
   button.setAttribute('aria-label',title);
   icon(button,'xmark');
  }else{
   if(['approve','accept','sign'].includes(op))icon(button,'check');
   button.append(title);
  }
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
  };buttons.append(button);
 }

}
const expanded=new Set(),cmsRequests=new Set();
const titles=new Map(Object.entries({
 reload:'Reload page',play:'Start playback',screenshot:'Take screenshot',startDemo:'Start demo',
 endDemo:'End demo',pointerOn:'Show mouse pointer',pointerOff:'Hide mouse pointer',scrollOn:'Allow scrolling',scrollOff:'Disable scrolling',label:'Change device name',
 display:'Change display settings',deliver:'Deliver content',publish:'Publish content',
 'pages.publish':'Publish page','pages.unpublish':'Unpublish page','pages.emptyTrash':'Empty trash'
}));
const permissionNames=new Map([...titles,['trust.manage','Manage trusted people']]);
let recipient=null, directory=null, accounts=null, members=new Set();
function selectPerson(person){
 recipient=person;
 $('manual').hidden=profile||!!directory;
 $('picker').hidden=!directory||!!person;
 $('selected').hidden=!person;
 $('personName').textContent=person?.name||'';
 $('personEmail').textContent=person?.email||'';
 $('changePerson').hidden=!!fixed;
 $('inviteError').hidden=true;
 for(const id of ['permissions','inviteHint','inviteActions'])$(id).hidden=!!directory&&!person;
 for(const check of $('permissions').querySelectorAll('input'))check.checked=false;
 $('search').value='';
 if(directory)filterPeople();
 updateCount();
}
function updateCount(){
 const count=$('permissions').querySelectorAll('input:checked').length;
 $('invite').disabled=busy||!!directory&&(!recipient||!count);
 for(const group of $('permissions').querySelectorAll('details')){
  const n=group.querySelectorAll('input:checked').length;
  group.querySelector('small').textContent=n?n+' selected':'';
 }
}
function filterPeople(){
 const query=$('search').value.trim().toLocaleLowerCase();
 let visible=0;
 for(const choice of $('candidates').children){
  choice.hidden=members.has(Number(choice.value))||!choice.textContent.toLocaleLowerCase().includes(query);
  if(!choice.hidden)visible++;
 }
 $('noMatch').hidden=visible>0;
 $('noMatch').textContent=query?'No matching people. Try another name or email.':
  fixed?'This person needs an active account with approval rights and a valid email address.':
  'No other eligible accounts. Check the user’s email, status and approval group in Access.';
}
async function loadPeople(){
 if(profile)$('inviteLabel').textContent=$('invitePanel').open?'Cancel':'Invite a person';
 if(!$('invitePanel').open){
  accounts=null;$('candidates').replaceChildren();selectPerson(null);
  return;
 }
 if(!directory||accounts)return;
 const request=accounts=[];
 $('noMatch').hidden=false;$('noMatch').textContent='Loading people…';
 try{
  const body=new URLSearchParams(directory);
  if(fixed)body.set('recipient',fixed);
  const response=await fetch(new URL('../admin/user/security/approvalCandidates',endpoint),{
   method:'POST',body,cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest'}
  });
  if(!response.ok)throw Error();
  const list=await response.json();
  if(disposed||request!==accounts||!$('invitePanel').open)return;
  accounts=list;
  for(const person of fixed?[]:list){
   const choice=item($('candidates'),'button','cmsChoice');
   choice.type='button';choice.value=person.id;
   icon(choice,'user');
   const label=item(choice,'span','');
   item(label,'b','',person.name);item(label,'small','',person.email);
   icon(choice,'chevron-right');
   choice.onclick=()=>{selectPerson(person);$('permissions').querySelector('summary')?.focus()};
  }
  selectPerson(fixed?list.find(p=>p.id===fixed):null);
 }catch{
  if(request!==accounts)return;
  accounts=null;
  $('noMatch').textContent='Could not load people. Check your access to Users and reopen approvals.';
 }
}
function management(people,delegable,access){
 $('management').hidden=!people;
 if(!people){
  if(fixed)report('You need permission to manage trusted people.');
  return;
 }
 members=new Set(people.filter(p=>['pending','active'].includes(p.status)).map(p=>p.actor));
 if(!$('permissions').querySelector('input')){
  directory=access;
  const groups=new Map();
  for(const role of delegable){
   const section=role.split('.')[0];
   const category=({trust:'People and access',users:'People and access',roles:'People and access',groups:'People and access',access:'People and access',pages:'Publishing',settings:'System',backup:'System',database:'System',assets:'System',media:'System'})[section]||'Signage';
   let group=groups.get(category);
   if(!group){
    group=item($('permissions'),'details','');
    const title=item(group,'summary','');
    item(title,'span','',category);item(title,'small','');
    if(profile)icon(title,'chevron-down');
    group.open=delegable.length<=8;
    groups.set(category,group);
   }
   const check=document.createElement('input'),label=document.createElement('label');
   check.type='checkbox';check.value=role;
   label.textContent=permissionNames.get(role)||role;
   if(profile){
    const row=$('choice').firstElementChild.cloneNode(true);
    check.className='custom';check.id='approval-role-'+role;
    row.querySelector('input').replaceWith(check);
    row.lastElementChild.replaceWith(label);
    for(const target of row.querySelectorAll('label'))target.htmlFor=check.id;
    group.append(row);
   }else{label.prepend(check);group.append(label)}
  }
  $('permissions').onchange=updateCount;
  $('search').oninput=filterPeople;
  $('changePerson').onclick=()=>{selectPerson(null);$('search').focus()};
  $('invitePanel').ontoggle=loadPeople;
  selectPerson(null);
  if(!profile&&!directory&&subject&&/^[1-9][0-9]*$/.test(subject)&&email){
   $('subject').value=subject;$('email').value=decodeURIComponent(email);
   $('invitePanel').open=true;
  }
  $('invite').onclick=()=>{
   if(directory&&!recipient)return;
   const who=recipient?.id??Number($('subject').value);
   const roles=Array.from($('permissions').querySelectorAll('input:checked'),i=>i.value);
   if(!directory&&(!$('subject').reportValidity()||!$('email').reportValidity()))return;
   $('inviteError').hidden=true;
   if(!Number.isSafeInteger(who)||who===actor||!roles.length){
    $('inviteError').textContent=who===actor?'You cannot invite yourself. Choose another account.':'Choose an account and at least one permission.';
    $('inviteError').hidden=false;return;
   }
   run('invite',JSON.stringify({actor:who,email:recipient?.email??$('email').value,roles}));
  };
 }
 if(fixed){
  $('invitePanel').hidden=members.has(fixed);
  $('invitePanel').open=!members.has(fixed);
  $('invitePanel').querySelector('summary').hidden=true;
  $('search').closest('label').hidden=true;
  $('candidates').hidden=true;
 }
 if(recipient&&members.has(recipient.id))selectPerson(null);
 if(directory&&accounts?.length&&!recipient)filterPeople();
 $('people').replaceChildren();
 for(const p of people){
  if(fixed&&p.actor!==fixed)continue;
  const info=({pending:'Invitation pending',active:'Approved',expired:'Expired',revoked:'Access revoked'})[p.status]+'\n'+p.roles.map(r=>permissionNames.get(r)||r).join(', ');
  const manageable=p.roles.every(role=>delegable.includes(role));
  const actions=!manageable||p.actor===actor||['expired','revoked'].includes(p.status)?[]:
    [[p.status==='pending'?'Cancel invitation':'Revoke access','withdraw',p.id]];
  row('people',p.email,info,actions);
  if(!manageable)continue;
  for(const device of p.devices||[]){
   row('people',p.email+' · '+device.label,comparisonPrefix(device.id),
       [['Verify and approve','accept',p.id+'/'+device.id],
        ['Decline browser request','declineInvitedBrowser',p.id+'/'+device.id]]);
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
  if(left<=0)for(const button of time.closest('article').querySelectorAll('button'))button.disabled=true;
 }
}
const clock=setInterval(showRemaining,1000);
async function refresh(){
 if($('session').hidden)return;
 if(Date.now()>=until){show();notice('Session ended. Open approvals again.');return}
 const {devices,requests,people,delegable,labels,directory:tag,until:expires}=await post({step:'list'});
 if($('session').hidden||Date.now()>=until)return;
 for(const [id,title] of Object.entries(labels)){titles.set(id,title);permissionNames.set(id,title)}
 const focused=document.activeElement.dataset.key;
 management(people,delegable,tag?{directory:tag,until:expires}:null);
 const reviewing=!!requests.length||devices.some(d=>d.status==='pending')||!!$('people').querySelector('[data-key^="accept-"]');
 $('account').hidden=!!fixed||!reviewing;
 $('empty').hidden=!!fixed||reviewing;
 $('pending').hidden=!!fixed||!requests.length;
 $('browsers').hidden=!!fixed;
 $('requests').replaceChildren();
 $('devices').replaceChildren();
 for(const d of fixed?[]:devices){
  const own=d.id===local.id;
  const pending=d.status==='pending';
  const status=own?'This browser':pending?'Compare ID · '+Math.max(0,d.expires-Math.floor(Date.now()/1000))+' s\n'+comparisonPrefix(d.id):'Approved';
  row('devices',d.label,status,own?[]:pending?[['Approve device','approve',d.id],['Decline browser request','declineBrowser',d.id]]:[['Revoke','revoke',d.id]],
      pending?{}:{detail:d.id,key:d.id});
 }
 cmsRequests.clear();
 for(const r of fixed?[]:requests){
  const task=JSON.parse(r.body);
  if(task.purpose==='system.action')cmsRequests.add(r.id);
  const title=titles.get(task.action) || task.action;
  row('requests',title,summary(task,actor),[['Approve','sign',r.id],['Decline','deny',r.id]],
      {detail:JSON.stringify(task,null,2),key:r.id,expires:r.expires});
 }
 showRemaining();
 if(focused)Array.from(root.querySelectorAll('[data-key]')).find(el=>el.dataset.key===focused)?.focus({preventScroll:true});

}
async function run(op,ref){
 if(disposed||busy)return;
 if(op==='refresh'&&$('decision').open)return;
 busy=true;
 if(op!=='refresh')notice();
 if(!['open','enroll'].includes(op)&&$('session').hidden){busy=false;return}
 for(const id of ['lock','refreshApprovals','register','unlock','invite'])$(id).disabled=true;
 try{
  if(op!=='refresh')await confirmAction(op,ref);
  if(op==='sign')notice(cmsRequests.has(ref)?
   'Approved. Return to the CMS and repeat the same action before the request expires.':
   'Approved. The SERVER will collect the order. Check its status in the CMS.',true);
  if(op==='declineBrowser'||op==='declineInvitedBrowser')notice('Browser request declined. No access was granted.',true);
  if(op==='deny')notice('Declined. The action will not run.',true);
  if(op==='accept'||op==='approve')notice('Browser approved. The person can now open approvals.',true);
  if(op==='withdraw'||op==='revoke')notice('Access removed.',true);
  if(op==='invite'){
   notice('Invitation created. Ask the person to open Security in their CMS profile within 24 hours.',true);
   $('invitePanel').open=false;$('subject').value='';$('email').value='';
   selectPerson(null);
  }
  await refresh();
 }
 catch(e){
  if(disposed)return;
  if(op==='refresh'||op==='open')show();

  report(e.name==='NotAllowedError'?'Passkey cancelled or timed out. Try again when ready.':e.message);
 }
 finally{busy=false;for(const id of ['lock','refreshApprovals','register','unlock'])$(id).disabled=false;updateCount()}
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
 $('context').textContent=$('account').textContent='Account '+actor+' · '+location.hostname;
 db=await storage();
 if(disposed){db.close();return}
 local=ticket ? null : await wait(store().get(actor));
 if(disposed)return;
 show();
 $('chooseFile').onclick=()=>$('activation').click();
 function selectActivation(files){
  if(!ticket||busy)return;
  const file=files.length===1?files[0]:null;
  activationFile=file?.size===64&&/\.fluxo$/i.test(file.name)?file:null;
  $('filename').textContent=activationFile?.name||'';
  $('activation').value='';
  if(activationFile)notice();else report('Choose one valid activate.fluxo file from installation.');
 }
 $('activation').onchange=e=>selectActivation(e.target.files);
 const drop=$('setup');
 drop.ondragover=e=>{
  if(!e.dataTransfer.types.includes('Files'))return;
  e.preventDefault();e.stopPropagation();e.dataTransfer.dropEffect='copy';drop.classList.add('is-dragging');
 };
 drop.ondragleave=e=>{if(!drop.contains(e.relatedTarget))drop.classList.remove('is-dragging')};
 drop.ondrop=e=>{
  e.preventDefault();e.stopPropagation();drop.classList.remove('is-dragging');
  selectActivation(e.dataTransfer.files);
 };
 $('register').onclick=()=>{
  const name=$('label').value.trim();
  if(ticket&&!activationFile){report('Choose your activate.fluxo file first.');$('chooseFile').focus();return}
  if(!/^[\p{L}\p{N} .·_-]{1,48}$/u.test(name)){report('Name this browser using letters, numbers, spaces, dots, underscores or hyphens.');$('label').focus();return}
  run('enroll',name);
 };
 $('refreshApprovals').onclick=()=>run('refresh');
 $('lock').onclick=async()=>{
  show(false);notice('Approvals locked.',true);
  try{await post({step:'lock'});checkStatus()}catch{report('View hidden. Close this window. The SERVER session will expire in five minutes.')}
 };
 $('checkStatus').onclick=()=>checkStatus(true);
 $('unlock').onclick=()=>run('open');
 $('retry').onclick=async()=>{if(!checking&&local.pending&&local.pending<=Date.now()){await wait(store().delete(actor));local=null;show()}};
})().catch(()=>report('Allow storage in a regular browser window, then reopen Security.'));

function hide(){
 if(!$('session').hidden){
  show(false);
  if(profile)fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({actor,device:local.id,step:'lock'}),keepalive:true}).catch(()=>{});
 }
}
function onFocus(){
 if(disposed||busy||document.hidden)return;
 if($('session').hidden)checkStatus();
 else if(!fixed)run('refresh');
}
window.addEventListener('focus',onFocus);
window.addEventListener('pagehide',hide);
return ()=>{
 disposed=true;
 window.removeEventListener('focus',onFocus);
 window.removeEventListener('pagehide',hide);
 hide();clearInterval(clock);clearInterval(referenceTimer);clearTimeout(deadline);
 db?.close();
};
}
