const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process');
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
const php=(code)=>execFileSync('php',['-r','$_SERVER["REQUEST_METHOD"]="GET"; chdir(getenv("SITE_DIR")); require "lib/bootstrap.php"; '+code],{env:{...process.env,SITE_DIR:SITE}}).toString().trim();
(async()=>{
 ok(php('echo sch_wa_number("0803 333 4444")."|".sch_wa_number("+234 803 333 4444")."|".sch_wa_number("2340803-333-4444")."|".sch_wa_number("123");')==='2348033334444|2348033334444|2348033334444|','phone numbers are turned into wa.me numbers (080… -> 234…), junk gives none');
 const br=await chromium.launch(); const ctx=await br.newContext();
 await ctx.route('**/*',r=>{const u=r.request().url(); if(u.startsWith(B)) return r.continue(); if(u.startsWith('https://wa.me/')) return r.fulfill({status:200,body:'wa'}); return r.abort();});
 const s=await ctx.newPage(); await s.goto(B+'/scholarship-apply',{waitUntil:'domcontentloaded'});
 await s.selectOption('#course_id',{index:1}); await s.fill('#name','Wale Okafor Smith'); await s.fill('#age','30'); await s.selectOption('#sex',{index:1}); await s.fill('#location','Abuja'); await s.fill('#email','wale.wa@x.com'); await s.fill('#phone','08033334444');
 await s.check('input[name=laptop]'); await s.check('input[name=internet]'); await s.check('input[name=consent]'); await s.waitForTimeout(3300); await s.click('button:has-text("Submit and start")'); await s.waitForLoadState('domcontentloaded');
 const id=php('echo q1("SELECT id FROM sch_applicants WHERE email=\'wale.wa@x.com\'")["id"];');
 const a=await ctx.newPage(); await a.goto(B+'/admin/login.php'); await a.fill('input[name=email]','super@t.com'); await a.fill('input[name=password]','Passw0rd!x'); await a.click('form.box button.btn'); await a.waitForTimeout(1200);
 await a.goto(B+'/admin/assessment-view.php?id='+id); ok(await a.locator('button[value=wa_invite]').isDisabled(),'before an invitation the WhatsApp button is switched off (with a hover icon)');
 php('sch_exempt('+id+',"tester","test");'); // invites (email goes to the test mail sink)
 await a.goto(B+'/admin/assessment-view.php?id='+id); ok(await a.locator('button[value=wa_invite]').isEnabled(),'once invited, the WhatsApp button is on');
 const [pop]=await Promise.all([ctx.waitForEvent('page'),a.click('button[value=wa_invite]')]); await pop.waitForURL(/wa\.me/,{timeout:8000}).catch(()=>{});
 const u=pop.url(); ok(u.startsWith('https://wa.me/2348033334444?text='),'opens the applicant\'s WhatsApp chat (234…): '+u.slice(0,40));
 const msg=decodeURIComponent(u.split('?text=')[1]); const tok=php('echo q1("SELECT token FROM sch_applicants WHERE id='+id+'")["token"];');
 ok(msg.startsWith('*You are selected, Wale!*\n\nCongratulations!')&&msg.includes('selected'),'message opens with "You are selected, <first name>!" and the congratulation line');
 ok(msg.includes('check your email (wale.wa@x.com) for the next steps in your application'),'it then asks them to check their email for the next steps');
 ok(msg.includes('join the Empre scholars WhatsApp group')&&msg.includes('share information and answer your questions')&&msg.includes('chat.whatsapp.com/'),'it asks them to join the WhatsApp group for information and questions');
 ok(!msg.includes('t='+tok),'the personal enrolment link stays in the email, not in WhatsApp');
 const mail=php('$m=q1("SELECT body_text FROM mail_log WHERE to_email=\'wale.wa@x.com\' AND subject LIKE \'Congratulations%\' ORDER BY id DESC LIMIT 1"); echo $m? $m["body_text"]:"";'); 
 ok(mail.includes('1. Use the button below to complete your enrolment')&&mail.includes('Sign in to your student portal'),'the email still goes out with the same wording');
 await a.goto(B+'/admin/assessment-view.php?id='+id); ok((await a.textContent('body')).includes('WhatsApp congratulation message opened by'),'opening it is recorded in History');
 // list view button
 await a.goto(B+'/admin/assessments.php'); ok(await a.locator('button[value=wa_invite]').count()>=1,'the applicants list has a WhatsApp button for invited applicants');
 // expired link and bad number switch it off
 php('run("UPDATE sch_applicants SET token_expires=? WHERE id='+id+'",["2020-01-01 00:00:00"]);'); await a.goto(B+'/admin/assessment-view.php?id='+id); ok(await a.locator('button[value=wa_invite]').isDisabled(),'an expired link cannot be sent');
 php('run("UPDATE sch_applicants SET token_expires=?, phone=? WHERE id='+id+'",["2099-01-01 00:00:00","abc"]);'); await a.goto(B+'/admin/assessment-view.php?id='+id); ok(await a.locator('button[value=wa_invite]').isDisabled(),'a phone number that is not usable switches it off');
 await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
