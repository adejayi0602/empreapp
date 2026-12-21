<?php
/* Cohorts, weekly top achievers, challenge winners, cohort-end winners and the mail queue behind them. */

const JUDGING = ['completion' => 'Everyone who completes it earns the badge', 'graded' => 'Highest score (the owner grades each entry)', 'votes' => 'Most votes (students vote for the best entry)', 'activity' => 'Most course activity (course challenges)'];
const BADGE_EMOJIS = ['🏆', '🥇', '🥈', '🥉', '🏅', '🎖️', '👑', '⭐', '🌟', '✨', '💎', '🔥', '🚀', '🎯', '💡', '🧠', '💪', '🦾', '⚡', '🎓', '📚', '📝', '💻', '🛠️', '🧩', '🔬', '🎨', '🎬', '🎵', '📸', '✍️', '❤️', '💞', '💌', '🤝', '🙏', '🕊️', '🌱', '🌍', '🌈', '☀️', '🌙', '🦁', '🦅', '🐝', '🏃', '🧘', '🥗', '💧', '🍀', '💰', '📈', '🧭', '⛰️', '🎉', '🎁', '🏁'];

function engage_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS cohorts(id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, start_date TEXT, end_date TEXT, finish_date TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS challenge_votes(id INTEGER PRIMARY KEY, challenge_id INTEGER NOT NULL, entry_id INTEGER NOT NULL, voter_id INTEGER NOT NULL, created_at TEXT, UNIQUE(challenge_id, voter_id));
    CREATE TABLE IF NOT EXISTS weekly_awards(id INTEGER PRIMARY KEY, week_start TEXT NOT NULL UNIQUE, week_end TEXT, student_id INTEGER, score REAL, board TEXT, prize TEXT, announced_at TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS broadcast_queue(id INTEGER PRIMARY KEY, kind TEXT, ref TEXT, email TEXT NOT NULL, name TEXT, subject TEXT, headline TEXT, body TEXT, btn TEXT, path TEXT, tone TEXT, pill TEXT, sent_at TEXT, UNIQUE(kind, ref, email));
    CREATE TABLE IF NOT EXISTS cohort_results(cohort TEXT PRIMARY KEY, declared_at TEXT, board TEXT);
    ");
    learn_add_cols($pdo, 'challenges', ['judging' => "TEXT DEFAULT 'completion'", 'winners' => 'INTEGER DEFAULT 1', 'declared_at' => 'TEXT']);
    learn_add_cols($pdo, 'challenge_entries', ['score' => 'REAL', 'winner' => 'INTEGER DEFAULT 0']);
    learn_add_cols($pdo, 'reactions', ['created_at' => 'TEXT']);
    if (!$pdo->query("SELECT 1 FROM settings WHERE k='cohorts_seeded'")->fetch()) {
        $pdo->exec("INSERT OR IGNORE INTO settings(k,v) VALUES('cohorts_seeded','1')");
        $lab = trim((string)($pdo->query("SELECT v FROM settings WHERE k='cohort_label'")->fetchColumn() ?: 'Cohort 1, 2027'));
        if ($lab !== '') $pdo->prepare("INSERT OR IGNORE INTO cohorts(name,start_date,end_date,created_at) VALUES(?,?,?,?)")->execute([$lab, '2026-12-23', '2027-01-30', date('Y-m-d H:i:s')]);
        foreach ($pdo->query("SELECT DISTINCT cohort FROM enrollments WHERE cohort<>''")->fetchAll(PDO::FETCH_COLUMN) as $c) $pdo->prepare("INSERT OR IGNORE INTO cohorts(name,created_at) VALUES(?,?)")->execute([$c, date('Y-m-d H:i:s')]);
    }
}

/* ------------------------------------------------------------------ cohorts */
function cohort_list(): array { return q("SELECT c.*, (SELECT COUNT(DISTINCT e.student_id) FROM enrollments e WHERE e.cohort=c.name) members FROM cohorts c ORDER BY COALESCE(NULLIF(c.start_date,''),'9999') DESC, c.id DESC"); }
function cohort_for_date(string $date): string {
    $d = substr($date, 0, 10);
    return (string)qv("SELECT name FROM cohorts WHERE COALESCE(start_date,'')<>'' AND COALESCE(end_date,'')<>'' AND ? BETWEEN start_date AND end_date ORDER BY start_date DESC LIMIT 1", [$d]);
}
function cohort_default_for_new(): string { return cohort_for_date(date('Y-m-d')) ?: lcfg('cohort_label'); }
function cohort_set_student(int $sid, string $name): int { $st = db()->prepare("UPDATE enrollments SET cohort=? WHERE student_id=?"); $st->execute([$name, $sid]); return $st->rowCount(); }
/** Puts every enrolment into the cohort whose entry window contains its application date. $all=false leaves anyone already placed in a listed cohort alone. */
function cohort_auto_assign(bool $all = false): int {
    $known = array_column(q("SELECT name FROM cohorts"), 'name', 'name'); $n = 0;
    foreach (q("SELECT id, cohort, applied_at FROM enrollments WHERE applied_at IS NOT NULL AND applied_at<>''") as $e) {
        $c = cohort_for_date($e['applied_at']); if ($c === '' || $c === $e['cohort']) continue;
        if (!$all && $e['cohort'] !== '' && isset($known[$e['cohort']])) continue;
        run("UPDATE enrollments SET cohort=? WHERE id=?", [$c, $e['id']]); $n++;
    }
    return $n;
}
function cohort_members(string $name): array {
    return q("SELECT s.id, s.name, s.email, s.student_code, MIN(e.applied_at) applied, GROUP_CONCAT(DISTINCT c.title) courses FROM enrollments e JOIN students s ON s.id=e.student_id LEFT JOIN courses c ON c.id=e.course_id WHERE e.cohort=? GROUP BY s.id ORDER BY s.name", [$name]);
}

/* ------------------------------------------------------------------ achiever score (weekly face, cohort winners) */
/** Stats for one student between $from (inclusive) and $to (exclusive); null means no limit. */
function achiever_stats(int $sid, ?string $from = null, ?string $to = null): array {
    $rg = function (string $col) use ($from, $to): array { $s = ''; $p = []; if ($from) { $s .= " AND $col>=?"; $p[] = $from; } if ($to) { $s .= " AND $col<?"; $p[] = $to; } return [$s, $p]; };
    [$s1, $p1] = $rg('x.submitted_at');
    $subs = (int)qv("SELECT COUNT(*) FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id WHERE e.student_id=? AND x.submitted_at IS NOT NULL$s1", array_merge([$sid], $p1));
    [$s2, $p2] = $rg('x.graded_at');
    $gr = q("SELECT x.score, w.max_score FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id JOIN work_items w ON w.id=x.work_item_id WHERE e.student_id=? AND x.status='Graded' AND x.score IS NOT NULL$s2", array_merge([$sid], $p2));
    $pcts = array_map(fn($r) => 100 * (float)$r['score'] / max(0.0001, (float)$r['max_score']), $gr); $sum = array_sum($pcts); $avg = $pcts ? $sum / count($pcts) : 0;
    [$s3, $p3] = $rg('awarded_at'); $badges = (int)qv("SELECT COUNT(*) FROM badges WHERE student_id=? AND kind<>'weekly'$s3", array_merge([$sid], $p3));
    [$s4, $p4] = $rg('created_at');
    $posts = (int)qv("SELECT COUNT(*) FROM posts WHERE who_type='s' AND who_id=? AND parent_id IS NULL AND deleted=0$s4", array_merge([$sid], $p4));
    $replies = (int)qv("SELECT COUNT(*) FROM posts WHERE who_type='s' AND who_id=? AND parent_id IS NOT NULL AND deleted=0$s4", array_merge([$sid], $p4));
    $react = (int)qv("SELECT COUNT(*) FROM reactions WHERE who_type='s' AND who_id=?$s4", array_merge([$sid], $p4));
    $comm = $posts * COMMUNITY_POINTS['post'] + $replies * COMMUNITY_POINTS['reply'] + $react * COMMUNITY_POINTS['reaction'];
    return ['subs' => $subs, 'graded' => count($gr), 'avg' => round($avg, 1), 'badges' => $badges, 'comm' => $comm, 'score' => round($badges * 10 + $subs * 5 + $sum / 10 + $comm, 1)];
}
function achiever_line(array $s): string { return $s['subs'] . ' submission' . ($s['subs'] === 1 ? '' : 's') . ($s['graded'] ? ', ' . $s['avg'] . '% average grade' : '') . ', ' . $s['badges'] . ' badge' . ($s['badges'] === 1 ? '' : 's') . ', ' . $s['comm'] . ' community points'; }
function active_students(?string $cohort = null): array {
    if ($cohort !== null) return q("SELECT DISTINCT s.id, s.name, s.email FROM students s JOIN enrollments e ON e.student_id=s.id WHERE e.cohort=? AND e.status IN ('Active','Completed') AND COALESCE(s.self_deactivated,0)=0", [$cohort]);
    return q("SELECT DISTINCT s.id, s.name, s.email FROM students s JOIN enrollments e ON e.student_id=s.id WHERE e.status IN ('Active','Completed') AND COALESCE(s.self_deactivated,0)=0");
}
function achiever_board(array $students, ?string $from, ?string $to, int $top = 10): array {
    $rows = []; foreach ($students as $s) { $st = achiever_stats((int)$s['id'], $from, $to); if ($st['score'] > 0) $rows[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'email' => $s['email']] + $st; }
    usort($rows, fn($a, $b) => [$b['score'], $a['name']] <=> [$a['score'], $b['name']]); return array_slice($rows, 0, $top);
}

/* ------------------------------------------------------------------ mail queue */
function broadcast_queue_add(string $kind, string $ref, array $to, string $subject, string $headline, string $body, string $btn, string $path, string $tone = 'good', string $pill = 'Celebration'): int {
    $n = 0; $st = db()->prepare("INSERT OR IGNORE INTO broadcast_queue(kind,ref,email,name,subject,headline,body,btn,path,tone,pill) VALUES(?,?,?,?,?,?,?,?,?,?,?)");
    foreach ($to as $r) { if (empty($r['email'])) continue; $st->execute([$kind, $ref, strtolower($r['email']), $r['name'] ?? '', $subject, $headline, $body, $btn, $path, $tone, $pill]); $n += $st->rowCount(); }
    if ($n) save_setting('eng_next', '0'); return $n;
}
function broadcast_flush(int $max = 15): int {
    $sent = 0;
    foreach (q("SELECT * FROM broadcast_queue WHERE sent_at IS NULL ORDER BY id LIMIT " . (int)$max) as $r) {
        run("UPDATE broadcast_queue SET sent_at=? WHERE id=?", [now(), $r['id']]);   // mark first so a slow send can never be repeated
        $first = explode(' ', trim((string)$r['name']))[0] ?: 'there';
        learn_mail($r['email'], $r['subject'], $r['headline'], str_replace('{first}', $first, $r['body']), $r['btn'], $r['path'], $r['tone'], $r['pill']); $sent++;
    }
    return $sent;
}
function staff_recipients(): array { return q("SELECT name,email FROM admins WHERE active=1 AND COALESCE(status,'active')='active'"); }

/* ------------------------------------------------------------------ weekly face of the Academy */
function weekly_on(): bool { return eget('weekly_enabled') !== '0'; }
function weekly_last_week(): string { return date('Y-m-d', strtotime('monday this week') - 7 * 86400); }
function weekly_board(string $weekStart, int $top = 10): array { return achiever_board(active_students(), $weekStart . ' 00:00:00', date('Y-m-d', strtotime($weekStart) + 7 * 86400) . ' 00:00:00', $top); }
function weekly_latest(): ?array { $r = q1("SELECT w.*, s.name, s.photo FROM weekly_awards w JOIN students s ON s.id=w.student_id WHERE w.student_id IS NOT NULL ORDER BY w.week_start DESC LIMIT 1"); return $r ?: null; }
/** Works out the week's winner, awards the badge and queues the announcement. Returns false when that week was already done. */
function weekly_declare(string $weekStart, bool $force = false): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) return false;
    $old = q1("SELECT * FROM weekly_awards WHERE week_start=?", [$weekStart]);
    if ($old && !$force) return false;
    $end = date('Y-m-d', strtotime($weekStart) + 6 * 86400); $board = weekly_board($weekStart); $prize = trim(eget('weekly_prize'));
    $win = $board[0] ?? null;
    if ($old) run("DELETE FROM weekly_awards WHERE id=?", [$old['id']]);
    run("INSERT INTO weekly_awards(week_start,week_end,student_id,score,board,prize,announced_at,created_at) VALUES(?,?,?,?,?,?,?,?)", [$weekStart, $end, $win['id'] ?? null, $win['score'] ?? 0, json_encode($board), $prize, now(), now()]);
    if (!$win) return true;
    $code = 'face_' . $weekStart; $when = dt($weekStart, 'j M') . ' – ' . dt($end, 'j M Y');
    db()->prepare("INSERT OR IGNORE INTO badges(student_id,kind,name,emoji,code,category,cohort,note,awarded_at) VALUES(?,'weekly','Face of the Week','🌟',?, 'weekly',?,?,?)")->execute([$win['id'], $code, student_cohort((int)$win['id']), 'Week of ' . $when, now()]);
    log_act('student', (int)$win['id'], 'Face of Empre Academy: week of ' . $when);
    $lines = ''; foreach (array_slice($board, 0, 5) as $i => $r) $lines .= ($i + 1) . '. ' . $r['name'] . ' (' . achiever_line($r) . ")\n";
    $fname = explode(' ', trim($win['name']))[0];
    $recips = []; if (eget('weekly_mail_students') !== '0') $recips = array_merge($recips, active_students()); if (eget('weekly_mail_staff') !== '0') $recips = array_merge($recips, staff_recipients());
    $recips = array_values(array_filter($recips, fn($r) => strtolower($r['email']) !== strtolower($win['email'])));
    broadcast_queue_add('weekly_win', $weekStart, [['email' => $win['email'], 'name' => $win['name']]], '🌟 You are the Face of Empre Academy this week!', 'You are this week\'s star, ' . $fname . '! 🌟',
        "Hello {first},\n\nCongratulations! Out of everyone at Empre Academy, you had the strongest week ($when): " . achiever_line($win) . ".\n\nYou are our Face of Empre Academy and the \"Face of the Week\" badge is now in your Achievements." . ($prize !== '' ? "\n\nYour prize: $prize" : '') . "\n\nKeep shining!", 'See my achievements', 'student-profile.php?tab=achievements', 'good', 'Face of the Week');
    broadcast_queue_add('weekly', $weekStart, $recips, '🌟 Face of Empre Academy this week: ' . $win['name'], 'Meet this week\'s Face of Empre Academy 🌟',
        "Hello {first},\n\nThe Face of Empre Academy for the week of $when is {$win['name']}! " . achiever_line($win) . ".\n\nThis week's top achievers:\n$lines" . ($prize !== '' ? "\nPrize: $prize\n" : '') . "\nCongratulations to everyone who showed up. Your turn could be next!", 'See the leaderboard', 'student-dash.php', 'good', 'Weekly winner');
    return true;
}

