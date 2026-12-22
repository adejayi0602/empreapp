const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process'); const php=(code)=>execFileSync('php',['-r','chdir('+JSON.stringify(SITE)+'); require "lib/bootstrap.php"; '+code],{encoding:'utf8'});
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
const fs=require('fs');
(async()=>{
 const br=await chromium.launch(); const blk=r=>r.request().url().startsWith(B)?r.continue():r.abort();
 const c=await br.newContext({viewport:{width:1280,height:900}}); await c.route('**/*',blk); const pg=await c.newPage(); const errs=[]; pg.on('pageerror',e=>errs.push(e.message));
 await pg.goto(B+'/partner',{waitUntil:'domcontentloaded'}); await pg.fill('#email','ada@bff.org'); await pg.fill('#password','Passw0rd!xyz'); await pg.click('button:has-text("Sign in")'); await pg.waitForURL(/partner-dash/);
 // photo
 await pg.goto(B+'/partner-profile?tab=bio',{waitUntil:'domcontentloaded'});
 const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC','base64'); fs.writeFileSync('/tmp/empre-me.png',png);
 await pg.setInputFiles('#photo','/tmp/empre-me.png'); await pg.click('button:has-text("Upload")'); await pg.waitForLoadState('domcontentloaded');
 ok((await pg.textContent('body')).includes('Picture saved'),'photo uploaded');
 const r=await pg.request.get(B+'/partner-file.php?id=1'); ok(r.status()===200&&(r.headers()['content-type']||'').includes('image'),'photo served to owner');
 const anon=await br.newContext(); const ar=await anon.request.get(B+'/partner-file.php?id=1'); ok(ar.status()===404,'photo hidden from anonymous');
 // profile view
 await pg.goto(B+'/partner-me',{waitUntil:'domcontentloaded'}); ok((await pg.textContent('body')).includes('Associate')||(await pg.textContent('body')).includes('Master'),'profile view shows rank'); await pg.screenshot({path:'/tmp/empre-r1.png',fullPage:true});
 // admin: confirm offerings, bonus points, honor, benefit
 const ad=await c.newPage(); await ad.goto(B+'/admin/login.php',{waitUntil:'domcontentloaded'}); await ad.fill('input[name=email]','super@t.com'); await ad.fill('input[name=password]','Passw0rd!x'); await ad.click('form.box button.btn'); await ad.waitForTimeout(700);
 await ad.goto(B+'/admin/partners.php?id=1&tab=rank',{waitUntil:'domcontentloaded'});
 ad.on('dialog',d=>d.accept());
 await ad.fill('input[name=points]','70'); await ad.fill('input[placeholder*="Donated"]','Donated 20 laptops'); await ad.click('button:has-text("Award")'); await ad.waitForLoadState('domcontentloaded');
 ok((await ad.textContent('body')).includes('Points recorded'),'bonus points awarded');
 ok((await ad.textContent('body')).includes('Master'),'auto rank became Master (70+10 agreement)'); 
 await ad.selectOption('select[name=rank]','gold'); await ad.fill('input[name=note] >> nth=0','For outstanding support of the first cohort'); await ad.click('form:has(input[value=honor]) button'); await ad.waitForLoadState('domcontentloaded');
 ok((await ad.textContent('body')).includes('Honorary rank set')&&(await ad.textContent('body')).includes('Gold'),'honorary Gold');
 await ad.fill('input[name=title]','Gold partner travel and tour'); await ad.click('button:has-text("Create and notify partner")'); await ad.waitForLoadState('domcontentloaded'); ok((await ad.textContent('body')).includes('Benefit created'),'benefit created');
 await ad.screenshot({path:'/tmp/empre-ar.png',fullPage:true});
 // partner rank page + claim
 await pg.goto(B+'/partner-rank',{waitUntil:'domcontentloaded'}); const t=await pg.textContent('body'); ok(t.includes('Gold Partner')&&t.includes('Honoured by Empre'),'partner sees Gold honoured'); ok(t.includes('Ready to claim'),'benefit ready to claim');
 await pg.fill('textarea[name=note]','Deliver to my Lagos office'); await pg.click('button:has-text("Claim this benefit")'); await pg.waitForLoadState('domcontentloaded'); ok((await pg.textContent('body')).includes('Claimed'),'benefit claimed');
 await pg.screenshot({path:'/tmp/empre-r2.png',fullPage:true});
 // bulk + thresholds
 await ad.goto(B+'/admin/partners.php?status=approved',{waitUntil:'domcontentloaded'}); ok((await ad.textContent('body')).includes('Rank points needed'),'admin list has rank settings'); await ad.screenshot({path:'/tmp/empre-al.png',fullPage:true});
 await ad.fill('input[name=title] >> nth=0','Annual gift hamper'); await ad.click('button:has-text("Create for all and notify")'); await ad.waitForLoadState('domcontentloaded'); ok((await ad.textContent('body')).includes('Package created for 1 partner'),'bulk package');
 console.log('errs',errs); await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
