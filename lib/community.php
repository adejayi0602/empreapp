<?php
/** Empre Acad Community: announcements + channels where students, tutors and staff talk. */
const CM_EMOJIS = ['👍', '❤️', '😂', '🎉', '🔥', '👏'];
const CM_IMG = ['png', 'jpg', 'jpeg'];

function community_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS channels(
        id INTEGER PRIMARY KEY, slug TEXT UNIQUE, name TEXT NOT NULL, emoji TEXT DEFAULT '💬', description TEXT DEFAULT '', kind TEXT DEFAULT 'custom',
        course_id INTEGER, staff_only INTEGER DEFAULT 0, sort INTEGER DEFAULT 100, archived INTEGER DEFAULT 0, created_at TEXT);
    CREATE TABLE IF NOT EXISTS posts(
        id INTEGER PRIMARY KEY, channel_id INTEGER NOT NULL REFERENCES channels(id) ON DELETE CASCADE, parent_id INTEGER, who_type TEXT NOT NULL, who_id INTEGER NOT NULL,
        body TEXT, image TEXT, image_name TEXT, pinned INTEGER DEFAULT 0, deleted INTEGER DEFAULT 0, ann_id INTEGER, created_at TEXT);
    CREATE INDEX IF NOT EXISTS posts_ch ON posts(channel_id, parent_id, id);
    CREATE TABLE IF NOT EXISTS reactions(post_id INTEGER NOT NULL, who_type TEXT NOT NULL, who_id INTEGER NOT NULL, emoji TEXT NOT NULL, PRIMARY KEY(post_id, who_type, who_id, emoji));
    CREATE TABLE IF NOT EXISTS post_reports(post_id INTEGER NOT NULL, who_type TEXT NOT NULL, who_id INTEGER NOT NULL, created_at TEXT, PRIMARY KEY(post_id, who_type, who_id));
    CREATE TABLE IF NOT EXISTS channel_reads(who_type TEXT NOT NULL, who_id INTEGER NOT NULL, channel_id INTEGER NOT NULL, last_post_id INTEGER DEFAULT 0, PRIMARY KEY(who_type, who_id, channel_id));
    CREATE TABLE IF NOT EXISTS announcements(
        id INTEGER PRIMARY KEY, title TEXT NOT NULL, body TEXT, audience TEXT DEFAULT 'all', course_id INTEGER, pinned INTEGER DEFAULT 0, author_id INTEGER, created_at TEXT);
    CREATE TABLE IF NOT EXISTS ann_reads(ann_id INTEGER NOT NULL, who_type TEXT NOT NULL, who_id INTEGER NOT NULL, PRIMARY KEY(ann_id, who_type, who_id));");
    learn_add_cols($pdo, 'students', ['community_muted' => 'INTEGER DEFAULT 0']);
    learn_add_cols($pdo, 'announcements', ['ticker' => 'INTEGER DEFAULT 0', 't_paused' => 'INTEGER DEFAULT 0', 't_until' => 'TEXT']);
    if (!(int)$pdo->query("SELECT COUNT(*) FROM channels")->fetchColumn()) {
        $ins = $pdo->prepare("INSERT INTO channels(slug,name,emoji,description,kind,sort,created_at) VALUES(?,?,?,?,?,?,?)");
        foreach ([['announcements', 'Announcements', '📣', 'Official news from the Empre team. Read, react and stay in the loop.', 'announce', 1],
                  ['general', 'General', '💬', 'Say hi, ask questions and chat with everyone in the Academy.', 'general', 2],
                  ['fun-zone', 'Fun Zone', '🎉', 'Memes, music, wins, jokes and good vibes. Keep it kind.', 'fun', 3]] as $c)
            $ins->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], date('Y-m-d H:i:s')]);
    }
}
/** One channel per course (created automatically, named after the course). */
function community_sync_courses(): void {
    $emo = ['full stack' => '💻', 'data' => '📊', 'ai' => '🤖', 'devops' => '⚙️', 'cloud' => '☁️', 'cyber' => '🛡️', 'support' => '🛠️', 'design' => '🎨', 'mobile' => '📱', 'product' => '🧭'];
    foreach (q("SELECT id,title FROM courses") as $c) {
        $e = '📚'; foreach ($emo as $k => $v) if (stripos($c['title'], $k) !== false) { $e = $v; break; }
        $ch = q1("SELECT id,name FROM channels WHERE kind='course' AND course_id=?", [$c['id']]);
        if (!$ch) run("INSERT OR IGNORE INTO channels(slug,name,emoji,description,kind,course_id,sort,created_at) VALUES(?,?,?,?,?,?,?,?)",
            ['course-' . $c['id'], $c['title'], $e, 'Course room for ' . $c['title'] . ' students and tutors: share progress, ask for help, swap tips.', 'course', $c['id'], 50, now()]);
        elseif ($ch['name'] !== $c['title']) run("UPDATE channels SET name=? WHERE id=?", [$c['title'], $ch['id']]);
    }
}

