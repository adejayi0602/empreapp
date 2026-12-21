<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Empre Technologies Ltd | IT Solutions Provider & Technology Training Hub';
$desc = 'Empre Technologies is an IT solutions provider and technology training hub: IT support, cloud, cybersecurity, software, e-commerce (Conversa Store), AI chat (Conversa AI) and career-ready training.';
$active = 'index.php';
include __DIR__ . '/inc/head.php';
?>
<?php
$__conv = function_exists('conversa_url') ? conversa_url() : 'https://conversaai.com.ng/';
$__store = function_exists('conversastore_url') ? conversastore_url() : 'https://conversastore.com/';
$__slides = [
 ['kind'=>'photo','img'=>'team','alt'=>'Empre engineer coaching a trainee at a laptop','eyebrow'=>'IT Solutions Provider · Training Hub','h'=>'h1','title'=>'Technology solutions and a training hub, <em>under one roof.</em>','lead'=>'We run, secure and build technology for businesses, and train the people who use it. IT support, cloud, cybersecurity, software, e-commerce and career-ready training.','a'=>['services.php','Explore Services',''],'b'=>['training.php','Join the Academy',''],'chips'=>[['shield','Secured &amp; supported'],['grad','Academy · 9 programmes']]],
 ['kind'=>'photo','img'=>'it-rack','pos'=>'60% 40%','alt'=>'Empre field engineer working on a laptop beside a network rack','chips'=>[['cloud','Uptime 99.98%'],['check','Ticket resolved']],'eyebrow'=>'IT, Cloud &amp; Support','h'=>'h2','title'=>'Reliable <em>infrastructure</em> your team never has to think about.','lead'=>'Technical support, Microsoft 365, identity and access, and cloud infrastructure on Azure, AWS and GCP that keep your people productive.','a'=>['services.php#it-cloud-cybersecurity','IT, Cloud &amp; Cybersecurity',''],'b'=>['contact.php','Get a Quote','']],
 ['kind'=>'photo','img'=>'security','pos'=>'92% 50%','alt'=>'Security analyst monitoring systems on multiple screens','chips'=>[['shield','Threats blocked'],['lock','MFA enforced']],'eyebrow'=>'Cybersecurity','h'=>'h2','title'=>'Secure systems, devices and <em>data.</em>','lead'=>'Endpoint management with Intune, Defender for Endpoint and Zoho Endpoint Central, with MFA, monitoring and compliance built in.','a'=>['services.php#endpoint-management-security','Protect Your Business',''],'b'=>['contact.php','Talk to us','']],
 ['kind'=>'photo','img'=>'code','pos'=>'50% 40%','alt'=>'Developer coding on dual monitors and a laptop','chips'=>[['code','Web &amp; mobile apps'],['layers','Product design']],'eyebrow'=>'Software &amp; Digital Solutions','h'=>'h2','title'=>'Websites, apps and products that <em>grow</em> with you.','lead'=>'Web applications, custom business systems, product design and branding that support customer engagement and business growth.','a'=>['services.php#software-digital-solutions','Software &amp; Digital',''],'b'=>['contact.php','Start a project','']],
 ['kind'=>'photo','img'=>'shop','pos'=>'50% 35%','alt'=>'Woman shopping on an online store with a card and laptop','chips'=>[['cart','Order received'],['store','Many stores, one platform']],'eyebrow'=>'Conversa Store · E-commerce','h'=>'h2','title'=>'A multi&#8209;tenant <em>e&#8209;commerce</em> platform, and stores built for you.','lead'=>'Conversa Store powers many branded online stores on one platform. We also build the same for SMEs and start-ups, so you can sell online fast.','a'=>[$__store,'Visit Conversa Store','_blank'],'b'=>['contact.php','Build my store','']],
 ['kind'=>'scene','img'=>'ai','alt'=>'Illustration of the Conversa AI chat assistant answering a customer on WhatsApp','eyebrow'=>'Conversa AI','h'=>'h2','title'=>'Customer conversations that <em>convert.</em>','lead'=>'Our AI assistant answers customers on WhatsApp and your website, qualifies leads and hands over to your team when a person is needed.','a'=>[$__conv,'Sign up on Conversa AI','_blank'],'b'=>['services.php#conversa-ai','Learn more','']],
 ['kind'=>'photo','img'=>'learn','pos'=>'55% 40%','alt'=>'A tutor helping trainees on a laptop','chips'=>[['users','500 scholarship places'],['calendar','Training starts 10 Feb']],'eyebrow'=>'Empre Academy · Training Hub','h'=>'h2','title'=>'Build skills that <em>power</em> careers and teams.','lead'=>'Practical training in front-end, cloud, cybersecurity, DevOps, data, AI and product design, virtual or in person, with scholarships open now.','a'=>['training.php','Explore Training',''],'b'=>['scholarship-apply.php','Apply for a scholarship',''],'chips'=>[['users','500 scholarship places'],['calendar','Training starts 10 Feb']]],
];
$__n = count($__slides); ?>
<section class="hero" aria-roledescription="carousel" aria-label="Featured">
  <div class="slides">
  <?php foreach ($__slides as $__i => $sl): ?>
    <div class="slide<?= $__i === 0 ? ' is-active' : '' ?>" aria-roledescription="slide" aria-label="<?= $__i + 1 ?> of <?= $__n ?>">
      <div class="container slide-grid">
        <div class="slide-content anim">
          <span class="eyebrow"><?= $sl['eyebrow'] ?></span>
          <<?= $sl['h'] ?>><?= $sl['title'] ?></<?= $sl['h'] ?>>
          <p class="lead"><?= $sl['lead'] ?></p>
          <div class="slide-actions"><a class="btn btn-primary" href="<?= e($sl['a'][0]) ?>"<?= $sl['a'][2] ? ' target="_blank" rel="noopener"' : '' ?>><?= $sl['a'][1] ?> <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></a><a class="btn btn-outline" href="<?= e($sl['b'][0]) ?>"><?= $sl['b'][1] ?></a></div>
        </div>
        <div class="slide-art">
          <?php if ($sl['kind'] === 'photo'): ?>
            <figure class="art-photo"><img src="assets/img/photos/<?= e($sl['img']) ?>.jpg" alt="<?= e($sl['alt']) ?>" style="object-position:<?= e($sl['pos'] ?? '50% 22%') ?>" <?= $__i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>
              <?php foreach ($sl['chips'] as $__k => $c): ?><span class="art-chip ac<?= $__k + 1 ?>"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-<?= e($c[0]) ?>"/></svg><?= $c[1] ?></span><?php endforeach; ?>
            </figure>
          <?php else: ?>
            <img class="art-scene" src="assets/img/scenes/<?= e($sl['img']) ?>.svg" alt="<?= e($sl['alt']) ?>" <?= $__i === 0 ? '' : 'loading="lazy"' ?>>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="hero-ctrl"><div class="container"><div class="dots"><?php for ($__i = 1; $__i <= $__n; $__i++): ?><button aria-label="Go to slide <?= $__i ?>"></button><?php endfor; ?></div>
    <div class="arrows"><button class="prev" aria-label="Previous slide"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></button><button class="next" aria-label="Next slide"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></button></div></div></div>
