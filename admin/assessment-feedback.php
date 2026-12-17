<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$tab = ($_GET['tab'] ?? '') === 'referrals' ? 'referrals' : 'feedback'; $fc = (int)($_GET['course'] ?? 0);
$courses = q("SELECT id,title FROM courses ORDER BY sort,title");
$w = $fc ? ' AND a.course_id=' . $fc : '';
if ($tab === 'feedback') {
    $rows = q("SELECT f.data, f.created_at, a.id aid, a.code, a.name, a.score, c.title ctitle FROM sch_feedback f JOIN sch_applicants a ON a.id=f.applicant_id JOIN courses c ON c.id=a.course_id WHERE 1=1$w ORDER BY f.id DESC");
    foreach ($rows as &$r) $r['d'] = json_decode((string)$r['data'], true) ?: []; unset($r);
    if (($_GET['export'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="scholarship-feedback-' . date('Y-m-d') . '.csv"');
        $o = fopen('php://output', 'w'); fputcsv($o, array_merge(['Application no.', 'Name', 'Course', 'Score %', 'Sent'], array_map(fn($x) => $x[0], array_values(SCH_FB))));
        foreach ($rows as $r) { $line = [$r['code'], $r['name'], $r['ctitle'], $r['score'], $r['created_at']]; foreach (SCH_FB as $k => $_) { $x = $r['d'][$k] ?? ''; $line[] = is_array($x) ? implode('; ', $x) : $x; } fputcsv($o, $line); }
        exit;
    }
    $n = count($rows); $avg = function (string $k) use ($rows) { $v = array_filter(array_map(fn($r) => $r['d'][$k] ?? null, $rows), fn($x) => $x !== null); return $v ? round(array_sum($v) / count($v), 1) : null; };
    $nps = array_values(array_filter(array_map(fn($r) => $r['d']['recommend'] ?? null, $rows), fn($x) => $x !== null));
    $npsScore = $nps ? (int)round((count(array_filter($nps, fn($x) => $x >= 9)) - count(array_filter($nps, fn($x) => $x <= 6))) / count($nps) * 100) : null;
    $total = (int)qv("SELECT COUNT(*) FROM sch_attempts WHERE status='Submitted'" . ($fc ? " AND applicant_id IN (SELECT id FROM sch_applicants WHERE course_id=$fc)" : ''));
} else {
    $rows = q("SELECT a.id, a.code, a.name, a.referrer_name, a.status, a.score, a.applied_at, c.title ctitle FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE a.referred=1$w ORDER BY lower(trim(a.referrer_name)), a.id");
    $by = []; foreach ($rows as $r) { $k = mb_strtolower(trim((string)$r['referrer_name'])); $by[$k]['name'] ??= trim((string)$r['referrer_name']); $by[$k]['list'][] = $r; }
    uasort($by, fn($x, $y) => count($y['list']) <=> count($x['list']));
    if (($_GET['export'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="scholarship-referrals-' . date('Y-m-d') . '.csv"');
        $o = fopen('php://output', 'w'); fputcsv($o, ['Referred by', 'Application no.', 'Applicant', 'Course', 'Status', 'Score %', 'Applied']);
        foreach ($by as $g) foreach ($g['list'] as $r) fputcsv($o, [$g['name'], $r['code'], $r['name'], $r['ctitle'], $r['status'], $r['score'], $r['applied_at']]);
        exit;
    }
    $all = (int)qv("SELECT COUNT(*) FROM sch_applicants a WHERE 1=1$w");
}
$qs = fn(array $x) => '?' . http_build_query(array_filter($x + ['tab' => $tab === 'feedback' ? '' : $tab, 'course' => $fc], fn($v) => $v !== '' && $v !== 0 && $v !== null));
admin_head('Feedback & referrals', 'assess');
$tile = fn($n, $l, $c = '#373434') => '<div class="card" style="margin:0;text-align:center;padding:14px 10px"><div style="font-size:28px;font-weight:800;color:' . $c . '">' . $n . '</div><div class="muted small">' . $l . '</div></div>'; ?>
<p><a href="assessments.php">← Assessments</a></p>
<div class="tabs"><a href="<?= e($qs(['tab' => ''])) ?>" class="<?= $tab === 'feedback' ? 'on' : '' ?>">Feedback</a><a href="<?= e($qs(['tab' => 'referrals'])) ?>" class="<?= $tab === 'referrals' ? 'on' : '' ?>">Referrals</a></div>
<form method="get" class="bar"><input type="hidden" name="tab" value="<?= $tab === 'feedback' ? '' : e($tab) ?>"><select name="course"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= $fc === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select><button class="btn dark">Filter</button><a class="btn ghost" href="<?= e($qs(['export' => 'csv'])) ?>">Export CSV</a></form>

<?php if ($tab === 'feedback'): ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-bottom:14px">
<?= $tile($n . ($total ? ' / ' . $total : ''), 'sent feedback' . ($total ? ' (of finished)' : ''), '#F77F00') ?>
<?= $tile($npsScore !== null ? ($npsScore > 0 ? '+' : '') . $npsScore : '—', 'recommend score (−100 to +100)', $npsScore !== null && $npsScore >= 30 ? '#1A7F4B' : '#373434') ?>
<?= $tile($avg('clarity') ?? '—', 'clarity (out of 5)') ?><?= $tile($avg('comfort') ?? '—', 'comfort starting (out of 5)') ?></div>
<?php if (!$n): ?><div class="card muted">No feedback yet. Applicants see the feedback form after they finish the assessment.</div><?php else: ?>
<div class="grid g2">
<?php foreach (SCH_FB as $k => [$label, $type, $opts]): if ($type === 'text' || $type === 'scale' || $type === 'nps') continue;
  $cnt = array_fill_keys($opts, 0); foreach ($rows as $r) { $x = $r['d'][$k] ?? null; foreach ((array)$x as $o) if (isset($cnt[$o])) $cnt[$o]++; } $max = max(1, $n); ?>
  <div class="card" style="margin:0"><h4 style="margin:0 0 10px"><?= e($label) ?></h4>
  <?php foreach ($cnt as $o => $c): ?><div style="margin:6px 0"><div class="small" style="display:flex;justify-content:space-between"><span><?= e($o) ?></span><b><?= $c ?></b></div><div style="background:#f1ece8;border-radius:6px;height:8px"><div style="background:#F77F00;height:8px;border-radius:6px;width:<?= round($c / $max * 100) ?>%"></div></div></div><?php endforeach; ?></div>
<?php endforeach; ?></div>
<div class="card"><h3>Comments</h3>
<?php $any = false; foreach ($rows as $r): foreach (['improve' => 'Could do better', 'comment' => 'Other comment'] as $k => $l): if (empty($r['d'][$k])) continue; $any = true; ?>
  <div style="padding:10px 0;border-top:1px solid #eee"><div class="muted small"><b><?= e($l) ?></b> · <a href="assessment-view.php?id=<?= (int)$r['aid'] ?>"><?= e($r['name']) ?></a> · <?= e($r['ctitle']) ?><?= $r['score'] !== null ? ' · ' . e(rtrim(rtrim(number_format((float)$r['score'], 1), '0'), '.')) . '%' : '' ?> · <?= e(ago((string)$r['created_at'])) ?></div><div><?= nl2br(e($r['d'][$k])) ?></div></div>
<?php endforeach; endforeach; if (!$any): ?><p class="muted">No written comments yet.</p><?php endif; ?></div>
<?php endif; ?>

<?php else: ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-bottom:14px">
<?= $tile(count($rows), 'referred applicants of ' . $all, '#F77F00') ?><?= $tile(count($by), 'different referrers') ?><?= $tile($by ? count(reset($by)['list']) : '—', 'most from one referrer') ?></div>
<div class="card"><div class="tw"><table><thead><tr><th>Referred by</th><th class="num">Applicants</th><th>Who they referred</th></tr></thead><tbody>
<?php foreach ($by as $g): ?><tr><td><b><?= e($g['name']) ?></b></td><td class="num"><?= count($g['list']) ?></td>
<td><?php foreach ($g['list'] as $r): ?><div><a href="assessment-view.php?id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a> <span class="muted small">· <?= e($r['ctitle']) ?> · <?= e($r['status']) ?><?= $r['score'] !== null ? ' · ' . e(rtrim(rtrim(number_format((float)$r['score'], 1), '0'), '.')) . '%' : '' ?></span></div><?php endforeach; ?></td></tr>
<?php endforeach; if (!$by): ?><tr><td colspan="3" class="muted">Nobody has been referred yet.</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?>
<?php admin_foot();