/** Who is looking: an active student, or staff with teaching access. null = not allowed in. */
function cm_viewer(): ?array {
    static $v = false; if ($v !== false) return $v; $v = null;
    $s = function_exists('student_user') ? student_user() : null;
    if ($s && $s['activated_at'] && $s['status'] !== 'Withdrawn') {
        $v = ['t' => 's', 'id' => (int)$s['id'], 'name' => $s['name'], 'role' => 'student', 'mod' => false, 'muted' => !empty($s['community_muted']), 'row' => $s,
              'courses' => array_map('intval', array_column(q("SELECT course_id FROM enrollments WHERE student_id=? AND status IN ('Active','Completed')", [$s['id']]), 'course_id'))];
        return $v;
    }
    require_once __DIR__ . '/admin_ui.php';
    $a = admin_user();
    if ($a && teach_level() !== '') {
        $v = ['t' => 'a', 'id' => (int)$a['id'], 'name' => $a['name'], 'role' => $a['role'], 'mod' => in_array($a['role'], ['super_admin', 'moderator'], true), 'muted' => false, 'row' => $a, 'courses' => my_course_ids()];
    }
    return $v;
}
function cm_is_staff(?array $v): bool { return $v && $v['t'] === 'a'; }
function cm_can_see(array $v, array $ch): bool {
    if ($ch['archived'] && !$v['mod']) return false;
    if ($ch['kind'] === 'course') return $v['mod'] || in_array((int)$ch['course_id'], $v['courses'], true);
    return true;
}
function cm_can_post(array $v, array $ch): bool {
    if ($v['muted'] || !cm_can_see($v, $ch) || $ch['archived']) return false;
    if ($ch['kind'] === 'announce' || $ch['staff_only']) return $v['mod'];
    return true;
}
function cm_channels(array $v): array {
    return array_values(array_filter(q("SELECT * FROM channels ORDER BY sort, name"), fn($c) => cm_can_see($v, $c)));
}
function cm_label(string $t, int $id, string $role = ''): array {   // [display name, badge, colour class, photo?]
    static $c = [];
    $k = "$t$id"; if (isset($c[$k])) return $c[$k];
    if ($t === 's') {
        $s = q1("SELECT name,photo FROM students WHERE id=?", [$id]); $p = preg_split('/\s+/', trim($s['name'] ?? 'Student'));
        return $c[$k] = [$p[0] . (isset($p[1]) ? ' ' . mb_substr(end($p), 0, 1) . '.' : ''), '🎓 Student', 'stu', !empty($s['photo'])];
    }
    $a = q1("SELECT name,role FROM admins WHERE id=?", [$id]); $r = $a['role'] ?? 'staff';
    $b = ['super_admin' => ['👑 Empre Team', 'adm'], 'moderator' => ['🛡️ Moderator', 'mod'], 'tutor' => ['🧑‍🏫 Tutor', 'tut'], 'manager' => ['🧭 Staff', 'mod']][$r] ?? ['🧭 Staff', 'mod'];
    return $c[$k] = [$a['name'] ?? 'Empre Team', $b[0], $b[1], false];
}
function cm_avatar(string $t, int $id, int $size = 40): string {
    [$n, , $cls, $ph] = cm_label($t, $id); $st = 'width:' . $size . 'px;height:' . $size . 'px';
    if ($ph) return '<img class="cm-av" style="' . $st . '" src="community-file.php?t=av&amp;s=' . $id . '" alt="" loading="lazy">';
    $ini = strtoupper(mb_substr($n, 0, 1) . (preg_match('/\s(\S)/u', $n, $m) ? $m[1] : '')); return '<span class="cm-av ph ' . $cls . '" style="' . $st . ';font-size:' . (int)($size / 2.6) . 'px">' . e($ini) . '</span>';
}
function cm_text(string $s): string {
    $h = e($s);
    $h = preg_replace('~(https?://[^\s<]+[^\s<.,;:!?)\]])~u', '<a href="$1" target="_blank" rel="noopener nofollow ugc">$1</a>', $h);
    return nl2br($h);
}
function cm_unread(array $v): array {   // channel_id => count of unseen posts by others
    $out = [];
    $rd = []; foreach (q("SELECT channel_id,last_post_id FROM channel_reads WHERE who_type=? AND who_id=?", [$v['t'], $v['id']]) as $r) $rd[$r['channel_id']] = (int)$r['last_post_id'];
    foreach (cm_channels($v) as $c) {
        $n = (int)qv("SELECT COUNT(*) FROM posts WHERE channel_id=? AND parent_id IS NULL AND deleted=0 AND id>? AND NOT(who_type=? AND who_id=?)", [$c['id'], $rd[$c['id']] ?? 0, $v['t'], $v['id']]);
        if ($n) $out[$c['id']] = $n;
    }
    return $out;
}
function cm_mark_read(array $v, int $chId): void {
    $max = (int)qv("SELECT COALESCE(MAX(id),0) FROM posts WHERE channel_id=?", [$chId]);
    run("INSERT INTO channel_reads(who_type,who_id,channel_id,last_post_id) VALUES(?,?,?,?) ON CONFLICT(who_type,who_id,channel_id) DO UPDATE SET last_post_id=excluded.last_post_id", [$v['t'], $v['id'], $chId, $max]);
}