</section>
<div class="strip"><div class="container"><div class="strip-grid"><?php foreach (array_slice(site_areas(), 0, 4) as $__a): ?><a class="strip-item" href="services.php#<?= e($__a['slug']) ?>"><span class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-<?= e(svc_icon($__a['icon'])) ?>"/></svg></span><div><b><?= e($__a['title']) ?></b><span><?= count($__a['services']) ?> service<?= count($__a['services']) === 1 ? "" : "s" ?></span></div></a><?php endforeach; ?></div></div></div>
<section class="section"><div class="container split">
  <?php include __DIR__ . '/inc/who-visual.php'; ?>
  <div class="reveal d1">
    <span class="eyebrow">Who We Are</span>
    <h2>An IT solutions provider and training hub, built for organisations and individuals</h2>
    <p>We are an IT solutions provider and technology training hub. We deliver scalable, secure and practical services for modern businesses, and we teach the skills that keep them running.</p>
    <p>From responsive technical support and modern workplace solutions to digital product development and hands-on training, we help clients solve technology challenges and make progress with confidence.</p>
    <ul class="checks" style="margin:26px 0 34px">
      <li><span class="tick"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-check"/></svg></span><span><b>Businesses.</b> Technology support, transformation and digital delivery.</span></li>
      <li><span class="tick"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-check"/></svg></span><span><b>Startups.</b> Digital foundations, product design and development.</span></li>
      <li><span class="tick"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-check"/></svg></span><span><b>Teams.</b> Workplace productivity, security and capability building.</span></li>
      <li><span class="tick"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-check"/></svg></span><span><b>Individuals.</b> Practical technology training and career development.</span></li>
    </ul>
    <a class="btn btn-primary" href="about.php">Learn more about us <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></a>
  </div>
