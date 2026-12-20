<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$courses = q("SELECT id,title FROM courses ORDER BY sort,title");
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 12); $qid = (int)post('id', 10);
    if ($act === 'save') {
        $sec = post('section', 20); $d = [post('question', 400), post('a', 200), post('b', 200), post('c', 200), post('d', 200)]; $cor = post('correct', 1); $cid = (int)post('course_id', 10) ?: null; $lvl = in_array(post('level', 12), ['intermediate', 'difficult'], true) ? post('level', 12) : 'beginner'; $scn = $lvl !== 'beginner' && post('scenario') === '1' ? 1 : 0;
        if (!isset(SCH_SECTIONS[$sec]) || in_array('', $d, true) || !in_array($cor, ['A', 'B', 'C', 'D'], true)) flash('Fill in the question, all four options and the correct answer.', 'fail');
        elseif ($qid) { run("UPDATE sch_questions SET course_id=?,section=?,question=?,a=?,b=?,c=?,d=?,correct=?,level=?,scenario=? WHERE id=?", [$cid, $sec, $d[0], $d[1], $d[2], $d[3], $d[4], $cor, $lvl, $scn, $qid]); flash('Question updated.'); }
        else { run("INSERT INTO sch_questions(course_id,section,question,a,b,c,d,correct,active,sort,level,scenario) VALUES(?,?,?,?,?,?,?,?,1,?,?,?)", [$cid, $sec, $d[0], $d[1], $d[2], $d[3], $d[4], $cor, time(), $lvl, $scn]); flash('Question added.'); }
    } elseif ($act === 'toggle') run("UPDATE sch_questions SET active=1-active WHERE id=?", [$qid]);
    elseif ($act === 'shuffle') { sch_set('shuffle', post('on') === '1' ? '1' : '0'); log_act('assessment', 0, 'Question shuffle turned ' . (post('on') === '1' ? 'ON' : 'OFF')); flash(post('on') === '1' ? 'Shuffle is ON. Every new applicant now gets a different random set of questions.' : 'Shuffle is OFF. Every new applicant now gets the same questions, in the same order.'); }
    elseif ($act === 'bulk') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $op = post('op', 20); $n = count($ids);
        if (!$n) flash('Tick at least one question first.', 'fail');
        else {
            $in = implode(',', array_fill(0, $n, '?')); $msg = '';
            if ($op === 'on') { run("UPDATE sch_questions SET active=1 WHERE id IN ($in)", $ids); $msg = 'turned on'; }
            elseif ($op === 'off') { run("UPDATE sch_questions SET active=0 WHERE id IN ($in)", $ids); $msg = 'turned off'; }
            elseif ($op === 'beginner') { run("UPDATE sch_questions SET level='beginner', scenario=0 WHERE id IN ($in)", $ids); $msg = 'set to Beginner'; }
            elseif ($op === 'difficult') { run("UPDATE sch_questions SET level='difficult' WHERE id IN ($in)", $ids); $msg = 'set to Difficult'; }
            elseif ($op === 'intermediate') { run("UPDATE sch_questions SET level='intermediate' WHERE id IN ($in)", $ids); $msg = 'set to Intermediate'; }
            elseif ($op === 'scenario_on') { run("UPDATE sch_questions SET level=CASE WHEN level='beginner' THEN 'intermediate' ELSE level END, scenario=1 WHERE id IN ($in)", $ids); $msg = 'marked as scenario questions'; }
            elseif ($op === 'scenario_off') { run("UPDATE sch_questions SET scenario=0 WHERE id IN ($in)", $ids); $msg = 'unmarked as scenario'; }
            elseif ($op === 'section' && isset(SCH_SECTIONS[post('section', 20)])) { run("UPDATE sch_questions SET section=? WHERE id IN ($in)", array_merge([post('section', 20)], $ids)); $msg = 'moved to ' . SCH_SECTIONS[post('section', 20)]; }
            elseif ($op === 'course') { $cid = (int)post('course_id', 10); if ($cid && !q1("SELECT id FROM courses WHERE id=?", [$cid])) { flash('Pick a valid course.', 'fail'); $op = ''; } else { run("UPDATE sch_questions SET course_id=? WHERE id IN ($in)", array_merge([$cid ?: null], $ids)); $msg = $cid ? 'limited to that course' : 'opened to all courses'; } }
            elseif ($op === 'delete' && is_super()) { run("DELETE FROM sch_questions WHERE id IN ($in)", $ids); $msg = 'deleted'; }
            else { if ($op !== '') flash('Choose an action.', 'fail'); $op = ''; }
            if ($msg !== '') { log_act('assessment', 0, "Question bank bulk action: $n question(s) $msg"); flash("$n question(s) $msg."); }
        }
    }
    elseif ($act === 'delete' && is_super()) { run("DELETE FROM sch_questions WHERE id=?", [$qid]); flash('Question deleted.'); }
    redirect('assessment-questions.php?' . http_build_query(array_filter(['s' => post('fs', 20), 'c' => post('fcid', 10), 'l' => post('fl', 12)])));
}
$fs = (string)($_GET['s'] ?? ''); $fcid = (int)($_GET['c'] ?? 0); $fl = in_array($_GET['l'] ?? '', ['beginner', 'intermediate', 'difficult', 'scenario'], true) ? $_GET['l'] : ''; $edit = ($_GET['edit'] ?? '') !== '' ? q1("SELECT * FROM sch_questions WHERE id=?", [(int)$_GET['edit']]) : null;
$w = []; $p = []; if (isset(SCH_SECTIONS[$fs])) { $w[] = 'section=?'; $p[] = $fs; } if ($fcid) { $w[] = 'course_id=?'; $p[] = $fcid; } if ($fl === 'scenario') $w[] = 'scenario=1'; elseif ($fl !== '') { $w[] = "level='$fl'"; }
$rows = q("SELECT * FROM sch_questions" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY section, sort, id", $p);
$cnt = array_column(q("SELECT section, COUNT(*) n FROM sch_questions WHERE active=1 GROUP BY section"), 'n', 'section'); $need = (int)sch('per_section');
admin_head('Question bank', 'qbank'); $f = $edit ?: ['id' => 0, 'course_id' => null, 'section' => $fs ?: 'verbal', 'question' => '', 'a' => '', 'b' => '', 'c' => '', 'd' => '', 'correct' => 'A', 'level' => 'beginner', 'scenario' => 0]; ?>
<?php $shuf = sch('shuffle') !== '0'; $tot = (int)qv("SELECT COUNT(*) FROM sch_questions WHERE active=1"); ?>
<form method="post" class="card" style="padding:16px 18px;display:flex;gap:16px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="shuffle"><input type="hidden" name="on" value="<?= $shuf ? '0' : '1' ?>"><input type="hidden" name="fs" value="<?= e($fs) ?>"><input type="hidden" name="fl" value="<?= e($fl) ?>">
<button class="switch <?= $shuf ? 'on' : '' ?>" type="submit" role="switch" aria-checked="<?= $shuf ? 'true' : 'false' ?>" aria-label="Shuffle questions"><i></i></button>
<div style="flex:1;min-width:260px"><b>Shuffle questions: <?= $shuf ? 'ON' : 'OFF' ?></b><div class="muted small"><?= $shuf ? "Every applicant gets a different random set drawn from all <b>$tot</b> active questions, in a different order, so no two people take the same test." : 'Every applicant gets the same questions in the same order: the first ones in the bank for each section. Answer options are still shuffled.' ?> The change applies to new attempts. Tests already started keep their questions.</div></div></form>
<p class="muted">Each question is <b>beginner</b>, <b>intermediate</b> or <b>difficult</b>, and the harder ones can be <b>scenario</b> questions. The mix is set in <a href="assessment-settings.php">Intake settings</a> (<?= (int)sch('mix_beg') ?>% / <?= (int)sch('mix_int') ?>% / <?= (int)sch('mix_dif') ?>%). Each applicant gets <b><?= $need ?></b> questions from every section, <b><?= $need * count(SCH_SECTIONS) ?></b> in total. Keep plenty active in each section for variety. A question tied to a course is only used for applicants to that course.</p>
<div class="tabs"><a href="assessment-questions.php" class="<?= $fs === '' ? 'on' : '' ?>">All<i><?= array_sum($cnt) ?></i></a><?php foreach (SCH_SECTIONS as $k => $l): ?><a href="?s=<?= $k ?>" class="<?= $fs === $k ? 'on' : '' ?>"><?= e($l) ?><i style="<?= ($cnt[$k] ?? 0) < $need ? 'background:#b3261e;color:#fff' : '' ?>"><?= (int)($cnt[$k] ?? 0) ?></i></a><?php endforeach; ?></div>
<div class="tabs" style="margin-top:-6px"><?php foreach (['' => 'All levels', 'beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'difficult' => 'Difficult', 'scenario' => 'Scenario'] as $k => $l): ?><a href="?<?= e(http_build_query(array_filter(['s' => $fs, 'l' => $k]))) ?>" class="<?= $fl === $k ? 'on' : '' ?>"><?= $l ?></a><?php endforeach; ?></div>
<div class="card"><h3><?= $edit ? 'Edit question' : 'Add a question' ?></h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="fs" value="<?= e($fs) ?>"><input type="hidden" name="fl" value="<?= e($fl) ?>">
<div class="row"><div class="f"><label>Section</label><select name="section"><?php foreach (SCH_SECTIONS as $k => $l): ?><option value="<?= $k ?>" <?= $f['section'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
<div class="f"><label>Level</label><select name="level"><option value="beginner" <?= !in_array($f['level'] ?? 'beginner', ['intermediate', 'difficult'], true) ? 'selected' : '' ?>>Beginner</option><option value="intermediate" <?= ($f['level'] ?? '') === 'intermediate' ? 'selected' : '' ?>>Intermediate</option><option value="difficult" <?= ($f['level'] ?? '') === 'difficult' ? 'selected' : '' ?>>Difficult</option></select><label style="font-weight:400"><input type="checkbox" name="scenario" value="1" <?= !empty($f['scenario']) ? 'checked' : '' ?>> Scenario question</label></div>
<div class="f"><label>Only for course (optional)</label><select name="course_id"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$f['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></div></div>
<div class="f"><label>Question</label><textarea name="question" style="min-height:60px" required><?= e($f['question']) ?></textarea></div>
<div class="row"><?php foreach (['a', 'b', 'c', 'd'] as $o): ?><div class="f"><label>Option <?= strtoupper($o) ?></label><input name="<?= $o ?>" value="<?= e($f[$o]) ?>" required></div><?php endforeach; ?></div>
<div class="f" style="max-width:220px"><label>Correct answer</label><select name="correct"><?php foreach (['A', 'B', 'C', 'D'] as $L): ?><option <?= $f['correct'] === $L ? 'selected' : '' ?>><?= $L ?></option><?php endforeach; ?></select></div>
<button class="btn"><?= $edit ? 'Save changes' : 'Add question' ?></button> <?php if ($edit): ?><a class="btn ghost" href="assessment-questions.php">Cancel</a><?php endif; ?></form></div>
<form method="post" id="bulk" class="card" style="padding:12px 16px;display:flex;gap:8px;flex-wrap:wrap;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="bulk"><input type="hidden" name="fs" value="<?= e($fs) ?>"><input type="hidden" name="fl" value="<?= e($fl) ?>">
<b><span id="bulkN">0</span> selected</b>
<select name="op" id="bulkOp"><option value="">Choose an action…</option><option value="off">Turn off</option><option value="on">Turn on</option><option value="beginner">Set level: Beginner</option><option value="intermediate">Set level: Intermediate</option><option value="difficult">Set level: Difficult</option><option value="scenario_on">Mark as scenario (Intermediate)</option><option value="scenario_off">Unmark scenario</option><option value="section">Move to section…</option><option value="course">Limit to course…</option><?php if (is_super()): ?><option value="delete">Delete</option><?php endif; ?></select>
<select name="section" id="bulkSec" style="display:none"><?php foreach (SCH_SECTIONS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
<select name="course_id" id="bulkCourse" style="display:none"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['title']) ?></option><?php endforeach; ?></select>
<button class="btn sm" id="bulkGo" type="submit">Apply</button><span class="muted small">Tick questions in the table below.</span></form>
<div class="card"><div class="tw"><table><thead><tr><th><input type="checkbox" id="selAll" aria-label="Select all questions"></th><th>Section</th><th>Level</th><th>Question</th><th>Answer</th><th>Course</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $ct = $r['course_id'] ? (array_column($courses, 'title', 'id')[$r['course_id']] ?? '—') : 'All'; ?><tr style="<?= $r['active'] ? '' : 'opacity:.5' ?>"><td><input type="checkbox" form="bulk" class="selq" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select question"></td><td><?= e(SCH_SECTIONS[$r['section']] ?? $r['section']) ?></td><td class="small"><?= ['intermediate' => 'Intermediate', 'difficult' => 'Difficult'][$r['level']] ?? 'Beginner' ?><?= !empty($r['scenario']) ? '<br><span class="b b-pending">scenario</span>' : '' ?></td>
<td><?= e($r['question']) ?><br><span class="muted small">A) <?= e($r['a']) ?> · B) <?= e($r['b']) ?> · C) <?= e($r['c']) ?> · D) <?= e($r['d']) ?></span></td><td><b><?= e($r['correct']) ?></b></td><td class="small"><?= e($ct) ?></td><td><?= $r['active'] ? 'Active' : 'Off' ?></td>
<td class="num" style="white-space:nowrap"><a class="btn sm ghost" href="?edit=<?= $r['id'] ?>">Edit</a>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="fs" value="<?= e($fs) ?>"><input type="hidden" name="fl" value="<?= e($fl) ?>"><button class="btn sm ghost" name="action" value="toggle"><?= $r['active'] ? 'Turn off' : 'Turn on' ?></button><?php if (is_super()): ?> <button class="btn sm ghost" name="action" value="delete" onclick="return confirm('Delete this question for good?')">Delete</button><?php endif; ?></form></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<script>document.addEventListener('DOMContentLoaded',function(){var all=document.getElementById('selAll'),n=document.getElementById('bulkN'),op=document.getElementById('bulkOp'),sec=document.getElementById('bulkSec'),cr=document.getElementById('bulkCourse');
function boxes(){return document.querySelectorAll('.selq')}function upd(){var c=0;boxes().forEach(function(b){if(b.checked)c++});n.textContent=c;all.checked=c>0&&c===boxes().length}
boxes().forEach(function(b){b.addEventListener('change',upd)});all.addEventListener('change',function(){boxes().forEach(function(b){b.checked=all.checked});upd()});
op.addEventListener('change',function(){sec.style.display=op.value==='section'?'':'none';cr.style.display=op.value==='course'?'':'none'});
document.getElementById('bulk').addEventListener('submit',function(e){var c=document.querySelectorAll('.selq:checked').length;if(!c){alert('Tick at least one question first.');e.preventDefault();return}if(!op.value){alert('Choose an action.');e.preventDefault();return}
if(op.value==='delete'&&!confirm('Delete '+c+' question(s) for good? This cannot be undone.'))e.preventDefault()})});</script>
<?php admin_foot();
