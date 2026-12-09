<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('settings.manage');
if (isset($_GET['view'])) {   // open an issued certificate
    $en = q1("SELECT * FROM enrollments WHERE id=? AND cert_no IS NOT NULL", [(int)$_GET['view']]);
    if (!$en) { http_response_code(404); exit('Not found.'); }
    header('X-Robots-Tag: noindex'); echo cert_html(cert_data($en)); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 12);
    if ($a === 'template') {
        foreach (['cert_heading' => 120, 'cert_sub' => 120, 'ceo_name' => 100, 'ceo_title' => 100, 'cert_footer' => 200] as $k => $m) save_setting($k, line(post($k, $m)));
        save_setting('cert_body', trim(post('cert_body', 600)));
        [$file, $fname, $ferr] = store_upload($_FILES['sig'] ?? null, ['png', 'jpg', 'jpeg']);
        if ($ferr && $ferr !== 'nofile') { flash($ferr, 'err'); redirect('certificates.php'); }
        if ($file) { delete_upload(lcfg('ceo_sig')); save_setting('ceo_sig', $file); }
        elseif (post('remove_sig', 1) === '1') { delete_upload(lcfg('ceo_sig')); save_setting('ceo_sig', ''); }
        log_act('settings', 0, 'Certificate template updated'); flash('Certificate template saved.');
    } elseif ($a === 'reset') {
        foreach (['cert_heading', 'cert_sub', 'cert_body', 'cert_footer'] as $k) save_setting($k, LEARN_DEFAULTS[$k]); flash('Certificate wording reset to the standard template.');
    }
    redirect('certificates.php');
}
$sample = ['name' => 'Ada Okafor', 'course' => 'Full Stack Development', 'start' => '4 January 2027', 'end' => '4 May 2027', 'no' => 'CERT-2027-0001', 'cohort' => lcfg('cohort_label'), 'date' => '4 May 2027'];
$issued = q("SELECT e.*, s.name, s.student_code, c.title ctitle FROM enrollments e JOIN students s ON s.id=e.student_id JOIN courses c ON c.id=e.course_id WHERE e.cert_no IS NOT NULL ORDER BY e.cert_issued_at DESC LIMIT 100");
admin_head('Certificates', 'certs'); ?>
<div class="grid g2" style="align-items:start">
<form method="post" enctype="multipart/form-data" class="card" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="template"><h3>Standard certificate template</h3>
  <p class="muted small" style="margin-top:-6px">One template for every certificate. Use <code>{name}</code> <code>{course}</code> <code>{start}</code> <code>{end}</code> <code>{cert_no}</code> <code>{cohort}</code> and each student's details fill in automatically.</p>
  <div class="f"><label>Heading</label><input name="cert_heading" value="<?= e(lcfg('cert_heading')) ?>" maxlength="120"></div>
  <div class="f"><label>Line above the student's name</label><input name="cert_sub" value="<?= e(lcfg('cert_sub')) ?>" maxlength="120"></div>
  <div class="f"><label>Main wording (appears below the name)</label><textarea name="cert_body" style="min-height:110px" maxlength="600"><?= e(lcfg('cert_body')) ?></textarea></div>
  <div class="f"><label>Footer line</label><input name="cert_footer" value="<?= e(lcfg('cert_footer')) ?>" maxlength="200"></div>
  <div class="row"><div class="f"><label>CEO name</label><input name="ceo_name" value="<?= e(lcfg('ceo_name')) ?>" maxlength="100" placeholder="Printed under the signature"></div><div class="f"><label>CEO title</label><input name="ceo_title" value="<?= e(lcfg('ceo_title')) ?>" maxlength="100"></div></div>
  <div class="f"><label>CEO signature (PNG or JPG, ideally on a white or transparent background)</label><input type="file" name="sig" accept=".png,.jpg,.jpeg">
  <?php if (lcfg('ceo_sig')): ?><small>A signature is uploaded. <label><input type="checkbox" name="remove_sig" value="1"> remove it</label></small><?php else: ?><small class="muted">No signature uploaded yet. Certificates show a blank line above the CEO name until you add one.</small><?php endif; ?></div>
  <button class="btn">Save template</button> <button class="btn ghost" name="action" value="reset" formnovalidate onclick="return confirm('Reset the wording to the standard template? Your signature stays.')">Reset wording</button></form>
<div class="card" style="margin:0"><h3>Preview <span class="muted small">(sample student)</span></h3><div style="width:100%;aspect-ratio:1123/794;position:relative;overflow:hidden;border:1px solid var(--line);border-radius:10px"><iframe title="Certificate preview" srcdoc="<?= e(cert_html($sample, true)) ?>" style="width:1123px;height:830px;border:0;transform-origin:0 0;position:absolute;left:0;top:-36px" id="cp" sandbox></iframe></div></div>
</div>
<script>(function(){var f=document.getElementById('cp');function fit(){var w=f.parentNode.clientWidth;f.style.transform='scale('+(w/1123)+')'}fit();addEventListener('resize',fit)})();</script>
<div class="card"><h3>Issued certificates</h3><div class="tw"><table><thead><tr><th>Certificate no.</th><th>Student</th><th>Course</th><th>Issued</th><th></th></tr></thead><tbody>
<?php foreach ($issued as $e): ?><tr><td><b><?= e($e['cert_no']) ?></b></td><td><?= e($e['name']) ?><br><span class="muted small"><?= e($e['student_code']) ?></span></td><td><?= e($e['ctitle']) ?></td><td class="muted small"><?= e(dt($e['cert_issued_at'])) ?></td><td class="num"><a class="btn sm ghost" target="_blank" href="?view=<?= (int)$e['id'] ?>">View / print</a></td></tr>
<?php endforeach; if (!$issued): ?><tr><td colspan="5" class="muted">No certificates issued yet. They are issued automatically when a student passes everything, including the capstone.</td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_foot();