</div></section><section class="section soft"><div class="container">
  <div class="sec-head center reveal"><span class="eyebrow">Our Positioning</span><h2>Technology that empowers businesses to grow.</h2>
  <p>Empre Technologies is a technology solutions company helping businesses transform their operations through IT infrastructure, cloud solutions, cybersecurity, software development, digital design and professional technology training.</p></div>
  <div class="pillars"><div class="pillar light reveal d1"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-layers"/></svg></div><h3>Enable</h3><p>Build reliable digital foundations.</p></div><div class="pillar light reveal d2"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-shield"/></svg></div><h3>Protect</h3><p>Secure systems, devices and data.</p></div><div class="pillar light reveal d3"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-users"/></svg></div><h3>Empower</h3><p>Develop products, people and capability.</p></div></div>
  <p class="lead-note reveal">We combine technical expertise, innovation and practical business understanding to help organisations operate efficiently, protect their digital assets and scale with confidence.</p>
</div></section><?php $__areas = site_areas(); ?>
<section class="section"><div class="container">
  <div class="sec-head center reveal"><span class="eyebrow">What We Do</span><h2>Everything an IT solutions provider should do</h2>
  <p>Connected service areas designed to support the full technology journey. Scope can be tailored to your project requirements, business size and operational needs.</p></div>
  <div class="cards-4"><?php foreach ($__areas as $__i => $a): ?><a class="card reveal d<?= $__i % 4 ?>" href="services.php#<?= e($a['slug']) ?>"><span class="num"><?= sprintf('%02d', $__i + 1) ?></span><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-<?= e(svc_icon($a['icon'])) ?>"/></svg></div><h3><?= e($a['title']) ?></h3><p><?= e($a['summary']) ?></p><span class="more">Explore <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></span></a><?php endforeach; ?></div>
</div></section><?php $__svcs = site_services(); ?>
<section class="section soft"><div class="container">
  <div class="sec-head center reveal"><span class="eyebrow">Our Services</span><h2>Everything from reliable IT to digital products and training</h2>
  <p>IT, cloud and cybersecurity, software and digital solutions, training and consulting, from one connected partner.</p></div>
  <div class="cards-3"><?php foreach ($__svcs as $__i => $s): ?><a class="card reveal d<?= $__i % 4 ?>" href="service.php?s=<?= e($s['slug']) ?>"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-<?= e(svc_icon($s['icon'])) ?>"/></svg></div><h3><?= e($s['title']) ?></h3><p><?= e($s['short']) ?></p><span class="more">Learn more <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></span></a><?php endforeach; ?></div>
  <div style="text-align:center;margin-top:48px"><a class="btn btn-dark" href="services.php">View all services <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></a></div>