/* ------------------------------------------------------------------ challenge winners */
function challenge_course_activity(int $sid, int $courseId, ?string $from, ?string $to): float {
    $p = [$sid, $courseId]; $s = ''; if ($from) { $s .= ' AND x.submitted_at>=?'; $p[] = $from; } if ($to) { $s .= ' AND x.submitted_at<?'; $p[] = $to; }
    $rows = q("SELECT x.score, x.status, w.max_score FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id JOIN work_items w ON w.id=x.work_item_id WHERE e.student_id=? AND e.course_id=? AND x.submitted_at IS NOT NULL$s", $p);
    $pts = 0.0; foreach ($rows as $r) { $pts += 5; if ($r['status'] === 'Graded' && $r['score'] !== null) $pts += 10 * (float)$r['score'] / max(0.0001, (float)$r['max_score']); } return round($pts, 1);
}
/** Entries ranked by the challenge's judging method: [entry row + value + label]. */
function challenge_ranking(array $ch): array {
    $rows = q("SELECT x.*, s.name sname FROM challenge_entries x JOIN students s ON s.id=x.student_id WHERE x.challenge_id=? AND x.status='Approved'", [$ch['id']]);
    foreach ($rows as &$r) {
        $m = $ch['judging'] ?? 'completion';
        if ($m === 'graded') { $r['value'] = (float)($r['score'] ?? 0); $r['label'] = $r['score'] === null ? 'not graded' : rtrim(rtrim(number_format((float)$r['score'], 1), '0'), '.') . ' / 100'; }
        elseif ($m === 'votes') { $r['value'] = (float)qv("SELECT COUNT(*) FROM challenge_votes WHERE entry_id=?", [$r['id']]); $r['label'] = (int)$r['value'] . ' vote' . ((int)$r['value'] === 1 ? '' : 's'); }
        elseif ($m === 'activity') { $to = $ch['due_date'] ? date('Y-m-d', strtotime($ch['due_date']) + 86400) : null; $r['value'] = $ch['course_id'] ? challenge_course_activity((int)$r['student_id'], (int)$ch['course_id'], substr((string)$ch['created_at'], 0, 10), $to) : 0.0; $r['label'] = $r['value'] . ' activity points'; }
        else { $r['value'] = 0.0; $r['label'] = ''; }
    } unset($r);
    usort($rows, fn($a, $b) => [$b['value'], $a['created_at']] <=> [$a['value'], $b['created_at']]); return $rows;
}
function challenge_declare(int $id, ?int $by = null): array {
    $ch = q1("SELECT * FROM challenges WHERE id=?", [$id]); if (!$ch || $ch['declared_at'] || ($ch['judging'] ?? 'completion') === 'completion') return [];
    $rank = challenge_ranking($ch); $n = max(1, (int)$ch['winners']); $win = [];
    foreach ($rank as $i => $r) { if ($r['value'] <= 0) break; if ($i < $n || (count($win) && $r['value'] == end($win)['value'])) $win[] = $r; else break; }
    foreach ($win as $r) {
        run("UPDATE challenge_entries SET winner=1 WHERE id=?", [$r['id']]);
        badge_award_challenge((int)$id, (int)$r['student_id'], $r['enrollment_id'] ? (int)$r['enrollment_id'] : null, $by, 'Winner: ' . $ch['title']);
        $st = q1("SELECT name,email FROM students WHERE id=?", [$r['student_id']]);
        learn_mail($st['email'], '🏆 You won the challenge: ' . $ch['title'], 'You won! ' . ($ch['badge_emoji'] ?: '🏆'), "Congratulations, " . explode(' ', $st['name'])[0] . "! You won the challenge \"{$ch['title']}\" (" . $r['label'] . ") and earned the badge \"" . ($ch['badge_name'] ?: $ch['title']) . "\".", 'See my badges', 'student-profile.php?tab=achievements', 'good', 'Challenge winner');
    }
    run("UPDATE challenges SET declared_at=? WHERE id=?", [now(), $id]);
    $names = implode(', ', array_map(fn($r) => $r['sname'], $win)); $wid = array_column($win, 'student_id');
    foreach ($rank as $r) if (!in_array($r['student_id'], $wid)) { $st = q1("SELECT name,email FROM students WHERE id=?", [$r['student_id']]);
        learn_mail($st['email'], 'Results: ' . $ch['title'], 'The results are in', "Thank you for taking part in \"{$ch['title']}\", " . explode(' ', $st['name'])[0] . "!" . ($names !== '' ? " The winner" . (count($win) > 1 ? 's are ' : ' is ') . "$names." : ' There was no winner this time.') . " Well done for completing it.", 'See challenges', 'student-profile.php?tab=achievements', 'info', 'Challenge'); }
    log_act('challenge', $id, 'Winners declared: ' . ($names ?: 'none')); return $win;
}
function challenge_autodeclare(): void {
    foreach (q("SELECT id FROM challenges WHERE status='live' AND declared_at IS NULL AND COALESCE(judging,'completion')<>'completion' AND COALESCE(due_date,'')<>'' AND due_date<?", [date('Y-m-d')]) as $c) challenge_declare((int)$c['id'], null);
}
function challenge_winners(int $id): array { return q("SELECT s.name FROM challenge_entries x JOIN students s ON s.id=x.student_id WHERE x.challenge_id=? AND x.winner=1 ORDER BY s.name", [$id]); }
function emoji_picker_html(string $inputId): string {
    $h = '<div class="emo-pick" style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px;max-height:96px;overflow:auto;border:1px solid #eee;border-radius:10px;padding:6px;background:#fff">';
    foreach (BADGE_EMOJIS as $em) $h .= '<button type="button" title="Use this emoji" onclick="document.getElementById(\'' . $inputId . '\').value=this.textContent" style="font-size:20px;border:0;background:none;cursor:pointer;padding:2px 5px;border-radius:8px">' . $em . '</button>';
    return $h . '</div>';
}

