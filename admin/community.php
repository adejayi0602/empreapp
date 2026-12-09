<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
if (!in_array(admin_user()['role'], ['super_admin', 'moderator'], true)) deny();
$super = is_super(); community_sync_courses();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 14); $id = (int)post('id');
    $ch = $id ? q1("SELECT * FROM channels WHERE id=?", [$id]) : null;
    if ($a === 'add' || ($a === 'save' && $ch)) {
        $n = line(post('name', 40)); $em = trim(post('emoji', 8)) ?: '💬'; $d = line(post('description', 160)); $so = post('staff_only', 1) === '1' ? 1 : 0; $sort = (int)post('sort', 4);
        if (mb_strlen($n) < 2) flash('Give the channel a name.', 'err');
        elseif ($a === 'add') { $slug = slugify($n) ?: 'channel'; $s = $slug; $i = 2; while (q1("SELECT 1 FROM channels WHERE slug=?", [$s])) $s = $slug . '-' . $i++; run("INSERT INTO channels(slug,name,emoji,description,kind,staff_only,sort,created_at) VALUES(?,?,?,?,'custom',?,?,?)", [$s, $n, $em, $d, $so, $sort ?: 100, now()]); flash("Channel “$n” created. 🎉"); }
        else { run("UPDATE channels SET name=?,emoji=?,description=?,staff_only=?,sort=? WHERE id=?", [$ch['kind'] === 'course' ? $ch['name'] : $n, $em, $d, $ch['kind'] === 'announce' ? 0 : $so, $sort, $id]); flash('Channel updated.'); }
    } elseif ($a === 'archive' && $ch && !in_array($ch['kind'], ['announce', 'general'], true)) { run("UPDATE channels SET archived=1-archived WHERE id=?", [$id]); flash($ch['archived'] ? 'Channel restored.' : 'Channel archived. Only moderators can see it now.'); }
    elseif ($a === 'delete' && $ch && $super && $ch['kind'] === 'custom') { foreach (q("SELECT image FROM posts WHERE channel_id=? AND image IS NOT NULL", [$id]) as $p) delete_upload($p['image']); run("DELETE FROM posts WHERE channel_id=?", [$id]); run("DELETE FROM channels WHERE id=?", [$id]); flash('Channel deleted.'); }
    elseif ($a === 'dismiss') { run("DELETE FROM post_reports WHERE post_id=?", [(int)post('p')]); flash('Report dismissed.'); }
    elseif ($a === 'rmpost') { $p = q1("SELECT * FROM posts WHERE id=?", [(int)post('p')]); if ($p) { delete_upload($p['image']); run("UPDATE posts SET deleted=1, body='', image=NULL, pinned=0 WHERE id=?", [$p['id']]); run("DELETE FROM post_reports WHERE post_id=?", [$p['id']]); flash('Message removed.'); } }
    elseif ($a === 'unmute') { run("UPDATE students SET community_muted=0 WHERE id=?", [$id]); flash('Student can post again.'); }
    redirect('community.php');
}
$chs = q("SELECT c.*, (SELECT COUNT(*) FROM posts p WHERE p.channel_id=c.id AND p.deleted=0) n FROM channels c ORDER BY c.sort, c.name");
$reports = q("SELECT p.*, c.name cname, c.emoji cemoji, (SELECT COUNT(*) FROM post_reports r WHERE r.post_id=p.id) rc FROM posts p JOIN channels c ON c.id=p.channel_id WHERE p.deleted=0 AND EXISTS(SELECT 1 FROM post_reports r WHERE r.post_id=p.id) ORDER BY rc DESC, p.id DESC LIMIT 30");
$muted = q("SELECT id,name,student_code FROM students WHERE community_muted=1 ORDER BY name");
admin_head('Community & channels', 'cmmanage'); ?>
<div class="card"><h3>💬 Empre Acad Community</h3><p class="muted">Announcements, General and Fun Zone are built in, and every course gets its own room automatically. Add more channels below. <a href="../community.php" target="_blank">Open the community ↗</a></p></div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="add"><h3>➕ Add a channel</h3>
  <div class="row3 row"><div class="f"><label>Emoji</label><input name="emoji" maxlength="8" placeholder="💡" style="max-width:90px"></div><div class="f"><label>Name</label><input name="name" maxlength="40" required placeholder="e.g. Career & Jobs"></div><div class="f"><label>Order</label><input name="sort" type="number" value="100"></div></div>
  <div class="f"><label>Description</label><input name="description" maxlength="160" placeholder="What is this channel for?"></div>
  <label style="display:flex;gap:8px;align-items:center;font-weight:600;margin-bottom:12px"><input type="checkbox" name="staff_only" value="1" style="width:auto"> Only staff can post (students can read and react)</label><button class="btn">Create channel</button></form>
