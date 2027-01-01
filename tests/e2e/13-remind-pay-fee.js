const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process');
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
const php=(code)=>execFileSync('php',['-r','$_SERVER["REQUEST_METHOD"]="GET"; chdir(getenv("SITE_DIR")); require "lib/bootstrap.php"; '+code],{env:{...process.env,SITE_DIR:SITE}}).toString().trim();
const seed=(code,name,email,phone,extra)=>php('$c=q1("SELECT id,title FROM courses LIMIT 1"); $id=run("INSERT INTO students(student_code,name,age,sex,location,email,phone,course_id,course_title,status,fee,discount,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)",["'+code+'","'+name+'",25,"Male","Lagos","'+email+'","'+phone+'",$c["id"],$c["title"],"Applied",25000,0,now(),now()]); run("INSERT INTO enrollments(student_id,course_id,status,applied_at,route) VALUES(?,?,?,?,?)",[$id,$c["id"],"Pending",now(),"scholarship"]); '+(extra||'')+' echo $id;');
(async()=>{
 const A=seed('EMP-T-0001','Ada Okoro Nwosu','ada.pay@x.com','08031230001');
 const Bd=seed('EMP-T-0002','Bisi Lawal Ojo','bisi.pay@x.com','123');                       // phone cannot be used for WhatsApp
 const C=seed('EMP-T-0003','Chi Eze Obi','chi.pay@x.com','08031230003','run("INSERT INTO payments(student_id,amount,method,reference,status,created_at) VALUES(?,?,?,?,?,?)",[$id,25000,"Bank transfer","REF1","Pending",now()]);'); // already paid, waiting for confirmation
 const D=seed('EMP-T-0004','Dayo Bello Ade','dayo.pay@x.com','08031230004','run("UPDATE students SET activated_at=?, status=\'Enrolled\' WHERE id=?",[now(),$id]);');
 const E=seed('EMP-T-0005','Ebele Ike Uche','ebele.pay@x.com','08031230005');
 ok(php('echo pay_nudge_block(q1("SELECT * FROM students WHERE id='+A+'"));')==='','an unpaid, locked student can be reminded');
 ok(php('echo pay_nudge_block(q1("SELECT * FROM students WHERE id='+C+'"));')==='pending','a student with a payment waiting to be confirmed is left alone');
 ok(php('echo pay_nudge_block(q1("SELECT * FROM students WHERE id='+D+'"));')==='done','an enrolled student is left alone');
 const wa=php('echo urldecode(explode("?text=",pay_wa_url(q1("SELECT * FROM students WHERE id='+A+'")))[1]);');
 ok(wa.includes('Hello Ada')&&wa.includes('25,000')&&wa.includes('application fee')&&wa.includes('student-login')&&wa.includes('start taking classes'),'the WhatsApp message names the fee, the amount and the sign-in link');
 ok(php('echo pay_wa_url(q1("SELECT * FROM students WHERE id='+Bd+'"));')==='','no WhatsApp link when the phone number is unusable');
 const br=await chromium.launch(); const ctx=await br.newContext(); await ctx.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort());
 const a=await ctx.newPage(); a.on('dialog',d=>d.accept());
 await a.goto(B+'/admin/login.php'); await a.fill('input[name=email]','super@t.com'); await a.fill('input[name=password]','Passw0rd!x'); await a.click('form.box button.btn'); await a.waitForTimeout(1200);
 await a.goto(B+'/admin/students.php');
 ok(await a.locator('button[value=pay_nudge]:has-text("Remind selected to pay")').count()===1&&await a.locator('button[value=pay_nudge_all]').count()===1,'the list has Remind selected and Remind all unpaid');
 const box=id=>a.locator('tr',{hasText:id}).locator('input.pick');
 ok(await box('EMP-T-0001').count()===1&&await box('EMP-T-0005').count()===1&&await box('EMP-T-0003').count()===0&&await box('EMP-T-0004').count()===0,'only students who can be reminded get a tick box');
 ok(await a.locator('tr',{hasText:'EMP-T-0001'}).locator('button[value=wa_pay_nudge]').count()===1&&await a.locator('tr',{hasText:'EMP-T-0002'}).locator('button[value=wa_pay_nudge]').count()===0,'the WhatsApp button shows only where the number works');
 // one student by email from the row
 await a.locator('tr',{hasText:'EMP-T-0001'}).locator('button[value=pay_nudge]').click(); await a.waitForLoadState('domcontentloaded');
 ok((await a.textContent('body')).includes('Reminder to pay emailed to Ada Okoro Nwosu'),'the row button emails one reminder');
 const m=php('$m=q1("SELECT subject,body_text,body_html FROM mail_log WHERE to_email=\'ada.pay@x.com\' ORDER BY id DESC LIMIT 1"); echo $m["subject"]."|".$m["body_text"]."|".$m["body_html"];');
 ok(m.includes('Reminder: pay your Empre application fee')&&m.includes('student-login')&&m.includes('25,000'),'the email carries the fee, the amount and the sign-in link');
 await a.goto(B+'/admin/student.php?id='+A); ok((await a.textContent('body')).includes('Reminded by email 1×'),'the student page shows the reminder count');
 await a.locator('button[value=pay_nudge]').click(); await a.waitForLoadState('domcontentloaded');
 ok((await a.textContent('body')).includes('already emailed in the last 12 hours'),'a second reminder within 12 hours is refused');
 // WhatsApp from the student page opens a hand-off page
 let hit=''; ctx.on('request',r=>{ if(r.url().startsWith('https://wa.me/')) hit=r.url(); });
 const [pop]=await Promise.all([ctx.waitForEvent('page'),a.locator('button[value=wa_pay_nudge]').click()]); await pop.waitForTimeout(1500);
 ok(hit.startsWith('https://wa.me/2348031230001?text='),'the WhatsApp button hands over to wa.me with the right number: '+hit.slice(0,40));
 // bulk
 await a.goto(B+'/admin/students.php'); await a.locator('#all').check(); await a.locator('button:has-text("Remind selected to pay")').click(); await a.waitForLoadState('domcontentloaded');
 const bt=await a.textContent('body'); ok(/reminder email\(s\) sent/.test(bt)&&/skipped/.test(bt),'bulk: remind selected sends to the rest and skips the one reminded an hour ago: '+(bt.match(/\d+ reminder email\(s\) sent[^.]*\./)||[''])[0].slice(0,110));
 ok(php('echo (int)q1("SELECT pay_nudge_count n FROM students WHERE id='+E+'")["n"];')==='1'&&php('echo (int)q1("SELECT COALESCE(pay_nudge_count,0) n FROM students WHERE id='+C+'")["n"];')==='0','only the eligible were counted; the student with a pending payment was not emailed');
 await a.locator('button[value=pay_nudge_all]').click(); await a.waitForLoadState('domcontentloaded');
 ok(/0 reminder email\(s\) sent/.test(await a.textContent('body')),'remind all unpaid right after sends none (12-hour guard)');
 await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
