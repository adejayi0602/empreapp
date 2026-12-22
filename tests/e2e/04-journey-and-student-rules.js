const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process'); const php=(code)=>execFileSync('php',['-r','chdir('+JSON.stringify(SITE)+'); require "lib/bootstrap.php"; '+code],{encoding:'utf8'});
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};

// An applicant who came through the partner link, linked to a student, followed through the partner list, journey page, withdrawal and deletion.
(async()=>{
 const br=await chromium.launch(); const blk=r=>r.request().url().startsWith(B)?r.continue():r.abort();
 const sid=php('$s=run("INSERT INTO students(student_code,name,email,phone,course_id,course_title,status,created_at,updated_at,activated_at) VALUES(?,?,?,?,?,?,?,?,?,?)",["EMP-CI-1","Kemi Adeyemi Bello","kemi@x.com","08012345678",1,"Course","Enrolled",now(),now(),now()]); run("INSERT INTO enrollments(student_id,course_id,status,applied_at,started_at,ends_at,route) VALUES(?,?,?,?,?,?,?)",[$s,1,"Active",now(),now(),date("Y-m-d H:i:s",strtotime("+3 months")),"scholarship"]); run("INSERT INTO payments(student_id,amount,method,paid_on,status,receipt_no,created_at) VALUES(?,?,?,?,?,?,?)",[$s,5000,"Bank","2026-12-20","Confirmed","RC-CI1",now()]); run("UPDATE sch_applicants SET student_id=?, status=\'Enrolled\', scored_at=?, invited_at=?, enrolled_at=? WHERE partner_id=1",[$s,"2026-12-20 10:00:00","2026-12-21 09:00:00","2026-12-21 15:00:00"]); echo $s;').trim();
 const pc=await br.newContext({viewport:{width:1280,height:900}}); await pc.route('**/*',blk); const p=await pc.newPage();
 await p.goto(B+'/partner'); await p.fill('#email','ada@bff.org'); await p.fill('#password','Passw0rd!xyz'); await p.click('button:has-text("Sign in")'); await p.waitForURL(/partner-dash/);
 await p.goto(B+'/partner-applicants'); let t=await p.textContent('body');
 ok(t.includes('Kemi Adeyemi Bello')&&t.includes('Active learner'),'partner list shows name and last status'); ok(!t.includes('kemi@x.com')&&!t.includes('08012345678'),'partner list has no contact details');
 await p.click('a:has-text("Kemi Adeyemi Bello")'); await p.waitForLoadState('domcontentloaded'); t=await p.textContent('body');
 ok(t.includes('Journey')&&t.includes('20 Dec 2026')&&t.includes('21 Dec 2026')&&!t.includes('kemi@x.com'),'journey page shows dated steps and no contact details');
 await p.goto(B+'/partner-applicant?id=9999'); ok(!(await p.textContent('body')).includes('Journey'),'another id is not shown');
 // admin
 const ac=await br.newContext({viewport:{width:1280,height:900}}); await ac.route('**/*',blk); const a=await ac.newPage(); a.on('dialog',d=>d.accept());
 await a.goto(B+'/admin/login.php'); await a.fill('input[name=email]','super@t.com'); await a.fill('input[name=password]','Passw0rd!x'); await a.click('form.box button.btn'); await a.waitForTimeout(1200);
 await a.goto(B+'/admin/students.php'); ok((await a.textContent('body')).includes('Scholarship'),'admin list shows the Scholarship tag');
 await a.goto(B+'/admin/student.php?id='+sid); t=await a.textContent('body'); ok(t.includes('Scholarship')&&t.includes('Set the status to Withdrawn'),'profile shows Scholarship tag; student with confirmed payments is protected');
 php('run("UPDATE enrollments SET ends_at=? WHERE student_id='+sid+'",["2026-01-01 00:00:00"]);'); await a.goto(B+'/admin/student.php?id='+sid); ok(!(await a.textContent('.card')).includes('Scholarship')&&(await a.textContent('body')).includes('Regular'),'tag changes to Regular when the scholarship has ended');
 php('run("UPDATE students SET status=\'Withdrawn\' WHERE id='+sid+'");');
 await p.goto(B+'/partner-applicants'); ok(!(await p.textContent('body')).includes('Kemi Adeyemi Bello'),'withdrawn student leaves the partner portal');
 await a.goto(B+'/admin/student.php?id='+sid); await a.click('button:has-text("Force delete permanently")'); await a.waitForLoadState('domcontentloaded'); await a.waitForTimeout(500); ok((await a.textContent('body')).includes('Student deleted'),'Super Admin can force delete a withdrawn student');
 await p.goto(B+'/partner-dash'); ok(!(await p.textContent('body')).includes('Kemi Adeyemi Bello'),'deleted student is not on the partner dashboard');
 await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
