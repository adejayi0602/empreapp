<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('courses.view');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); require_perm('courses.edit');
    $id = (int)post('id');
    if (post('action') === 'toggle' && ($c = q1("SELECT * FROM courses WHERE id=?", [$id]))) {
        run("UPDATE courses SET active=? WHERE id=?", [$c['active'] ? 0 : 1, $id]);
        flash($c['title'] . ($c['active'] ? ' hidden from the website.' : ' is now live on the website.'));
    }
    if (post('action') === 'bulk') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $op = post('op', 20); $val = trim(post('val', 14));
        $ops = ['follow', 'scholarship', 'direct', 'publish', 'hide', 'fee', 'appfee', 'cutoff'];
        if (!$ids) flash('Tick at least one course first.', 'fail');
        elseif (!in_array($op, $ops, true)) flash('Choose an action to apply.', 'fail');
        elseif (in_array($op, ['fee', 'appfee', 'cutoff'], true) && $op !== 'appfee' && $op !== 'cutoff' && ($val === '' || !is_numeric(str_replace(',', '', $val)) || (float)str_replace(',', '', $val) < 0)) flash('Enter the fee as a number.', 'fail');
        elseif ($op === 'appfee' && $val !== '' && (!is_numeric(str_replace(',', '', $val)) || (float)str_replace(',', '', $val) < 0)) flash('Enter the application fee as a number, or leave it empty to use the default.', 'fail');
        elseif ($op === 'cutoff' && $val !== '' && (!ctype_digit($val) || (int)$val > 100)) flash('Enter a cut-off from 0 to 100, or leave it empty to use the default.', 'fail');
        else {
            $in = implode(',', array_fill(0, count($ids), '?')); $n = count($ids); $num = (float)str_replace(',', '', $val);
            $done = match ($op) {
                'follow'      => [run("UPDATE courses SET enrol_override=NULL WHERE id IN ($in)", $ids), 'now follow the master setting'],
                'scholarship' => [run("UPDATE courses SET enrol_override='scholarship' WHERE id IN ($in)", $ids), 'put on the scholarship'],
                'direct'      => [run("UPDATE courses SET enrol_override='direct' WHERE id IN ($in)", $ids), 'set to normal paid enrolment'],
                'publish'     => [run("UPDATE courses SET active=1 WHERE id IN ($in)", $ids), 'published on the website'],
                'hide'        => [run("UPDATE courses SET active=0 WHERE id IN ($in)", $ids), 'hidden from the website'],
                'fee'         => [run("UPDATE courses SET fee=? WHERE id IN ($in)", array_merge([$num], $ids)), 'given a course fee of ' . money($num)],
                'appfee'      => [run("UPDATE courses SET app_fee=? WHERE id IN ($in)", array_merge([$val === '' ? null : $num], $ids)), $val === '' ? 'set to use the default application fee' : 'given an application fee of ' . money($num)],
                'cutoff'      => [run("UPDATE courses SET assess_cutoff=? WHERE id IN ($in)", array_merge([$val === '' ? null : (int)$val], $ids)), $val === '' ? 'set to use the default assessment cut-off' : 'given an assessment cut-off of ' . (int)$val . '%'],
            };
            log_act('course', 0, "Bulk action on $n course(s): $op" . ($val !== '' ? " ($val)" : '') . ' by ' . (admin_user()['name'] ?? 'Admin'));
            flash($n . ' course' . ($n === 1 ? '' : 's') . ' ' . $done[1] . '.');
        }
        redirect('courses.php');
    }
    redirect('courses.php');
}
$rows = q("SELECT c.*, (SELECT COUNT(*) FROM students s WHERE s.course_id=c.id) n FROM courses c ORDER BY sort, title");
admin_head('Courses', 'courses'); ?>
<div class="bar"><span class="grow muted">Courses shown on the website's Training page. Add, edit or hide courses here.</span><a class="btn" href="course-edit.php">+ Add course</a></div>
<?php if (can('courses.edit')): ?>
<form method="post" id="bulk" class="card" style="margin-bottom:14px;padding:14px 16px;display:flex;gap:10px;align-items:end;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="bulk">
  <div class="f" style="margin:0"><label><b id="bulkN">0</b> selected: apply to them</label>
    <select name="op" id="bulkOp"><option value="">Choose an action…</option>
      <optgroup label="Enrolment"><option value="scholarship">Put on the scholarship</option><option value="direct">Take off the scholarship (normal paid enrolment)</option><option value="follow">Follow the master setting</option></optgroup>
      <optgroup label="Website"><option value="publish">Publish</option><option value="hide">Hide</option></optgroup>
      <optgroup label="Fees and marks"><option value="fee">Set course fee…</option><option value="appfee">Set scholarship application fee…</option><option value="cutoff">Set assessment cut-off %…</option></optgroup></select></div>
  <div class="f" id="bulkValWrap" style="margin:0;display:none"><label id="bulkValLabel">Value</label><input name="val" id="bulkVal" inputmode="decimal" style="max-width:150px"></div>
  <button class="btn" type="submit" id="bulkGo" disabled>Apply</button>
  <span class="muted small" style="flex:1;min-width:200px">The master setting is on the Admin dashboard. A course set here overrides it.</span></form>
