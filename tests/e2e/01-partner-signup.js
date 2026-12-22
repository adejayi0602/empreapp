const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099'; const SITE=process.env.SITE_DIR||process.cwd(); const {execFileSync}=require('child_process'); const php=(code)=>execFileSync('php',['-r','chdir('+JSON.stringify(SITE)+'); require "lib/bootstrap.php"; '+code],{encoding:'utf8'});
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
(async()=>{
 const br=await chromium.launch(); const ctx=await br.newContext({viewport:{width:1280,height:900}}); const blk=r=>r.request().url().startsWith(B)?r.continue():r.abort(); await ctx.route('**/*',blk); const pg=await ctx.newPage();
 const errs=[]; pg.on('pageerror',e=>errs.push(e.message));
 // signup
 await pg.goto(B+'/partner?mode=signup'); 
 await pg.fill('#name','Bright Future Foundation'); await pg.fill('#contact_name','Ada Okonkwo'); await pg.fill('#email','ada@bff.org'); await pg.fill('#phone','+234 803 111 2222'); await pg.fill('#password','Passw0rd!xyz'); await pg.fill('#password2','Passw0rd!xyz'); await pg.check('input[name=agree]');
 await pg.click('button:has-text("Create my partner account")');  await pg.waitForLoadState('domcontentloaded'); await pg.waitForTimeout(400);
 ok((await pg.textContent('body')).includes('waiting for approval'),'signup done');
 await pg.screenshot({path:'/tmp/empre-p1.png'});
 // signin
 await pg.goto(B+'/partner'); await pg.fill('#email','ada@bff.org'); await pg.fill('#password','Passw0rd!xyz'); await pg.click('button:has-text("Sign in")');
 await pg.waitForURL(/partner-dash|partner-profile/); ok(/partner-profile/.test(pg.url()),'pending lands on profile: '+pg.url());
 ok((await pg.textContent('body')).includes('Account pending approval'),'pending banner');
 await pg.goto(B+'/partner-dash'); ok(/partner-profile/.test(pg.url()),'dash locked while pending');
 // profile save
 await pg.goto(B+'/partner-profile'); await pg.fill('#address','12 Allen Ave'); await pg.fill('#city','Lagos'); await pg.click('button:has-text("Save profile")'); await pg.waitForLoadState('domcontentloaded'); await pg.waitForTimeout(400); ok((await pg.textContent('body')).includes('Profile saved'),'profile saved');
 await pg.goto(B+'/partner-profile?tab=fellowship'); await pg.fill('input[name=title]','Girls Code Fellowship'); await pg.fill('input[name=org]','GC Africa'); await pg.fill('input[name=from_year]','2022'); await pg.click('button:has-text("Add")'); await pg.waitForLoadState('domcontentloaded'); await pg.waitForTimeout(400); ok((await pg.textContent('body')).includes('Girls Code Fellowship'),'fellowship added');
 await pg.goto(B+'/partner-profile?tab=security'); ok((await pg.textContent('body')).includes('Ask to disengage'),'security tab');
 await pg.screenshot({path:'/tmp/empre-p2.png',fullPage:true});
 // sign agreement
 await pg.goto(B+'/partner-agreement'); await pg.fill('#amount','750000'); await pg.fill('#form','Cash (bank transfer)');
 for(let i=0;i<5;i++) await pg.check('input[name=c'+i+']'); await pg.click('button:has-text("Sign the agreement")');
 ok((await pg.textContent('body')).includes('Signed'),'agreement signed'); ok((await pg.textContent('body')).includes('Seven hundred and fifty thousand naira only'),'amount in words');
 await pg.screenshot({path:'/tmp/empre-p3.png',fullPage:true});
 // offerings locked
 await pg.goto(B+'/partner-offerings'); ok(/partner-profile/.test(pg.url()),'offerings locked while pending');
 // admin approve
 const ap=await ctx.newPage(); await ap.goto(B+'/admin/login.php'); await ap.fill('input[name=email]','super@t.com'); await ap.fill('input[name=password]','Passw0rd!x'); await ap.click('form.box button.btn'); await ap.waitForTimeout(800);
 await ap.goto(B+'/admin/partners.php'); ok((await ap.textContent('body')).includes('Bright Future Foundation'),'admin sees pending partner');
 await ap.screenshot({path:'/tmp/empre-a1.png'});
 await ap.goto(B+'/admin/partners.php?id=1&tab=manage'); await ap.click('button:has-text("Approve")'); ok((await ap.textContent('body')).includes('approved'),'approved');
 await ap.screenshot({path:'/tmp/empre-a2.png',fullPage:true});
 // partner now
 await pg.goto(B+'/partner-dash'); ok(/partner-dash/.test(pg.url()),'dash open after approval'); ok((await pg.textContent('body')).includes('Bright Future Foundation Fellowship'),'fellowship name');
 await pg.screenshot({path:'/tmp/empre-p4.png',fullPage:true});
 await pg.goto(B+'/partner-offerings'); await pg.selectOption('#kind','fund'); await pg.fill('#amount','500000'); await pg.fill('#reason','To fund 10 scholars'); await pg.click('button:has-text("Save offering")');
 await pg.waitForLoadState('domcontentloaded'); await pg.waitForTimeout(400); ok((await pg.textContent('body')).includes('Complete your contribution'),'fund -> payment details');
 await pg.selectOption('#kind','gadget'); await pg.selectOption('#gadget','Others'); await pg.fill('#qty','5'); await pg.fill('#gadget_desc','Solar chargers'); await pg.fill('#reason','Power cuts'); await pg.click('button:has-text("Save offering")');
 await pg.selectOption('#kind','refer'); await pg.fill('#refer_scholars','20'); await pg.fill('#refer_count','50'); await pg.fill('#audience','Graduates in Ondo'); await pg.fill('#reason','Reach more youth'); await pg.click('button:has-text("Save offering")');
 const t=await pg.textContent('body'); ok(t.includes('Supply Study Gadget')&&t.includes('Refer Scholars')&&t.includes('Fund the Cohort'),'three offerings listed');
 await pg.screenshot({path:'/tmp/empre-p5.png',fullPage:true});
 // fellowship link + apply (scholar)
 const sc=await br.newContext(); await sc.route('**/*',blk); const s=await sc.newPage();
 await s.goto(B+'/f/bright-future'); ok((await s.textContent('body')).includes('Bright Future Foundation Fellowship')||/scholarship-apply/.test(s.url()),'fellowship page');
 await s.screenshot({path:'/tmp/empre-f1.png'});
 await s.goto(B+'/scholarship-apply.php?fellow=bright-future'); ok((await s.textContent('body')).includes('referred by an Empre partner'),'apply banner');
 console.log('errs',errs); await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
