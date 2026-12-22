const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process');
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
// runs PHP against the same database as the test server; `when` is a fixed date so the check never depends on today
const php=(code)=>execFileSync('php',['-r','$_SERVER["REQUEST_METHOD"]="GET"; chdir(getenv("SITE_DIR")); require "lib/bootstrap.php"; '+code],{env:{...process.env,SITE_DIR:SITE}}).toString().trim();
const state=()=>php('echo sch_window()["state"];');
(async()=>{
 const today=php('echo date("Y-m-d");'); const d=(n)=>php('echo date("Y-m-d", strtotime("'+today+' '+n+' day"));');
 const set=(o,c,l)=>php('sch_set("dates_on","1"); sch_set("open_date","'+o+'"); sch_set("close_date","'+c+'"); sch_set("late_close_date","'+l+'"); sch_set("override",""); sch_set("apply_cap","0");');
 set(d('+3'),d('+10'),d('+15')); ok(state()==='before','before the opening date it is not open yet');
 set(today,d('+10'),d('+15')); ok(state()==='open','on the opening date it opens by itself');
 set(d('-20'),d('-1'),d('+5')); ok(state()==='late','after the closing date it moves to late registration by itself');
 set(d('-20'),d('-10'),d('-1')); ok(state()==='closed','after late registration it closes by itself');
 // manual choices beat the dates
 php('sch_set_override("open","tester");'); ok(state()==='open','Open now reopens it even though the dates have ended');
 set(d('+3'),d('+10'),d('+15')); php('sch_set_override("open","tester");'); ok(state()==='open','Open now opens it before the opening date');
 set(today,d('+10'),d('+15')); php('sch_set_override("closed","tester");'); ok(state()==='closed','Close now closes it while the dates say open');
 php('sch_set_override("","tester");'); ok(state()==='open','Follow dates hands control back to the schedule');
 // the admin page buttons
 const br=await chromium.launch(); const ctx=await br.newContext(); await ctx.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort()); const a=await ctx.newPage();
 await a.goto(B+'/admin/login.php'); await a.fill('input[name=email]','super@t.com'); await a.fill('input[name=password]','Passw0rd!x'); await a.click('form.box button.btn'); await a.waitForTimeout(1200);
 await a.goto(B+'/admin/assessment-settings.php'); let t=await a.textContent('body');
 ok(t.includes('Application portal')&&t.includes('Open')&&t.includes('automatic'),'admin page shows the portal status as automatic');
 ok(await a.locator('.tip').count()>=3,'buttons carry hover info icons');
 await a.click('button[name=mode][value=closed]'); await a.waitForLoadState('domcontentloaded'); t=await a.textContent('body'); ok(state()==='closed'&&t.includes('manual'),'Close now works from the admin page');
 await a.click('button[name=mode][value=open]'); await a.waitForLoadState('domcontentloaded'); ok(state()==='open','Open now works from the admin page');
 await a.click('button[name=mode][value=""]'); await a.waitForLoadState('domcontentloaded'); t=await a.textContent('body'); ok(t.includes('automatic')&&php('echo sch_override()===""?"y":"n";')==='y','Follow dates works from the admin page');
 await br.close(); php('sch_set("dates_on","0"); sch_set("override","");');
})().catch(e=>{console.error(e);process.exit(1)});
