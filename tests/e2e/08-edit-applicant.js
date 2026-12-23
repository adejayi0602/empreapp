const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process');
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
const php=(code)=>execFileSync('php',['-r','$_SERVER["REQUEST_METHOD"]="GET"; chdir(getenv("SITE_DIR")); require "lib/bootstrap.php"; '+code],{env:{...process.env,SITE_DIR:SITE}}).toString().trim();
(async()=>{
 const br=await chromium.launch(); const ctx=await br.newContext(); await ctx.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort());
 const s=await ctx.newPage(); await s.goto(B+'/scholarship-apply',{waitUntil:'domcontentloaded'});
 await s.selectOption('#course_id',{index:1}); await s.fill('#name','Tolu Mispelt'); await s.fill('#age','24'); await s.selectOption('#sex',{index:1}); await s.fill('#location','Lagoss'); await s.fill('#email','tolu.typo@x.com'); await s.fill('#phone','08011112222');
 await s.check('input[name=laptop]'); await s.check('input[name=internet]'); await s.check('input[name=consent]'); await s.waitForTimeout(3300); await s.click('button:has-text("Submit and start")'); await s.waitForLoadState('domcontentloaded');
 const id=php('echo q1("SELECT id FROM sch_applicants WHERE email=\'tolu.typo@x.com\'")["id"];'); ok(/^\d+$/.test(id),'test applicant created #'+id);
 const a=await ctx.newPage(); await a.goto(B+'/admin/login.php'); await a.fill('input[name=email]','super@t.com'); await a.fill('input[name=password]','Passw0rd!x'); await a.click('form.box button.btn'); await a.waitForTimeout(1200);
 const open=async()=>{ await a.goto(B+'/admin/assessment-view.php?id='+id); };
 await open(); ok(await a.locator('summary:has-text("Edit details")').count()===1,'Edit details is offered for an applicant who is not a student yet');
 ok(await a.locator('.tip').count()>=1,'edit has a hover info icon');
 await a.click('summary:has-text("Edit details")');
 await a.fill('details input[name=name]','Tolu Misspelt Adeyemi'); await a.fill('details input[name=location]','Lagos'); await a.fill('details input[name=phone]','08099998888'); await a.fill('details input[name=email]','tolu.fixed@x.com');
 await a.click('details button:has-text("Save changes")'); await a.waitForLoadState('domcontentloaded'); let t=await a.textContent('body');
 ok(t.includes('Details updated')&&t.includes('Tolu Misspelt Adeyemi')&&t.includes('tolu.fixed@x.com')&&t.includes('08099998888'),'corrected name, location, phone and email are saved and shown');
 ok(t.includes('Details edited by')&&t.includes('Lagoss → Lagos'),'the change is recorded in History with old and new values');
 ok(t.includes('Resend assessment link'),'the admin is told to resend the assessment link after an email change');
 // validation keeps what was typed
 await a.click('summary:has-text("Edit details")'); await a.fill('details input[name=email]','bad@email'); await a.fill('details input[name=location]','Ikeja');
 await a.click('details button:has-text("Save changes")'); await a.waitForLoadState('domcontentloaded'); t=await a.textContent('body');
 ok(t.includes('Enter a valid email address')&&await a.inputValue('details input[name=location]')==='Ikeja','a bad email is refused and the typed values stay in the form');
 ok(php('echo q1("SELECT email FROM sch_applicants WHERE id='+id+'")["email"];')==='tolu.fixed@x.com','nothing is saved when there is a problem');
 // another applicant's email
 const other=php('echo q1("SELECT email FROM sch_applicants WHERE id<>'+id+' ORDER BY id LIMIT 1")["email"];');
 await a.fill('details input[name=email]',other); await a.click('details button:has-text("Save changes")'); await a.waitForLoadState('domcontentloaded'); t=await a.textContent('body');
 ok(t.includes('Another applicant already uses this email'),'an email that belongs to another applicant is refused');
 // the old, mistyped email no longer blocks a new applicant
 const idk=php('echo (int)q1("SELECT COUNT(*) c FROM identity_keys WHERE kind=\'scholar\' AND ref_id='+id+' AND ktype=\'e\'")["c"];'); ok(idk==='1','duplicate-check keys follow the corrected email (one email key)');
 // course change before assessment, then locked
 await open(); await a.click('summary:has-text("Edit details")'); const cur=await a.inputValue('details select[name=course_id]'); const opts=await a.locator('details select[name=course_id] option').evaluateAll(o=>o.map(x=>x.value));
 const nxt=opts.find(v=>v!==cur); if(nxt){ await a.selectOption('details select[name=course_id]',nxt); await a.click('details button:has-text("Save changes")'); await a.waitForLoadState('domcontentloaded'); ok(php('echo q1("SELECT course_id FROM sch_applicants WHERE id='+id+'")["course_id"];')===nxt,'course can be corrected before the assessment starts'); } else ok(true,'only one course available; skipped');
 php('run("INSERT INTO sch_attempts(applicant_id,started_at,status) VALUES(?,?,?)",['+id+',now(),"Started"]);');
 await open(); await a.click('summary:has-text("Edit details")'); ok(await a.locator('details select[name=course_id]').count()===0,'course is locked once the assessment has started');
 // enrolled applicants cannot be edited here
 php('run("UPDATE sch_applicants SET status=\'Enrolled\' WHERE id='+id+'");'); await open(); ok(await a.locator('summary:has-text("Edit details")').count()===0,'no editing once the applicant has become a student');
 await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
