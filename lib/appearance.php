<?php
declare(strict_types=1);
/* =====================================================================
 * Appearance: multi-theme website + WordPress-style admin colour schemes.
 * Brand colours (orange #F77F00, charcoal #373434) stay in every theme.
 * Stored in the settings table (read with eget(), written with save_setting()).
 * ===================================================================== */

const SITE_THEMES = [
    'ember'    => ['Ember',    'Warm white with charcoal and brand orange. The default.'],
    'paper'    => ['Paper',    'Clean cool white, crisp lines, maximum contrast.'],
    'sunrise'  => ['Sunrise',  'Soft orange-tinted canvas, friendly and energetic.'],
    'midnight' => ['Midnight', 'Dark mode: charcoal surfaces with glowing orange.'],
];
const SITE_FONTSETS = [
    'studio'    => ['Studio',    'Bricolage Grotesque + Figtree: confident and modern.', 'Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Figtree:wght@400;500;600;700;800'],
    'editorial' => ['Editorial', 'Fraunces + Figtree: refined serif headlines.',         'Fraunces:opsz,wght@9..144,500..800&family=Figtree:wght@400;500;600;700;800'],
    'tech'      => ['Tech',      'Space Grotesk + DM Sans: engineered and precise.',     'Space+Grotesk:wght@500..700&family=DM+Sans:opsz,wght@9..40,400..700'],
];
const SITE_CORNERS = ['soft' => 'Soft (default)', 'sharp' => 'Sharp', 'round' => 'Extra round'];

const ADMIN_SCHEMES = [
    'ember'    => ['Ember',    'Charcoal sidebar, orange highlights (default).'],
    'light'    => ['Light',    'White sidebar and bar, easy on the eyes.'],
    'midnight' => ['Midnight', 'Deep black with orange accents.'],
    'sunrise'  => ['Sunrise',  'Brand orange sidebar.'],
];

function app_pick(string $v, array $allowed, string $default): string { return array_key_exists($v, $allowed) ? $v : $default; }
function site_theme(): string    { return app_pick(eget('site_theme'), SITE_THEMES, 'ember'); }
function site_fontset(): string  { return app_pick(eget('site_fontset'), SITE_FONTSETS, 'studio'); }
function site_corners(): string  { return app_pick(eget('site_corners'), SITE_CORNERS, 'soft'); }
function site_body_attrs(): string {
    return ' data-theme="' . e(site_theme()) . '" data-fontset="' . e(site_fontset()) . '" data-corners="' . e(site_corners()) . '"';
}
function site_fonts_link(): string {
    return '<link href="https://fonts.googleapis.com/css2?family=' . SITE_FONTSETS[site_fontset()][2] . '&display=swap" rel="stylesheet">';
}
function admin_scheme(): string {
    $id = (int)($_SESSION['admin']['id'] ?? 0);
    $mine = $id ? eget('adm_scheme_' . $id) : '';
    return app_pick($mine !== '' ? $mine : eget('adm_scheme_default'), ADMIN_SCHEMES, 'ember');
}
