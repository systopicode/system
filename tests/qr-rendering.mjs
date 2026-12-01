import {execFileSync} from 'node:child_process';
import {readFile} from 'node:fs/promises';
import {pathToFileURL} from 'node:url';
import assert from 'node:assert/strict';
const {chromium}=await import(pathToFileURL(process.env.FLUXO_PLAYWRIGHT_MODULE).href);
const cases=JSON.parse(execFileSync('php',[new URL('./qr-rendering-fixture.php',import.meta.url).pathname],{env:process.env,encoding:'utf8',maxBuffer:16*1024*1024}));
const browser=await chromium.launch({channel:'chrome',headless:true});
try {
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.addScriptTag({content:await readFile(new URL('../public/js/ext/jsQR.js',import.meta.url),'utf8')});
 for (const item of cases) {
  const decoded=await page.evaluate(async ({svg})=>{
   const root=new DOMParser().parseFromString(svg,'image/svg+xml').documentElement;
   const box=root.getAttribute('viewBox').split(/\s+/).map(Number);root.setAttribute('width',String(box[2]));root.setAttribute('height',String(box[3]));
   const image=new Image();image.src='data:image/svg+xml;base64,'+btoa(unescape(encodeURIComponent(new XMLSerializer().serializeToString(root))));await image.decode();
   const canvas=document.createElement('canvas');canvas.width=image.width+48;canvas.height=image.height+48;
   const ctx=canvas.getContext('2d');ctx.fillStyle='white';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(image,24,24);
   const data=ctx.getImageData(0,0,canvas.width,canvas.height);return jsQR(data.data,data.width,data.height)?.data;
  },item);
  assert.equal(decoded,item.payload,item.name+' '+item.ecc+' decodes exactly');
 }
 assert.deepEqual(errors,[]);
 console.log('PASS: '+cases.length+' QR codes decode to their exact payload; URL, Unicode, telephone, SMS, email, event, vCard; all ECC levels; SVG markup/data URI and input defaults.');
}finally{await browser.close();}
