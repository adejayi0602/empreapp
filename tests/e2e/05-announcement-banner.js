const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process'); const php=(code)=>execFileSync('php',['-r','chdir('+JSON.stringify(SITE)+'); require "lib/bootstrap.php"; '+code],{encoding:'utf8'});
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};

(async()=>{
 const br=await chromium.launch(); const blk=r=>r.request().url().startsWith(B)?r.continue():r.abort();
 const pc=await br.newContext(); await pc.route('**/*',blk); const h=await pc.newPage(); await h.goto(B+'/'); ok(await h.locator('#tk').count()===0,'no banner while no announcement is set to scroll');
 const ac=await br.newContext(); await ac.route('**/*',blk); const a=await ac.newPage();
 await a.goto(B+'/admin/login.php'); await a.fill('input[name=email]','super@t.com'); await a.fill('input[name=password]','Passw0rd!x'); await a.click('form.box button.btn'); await a.waitForTimeout(1200);
 await a.goto(B+'/admin/announcements.php'); await a.fill('input[name=title]','Lectures begin Monday'); await a.fill('textarea[name=body]','Details soon'); await a.selectOption('select[name=ticker]','1'); await a.click('button:has-text("Post announcement")'); await a.waitForLoadState('domcontentloaded'); await a.waitForTimeout(400);
 const s=await pc.newPage(); await s.goto(B+'/about'); ok((await s.textContent('#tk')).includes('Lectures begin Monday'),'website-only announcement scrolls on the website');
 const pp=await pc.newPage(); await pp.goto(B+'/partner'); await pp.fill('#email','ada@bff.org'); await pp.fill('#password','Passw0rd!xyz'); await pp.click('button:has-text("Sign in")'); await pp.waitForURL(/partner-dash/); ok(await pp.locator('#tk').count()===0,'website-only announcement does not scroll on the partner portal');
 await a.goto(B+'/admin/announcements.php'); await a.check('input[name=paused]'); await a.click('form:has(input[value=tk]) button'); await a.waitForLoadState('domcontentloaded'); const s2=await pc.newPage(); await s2.goto(B+'/about'); ok(await s2.locator('#tk').count()===0,'a paused announcement leaves the banner');
 await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