<script>document.addEventListener('DOMContentLoaded',function(){var f=document.getElementById('bulk');if(!f)return;var all=document.getElementById('selAll'),boxes=function(){return document.querySelectorAll('input.selc')},n=document.getElementById('bulkN'),go=document.getElementById('bulkGo'),op=document.getElementById('bulkOp'),w=document.getElementById('bulkValWrap'),lb=document.getElementById('bulkValLabel'),v=document.getElementById('bulkVal');
function upd(){var c=0;boxes().forEach(function(b){if(b.checked)c++});n.textContent=c;go.disabled=!(c&&op.value);if(all){all.checked=c&&c===boxes().length;all.indeterminate=c>0&&c<boxes().length}}
var lab={fee:'Course fee (naira)',appfee:'Application fee (empty = default)',cutoff:'Cut-off % (empty = default)'};
op.addEventListener('change',function(){var need=!!lab[op.value];w.style.display=need?'':'none';if(need)lb.textContent=lab[op.value];else v.value='';upd()});
if(all)all.addEventListener('change',function(){boxes().forEach(function(b){b.checked=all.checked});upd()});boxes().forEach(function(b){b.addEventListener('change',upd)});
f.addEventListener('submit',function(e){var o=op.options[op.selectedIndex].text;if(!confirm('Apply "'+o+'" to '+n.textContent+' course(s)?'))e.preventDefault()});upd()});</script>
<?php endif; ?>
<div class="card"><div class="tw"><table><thead><tr><?php if (can('courses.edit')): ?><th style="width:34px"><input type="checkbox" id="selAll" aria-label="Select all courses"></th><?php endif; ?><th>Order</th><th>Course</th><th>Duration</th><th>Fee</th><th>Enrolment now</th><th>Students</th><th>Website</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $c): ?><tr><?php if (can('courses.edit')): ?><td><input type="checkbox" class="selc" name="ids[]" value="<?= (int)$c['id'] ?>" form="bulk" aria-label="Select <?= e($c['title']) ?>"></td><?php endif; ?><td class="muted"><?= (int)$c['sort'] ?></td>
<td><b><?= e($c['title']) ?></b><br><span class="muted small">/course.php?c=<?= e($c['slug']) ?></span></td>
<td><?= e($c['duration'] ?: '—') ?></td><td><?= $c['fee'] > 0 ? e(money($c['fee'])) : '<span class="muted">Not set</span>' ?></td>
<td><?php $rt = course_route($c); echo $rt === 'scholarship' ? '🎓 Scholarship' : ($rt === 'closed' ? '⛔ Closed' : ($c['fee'] > 0 ? '💳 Normal, pay course fee' : '<span class="muted">Normal, fee not set</span>')); ?><br><span class="muted small"><?= empty($c['enrol_override']) ? 'follows master' : 'own setting' ?></span></td>
<td><a href="students.php?course=<?= $c['id'] ?>"><?= (int)$c['n'] ?></a></td>
<td><?= $c['active'] ? badge('Enrolled') : badge('Closed') ?> <span class="small muted"><?= $c['active'] ? 'Live' : 'Hidden' ?></span></td>
<td class="num"><div class="actions"><a class="btn sm ghost" href="course-edit.php?id=<?= $c['id'] ?>">Edit</a>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn sm ghost"><?= $c['active'] ? 'Hide' : 'Publish' ?></button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php admin_foot();