/* ------------------------------------------------------------------ cohort-end winners */
function cohort_overall_board(string $cohort, int $top = 10): array { return achiever_board(active_students($cohort), null, null, $top); }
function cohort_declare(string $cohort, bool $force = false): bool {
    $old = q1("SELECT * FROM cohort_results WHERE cohort=?", [$cohort]); if ($old && !$force) return false;
    $board = cohort_overall_board($cohort, 10); run("INSERT OR REPLACE INTO cohort_results(cohort,declared_at,board) VALUES(?,?,?)", [$cohort, now(), json_encode($board)]);
    if (!$board) return true;
    $slots = [['overall', 'Overall Winner', trim(eget('prize_overall')), '🥇', 'Cohort Champion'], ['runner', 'Runner-up', trim(eget('prize_runner')), '🥈', 'Cohort Runner-up']]; $lines = ''; $names = [];
    foreach ($slots as $i => [$cat, $title, $note, $emo, $bname]) {
        $w = $board[$i] ?? null; if (!$w) continue; $names[] = $w; $lines .= "$emo $title: {$w['name']} (" . achiever_line($w) . ")\n";
        run("DELETE FROM prizes WHERE cohort=? AND category=?", [$cohort, $cat]);
        run("INSERT INTO prizes(cohort,category,student_id,title,note,awarded_by,awarded_at) VALUES(?,?,?,?,?,?,?)", [$cohort, $cat, $w['id'], $title, $note, 'Empre Academy', now()]);
        db()->prepare("INSERT OR IGNORE INTO badges(student_id,kind,name,emoji,code,category,cohort,note,awarded_at) VALUES(?,'weekly',?,?,?, 'weekly',?,?,?)")->execute([$w['id'], $bname, $emo, 'cohort_' . $cat . '_' . md5($cohort), $cohort, $cohort, now()]);
        broadcast_queue_add('cohort_win', $cohort . '|' . $cat, [['email' => $w['email'], 'name' => $w['name']]], "$emo You are the $title of $cohort!", "Congratulations, $title! $emo", "Hello {first},\n\nYou finished $cohort as the $title of Empre Academy: " . achiever_line($w) . ".\n\n" . ($note !== '' ? "Your prize: $note\n\n" : '') . "We will be in touch about how to collect it. Thank you for everything you put into this cohort.", 'See my achievements', 'student-profile.php?tab=achievements', 'good', $title);
    }
    $skip = array_map(fn($w) => strtolower($w['email']), $names);
    $recips = array_values(array_filter(array_merge(active_students($cohort), staff_recipients()), fn($r) => !in_array(strtolower($r['email']), $skip)));
    broadcast_queue_add('cohort_end', $cohort, $recips, "🏆 $cohort winners: celebrate with us!", "$cohort: meet our winners 🏆", "Hello {first},\n\n$cohort has come to an end, and we are proud of every student. Here are our top achievers:\n\n$lines\nCongratulations to them, and thank you to everyone who learned, taught and supported along the way.", 'Celebrate with us', 'student-dash.php', 'good', 'Cohort winners');
    return true;
}

