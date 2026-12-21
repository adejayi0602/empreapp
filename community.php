<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Empre Acad Community | Empre Technologies'; $desc = 'The Empre Academy community for students and tutors.'; $active = 'training.php';
$v = cm_viewer();
if (!$v) { if (student_user()) { flash('The community unlocks once your application fee is confirmed.', 'err'); redirect('student-dash.php'); } redirect('student-login.php'); }
community_sync_courses();
$chs = cm_channels($v); if (!$chs) { http_response_code(403); exit('No channels available.'); }
$ch = null; $want = (int)($_REQUEST['ch'] ?? 0);
foreach ($chs as $c) if ((int)$c['id'] === $want) $ch = $c;
if (!$ch) foreach ($chs as $c) if ($c['kind'] === 'general') { $ch = $c; break; }
$ch = $ch ?: $chs[0];
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
$fail = function (string $m) use ($ajax, $ch) { if ($ajax) { http_response_code(422); exit($m); } flash($m, 'err'); redirect('community.php?ch=' . $ch['id']); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $fail('That image is too large (maximum ' . upload_limit_label() . ').');
    csrf_check(); $do = post('do', 10); $pid = (int)post('p');
    $post = $pid ? q1("SELECT p.*, c.id cid FROM posts p JOIN channels c ON c.id=p.channel_id WHERE p.id=?", [$pid]) : null;
    if ($post) { $pc = q1("SELECT * FROM channels WHERE id=?", [$post['channel_id']]); if (!$pc || !cm_can_see($v, $pc)) $post = null; else $ch = $pc; }
    $canMod = fn($c) => $v['mod'] || ($v['t'] === 'a' && $c['kind'] === 'course' && in_array((int)$c['course_id'], $v['courses'], true));
    if ($do === 'post' || $do === 'reply') {
        $target = $do === 'reply' ? ($post ?: $fail('That message no longer exists.')) : null;
        if ($do === 'post') { $tc = q1("SELECT * FROM channels WHERE id=?", [(int)post('ch')]); if ($tc && cm_can_see($v, $tc)) $ch = $tc; }
        if (!cm_can_post($v, $ch)) $fail($v['muted'] ? 'You have been muted by a moderator, so you cannot post right now.' : 'You cannot post in this channel.');
        if ($do === 'reply' && ($target['parent_id'] || $ch['kind'] === 'announce')) $fail('You cannot reply here.');
        $body = trim(post('body', 2000)); [$img, $imgName, $ierr] = store_upload($_FILES['image'] ?? null, CM_IMG);
        if ($ierr && $ierr !== 'nofile') $fail($ierr);
        if ($body === '' && !$img) $fail('Write something first 🙂');
        if (throttled('cm:' . $v['t'] . $v['id'], 20, 300)) { delete_upload($img); $fail('Easy there! You are posting very fast. Wait a minute and try again.'); }
        throttle_hit('cm:' . $v['t'] . $v['id']);
        run("INSERT INTO posts(channel_id,parent_id,who_type,who_id,body,image,image_name,created_at) VALUES(?,?,?,?,?,?,?,?)", [$ch['id'], $target['id'] ?? null, $v['t'], $v['id'], $body, $img, $imgName, now()]);
        $npid = (int)db()->lastInsertId(); if ($v['t'] === 's') badge_check_student((int)$v['id']);
        if ($ajax) { http_response_code(204); exit; } redirect('community.php?ch=' . $ch['id'] . '#p' . ($target['id'] ?? $npid));
    }
    if (!$post) $fail('That message no longer exists.');
    switch ($do) {
        case 'react':
            $em = post('emoji', 12); if (!in_array($em, CM_EMOJIS, true)) $fail('Unknown reaction.');
            if (q1("SELECT 1 FROM reactions WHERE post_id=? AND who_type=? AND who_id=? AND emoji=?", [$pid, $v['t'], $v['id'], $em])) run("DELETE FROM reactions WHERE post_id=? AND who_type=? AND who_id=? AND emoji=?", [$pid, $v['t'], $v['id'], $em]);
            else { run("INSERT INTO reactions(post_id,who_type,who_id,emoji,created_at) VALUES(?,?,?,?,?)", [$pid, $v['t'], $v['id'], $em, now()]); if ($v['t'] === 's') badge_check_student((int)$v['id']); } break;
        case 'delete':
            if (!(($post['who_type'] === $v['t'] && (int)$post['who_id'] === $v['id']) || $canMod($ch))) $fail('You cannot delete this message.');
            delete_upload($post['image']); run("UPDATE posts SET deleted=1, body='', image=NULL, pinned=0 WHERE id=?", [$pid]); break;
        case 'pin': if (!$canMod($ch)) $fail('Only moderators and tutors can pin.'); run("UPDATE posts SET pinned=1-pinned WHERE id=?", [$pid]); break;
        case 'report': run("INSERT OR IGNORE INTO post_reports(post_id,who_type,who_id,created_at) VALUES(?,?,?,?)", [$pid, $v['t'], $v['id'], now()]); flash('Thanks, a moderator will take a look. 🚩'); break;
        case 'mute': if (!$v['mod'] || $post['who_type'] !== 's') $fail('Not allowed.'); run("UPDATE students SET community_muted=1-community_muted WHERE id=?", [$post['who_id']]); break;
    }
    if ($ajax) { http_response_code(204); exit; } redirect('community.php?ch=' . $ch['id'] . '#p' . $pid);
}

