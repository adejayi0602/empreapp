<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Sign in or sign up | Empre Technologies'; $desc = 'Choose your path: student, partner, tutor or staff.'; $active = 'training.php';
$paths = [
  ['🎓', 'Student / scholar', 'Learn at Empre Technologies Academy. Sign in to your dashboard, or apply for the scholarship.', ['Sign in', 'student-login.php', true], ['Apply for the scholarship', 'scholarship-apply.php', false]],
  ['🤝', 'Partner', 'Fund, refer or equip scholars through your own Fellowship, and follow its impact.', ['Sign in', 'partner.php', true], ['Become a partner', 'partner.php?mode=signup', false]],
  ['👩‍🏫', 'Tutor', 'Teach a course at the Academy. Approved tutors sign in to the teaching dashboard.', ['Sign in', 'tutor.php', true], ['Apply to teach', 'tutor-signup.php', false]],
  ['🛠', 'Empre staff', 'Team members: sign in to your Empre dashboard, or join the team.', ['Staff sign in', 'staffs.php', true], ['Join as staff', 'staff-signup.php', false]],
];
include __DIR__ . '/inc/head.php';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><span class="cur">Sign in</span></div><h1>Choose your path</h1><p>Pick the option that describes you, then sign in or sign up.</p></div></section>
<section class="section"><div class="container"><div class="sd-grid">
<?php foreach ($paths as $row): [$ico, $h, $t, $a, $b] = array_pad($row, 5, null); ?><div class="sd-card" style="display:flex;flex-direction:column;gap:10px;text-align:center"><div style="font-size:40px"><?= $ico ?></div><h2 style="margin:0"><?= e($h) ?></h2><p class="muted" style="margin:0;flex:1"><?= e($t) ?></p>
  <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap"><a class="btn btn-primary" href="<?= e($a[1]) ?>"><?= e($a[0]) ?></a><?php if (!empty($b)): ?><a class="btn btn-outline-dark" href="<?= e($b[1]) ?>"><?= e($b[0]) ?></a><?php endif; ?></div></div><?php endforeach; ?>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
