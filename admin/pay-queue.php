<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('billing.manage');
$rows = q("SELECT p.*, s.name, s.student_code, s.phone, c.title ctitle FROM payments p JOIN students s ON s.id=p.student_id LEFT JOIN invoices i ON i.id=p.invoice_id LEFT JOIN enrollments e ON e.id=i.enrollment_id LEFT JOIN courses c ON c.id=e.course_id WHERE p.by_student=1 AND p.status='Pending' ORDER BY p.id");
$fee0 = q("SELECT e.id eid, e.applied_at, s.id sid, s.name, s.student_code, c.title ctitle FROM enrollments e JOIN students s ON s.id=e.student_id JOIN courses c ON c.id=e.course_id WHERE e.status='Pending' AND NOT EXISTS(SELECT 1 FROM invoices i WHERE i.enrollment_id=e.id AND i.status<>'Cancelled') ORDER BY e.id");
admin_head('Payments to confirm', 'payq'); ?>
<div class="card"><h3>💳 Students who say they have paid <span class="badge"><?= count($rows) ?></span></h3>
<p class="muted small" style="margin-top:-6px">Check your bank account, then open the student and press Confirm. Confirming unlocks their dashboard and starts their course.</p>
<div class="tw"><table><thead><tr><th>Student</th><th>Course</th><th>Amount</th><th>Student ID</th><th>Said they paid on</th><th>Submitted</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $p): ?><tr><td><b><?= e($p['name']) ?></b><br><span class="muted small"><?= e($p['student_code']) ?> · <?= e($p['phone']) ?></span></td><td><?= e($p['ctitle'] ?: '—') ?></td><td><b><?= e(money($p['amount'])) ?></b></td><td><?= e($p['student_code']) ?><?= $p['proof'] ? '<br><a class="small" href="learn-file.php?t=proof&id=' . (int)$p['id'] . '">Proof of payment</a>' : '' ?></td><td class="small"><?= e(dt($p['paid_on'])) ?></td><td class="small muted"><?= e(ago($p['created_at'])) ?></td><td class="num"><a class="btn sm" href="student.php?id=<?= (int)$p['student_id'] ?>">Review &amp; confirm</a></td></tr>
<?php endforeach; if (!$rows) echo '<tr><td colspan="7" class="muted">Nothing waiting. 🎉</td></tr>'; ?></tbody></table></div></div>
<?php if ($fee0): ?><div class="card"><h3>⏳ Fee-free applications awaiting approval <span class="badge"><?= count($fee0) ?></span></h3><div class="tw"><table><tbody>
<?php foreach ($fee0 as $f): ?><tr><td><b><?= e($f['name']) ?></b> <span class="muted small"><?= e($f['student_code']) ?></span></td><td><?= e($f['ctitle']) ?></td><td class="small muted"><?= e(ago($f['applied_at'])) ?></td><td class="num"><a class="btn sm" href="student.php?id=<?= (int)$f['sid'] ?>">Review</a></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php admin_foot();
