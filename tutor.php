<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Tutors | Empre Technologies Academy'; $desc = 'Sign in as a tutor or apply to teach at Empre Technologies Academy.'; $active = 'training.php';
include __DIR__ . '/inc/head.php';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><span class="cur">Tutors</span></div><h1>Tutor portal</h1><p>Teach the next generation of Nigerian tech talent.</p></div></section>
<section class="section"><div class="container"><div class="sd-grid" style="max-width:820px;margin:0 auto">
  <div class="sd-card" style="text-align:center"><div style="font-size:40px">🔑</div><h2>Approved tutor</h2><p class="muted">Sign in to see your students, assignments and class schedule.</p><a class="btn btn-primary" href="admin/login.php">Tutor sign in</a></div>
  <div class="sd-card" style="text-align:center"><div style="font-size:40px">🎓</div><h2>Become a tutor</h2><p class="muted">Sign up, choose the courses you want to teach, and we will approve your account.</p><a class="btn btn-outline-dark" href="tutor-signup.php">Apply to teach</a></div>
</div><p class="muted" style="text-align:center;margin-top:18px">Not a tutor? <a href="signin.php">Choose your path</a></p></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