/** Announcements this person may see (newest, pinned first). */
function ann_for(array $v, int $limit = 50): array {
    if ($v['t'] === 's') { $cids = $v['courses'] ?: [0]; $in = implode(',', $cids);
        $w = "(audience IN ('all','students') OR (audience='course' AND course_id IN ($in)))"; }
    else if ($v['mod']) $w = '1=1';
    else { $in = implode(',', $v['courses'] ?: [0]); $w = "(audience IN ('all','tutors') OR (audience='course' AND course_id IN ($in)))"; }
    return q("SELECT a.*, c.title ctitle, ad.name aname FROM announcements a LEFT JOIN courses c ON c.id=a.course_id LEFT JOIN admins ad ON ad.id=a.author_id WHERE $w ORDER BY a.pinned DESC, a.id DESC LIMIT " . (int)$limit);
}
function ann_unread(array $v): int {
    $n = 0; foreach (ann_for($v, 100) as $a) if (!q1("SELECT 1 FROM ann_reads WHERE ann_id=? AND who_type=? AND who_id=?", [$a['id'], $v['t'], $v['id']])) $n++;
    return $n;
}
function ann_audience_label(array $a): string {
    return ['all' => '🌍 Everyone', 'students' => '🎓 Students', 'tutors' => '🧑‍🏫 Tutors'][$a['audience']] ?? ('📚 ' . ($a['ctitle'] ?: 'Course'));
}
/** Create an announcement, mirror it into the right channel and optionally email the audience. */
function ann_create(int $adminId, string $title, string $body, string $aud, ?int $courseId, bool $pin, bool $email): int {
    run("INSERT INTO announcements(title,body,audience,course_id,pinned,author_id,created_at) VALUES(?,?,?,?,?,?,?)", [$title, $body, $aud, $courseId, $pin ? 1 : 0, $adminId, now()]);
    $id = (int)db()->lastInsertId(); community_sync_courses();
    $ch = $aud === 'course' ? q1("SELECT id FROM channels WHERE kind='course' AND course_id=?", [$courseId]) : (in_array($aud, ['all', 'students'], true) ? q1("SELECT id FROM channels WHERE kind='announce'") : null);
    if ($ch) run("INSERT INTO posts(channel_id,who_type,who_id,body,pinned,ann_id,created_at) VALUES(?,?,?,?,?,?,?)", [$ch['id'], 'a', $adminId, '📣 ' . $title . "\n\n" . $body, $pin ? 1 : 0, $id, now()]);
    if ($email) {
        $to = [];
        if (in_array($aud, ['all', 'students'], true)) foreach (q("SELECT email FROM students WHERE activated_at IS NOT NULL AND status!='Withdrawn' AND email!=''") as $r) $to[] = $r['email'];
        if (in_array($aud, ['all', 'tutors'], true)) foreach (q("SELECT email FROM admins WHERE role='tutor' AND active=1") as $r) $to[] = $r['email'];
        if ($aud === 'course') {
            foreach (q("SELECT s.email FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.course_id=? AND e.status='Active'", [$courseId]) as $r) $to[] = $r['email'];
            foreach (q("SELECT a.email FROM tutor_courses t JOIN admins a ON a.id=t.admin_id WHERE t.course_id=? AND a.active=1", [$courseId]) as $r) $to[] = $r['email'];
        }
        foreach (array_unique(array_filter($to)) as $em) learn_mail($em, 'Announcement: ' . $title, $title, $body, 'Open Empre Acad Community', 'community.php', 'info', 'Announcement');
    }
    return $id;
}