function cm_feed(array $v, array $ch, int $before = 0): array {
    $w = $before ? "AND id<$before AND pinned=0" : '';
    $rows = q("SELECT * FROM posts WHERE channel_id=? AND parent_id IS NULL $w ORDER BY pinned DESC, id DESC LIMIT 31", [$ch['id']]);
    $more = count($rows) > 30; $rows = array_slice($rows, 0, 30);
    $rep = []; if ($rows) foreach (q("SELECT * FROM posts WHERE parent_id IN (" . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ") ORDER BY id") as $r) $rep[$r['parent_id']][] = $r;
    $o = '';
    foreach ($rows as $p) {
        $o .= '<div class="cm-thread">' . cm_post_html($p, $v, $ch);
        foreach ($rep[$p['id']] ?? [] as $r) $o .= cm_post_html($r, $v, $ch, true);
        if ($ch['kind'] !== 'announce' && cm_can_post($v, $ch))
            $o .= '<form class="cm-replyform" id="rf' . (int)$p['id'] . '" method="post" enctype="multipart/form-data" hidden><input type="hidden" name="_csrf" value="' . e($_SESSION['csrf'] ?? '') . '"><input type="hidden" name="do" value="reply"><input type="hidden" name="p" value="' . (int)$p['id'] . '"><input type="hidden" name="ch" value="' . (int)$ch['id'] . '"><textarea name="body" rows="2" maxlength="2000" placeholder="Write a reply…"></textarea><button class="btn sm">Reply ↩️</button></form>';
        $o .= '</div>';
    }
    if (!$rows) $o = '<div class="cm-empty"><div>' . e($ch['emoji']) . '</div><h3>' . ($ch['kind'] === 'announce' ? 'No announcements yet' : 'Be the first to say hi 👋') . '</h3><p>' . ($ch['kind'] === 'announce' ? 'News from the Empre team will show up here.' : 'Start the conversation in ' . e($ch['name']) . '.') . '</p></div>';
    if ($more) $o .= '<button type="button" class="cm-more" data-before="' . (int)end($rows)['id'] . '">Load older messages ⬇️</button>';
    return [$o, $rows];
}
if (isset($_GET['frag'])) { header('Cache-Control: no-store'); [$h] = cm_feed($v, $ch, (int)($_GET['before'] ?? 0)); if (!isset($_GET['before'])) cm_mark_read($v, (int)$ch['id']); echo $h; exit; }
cm_mark_read($v, (int)$ch['id']);
$unread = cm_unread($v); [$feed] = cm_feed($v, $ch);
$groups = ['📣 Official' => ['announce', 'general'], '🎉 Hang out' => ['fun'], '📚 Course rooms' => ['course'], '✨ More channels' => ['custom']];
$canPost = cm_can_post($v, $ch); $annN = ann_unread($v);
include __DIR__ . '/inc/head.php';
if ($v['t'] === 's') student_bar($v['row'], 'community.php');
?>
<section class="section cm-sec"><div class="container">
  <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?><div class="alert <?= $t === 'ok' ? 'ok' : 'fail' ?>"><?= e($m) ?></div><?php endforeach; unset($_SESSION['flash']); ?>
  <div class="cm-hero"><div><h1>💬 Empre Acad Community</h1><p>Learn together. Ask, share, celebrate. Be kind and keep it respectful. 💛</p></div>
    <div class="cm-hero-r"><a class="btn sm btn-outline-dark" href="announcements.php">📣 Announcements<?= $annN ? ' <span class="cm-dot">' . $annN . '</span>' : '' ?></a><?php if ($v['t'] === 'a'): ?> <a class="btn sm btn-outline-dark" href="admin/teach.php">← Back to admin</a><?php endif; ?></div></div>
  <button class="cm-drawer-btn" type="button" id="cmDrawer">☰ Channels</button>
  <div class="cm-shell">
    <aside class="cm-side" id="cmSide"><?php foreach ($groups as $g => $kinds): $list = array_filter($chs, fn($c) => in_array($c['kind'], $kinds, true)); if (!$list) continue; ?>
      <h4><?= e($g) ?></h4><?php foreach ($list as $c): ?><a class="cm-ch<?= (int)$c['id'] === (int)$ch['id'] ? ' on' : '' ?><?= $c['archived'] ? ' arch' : '' ?>" href="community.php?ch=<?= (int)$c['id'] ?>"><span class="cm-ce"><?= e($c['emoji']) ?></span><span class="cm-cn"><?= e($c['name']) ?></span><?= !empty($unread[$c['id']]) && (int)$c['id'] !== (int)$ch['id'] ? '<span class="cm-dot">' . min(99, $unread[$c['id']]) . '</span>' : '' ?></a><?php endforeach; ?>
    <?php endforeach; if ($v['mod']): ?><a class="cm-manage" href="admin/community.php">⚙️ Manage channels</a><?php endif; ?></aside>
    <main class="cm-main-col">
      <div class="cm-chhead"><span class="cm-chemo"><?= e($ch['emoji']) ?></span><div><h2><?= e($ch['name']) ?></h2><p><?= e($ch['description']) ?></p></div></div>
      <?php if ($canPost): ?>
      <form class="cm-compose" method="post" enctype="multipart/form-data" action="community.php?ch=<?= (int)$ch['id'] ?>"><?= csrf_field() ?><input type="hidden" name="do" value="post"><input type="hidden" name="ch" value="<?= (int)$ch['id'] ?>">
        <?= cm_avatar($v['t'], $v['id'], 44) ?><div class="cm-cbox"><textarea name="body" rows="3" maxlength="2000" placeholder="<?= $ch['kind'] === 'fun' ? 'Share something fun… 😄' : 'Share an update, ask a question… ✍️' ?>"></textarea>
          <div class="cm-ctools"><span class="cm-emo"><?php foreach (['😀', '😂', '🎉', '🔥', '👏', '❤️', '🙌', '🤔', '💡', '🚀'] as $em): ?><button type="button" data-emo="<?= e($em) ?>"><?= e($em) ?></button><?php endforeach; ?></span>
          <label class="cm-file">📷 <span>Add image</span><input type="file" name="image" accept=".png,.jpg,.jpeg" hidden></label><button class="btn sm">Post 🚀</button></div></div></form>
      <?php elseif ($v['muted']): ?><div class="cm-note">🔇 A moderator has paused your posting. You can still read and react.</div>
      <?php elseif ($ch['kind'] === 'announce' || $ch['staff_only']): ?><div class="cm-note">📣 Only the Empre team posts here. You can react with an emoji 👇</div><?php endif; ?>
      <div class="cm-feed" id="cmFeed" data-ch="<?= (int)$ch['id'] ?>"><?= $feed ?></div>
    </main>
  </div>
</div></section>
<script src="assets/js/community.js?v=1" defer></script>
<?php include __DIR__ . '/inc/foot.php'; ?>
