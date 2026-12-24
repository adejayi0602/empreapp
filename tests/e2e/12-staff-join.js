const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process');
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
const php=(code)=>execFileSync('php',['-r','$_SERVER["REQUEST_METHOD"]="GET"; chdir(getenv("SITE_DIR")); require "lib/bootstrap.php"; '+code],{env:{...process.env,SITE_DIR:SITE}}).toString().trim();
const PW='Passw0rd!x';
async function login(ctx,email){ const p=await ctx.newPage(); await p.goto(B+'/admin/login.php'); await p.fill('input[name=email]',email); await p.fill('input[name=password]',PW); await p.click('form.box button.btn'); await p.waitForLoadState('domcontentloaded'); await p.waitForTimeout(600); return p; }
async function join(ctx,name,email){ const s=await ctx.newPage(); await s.goto(B+'/staff-signup'); await s.fill('#name',name); await s.fill('#email',email); await s.fill('#phone','08031112222'); await s.selectOption('#title','Operation'); await s.fill('#password',PW); await s.fill('#password2',PW); await s.fill('#note','I will run support'); await s.check('input[name=agree]'); await s.click('button:has-text("Create my staff account")'); await s.waitForLoadState('domcontentloaded'); return s; }
(async()=>{
 const br=await chromium.launch(); const ctx=await br.newContext(); await ctx.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort());
 // the /staffs page offers both
 const st=await ctx.newPage(); await st.goto(B+'/staffs');
 ok(await st.locator('a[href^="admin/login"]:has-text("Staff sign in")').count()===1&&await st.locator('a[href^="staff-signup"]:has-text("Join as staff")').count()===1,'/staffs has Staff sign in and Join as staff');
 await st.goto(B+'/admin/'); ok(await st.locator('a[href^="../staff-signup"]').count()>=1,'the /admin gateway offers Join as staff');
 // sign up
 const s=await join(ctx,'Bola Ade Ojo','bola.staff@x.com');
 ok((await s.textContent('body')).includes('waiting for approval'),'sign-up succeeds and says the account is waiting for approval');
 ok(php('$a=q1("SELECT role,active,status,title FROM admins WHERE email=\'bola.staff@x.com\'"); echo $a["role"].$a["active"].$a["status"].$a["title"];')==='staff1activeOperation','account is created at the staff level, active, with the chosen title');
 const dup=await join(ctx,'Bola Ade Ojo','bola.staff@x.com'); ok((await dup.textContent('body')).includes('already has an account'),'the same email cannot sign up twice');
 // the new staff member: profile only
 const ctxU=await br.newContext(); await ctxU.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort()); const u=await login(ctxU,'bola.staff@x.com');
 ok(/my-profile/.test(u.url()),'signing in lands on My profile: '+u.url());
 ok((await u.textContent('body')).includes('waiting for approval'),'the profile page shows the waiting-for-approval note');
 for (const pg of ['students.php','staff.php','contacts.php','payments.php','assessments.php','partners.php','security.php','index.php']) {
   const r=await u.goto(B+'/admin/'+pg); const t=(await u.textContent('body'))||'';
   ok(/my-profile/.test(u.url())||r.status()===403||/do not have permission/i.test(t)||r.status()===404,'new staff cannot use '+pg+' ('+r.status()+' '+u.url().replace(B,'')+')');
 }
 await u.goto(B+'/admin/tasks.php'); ok(/my-profile/.test(u.url()),'tasks page sends new staff back to their profile');
 // admin sees and approves
 const ctxA=await br.newContext(); await ctxA.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort()); const a=await login(ctxA,'super@t.com'); await a.goto(B+'/admin/staff.php');
 ok((await a.textContent('body')).includes('New staff waiting for access')&&(await a.textContent('body')).includes('Bola Ade Ojo'),'admin sees the new staff in the waiting box');
 const row=a.locator('tr',{hasText:'bola.staff@x.com'}).filter({has:a.locator('button[value=approve_staff]')});
 await row.locator('button[value=approve_staff]').click(); await a.waitForLoadState('domcontentloaded');
 ok((await a.textContent('body')).includes('Choose an access level'),'approving without choosing an access level is refused');
 await a.locator('tr',{hasText:'bola.staff@x.com'}).filter({has:a.locator('button[value=approve_staff]')}).locator('select[name=role]').selectOption('billing');
 await a.locator('tr',{hasText:'bola.staff@x.com'}).filter({has:a.locator('button[value=approve_staff]')}).locator('button[value=approve_staff]').click(); await a.waitForLoadState('domcontentloaded');
 ok(php('echo q1("SELECT role FROM admins WHERE email=\'bola.staff@x.com\'")["role"];')==='billing','approval gives the chosen access level');
 ok(php('echo (int)q1("SELECT COUNT(*) n FROM mail_log WHERE to_email=\'bola.staff@x.com\' AND subject LIKE \'Your Empre staff account is approved%\'")["n"];')==='1','the person is emailed when approved');
 // features unlocked
 await u.goto(B+'/admin/index.php'); ok(!/my-profile/.test(u.url())&&await u.locator('body').textContent().then(t=>!/do not have permission/i.test(t)),'after approval the dashboard opens: '+u.url().replace(B,''));
 await u.goto(B+'/admin/staff.php'); ok((await u.textContent('body')).includes('do not have permission'),'a Billing Officer still cannot manage staff');
 // decline path
 await join(ctx,'Chuka Eze Nwosu','chuka.staff@x.com');
 await a.goto(B+'/admin/staff.php'); a.once('dialog',d=>d.accept());
 await a.locator('tr',{hasText:'chuka.staff@x.com'}).filter({has:a.locator('button[value=decline_staff]')}).locator('button[value=decline_staff]').click(); await a.waitForLoadState('domcontentloaded');
 ok(php('echo q1("SELECT status FROM admins WHERE email=\'chuka.staff@x.com\'")["status"];')==='declined','declining marks the sign-up declined');
 const d=await ctx.newPage(); await d.goto(B+'/admin/login.php'); await d.fill('input[name=email]','chuka.staff@x.com'); await d.fill('input[name=password]',PW); await d.click('form.box button.btn'); await d.waitForLoadState('domcontentloaded');
 ok((await d.textContent('body')).includes('was not approved'),'a declined person cannot sign in and is told why');
 await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