function cm_react_bar(array $p, array $v): string {
    $rows = q("SELECT emoji, COUNT(*) n, MAX(CASE WHEN who_type=? AND who_id=? THEN 1 ELSE 0 END) mine FROM reactions WHERE post_id=? GROUP BY emoji", [$v['t'], $v['id'], $p['id']]);
    $by = []; foreach ($rows as $r) $by[$r['emoji']] = $r;
    $o = '<div class="cm-react">';
    foreach (CM_EMOJIS as $em) { $r = $by[$em] ?? null;
        $o .= '<form method="post" class="cm-f"><input type="hidden" name="_csrf" value="' . e($_SESSION['csrf'] ?? '') . '"><input type="hidden" name="do" value="react"><input type="hidden" name="p" value="' . (int)$p['id'] . '"><input type="hidden" name="emoji" value="' . e($em) . '">' .
            '<button class="cm-chip' . ($r && $r['mine'] ? ' on' : '') . ($r ? '' : ' ghost') . '" title="React ' . e($em) . '">' . e($em) . ($r ? ' <b>' . (int)$r['n'] . '</b>' : '') . '</button></form>'; }
    return $o . '</div>';
}
function cm_post_html(array $p, array $v, array $ch, bool $reply = false): string {
    [$name, $badge, $cls] = cm_label($p['who_type'], (int)$p['who_id']);
    $own = $p['who_type'] === $v['t'] && (int)$p['who_id'] === $v['id'];
    $canMod = $v['mod'] || ($v['t'] === 'a' && $ch['kind'] === 'course' && in_array((int)$ch['course_id'], $v['courses'], true));
    $csrf = '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf'] ?? '') . '"><input type="hidden" name="p" value="' . (int)$p['id'] . '">';
    $act = function (string $do, string $label, string $conf = '') use ($csrf) { return '<form method="post" class="cm-f"' . ($conf ? ' data-confirm="' . e($conf) . '"' : '') . '>' . $csrf . '<input type="hidden" name="do" value="' . $do . '"><button class="cm-lnk">' . $label . '</button></form>'; };
    $o = '<article class="cm-post' . ($reply ? ' cm-reply' : '') . ($p['pinned'] ? ' pinned' : '') . ' r-' . $cls . '" id="p' . (int)$p['id'] . '">' . cm_avatar($p['who_type'], (int)$p['who_id'], $reply ? 32 : 42) . '<div class="cm-main">';
    $o .= '<div class="cm-head"><b>' . e($name) . '</b><span class="cm-badge ' . $cls . '">' . e($badge) . '</span><time title="' . e(dt($p['created_at'], 'd M Y, H:i')) . '">' . e(ago($p['created_at'])) . '</time>' . ($p['pinned'] ? '<span class="cm-pin">📌 Pinned</span>' : '') . '</div>';
    if ($p['deleted']) return $o . '<p class="cm-gone">🚫 This message was removed.</p></div></article>';
    $o .= '<div class="cm-body">' . cm_text((string)$p['body']) . '</div>';
    if ($p['image']) $o .= '<a href="community-file.php?t=img&amp;p=' . (int)$p['id'] . '" target="_blank" rel="noopener"><img class="cm-img" src="community-file.php?t=img&amp;p=' . (int)$p['id'] . '" alt="' . e($p['image_name'] ?: 'Image') . '" loading="lazy"></a>';
    $o .= cm_react_bar($p, $v) . '<div class="cm-acts">';
    if (!$reply && $ch['kind'] !== 'announce' && cm_can_post($v, $ch)) $o .= '<button type="button" class="cm-lnk" data-reply="' . (int)$p['id'] . '">💬 Reply</button>';
    if ($canMod && !$reply) $o .= $act('pin', $p['pinned'] ? '📌 Unpin' : '📌 Pin');
    if (!$own) $o .= $act('report', '🚩 Report', 'Report this message to the moderators?');
    if ($own || $canMod) $o .= $act('delete', '🗑️ Delete', 'Delete this message?');
    if ($v['mod'] && $p['who_type'] === 's' && !$own) { $mu = (int)qv("SELECT community_muted FROM students WHERE id=?", [$p['who_id']]); $o .= $act('mute', $mu ? '🔊 Unmute' : '🔇 Mute', $mu ? '' : 'Stop this student from posting in the community?'); }
    if ($v['mod']) { $rc = (int)qv("SELECT COUNT(*) FROM post_reports WHERE post_id=?", [$p['id']]); if ($rc) $o .= '<span class="cm-flag">🚩 ' . $rc . ' report' . ($rc > 1 ? 's' : '') . '</span>'; }
    return $o . '</div></div></article>';
}


