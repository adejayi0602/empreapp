const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process');
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
const php=(code)=>execFileSync('php',['-r','$_SERVER["REQUEST_METHOD"]="GET"; chdir(getenv("SITE_DIR")); require "lib/bootstrap.php"; '+code],{env:{...process.env,SITE_DIR:SITE}}).toString().trim();
const G='https://chat.whatsapp.com/E77U9jOeeKe62JehFPU1zt';
(async()=>{
 ok(php('echo sch("group_url");')===G,'the scholars WhatsApp group link is preset');
 const br=await chromium.launch(); const ctx=await br.newContext(); await ctx.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort());
 const s=await ctx.newPage(); await s.goto(B+'/scholarship-apply',{waitUntil:'domcontentloaded'});
 await s.selectOption('#course_id',{index:1}); await s.fill('#name','Ngozi Eze Bello'); await s.fill('#age','28'); await s.selectOption('#sex',{index:1}); await s.fill('#location','Enugu'); await s.fill('#email','ngozi.grp@x.com'); await s.fill('#phone','08055556666');
 await s.check('input[name=laptop]'); await s.check('input[name=internet]'); await s.check('input[name=consent]'); await s.waitForTimeout(3300); await s.click('button:has-text("Submit and start")'); await s.waitForLoadState('domcontentloaded');
 const id=php('echo q1("SELECT id FROM sch_applicants WHERE email=\'ngozi.grp@x.com\'")["id"];');
 php('sch_exempt('+id+',"tester","test");');
 const mail=php('$m=q1("SELECT body_text FROM mail_log WHERE to_email=\'ngozi.grp@x.com\' AND subject LIKE \'Congratulations%\' ORDER BY id DESC LIMIT 1"); echo $m["body_text"];');
 ok(mail.includes(G),'the congratulation email carries the group link');
 const wa=php('echo urldecode(explode("?text=",sch_wa_invite_url(q1("SELECT * FROM sch_applicants WHERE id='+id+'")))[1]);'); ok(wa.includes(G),'the WhatsApp message carries the group link');
 // the welcome page after enrolling
 const tok=php('echo q1("SELECT token FROM sch_applicants WHERE id='+id+'")["token"];'); const e=await ctx.newPage(); await e.goto(B+'/enroll.php?t='+tok);
 await e.fill('#password','Passw0rd!x'); await e.fill('#password2','Passw0rd!x'); await e.waitForTimeout(3300); await e.click('button:has-text("Create my student account")'); await e.waitForLoadState('domcontentloaded');
 ok(/student-welcome/.test(e.url()),'enrolling lands on the welcome page: '+e.url());
 ok(await e.locator('a[href="'+G+'"]').count()===1,'the welcome page has a Join the group button');
 // admin setting
 const a=await ctx.newPage(); await a.goto(B+'/admin/login.php'); await a.fill('input[name=email]','super@t.com'); await a.fill('input[name=password]','Passw0rd!x'); await a.click('form.box button.btn'); await a.waitForTimeout(1200);
 await a.goto(B+'/admin/assessment-settings.php'); await a.fill('input[name=group_url]','http://insecure.example/x'); await a.click('button:has-text("Save intake settings")'); await a.waitForLoadState('domcontentloaded');
 ok((await a.textContent('body')).includes('must start with https://')&&php('echo sch("group_url");')===G,'a link that is not https is refused and the old one stays');
 await a.fill('input[name=group_url]',''); await a.click('button:has-text("Save intake settings")'); await a.waitForLoadState('domcontentloaded');
 ok(php('echo sch_group_url();')===''&&!php('echo sch_invite_text(q1("SELECT * FROM sch_applicants WHERE id='+id+'"),q1("SELECT * FROM courses LIMIT 1"),"2030-01-01 00:00:00","1. x",3);').includes('WhatsApp group'),'clearing the link removes the group line from the messages');
 php('sch_set("group_url","'+G+'");'); await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
