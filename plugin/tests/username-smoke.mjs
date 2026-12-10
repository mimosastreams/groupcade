// Usernames: accounts must pick a unique one (3-20 letters, numbers, _). Run: node plugin/tests/username-smoke.mjs
const site=process.argv[2]||'http://127.0.0.1:8899', api=site+'/wp-json/groupcade/v1';
let fails=0; const ok=(c,m)=>{console.log((c?'  ok ':'  FAIL ')+m); if(!c) fails++;};
async function signin(email){ await fetch(api+'/auth/email/start',{method:'POST',headers:{'X-Groupcade':'1','Content-Type':'application/json'},body:JSON.stringify({email})});
 const code=(await (await fetch(site+'/wp-json/gctest/v1/code?email='+encodeURIComponent(email))).json()).code;
 const r=await (await fetch(api+'/auth/email/verify',{method:'POST',headers:{'X-Groupcade':'1','Content-Type':'application/json'},body:JSON.stringify({email,code})})).json(); return r.session; }
const call=async(tok,m,p,b)=>{const r=await fetch(api+p,{method:m,headers:{'X-Groupcade':'1','Content-Type':'application/json','X-Groupcade-Session':tok},body:b?JSON.stringify(b):undefined}); return [r.status, await r.json()];};
const t=Date.now()%100000;
const a=await signin(`sam.k${t}@example.com`), b=await signin(`other${t}@example.com`);
let [s,me]=await call(a,'GET','/me'); ok(me.user.username==='', 'new account has no username'); ok(me.user.suggest===`Samk${t}`, 'suggests from email: '+me.user.suggest);
[s,me]=await call(a,'POST','/me',{username:'a b'}); ok(s===400,'spaces refused');
[s,me]=await call(a,'POST','/me',{username:'ab'}); ok(s===400,'too short refused');
[s,me]=await call(a,'POST','/me',{username:'admin'}); ok(s===400,'reserved refused');
[s,me]=await call(a,'POST','/me',{username:`Sam_${t}`}); ok(s===200 && me.user.username===`Sam_${t}` && me.user.name===`Sam_${t}`, 'saves username, name follows');
[s,me]=await call(b,'GET','/me/username?u='+`sAM_${t}`); ok(me.ok===false && /taken/.test(me.error),'check says taken (any case)');
[s,me]=await call(b,'POST','/me',{username:`SAM_${t}`}); ok(s===409,'other account cannot take it');
[s,me]=await call(b,'POST','/me',{name:`Other_${t}`}); ok(s===200 && me.user.username===`Other_${t}`,'old app name field sets username');
[s,me]=await call(a,'POST','/me',{username:`sam_${t}`}); ok(s===200 && me.user.username===`sam_${t}`,'owner can change case of own name');
[s,me]=await call(b,'GET','/me/username?u=freebie'+t); ok(me.ok===true,'free name is free');
console.log(fails? fails+' failed':'all ok');
process.exit(fails?1:0);