/* ------------------------------------------------------------------ the quiet background tick */
function engage_tick(): void {
    if (PHP_SAPI === 'cli' || time() < (int)eget('eng_next')) return;
    save_setting('eng_next', (string)(time() + 300));
    try {
        if (weekly_on() && time() >= strtotime('monday this week 07:00')) { $w = weekly_last_week(); if (!q1("SELECT 1 FROM weekly_awards WHERE week_start=?", [$w]) && (int)qv("SELECT COUNT(*) FROM enrollments WHERE status IN ('Active','Completed')")) weekly_declare($w); }
        if (eget('cohort_end_auto') !== '0') foreach (q("SELECT name FROM cohorts WHERE COALESCE(finish_date,'')<>'' AND finish_date<?", [date('Y-m-d')]) as $c) if (!q1("SELECT 1 FROM cohort_results WHERE cohort=?", [$c['name']])) cohort_declare($c['name']);
        challenge_autodeclare();
        if (broadcast_flush(15) > 0 || q1("SELECT 1 FROM broadcast_queue WHERE sent_at IS NULL LIMIT 1")) save_setting('eng_next', (string)(time() + 30));
    } catch (Throwable $e) { error_log('engage_tick: ' . $e->getMessage()); }
}

/** Reads any key straight from the settings table (the core settings() list only knows the built-in keys). */
function eget(string $k): string { $v = qv("SELECT v FROM settings WHERE k=?", [$k]); return $v === null || $v === false ? '' : (string)$v; }

