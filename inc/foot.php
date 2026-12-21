</main>
<footer class="footer">
  <div class="container f-top">
    <div class="f-brand">
      <a class="logo" href="index.php" aria-label="Empre Technologies — home">
        <img src="assets/img/logo-icon.png" alt="" width="54" height="50">
        <span class="logo-text"><b>Empre</b><small>TECHNOLOGIES</small></span>
      </a>
      <p><b>IT solutions provider and technology training hub.</b> We run, secure and build technology for businesses, and train the people who work with it.</p>
    </div>
    <ul class="f-contact">
      <li><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-mail"/></svg><a href="mailto:info@empretechnologies.com.ng">info@empretechnologies.com.ng</a></li>
      <li><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-phone"/></svg><a href="tel:+2348139645973">+234 813 964 5973</a></li>
      <li><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-instagram"/></svg><a href="https://www.instagram.com/empre_technologies" target="_blank" rel="noopener">@empre_technologies</a></li>
      <li><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-linkedin"/></svg><a href="https://www.linkedin.com/company/empre-technologies" target="_blank" rel="noopener">Empre Technologies</a></li>
    </ul>
  </div>
  <nav class="container f-menu" aria-label="Footer menu"><ul>
    <li><a href="index.php">Home</a></li><li><a href="about.php">About Us</a></li><li><a href="services.php">Our Services</a></li><li><a href="training.php">Training</a></li>
    <li><a href="<?= e(function_exists('conversa_url') ? conversa_url() : 'https://conversaai.com.ng/') ?>" target="_blank" rel="noopener">Conversa AI</a></li>
    <li><a href="<?= e(function_exists('conversastore_url') ? conversastore_url() : 'https://conversastore.com/') ?>" target="_blank" rel="noopener">Conversa Store</a></li>
    <li><a href="contact.php">Contact</a></li><li><a href="tutor-signup.php">Become a tutor</a></li>
  </ul></nav>
  <div class="footer-bottom"><div class="container">
    <span>&copy; <span data-year>2026</span> Empre Technologies Ltd. All rights reserved.</span>
    <span>Innovation &bull; Excellence &bull; Integrity &bull; Client Success</span>
  </div></div>
</footer>
<button class="to-top" aria-label="Back to top"><svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></button>
<script src="assets/js/main.js"></script>
<?php if (function_exists('seo_body_end')) seo_body_end(); ?>
<!-- Conversa AI chat widget: sits at the bottom-right of every public page (the back-to-top button is lifted above it in style.css) -->
<script src="https://conversaai.com.ng/widget.js" data-key="pk_c534d3ea0bb85253d069" async></script>
</body>
</html>