/* ---------------------------------------------------------------- scrolling ticker
 * Placement codes everywhere: 0 = not in the ticker, 1 = website, 2 = partner portal, 3 = both. */
const TICKER_WHERE = [0 => 'Only in the announcements section', 1 => 'Website only', 2 => 'Partner portal only', 3 => 'Website and partner portal'];
const TICKER_AUTO = ['open' => 'Portal opening date', 'close' => 'Application closing date', 'late' => 'Late registration deadline', 'orient' => 'Scholarship start (orientation)', 'lecture' => 'Start of lectures'];
function ticker_auto_where(string $k): int { $v = qv("SELECT v FROM settings WHERE k=?", ['tk_' . $k]); return ($v === false || $v === null || $v === '') ? 3 : max(0, min(3, (int)$v)); }
/** The messages to scroll for 'site' or 'partner'. */
function ticker_items(string $where): array {
    $bit = $where === 'partner' ? 2 : 1; $out = []; $today = date('Y-m-d'); $fmt = fn($d) => dt($d, 'j F Y');
    foreach (q("SELECT title FROM announcements WHERE ticker>0 AND t_paused=0 AND (t_until IS NULL OR t_until='' OR t_until>=?) AND (ticker & ?)>0 ORDER BY pinned DESC, id DESC LIMIT 6", [$today, $bit]) as $r) $out[] = '📣 ' . $r['title'];
    $on = fn($k) => (ticker_auto_where($k) & $bit) > 0;
    if (function_exists('sch')) {
        $o = sch('open_date'); $c = sch('close_date'); $l = sch('late_close_date'); $dates = sch('dates_on') === '1';
        if ($dates && $o && $today < $o && $on('open')) $out[] = '🎓 Scholarship portal opens ' . $fmt($o);
        if ($dates && $c && $today >= $o && $today <= $c && $on('close')) $out[] = '⏳ Scholarship applications are open · closing ' . $fmt($c);
        if ($dates && $l && $today > $c && $today <= $l && $on('late')) $out[] = '⏰ Late registration open until ' . $fmt($l);
        if ($dates && $c && $today < $o && $on('close')) $out[] = '🔒 Applications close ' . $fmt($c);
        $or = trim(sch('orientation')); if ($or !== '' && $on('orient')) $out[] = '🚀 Scholarship starts · orientation ' . $or;
        $lec = sch('lecture_date'); if ($lec && $today <= $lec && $on('lecture')) $out[] = '📚 Lectures start ' . $fmt($lec);
    }
    return $out;
}
/** The strip itself. Safe to call anywhere: prints nothing when there is nothing to show. */
function ticker_html(string $where): void {
    $items = ticker_items($where); if (!$items) return;
    $txt = implode('', array_map(fn($i) => '<span class="tk-i">' . e($i) . '</span>', $items)); $key = substr(md5(implode('|', $items) . date('Y-m-d')), 0, 8);
    $secs = max(22, (int)(array_sum(array_map('mb_strlen', $items)) * 0.28));
    echo '<style>.tk{background:#373434;color:#F77F00;position:relative;overflow:hidden;font-weight:700;font-size:14px;line-height:1;border-bottom:1px solid #4a4545}.tk-view{overflow:hidden;white-space:nowrap;padding:10px 46px 10px 0}.tk-track{display:inline-block;padding-left:100%;animation:tkmove ' . $secs . 's linear -' . round($secs * 0.12, 1) . 's infinite}.tk:hover .tk-track,.tk:focus-within .tk-track{animation-play-state:paused}.tk-i{display:inline-block;padding:0 22px}.tk-i+.tk-i:before{content:"•";color:#fff;margin-right:44px;margin-left:-22px;opacity:.6}'
        . '.tk-x{position:absolute;right:0;top:0;bottom:0;width:42px;border:0;background:linear-gradient(90deg,transparent,#373434 40%);color:#fff;font-size:16px;cursor:pointer}@keyframes tkmove{from{transform:translateX(0)}to{transform:translateX(-100%)}}'
        . '@media (prefers-reduced-motion:reduce){.tk-view{white-space:normal}.tk-track{animation:none;padding-left:16px}}</style>'
        . '<div class="tk" id="tk" role="region" aria-label="News and key dates"><div class="tk-view"><div class="tk-track">' . $txt . '</div></div><button class="tk-x" type="button" aria-label="Hide this banner">✕</button></div>'
        . '<script>(function(){var b=document.getElementById("tk"),k="tk_' . $key . '";try{if(localStorage.getItem(k)){b.style.display="none";return}}catch(e){}b.querySelector(".tk-x").onclick=function(){b.style.display="none";try{localStorage.setItem(k,"1")}catch(e){}}})();</script>';
}
