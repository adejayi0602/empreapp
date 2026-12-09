<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'My assignments | Empre Technologies'; $desc = 'Download your assignments and upload your work.'; $active = 'training.php';
$s = require_active_student();
$ens = array_values(array_filter(student_enrollments((int)$s['id']), fn($e) => in_array($e['status'], ['Active', 'Completed'], true)));
$en = pick_enrollment($s, $ens); if (!$en) redirect('student-dash.php');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action', 10) === 'submit') {
    csrf_check(); $wid = (int)post('w');
    $it = q1("SELECT * FROM work_items WHERE id=? AND course_id=? AND published=1", [$wid, $en['course_id']]);
    $old = $it ? q1("SELECT * FROM submissions WHERE work_item_id=? AND enrollment_id=?", [$wid, $en['id']]) : null;
    $link = trim(post('link', 500)); $note = trim(post('note', 1000));
    if (!$it || $en['status'] !== 'Active') $errors[$wid] = 'This work is not open for submission.';
    elseif ($old && $old['status'] === 'Graded') $errors[$wid] = 'This work has been graded. Ask your tutor to reopen it if you need to resubmit.';
    elseif ($link !== '' && !valid_url($link)) $errors[$wid] = 'The link must start with http:// or https://';
    elseif (throttled('up:' . $s['id'], 40, 3600)) $errors[$wid] = 'Too many uploads in a short time. Please wait a little.';
    else {
        [$file, $fname, $ferr] = store_upload($_FILES['work'] ?? null, array_merge(WORK_FILES, ['png', 'jpg', 'jpeg']));
        if ($ferr && $ferr !== 'nofile') $errors[$wid] = $ferr;
        elseif (!$file && $link === '' && !($old && ($old['file'] || $old['link']))) $errors[$wid] = 'Attach your file or paste a link to your work.';
        else {
            throttle_hit('up:' . $s['id']);
            if ($file && $old && $old['file']) delete_upload($old['file']);
            $keepF = $file ?: ($old['file'] ?? null); $keepN = $file ? $fname : ($old['file_name'] ?? null);
            run("INSERT INTO submissions(work_item_id,enrollment_id,file,file_name,link,note,submitted_at,status) VALUES(?,?,?,?,?,?,?, 'Submitted')
                 ON CONFLICT(work_item_id,enrollment_id) DO UPDATE SET file=excluded.file,file_name=excluded.file_name,link=excluded.link,note=excluded.note,submitted_at=excluded.submitted_at,status='Submitted',score=NULL,graded_at=NULL",
                [$wid, $en['id'], $keepF, $keepN, $link ?: ($old['link'] ?? null), $note, now()]);
            if ($en['tutor_id'] && ($t = q1("SELECT name,email FROM admins WHERE id=? AND active=1", [$en['tutor_id']])))
                send_mail($t['email'], 'New submission: ' . $it['title'] . ' · ' . $s['name'], "{$s['name']} ({$s['student_code']}) submitted \"{$it['title']}\" for {$en['ctitle']}.\n\nOpen your tutor dashboard to grade it.", $s['email']);
            flash($it['kind'] === 'capstone' ? 'Capstone submitted. Your progress is now 100%. Your tutor will grade it.' : 'Your work was submitted. Your tutor will grade it.');
            redirect('student-work.php?e=' . (int)$en['id'] . '#w' . $wid);
        }
    }
}
$pr = learn_progress($en);
include __DIR__ . '/inc/head.php';
student_bar($s, 'student-work.php');
echo '<section class="section sd"><div class="container">';
foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert ' . ($t === 'ok' ? 'ok' : 'fail') . '">' . e($m) . '</div>'; unset($_SESSION['flash']);
student_switcher($ens, $en, 'student-work.php');
?>
<div class="sd-card"><div class="sd-prog-h"><b><?= e($en['ctitle']) ?> · Progress</b><b><?= $pr['progress'] ?>%</b></div><div class="sd-bar"><i style="width:<?= $pr['progress'] ?>%"></i></div>
<p class="muted small" style="margin:10px 0 0">Download each piece of work, complete it, then upload your answer. Your tutor grades it and your progress grows with every completed task.</p></div>
<?php
$byWeek = [];
foreach ($pr['items'] as $r) $byWeek[$r['item']['kind'] === 'capstone' ? 999 : (int)$r['item']['week']][] = $r;
ksort($byWeek);
if (!$byWeek) echo '<div class="sd-card"><p class="muted">Your tutor has not posted any work yet. Check back soon.</p></div>';
foreach ($byWeek as $wk => $rows):
    echo '<h3 class="sd-wk">' . ($wk === 999 ? 'Capstone project' : 'Week ' . $wk) . '</h3>';
    foreach ($rows as $r): $it = $r['item']; $sub = $r['sub']; $wid = (int)$it['id'];
        $overdue = !$r['submitted'] && $it['due_date'] && $it['due_date'] < date('Y-m-d');
        $locked = $sub && $sub['status'] === 'Graded' || $en['status'] !== 'Active';
