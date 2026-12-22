const { chromium } = require('playwright'); const B=process.env.BASE||'http://127.0.0.1:8099';
const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) process.exitCode=1;};
(async()=>{
 const br=await chromium.launch(); const ctx=await br.newContext(); await ctx.route('**/*',r=>r.request().url().startsWith(B)?r.continue():r.abort()); const s=await ctx.newPage();
 const r=await s.goto(B+'/training/apply-scholarship',{waitUntil:'domcontentloaded'}); ok(r.status()===200&&s.url().endsWith('/training/apply-scholarship'),'/training/apply-scholarship opens the form and keeps its address: '+s.url());
 ok(await s.locator('#course_id').count()===1&&await s.locator('#email').count()===1,'it is the application form, not the course list');
 const html=await s.content(); ok(/<base href="[^"]+\/">/.test(html),'links resolve from the site root');
 ok(/rel="canonical" href="[^"]*\/training\/apply-scholarship"/.test(html),'canonical address is the new link');
 ok((await s.locator('link[href*="style.css"]').first().evaluate(e=>e.href)).includes(new URL(B).host+'/assets/'),'stylesheet loads from /assets, not /training/assets');
 const act=await s.locator('form[method=post]').first().getAttribute('action'); ok(act==='/training/apply-scholarship','form posts back to the same address: '+act);
 await s.selectOption('#course_id',{index:1}); await s.fill('#name','Kemi Ade Bello'); await s.fill('#age','27'); await s.selectOption('#sex',{index:1}); await s.fill('#location','Ibadan'); await s.fill('#email','zainab.new@x.com'); await s.fill('#phone','08033334444');
 await s.check('input[name=laptop]'); await s.check('input[name=internet]'); await s.check('input[name=consent]'); await s.waitForTimeout(3300); await s.click('button:has-text("Submit and start")'); await s.waitForLoadState('domcontentloaded');
 ok(/\/assessment/.test(s.url())&&!/\/training\//.test(s.url()),'submitting goes on to the assessment at the site root: '+s.url());
 const o=await ctx.newPage(); const r2=await o.goto(B+'/scholarship-apply',{waitUntil:'domcontentloaded'}); ok(r2.status()===200&&await o.locator('#course_id').count()===1,'the old /scholarship-apply link still works');
 await br.close();
})().catch(e=>{console.error(e);process.exit(1)});
