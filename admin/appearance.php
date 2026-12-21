<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin();
$me = admin_user(); $isSuper = is_super();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    switch (post('action', 20)) {
    case 'scheme':
        $v = post('scheme', 20); if (!isset(ADMIN_SCHEMES[$v])) { flash('Pick one of the colour schemes.', 'err'); break; }
        save_setting('adm_scheme_' . (int)$me['id'], $v); flash('Your admin colour scheme is saved.'); break;
    case 'default':
        require_perm('settings.manage');
        $v = post('scheme', 20); if (!isset(ADMIN_SCHEMES[$v])) { flash('Pick one of the colour schemes.', 'err'); break; }
        save_setting('adm_scheme_default', $v); flash('Default admin scheme saved. It applies to everyone who has not picked their own.'); break;
    case 'site':
        require_perm('settings.manage');
        $t = post('theme', 20); $f = post('fontset', 20); $c = post('corners', 20);
        if (!isset(SITE_THEMES[$t]) || !isset(SITE_FONTSETS[$f]) || !isset(SITE_CORNERS[$c])) { flash('Choose a theme, a font pairing and a corner style.', 'err'); break; }
        save_setting('site_theme', $t); save_setting('site_fontset', $f); save_setting('site_corners', $c);
        log_act('settings', 0, 'Website appearance: ' . SITE_THEMES[$t][0] . ' / ' . SITE_FONTSETS[$f][0] . ' / ' . SITE_CORNERS[$c]);
        flash('Website appearance saved. Refresh the public site to see it.'); break;
    }
    redirect('appearance.php');
}
$swatch = [   // sidebar colour, bar colour, canvas
    'ember' => ['#26211f', '#1b1817', '#f0f0f1'], 'light' => ['#ffffff', '#ffffff', '#f0f0f1'],
    'midnight' => ['#0e0c0c', '#000000', '#e9e7e5'], 'sunrise' => ['#F77F00', '#3d2a14', '#f0f0f1'],
];
$tswatch = [  // page bg, card, ink, accent
    'ember' => ['#FBF8F4', '#ffffff', '#1B1816'], 'paper' => ['#ffffff', '#F3F5F7', '#0E1318'],
    'sunrise' => ['#FFF6EA', '#FFEAD2', '#2A1A0B'], 'midnight' => ['#0F0D0D', '#1E1A19', '#F7F2EC'],
];
$mine = admin_scheme();
admin_head('Appearance', 'appearance'); ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="scheme">
  <h3>Your admin colour scheme</h3>
  <p class="muted" style="margin-top:0">Only changes how <b>you</b> see this dashboard. The brand orange stays in every scheme.</p>
  <div class="scheme-grid">
  <?php foreach (ADMIN_SCHEMES as $k => [$n, $d]): $c = $swatch[$k]; ?>
    <label class="scheme<?= $mine === $k ? ' on' : '' ?>"><input type="radio" name="scheme" value="<?= e($k) ?>" <?= $mine === $k ? 'checked' : '' ?> onchange="this.form.querySelectorAll('.scheme').forEach(function(x){x.classList.remove('on')});this.parentNode.classList.add('on')">
      <span class="sw" style="background:<?= $c[2] ?>"><i style="background:<?= $c[0] ?>;border-top:8px solid <?= $c[1] ?>"></i><i style="border-top:8px solid <?= $c[1] ?>"></i></span><b><?= e($n) ?></b><small><?= e($d) ?></small></label>
  <?php endforeach; ?></div>
  <p style="margin:16px 0 0"><button class="btn">Save my colour scheme</button></p>
</form>
<?php if ($isSuper): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="site">
  <h3>Website theme</h3>
  <p class="muted" style="margin-top:0">Switches the whole public website. Brand orange (#F77F00) and charcoal (#373434) are kept in every theme.</p>
  <div class="scheme-grid">
  <?php foreach (SITE_THEMES as $k => [$n, $d]): $c = $tswatch[$k]; $cur = site_theme() === $k; ?>
    <label class="scheme<?= $cur ? ' on' : '' ?>"><input type="radio" name="theme" value="<?= e($k) ?>" <?= $cur ? 'checked' : '' ?> onchange="this.closest('.scheme-grid').querySelectorAll('.scheme').forEach(function(x){x.classList.remove('on')});this.parentNode.classList.add('on')">
      <span class="sw" style="background:<?= $c[0] ?>;grid-template-columns:1fr"><i style="margin:10px;border-radius:6px;background:<?= $c[1] ?>;border:1px solid rgba(127,127,127,.25);position:relative"><u style="position:absolute;left:8px;top:8px;width:46%;height:8px;border-radius:4px;background:<?= $c[2] ?>;opacity:.8"></u><u style="position:absolute;left:8px;bottom:8px;width:30%;height:12px;border-radius:6px;background:#F77F00"></u></i></span><b><?= e($n) ?></b><small><?= e($d) ?></small></label>
  <?php endforeach; ?></div>
  <h3 style="margin-top:22px;border:0;padding:0;margin-left:0;margin-right:0;background:none;font-size:15px">Fonts</h3>
  <div class="scheme-grid">
  <?php foreach (SITE_FONTSETS as $k => [$n, $d]): $cur = site_fontset() === $k; ?>
    <label class="scheme<?= $cur ? ' on' : '' ?>"><input type="radio" name="fontset" value="<?= e($k) ?>" <?= $cur ? 'checked' : '' ?> onchange="this.closest('.scheme-grid').querySelectorAll('.scheme').forEach(function(x){x.classList.remove('on')});this.parentNode.classList.add('on')"><b><?= e($n) ?></b><small><?= e($d) ?></small></label>
  <?php endforeach; ?></div>
  <h3 style="margin-top:22px;border:0;padding:0;margin-left:0;margin-right:0;background:none;font-size:15px">Corners</h3>
  <div class="f" style="max-width:280px"><select name="corners"><?php foreach (SITE_CORNERS as $k => $n): ?><option value="<?= e($k) ?>"<?= site_corners() === $k ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
  <p style="margin:16px 0 0"><button class="btn">Save website appearance</button> <a class="btn ghost" href="../index.php" target="_blank" rel="noopener">View site</a></p>
</form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="default">
  <h3>Default admin scheme for staff</h3>
  <p class="muted" style="margin-top:0">Used for any staff member who has not chosen their own.</p>
  <div class="f" style="max-width:280px"><select name="scheme"><?php foreach (ADMIN_SCHEMES as $k => [$n, $d]): ?><option value="<?= e($k) ?>"<?= (eget('adm_scheme_default') ?: 'ember') === $k ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
  <button class="btn dark">Save default</button>
</form>
<?php endif; ?>
<?php admin_foot();
