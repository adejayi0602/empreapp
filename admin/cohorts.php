<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); if (!can('assess.manage') && !is_super()) deny();
$me = admin_user(); $dre = '/^\d{4}-\d{2}-\d{2}$/';
$cid = (int)($_GET['id'] ?? 0); $co = $cid ? q1("SELECT * FROM cohorts WHERE id=?", [$cid]) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20); $back = 'cohorts.php';
    if ($act === 'save') {
        $id = (int)post('id'); $name = line(post('name', 80)); $s = post('start_date', 10); $e = post('end_date', 10); $f = post('finish_date', 10);
        if ($name === '') flash('Give the cohort a name.', 'err');
        elseif (($s !== '' && !preg_match($dre, $s)) || ($e !== '' && !preg_match($dre, $e)) || ($f !== '' && !preg_match($dre, $f))) flash('Enter valid dates.', 'err');
        elseif ($s !== '' && $e !== '' && $e < $s) flash('The entry window cannot end before it starts.', 'err');
        elseif ($f !== '' && $e !== '' && $f < $e) flash('The cohort cannot finish before its entry window closes.', 'err');
        elseif (q1("SELECT 1 FROM cohorts WHERE lower(name)=lower(?) AND id<>?", [$name, $id])) flash('A cohort with that name already exists.', 'err');
        else {
            if ($s !== '' && $e !== '') { $ov = q1("SELECT name FROM cohorts WHERE id<>? AND start_date<>'' AND end_date<>'' AND start_date<=? AND end_date>=?", [$id, $e, $s]); if ($ov) flash('Heads up: this window overlaps "' . $ov['name'] . '". New applicants go to the cohort that started later.', 'err'); }
            if ($id) { $old = q1("SELECT name FROM cohorts WHERE id=?", [$id]); run("UPDATE cohorts SET name=?,start_date=?,end_date=?,finish_date=? WHERE id=?", [$name, $s ?: null, $e ?: null, $f ?: null, $id]);
                if ($old && $old['name'] !== $name) { foreach (['enrollments', 'badges', 'prizes'] as $t) run("UPDATE $t SET cohort=? WHERE cohort=?", [$name, $old['name']]); run("UPDATE cohort_results SET cohort=? WHERE cohort=?", [$name, $old['name']]); }
                flash('Cohort saved.'); $back = 'cohorts.php?id=' . $id; }
            else { $nid = run("INSERT INTO cohorts(name,start_date,end_date,finish_date,created_at) VALUES(?,?,?,?,?)", [$name, $s ?: null, $e ?: null, $f ?: null, now()]); flash('Cohort created.'); $back = 'cohorts.php?id=' . $nid; }
        }
    } elseif ($act === 'auto') {
        $n = cohort_auto_assign(post('all') === '1'); flash($n ? "$n enrolment" . ($n === 1 ? '' : 's') . ' placed into cohorts by date of application.' : 'Everyone is already in the right cohort.');
    } elseif ($co && $act === 'add') {
        $ids = array_map('intval', (array)($_POST['sid'] ?? [])); $n = 0;
        foreach (preg_split('/[\s,;]+/', trim(post('emails', 4000))) as $em) { if ($em === '') continue; $r = q1("SELECT id FROM students WHERE lower(email)=lower(?)", [$em]); if ($r) $ids[] = (int)$r['id']; }
        foreach (array_unique($ids) as $sid) if ((int)qv("SELECT COUNT(*) FROM enrollments WHERE student_id=?", [$sid])) { cohort_set_student($sid, $co['name']); log_act('student', $sid, 'Added to ' . $co['name'] . ' by ' . $me['name']); $n++; }
        flash($n ? "$n student" . ($n === 1 ? '' : 's') . ' added to ' . $co['name'] . '.' : 'Nobody was added. Choose students who have an enrolment, or paste their registered emails.', $n ? 'ok' : 'err'); $back = 'cohorts.php?id=' . $co['id'];
    } elseif ($co && $act === 'remove') {
        $n = 0; foreach (array_map('intval', (array)($_POST['sid'] ?? [])) as $sid) { run("UPDATE enrollments SET cohort='' WHERE student_id=? AND cohort=?", [$sid, $co['name']]); $n++; }
        flash("$n removed from this cohort. Use \"Add\" to place them in another one."); $back = 'cohorts.php?id=' . $co['id'];
    } elseif ($co && $act === 'delete') {
        if ((int)qv("SELECT COUNT(*) FROM enrollments WHERE cohort=?", [$co['name']])) flash('Move or remove the members first.', 'err'); else { run("DELETE FROM cohorts WHERE id=?", [$co['id']]); flash('Cohort deleted.'); }
    }
    redirect($back);
}
$list = cohort_list(); $today = date('Y-m-d');
admin_head($co ? 'Cohort: ' . $co['name'] : 'Cohorts', 'cohorts');
$form = function (?array $c) { $c = $c ?: ['id' => 0, 'name' => '', 'start_date' => '', 'end_date' => '', 'finish_date' => '']; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><h3><?= $c['id'] ? 'Edit cohort' : 'New cohort' ?></h3>
<div class="row"><div class="f"><label>Cohort name</label><input name="name" required maxlength="80" value="<?= e($c['name']) ?>" placeholder="e.g. Cohort 1, 2027"></div>
<div class="f"><label>Entries open from</label><input type="date" name="start_date" value="<?= e((string)$c['start_date']) ?>"></div><div class="f"><label>Late entries until</label><input type="date" name="end_date" value="<?= e((string)$c['end_date']) ?>"></div>
<div class="f"><label>Cohort finishes (optional)</label><input type="date" name="finish_date" value="<?= e((string)$c['finish_date']) ?>"><small class="muted">When this date passes, the overall winner and runner-up are declared automatically.</small></div></div>
<button class="btn"><?= $c['id'] ? 'Save cohort' : 'Create cohort' ?></button></form><?php };
if ($co): $members = cohort_members($co['name']); $inIds = array_column($members, 'id');
    $others = q("SELECT s.id, s.name, s.email, (SELECT GROUP_CONCAT(DISTINCT e.cohort) FROM enrollments e WHERE e.student_id=s.id AND e.cohort<>'') cur FROM students s WHERE EXISTS(SELECT 1 FROM enrollments e WHERE e.student_id=s.id) ORDER BY s.name");
    $others = array_values(array_filter($others, fn($r) => !in_array($r['id'], $inIds)));