?>
  <article class="sd-card sd-work" id="w<?= $wid ?>">
    <div class="sd-work-h"><div><span class="sd-pill <?= $it['kind'] === 'capstone' ? 'ok' : '' ?>"><?= e(WORK_KINDS[$it['kind']] ?? 'Work') ?></span> <?php if (!(int)$it['required']): ?><span class="sd-pill">Optional</span><?php endif; ?>
      <h2><?= e($it['title']) ?></h2><p class="muted small"><?= $it['due_date'] ? 'Due ' . e(dt($it['due_date'])) . ' · ' : '' ?>Counts <?= rtrim(rtrim(number_format((float)$it['weight'], 1), '0'), '.') ?>% of progress · Marked out of <?= rtrim(rtrim(number_format((float)$it['max_score'], 1), '0'), '.') ?></p></div>
      <div class="sd-state"><?php
        if ($r['graded']) echo '<span class="sd-pill ' . ($r['passed'] ? 'ok' : 'bad') . '">' . ($r['passed'] ? 'Passed' : 'Not passed') . ' · ' . e($sub['score'] + 0) . '/' . e($it['max_score'] + 0) . '</span>';
        elseif ($sub && $sub['status'] === 'Resubmit') echo '<span class="sd-pill warn">Resubmit requested</span>';
        elseif ($r['submitted']) echo '<span class="sd-pill">Submitted · waiting for grade</span>';
        elseif ($overdue) echo '<span class="sd-pill bad">Overdue</span>'; else echo '<span class="sd-pill warn">Not submitted</span>'; ?></div></div>
    <?php if ($it['brief']): ?><p class="sd-brief"><?= nl2br(e($it['brief'])) ?></p><?php endif; ?>
    <?php if ($it['file']): ?><p><a class="btn btn-outline-dark sm" href="student-file.php?t=brief&amp;w=<?= $wid ?>">⬇ Download <?= e($it['file_name'] ?: 'file') ?></a></p><?php endif; ?>
    <?php if ($sub && ($sub['file'] || $sub['link'])): ?><p class="small"><b>Your submission:</b> <?php if ($sub['file']): ?><a href="student-file.php?t=mine&amp;s=<?= (int)$sub['id'] ?>"><?= e($sub['file_name']) ?></a><?php endif; ?> <?php if ($sub['link']): ?><a href="<?= e($sub['link']) ?>" target="_blank" rel="noopener"><?= e($sub['link']) ?></a><?php endif; ?> <span class="muted">· <?= e(dt($sub['submitted_at'], 'd M, H:i')) ?></span></p><?php endif; ?>
    <?php if ($sub && $sub['feedback']): ?><div class="sd-fb"><b>Tutor feedback</b><p><?= nl2br(e($sub['feedback'])) ?></p></div><?php endif; ?>
    <?php if (isset($errors[$wid])): ?><div class="alert fail"><?= e($errors[$wid]) ?></div><?php endif; ?>
    <?php if (!$locked): ?>
    <details class="sd-up"<?= isset($errors[$wid]) ? ' open' : '' ?>><summary><?= $r['submitted'] ? 'Replace my submission' : 'Upload my work' ?></summary>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><input type="hidden" name="w" value="<?= $wid ?>"><input type="hidden" name="e" value="<?= (int)$en['id'] ?>">
        <div class="field"><label for="work<?= $wid ?>">File</label><input id="work<?= $wid ?>" name="work" type="file" accept=".pdf,.doc,.docx,.csv,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.png,.jpg,.jpeg"><span class="count">PDF, Word, Excel, CSV, ZIP and more, up to <?= e(upload_limit_label()) ?></span></div>
        <div class="field"><label for="link<?= $wid ?>">Or a link (GitHub, Google Drive…)</label><input id="link<?= $wid ?>" name="link" type="url" placeholder="https://" maxlength="500" value="<?= e($sub['link'] ?? '') ?>"></div>
        <div class="field"><label for="note<?= $wid ?>">Note to your tutor (optional)</label><textarea id="note<?= $wid ?>" name="note" style="min-height:70px" maxlength="1000"><?= e($sub['note'] ?? '') ?></textarea></div>
        <button class="btn btn-primary" type="submit"><?= $it['kind'] === 'capstone' ? 'Submit capstone' : 'Submit' ?></button>
      </form></details>
    <?php endif; ?>
  </article>
<?php endforeach; endforeach;
echo '</div></section>';
include __DIR__ . '/inc/foot.php';
