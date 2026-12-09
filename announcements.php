<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Announcements | Empre Academy'; $desc = 'Latest announcements for Empre students and tutors.'; $active = 'training.php';
$v = cm_viewer(); if (!$v) { if (student_user()) { flash('Announcements unlock once your application fee is confirmed.', 'err'); redirect('student-dash.php'); } redirect('student-login.php'); }
$list = ann_for($v, 60); $seen = [];
foreach ($list as $a) { if (!q1("SELECT 1 FROM ann_reads WHERE ann_id=? AND who_type=? AND who_id=?", [$a['id'], $v['t'], $v['id']])) { $seen[$a['id']] = true; run("INSERT OR IGNORE INTO ann_reads(ann_id,who_type,who_id) VALUES(?,?,?)", [$a['id'], $v['t'], $v['id']]); } }
include __DIR__ . '/inc/head.php';
if ($v['t'] === 's') student_bar($v['row'], 'announcements.php');
?>
<section class="section cm-sec"><div class="container">
  <div class="cm-hero"><div><h1>📣 Announcements</h1><p>The latest news from the Empre team and your tutors.</p></div><div class="cm-hero-r"><a class="btn sm btn-outline-dark" href="community.php">💬 Open the community</a><?php if ($v['t'] === 'a'): ?> <a class="btn sm btn-outline-dark" href="admin/announcements.php">✍️ Post an announcement</a><?php endif; ?></div></div>
  <div class="an-list">
  <?php foreach ($list as $a): ?><article class="an-card<?= $a['pinned'] ? ' pin' : '' ?><?= isset($seen[$a['id']]) ? ' new' : '' ?>"><div class="an-meta"><?= isset($seen[$a['id']]) ? '<span class="an-new">NEW</span>' : '' ?><?= $a['pinned'] ? '<span>📌 Pinned</span>' : '' ?><span class="an-tag"><?= e(ann_audience_label($a)) ?></span><span><?= e(dt($a['created_at'], 'D j M Y, g:i A')) ?> · <?= e($a['aname'] ?: 'Empre Team') ?></span></div>
    <h3><?= e($a['title']) ?></h3><p><?= cm_text((string)$a['body']) ?></p></article>
  <?php endforeach; if (!$list): ?><div class="cm-empty"><div>📭</div><h3>Nothing yet</h3><p>New announcements will appear here.</p></div><?php endif; ?>
  </div>
</div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