<div class="card"><h3>All channels</h3><div class="tw"><table><thead><tr><th>Channel</th><th>Type</th><th>Posts</th><th>Edit</th><th></th></tr></thead><tbody>
<?php foreach ($chs as $c): ?><tr><td><span style="font-size:20px"><?= e($c['emoji']) ?></span> <b><?= e($c['name']) ?></b><?= $c['archived'] ? ' <span class="muted">(archived)</span>' : '' ?><br><span class="muted small"><?= e($c['description']) ?></span></td><td class="small"><?= e(['announce' => 'Announcements', 'general' => 'General', 'fun' => 'Fun', 'course' => 'Course room', 'custom' => 'Custom'][$c['kind']]) ?><?= $c['staff_only'] ? '<br>staff-only posting' : '' ?></td><td><?= (int)$c['n'] ?></td>
<td><form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input name="emoji" value="<?= e($c['emoji']) ?>" style="width:60px" maxlength="8"><input name="name" value="<?= e($c['name']) ?>" <?= $c['kind'] === 'course' ? 'readonly title="Named after the course"' : '' ?> style="width:150px"><input type="hidden" name="description" value="<?= e($c['description']) ?>"><input name="sort" type="number" value="<?= (int)$c['sort'] ?>" style="width:70px" title="Order"><?php if ($c['kind'] !== 'announce'): ?><label class="small"><input type="checkbox" name="staff_only" value="1" style="width:auto" <?= $c['staff_only'] ? 'checked' : '' ?>> staff only</label><?php endif; ?><button class="btn sm ghost">Save</button></form></td>
<td class="num"><div class="actions"><?php if (!in_array($c['kind'], ['announce', 'general'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="archive"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn sm ghost"><?= $c['archived'] ? 'Restore' : 'Archive' ?></button></form><?php endif; ?><?php if ($super && $c['kind'] === 'custom'): ?><form method="post" data-confirm="Delete this channel and all its messages?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn sm danger">Delete</button></form><?php endif; ?></div></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<div class="grid g2"><div class="card" style="margin:0"><h3>🚩 Reported messages</h3>
<?php foreach ($reports as $p): ?><div class="mini-row stack"><div><b><?= e(cm_label($p['who_type'], (int)$p['who_id'])[0]) ?></b> in <?= e($p['cemoji'] . ' ' . $p['cname']) ?> · <?= (int)$p['rc'] ?> report(s)<br><span class="muted"><?= e(mb_strimwidth((string)$p['body'], 0, 200, '…')) ?></span></div>
<div class="actions"><a class="btn sm ghost" target="_blank" href="../community.php?ch=<?= (int)$p['channel_id'] ?>#p<?= (int)$p['id'] ?>">View</a><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dismiss"><input type="hidden" name="p" value="<?= (int)$p['id'] ?>"><button class="btn sm ghost">Dismiss</button></form><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="rmpost"><input type="hidden" name="p" value="<?= (int)$p['id'] ?>"><button class="btn sm danger">Remove</button></form></div></div>
<?php endforeach; if (!$reports) echo '<p class="muted">All clear. No reports. 🎉</p>'; ?></div>
<div class="card" style="margin:0"><h3>🔇 Muted students</h3>
<?php foreach ($muted as $m): ?><div class="mini-row"><span><b><?= e($m['name']) ?></b> <span class="muted small"><?= e($m['student_code']) ?></span></span><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unmute"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn sm ghost">Unmute</button></form></div>
<?php endforeach; if (!$muted) echo '<p class="muted">Nobody is muted. Moderators can mute from any message in the community.</p>'; ?></div></div>
<?php admin_foot();