</div></section><section class="section soft products"><div class="container">
  <div class="sec-head center reveal"><span class="eyebrow">Our Products</span><h2>Platforms we built, ready for your business</h2>
  <p>Two Empre products that put sales and customer service on autopilot, and the team to customise them for you.</p></div>
  <div class="prod-grid">
    <article class="prod reveal d1"><div class="prod-art"><img src="assets/img/scenes/store.svg" alt="Conversa Store multi-tenant e-commerce platform" loading="lazy"></div>
      <div class="prod-body"><span class="tag">E-commerce platform</span><h3>Conversa Store</h3>
        <p>A multi-tenant e-commerce platform: many independent, branded stores on one system. We also design and build the same solution for SMEs and start-ups.</p>
        <ul class="mini"><li>Multi-tenant stores</li><li>Checkout &amp; orders</li><li>Custom builds</li></ul>
        <div class="c-actions"><a class="btn btn-primary" href="<?= e($__store) ?>" target="_blank" rel="noopener">Visit conversastore.com <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></a><a class="btn btn-dark" href="contact.php">Build my store</a></div></div></article>
    <article class="prod reveal d2"><div class="prod-art"><img src="assets/img/scenes/ai.svg" alt="Conversa AI customer chat assistant" loading="lazy"></div>
      <div class="prod-body"><span class="tag">AI assistant</span><h3>Conversa AI</h3>
        <p>Answers customer questions on WhatsApp and your website, qualifies leads and hands over to your team. Live with a single line of code.</p>
        <ul class="mini"><li>WhatsApp &amp; web chat</li><li>Lead qualification</li><li>Human hand-over</li></ul>
        <div class="c-actions"><a class="btn btn-primary" href="<?= e($__conv) ?>" target="_blank" rel="noopener">Sign up on Conversa AI <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></a><a class="btn btn-dark" href="services.php#conversa-ai">Learn more</a></div></div></article>
  </div>
</div></section><section class="section"><div class="container"><div class="tease reveal">
  <div><span class="eyebrow">Empre Academy · Training Hub</span><h2>Practical learning for career-ready skills</h2>
  <p>Hands-on programmes designed to build confidence and capability, delivered virtually or in person. Corporate training and team upskilling can be scoped to your organisation's needs.</p>
  <div class="chips-lg" id="tease-courses"><a class="chip-lg" href="training.php">Front End Development</a><a class="chip-lg" href="training.php">Cloud Computing</a><a class="chip-lg" href="training.php">Cyber Security</a><a class="chip-lg" href="training.php">DevOps Engineering</a><a class="chip-lg" href="training.php">Product Design</a></div>
  <a class="btn btn-primary" href="training.php">Explore courses &amp; enrol <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></a></div>
  <div class="tease-art photo"><img src="assets/img/photos/classroom.jpg" alt="Trainees learning together at laptops in an Empre Academy class" loading="lazy"><span class="art-chip ac1"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-users"/></svg>Hands-on cohorts</span></div>
</div></div></section>
<script>fetch('api-courses').then(function(r){return r.json()}).then(function(j){if(!j.length)return;document.getElementById('tease-courses').innerHTML=j.map(function(c){var a=document.createElement('a');a.className='chip-lg';a.href='course?c='+encodeURIComponent(c.slug);a.textContent=c.title;return a.outerHTML}).join('')}).catch(function(){});</script><section class="section dark"><div class="container">
  <div class="sec-head center reveal"><span class="eyebrow">Why Empre</span><h2>A partner focused on practical outcomes</h2>
  <p>We combine technical capability with a client-first approach.</p></div>
  <div class="pillars four"><div class="pillar reveal d0"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-users"/></svg></div><h3>Client-first</h3><p>We start by understanding the business need and the people affected.</p></div><div class="pillar reveal d1"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-wrench"/></svg></div><h3>Practical expertise</h3><p>We focus on useful solutions that can be implemented and supported.</p></div><div class="pillar reveal d2"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-layers"/></svg></div><h3>Connected capabilities</h3><p>IT, security, digital delivery and training under one partner.</p></div><div class="pillar reveal d3"><div class="ico"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-refresh"/></svg></div><h3>Continuous improvement</h3><p>We value learning, documentation and sustainable outcomes.</p></div></div>
  <p class="why-tag reveal"><em>Innovation. Excellence. Integrity. Client Success.</em><br>We look forward to helping you build, secure and grow.</p>
</div></section><div class="cta-wrap"><div class="container"><div class="cta reveal">
  <div class="txt"><h2>Make technology work for your business.</h2><p>Talk to Empre Technologies about your next project, support requirement or training need.</p></div>
  <a class="btn btn-white" href="contact.php">Get in Touch <svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></a>
</div></div></div>
<?php include __DIR__ . '/inc/foot.php'; ?>