?>
<p><a href="cohorts.php" class="muted">← All cohorts</a></p><?php $form($co); ?>
<div class="card"><h3>Members (<?= count($members) ?>)</h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><div class="tw"><table><thead><tr><th></th><th>Student</th><th>ID</th><th>Course</th><th>Applied</th></tr></thead><tbody>
<?php foreach ($members as $m): ?><tr><td><input type="checkbox" name="sid[]" value="<?= (int)$m['id'] ?>"></td><td><a href="student.php?id=<?= (int)$m['id'] ?>"><b><?= e($m['name']) ?></b></a><br><span class="muted small"><?= e($m['email']) ?></span></td><td><?= e($m['student_code']) ?></td><td><?= e($m['courses']) ?></td><td><?= e(dt($m['applied'], 'd M Y')) ?></td></tr><?php endforeach; if (!$members) echo '<tr><td colspan="5" class="muted">No members yet.</td></tr>'; ?></tbody></table></div>
<?php if ($members): ?><button class="btn ghost sm" style="margin-top:10px" data-confirm="Remove the selected students from this cohort?">Remove selected</button><?php endif; ?></form></div>
<div class="card"><h3>Add students</h3><p class="muted small">Tick students below, or paste email addresses (one per line or separated by commas). Moving a student here takes them out of their previous cohort.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add">
<div class="row"><div class="f"><label>Filter the list</label><input type="search" id="flt" placeholder="Type a name or email" oninput="var v=this.value.toLowerCase();document.querySelectorAll('#cand label').forEach(function(l){l.style.display=l.textContent.toLowerCase().indexOf(v)<0?'none':''})"></div>
<div class="f"><label>Select all shown</label><button type="button" class="btn ghost sm" onclick="document.querySelectorAll('#cand label').forEach(function(l){if(l.style.display!=='none')l.querySelector('input').checked=true})">Tick all shown</button></div></div>
<div id="cand" style="max-height:260px;overflow:auto;border:1px solid #eee;border-radius:10px;padding:8px;margin-bottom:12px"><?php foreach ($others as $o): ?><label style="display:block;padding:3px 0"><input type="checkbox" name="sid[]" value="<?= (int)$o['id'] ?>"> <b><?= e($o['name']) ?></b> <span class="muted small"><?= e($o['email']) ?><?= $o['cur'] ? ' · now in ' . e($o['cur']) : '' ?></span></label><?php endforeach; if (!$others) echo '<span class="muted">Everyone with an enrolment is already in this cohort.</span>'; ?></div>
<div class="f"><label>Or paste emails (bulk)</label><textarea name="emails" style="min-height:70px" placeholder="ada@example.com, ben@example.com"></textarea></div><button class="btn">Add to <?= e($co['name']) ?></button></form></div>
<div class="card"><form method="post" data-confirm="Delete this cohort?"><?= csrf_field() ?><button class="btn danger" name="action" value="delete">Delete cohort</button> <span class="muted small">Only possible when it has no members.</span></form></div>
<?php else: $form(null); ?>
<div class="card"><h3>Cohorts</h3><p class="muted">A student whose application date falls between a cohort's start and late-entry date joins that cohort automatically. You can also add students to a cohort yourself, one by one or in bulk.</p>
<div class="tw"><table><thead><tr><th>Cohort</th><th>Entries open</th><th>Late entries until</th><th>Finishes</th><th class="num">Members</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($list as $c): $open = $c['start_date'] && $c['end_date'] && $today >= $c['start_date'] && $today <= $c['end_date']; $res = q1("SELECT 1 FROM cohort_results WHERE cohort=?", [$c['name']]); ?>
<tr><td><b><?= e($c['name']) ?></b></td><td><?= $c['start_date'] ? e(dt($c['start_date'], 'd M Y')) : '—' ?></td><td><?= $c['end_date'] ? e(dt($c['end_date'], 'd M Y')) : '—' ?></td><td><?= $c['finish_date'] ? e(dt($c['finish_date'], 'd M Y')) : '—' ?></td><td class="num"><?= (int)$c['members'] ?></td>
<td><?= $res ? badge('Winners declared') : ($open ? badge('Taking entries') : ($c['start_date'] && $today < $c['start_date'] ? badge('Upcoming') : badge('Entries closed'))) ?></td><td><a class="btn sm ghost" href="cohorts.php?id=<?= (int)$c['id'] ?>">Open</a></td></tr><?php endforeach; if (!$list) echo '<tr><td colspan="7" class="muted">No cohorts yet. Create the first one above.</td></tr>'; ?></tbody></table></div></div>
<div class="card"><h3>Place everyone by date</h3><p class="muted small">Puts each enrolment into the cohort whose entry window contains its application date. By default, people already in one of the listed cohorts are left alone.</p>
<form method="post" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="auto"><label><input type="checkbox" name="all" value="1"> Re-place everyone, even those already in a cohort</label><button class="btn">Run now</button></form></div>
<?php endif; admin_foot();