/** The "Face of Empre Academy" celebration card shown on the student dashboard. */
function face_card_html(): string {
    $w = weekly_latest(); $out = '';
    if ($w && strtotime($w['week_end']) > time() - 14 * 86400) {
        $board = json_decode((string)$w['board'], true) ?: []; $when = dt($w['week_start'], 'j M') . ' – ' . dt($w['week_end'], 'j M Y');
        $out .= '<div class="sd-card face-card" style="background:linear-gradient(135deg,#fff7ea,#fff);border:1px solid #f5d9a8"><div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap"><div style="font-size:46px">🌟</div><div style="flex:1;min-width:220px"><div class="muted small" style="text-transform:uppercase;letter-spacing:.06em;font-weight:700">Face of Empre Academy · ' . e($when) . '</div><h2 style="margin:2px 0 4px">' . e($w['name']) . '</h2><div class="muted small">' . e(isset($board[0]) ? achiever_line($board[0]) : '') . '</div>' . ($w['prize'] ? '<div class="small" style="margin-top:4px">🎁 Prize: <b>' . e($w['prize']) . '</b></div>' : '') . '</div>';
        if (count($board) > 1) { $out .= '<div style="min-width:200px"><div class="muted small" style="font-weight:700;margin-bottom:4px">This week\'s top achievers</div>'; foreach (array_slice($board, 0, 5) as $i => $r) $out .= '<div class="small">' . ($i + 1) . '. ' . e(preg_replace('/^(\S+)\s.*?(\S)\S*$/u', '$1 $2.', $r['name'])) . ' <span class="muted">· ' . e((string)$r['score']) . ' pts</span></div>'; $out .= '</div>'; }
        $out .= '</div></div>';
    }
    $cr = q1("SELECT * FROM cohort_results WHERE declared_at>? ORDER BY declared_at DESC LIMIT 1", [date('Y-m-d H:i:s', time() - 30 * 86400)]);
    if ($cr) { $b = json_decode((string)$cr['board'], true) ?: []; if ($b) $out .= '<div class="sd-card" style="border:1px solid #f5d9a8;background:#fffaf0"><h2 style="margin:0 0 6px">🏆 ' . e($cr['cohort']) . ' winners</h2><p style="margin:0">🥇 <b>' . e($b[0]['name']) . '</b>' . (isset($b[1]) ? ' &nbsp;·&nbsp; 🥈 <b>' . e($b[1]['name']) . '</b>' : '') . '</p><p class="muted small" style="margin:4px 0 0">Congratulations to our overall winner' . (isset($b[1]) ? ' and runner-up' : '') . '!</p></div>'; }
    return $out;
}
