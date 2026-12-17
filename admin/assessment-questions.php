<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$courses = q("SELECT id,title FROM courses ORDER BY sort,title");
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 12); $qid = (int)post('id', 10);
    if ($act === 'save') {
        $sec = post('section', 20); $d = [post('question', 400), post('a', 200), post('b', 200), post('c', 200), post('d', 200)]; $cor = post('correct', 1); $cid = (int)post('course_id', 10) ?: null;
        if (!isset(SCH_SECTIONS[$sec]) || in_array('', $d, true) || !in_array($cor, ['A', 'B', 'C', 'D'], true)) flash('Fill in the question, all four options and the correct answer.', 'fail');
        elseif ($qid) { run("UPDATE sch_questions SET course_id=?,section=?,question=?,a=?,b=?,c=?,d=?,correct=? WHERE id=?", [$cid, $sec, $d[0], $d[1], $d[2], $d[3], $d[4], $cor, $qid]); flash('Question updated.'); }
        else { run("INSERT INTO sch_questions(course_id,section,question,a,b,c,d,correct,active,sort) VALUES(?,?,?,?,?,?,?,?,1,?)", [$cid, $sec, $d[0], $d[1], $d[2], $d[3], $d[4], $cor, time()]); flash('Question added.'); }
    } elseif ($act === 'toggle') run("UPDATE sch_questions SET active=1-active WHERE id=?", [$qid]);
    elseif ($act === 'delete' && is_super()) { run("DELETE FROM sch_questions WHERE id=?", [$qid]); flash('Question deleted.'); }
    redirect('assessment-questions.php?' . http_build_query(array_filter(['s' => post('fs', 20), 'c' => post('fcid', 10)])));
}
$fs = (string)($_GET['s'] ?? ''); $fcid = (int)($_GET['c'] ?? 0); $edit = ($_GET['edit'] ?? '') !== '' ? q1("SELECT * FROM sch_questions WHERE id=?", [(int)$_GET['edit']]) : null;
$w = []; $p = []; if (isset(SCH_SECTIONS[$fs])) { $w[] = 'section=?'; $p[] = $fs; } if ($fcid) { $w[] = 'course_id=?'; $p[] = $fcid; }
$rows = q("SELECT * FROM sch_questions" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY section, sort, id", $p);
$cnt = array_column(q("SELECT section, COUNT(*) n FROM sch_questions WHERE active=1 GROUP BY section"), 'n', 'section'); $need = (int)sch('per_section');
admin_head('Question bank', 'qbank'); $f = $edit ?: ['id' => 0, 'course_id' => null, 'section' => $fs ?: 'verbal', 'question' => '', 'a' => '', 'b' => '', 'c' => '', 'd' => '', 'correct' => 'A']; ?>
<p class="muted">Each applicant gets <b><?= $need ?></b> random questions from every section, <b><?= $need * count(SCH_SECTIONS) ?></b> in total. Keep at least <?= $need ?> active in each section, and more for variety. A question tied to a course is only used for applicants of that course.</p>
<div class="tabs"><a href="assessment-questions.php" class="<?= $fs === '' ? 'on' : '' ?>">All<i><?= array_sum($cnt) ?></i></a><?php foreach (SCH_SECTIONS as $k => $l): ?><a href="?s=<?= $k ?>" class="<?= $fs === $k ? 'on' : '' ?>"><?= e($l) ?><i style="<?= ($cnt[$k] ?? 0) < $need ? 'background:#b3261e;color:#fff' : '' ?>"><?= (int)($cnt[$k] ?? 0) ?></i></a><?php endforeach; ?></div>
<div class="card"><h3><?= $edit ? 'Edit question' : 'Add a question' ?></h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="fs" value="<?= e($fs) ?>">
<div class="row"><div class="f"><label>Section</label><select name="section"><?php foreach (SCH_SECTIONS as $k => $l): ?><option value="<?= $k ?>" <?= $f['section'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
<div class="f"><label>Only for course (optional)</label><select name="course_id"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$f['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></div></div>
<div class="f"><label>Question</label><textarea name="question" style="min-height:60px" required><?= e($f['question']) ?></textarea></div>
<div class="row"><?php foreach (['a', 'b', 'c', 'd'] as $o): ?><div class="f"><label>Option <?= strtoupper($o) ?></label><input name="<?= $o ?>" value="<?= e($f[$o]) ?>" required></div><?php endforeach; ?></div>
<div class="f" style="max-width:220px"><label>Correct answer</label><select name="correct"><?php foreach (['A', 'B', 'C', 'D'] as $L): ?><option <?= $f['correct'] === $L ? 'selected' : '' ?>><?= $L ?></option><?php endforeach; ?></select></div>
<button class="btn"><?= $edit ? 'Save changes' : 'Add question' ?></button> <?php if ($edit): ?><a class="btn ghost" href="assessment-questions.php">Cancel</a><?php endif; ?></form></div>
<div class="card"><div class="tw"><table><thead><tr><th>Section</th><th>Question</th><th>Answer</th><th>Course</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $ct = $r['course_id'] ? (array_column($courses, 'title', 'id')[$r['course_id']] ?? '—') : 'All'; ?><tr style="<?= $r['active'] ? '' : 'opacity:.5' ?>"><td><?= e(SCH_SECTIONS[$r['section']] ?? $r['section']) ?></td>
<td><?= e($r['question']) ?><br><span class="muted small">A) <?= e($r['a']) ?> · B) <?= e($r['b']) ?> · C) <?= e($r['c']) ?> · D) <?= e($r['d']) ?></span></td><td><b><?= e($r['correct']) ?></b></td><td class="small"><?= e($ct) ?></td><td><?= $r['active'] ? 'Active' : 'Off' ?></td>
<td class="num" style="white-space:nowrap"><a class="btn sm ghost" href="?edit=<?= $r['id'] ?>">Edit</a>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="fs" value="<?= e($fs) ?>"><button class="btn sm ghost" name="action" value="toggle"><?= $r['active'] ? 'Turn off' : 'Turn on' ?></button><?php if (is_super()): ?> <button class="btn sm ghost" name="action" value="delete" onclick="return confirm('Delete this question for good?')">Delete</button><?php endif; ?></form></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php admin_foot();
