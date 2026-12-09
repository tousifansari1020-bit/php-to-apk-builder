<?php
/* MIST — self-hosted music streaming in one file. Run: php -S localhost:8000 (php.ini: upload_max_filesize / post_max_size >= MAX_MB) */
const MAX_MB = 100;
const RATE = 0.004; /* SIMULATED revenue per play (USD). Demo only: no real money is ever paid. */
const IMG = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
const MIME = ['mp3'=>'audio/mpeg','m4a'=>'audio/mp4','aac'=>'audio/aac','wav'=>'audio/wav','ogg'=>'audio/ogg','opus'=>'audio/ogg','flac'=>'audio/flac'];
$D = __DIR__.'/mist_data'; $U = "$D/audio"; $DB = "$D/songs.php"; $UF = "$D/users.php"; @mkdir("$D/ud", 0700, true); @mkdir("$D/sess", 0700, true); @mkdir("$D/nt", 0700, true);
@mkdir($U, 0755, true);
if (!is_file("$D/.htaccess")) file_put_contents("$D/.htaccess", "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>");
function out($x, $c = 200) { http_response_code($c); header('Content-Type: application/json'); echo json_encode($x); exit; }
/* JSON stores are saved as .php files behind a one-line guard so they can never be downloaded directly. */
const HDR = "<?php http_response_code(404);exit; ?>\n";
function jget($file) { $t = @file_get_contents($file); if ($t === false) return []; if (strncmp($t, '<?php', 5) === 0) $t = substr($t, strpos($t, "\n") + 1); return json_decode($t, true) ?: []; }
function jmut($file, $fn, $list = true) { $f = fopen($file, 'c+'); flock($f, LOCK_EX); $t = stream_get_contents($f); if (strncmp($t, '<?php', 5) === 0) $t = substr($t, strpos($t, "\n") + 1); $s = json_decode($t, true) ?: []; $r = $fn($s); rewind($f); ftruncate($f, 0); fwrite($f, HDR.json_encode($list ? array_values($s) : $s)); fclose($f); return $r; }
function mutate($fn) { global $DB; return jmut($DB, $fn); }
function songs() { global $DB; return jget($DB); }
function can($s) { global $ME, $UID; return $ME && (!empty($ME['admin']) || (($s['owner'] ?? null) === $UID)); }
function pub($s) { global $UID, $UN; $s['lrc'] = !empty($s['lyrics']) ? 1 : 0; $s['fmt'] = strtoupper($s['ext'] ?? ''); $s['pub'] = (int)($s['pub'] ?? 0); $s['by'] = $UID ? ($UN[$s['owner'] ?? ''] ?? '') : ''; $s['own'] = ($UID && ($s['owner'] ?? null) === $UID) ? 1 : 0; $s['mine'] = can($s) ? 1 : 0; if (empty($s['mine'])) unset($s['d']); unset($s['ext'], $s['lyrics'], $s['owner']); return $s; }
function visible($s) { global $UID; return (int)($s['pub'] ?? 0) <= time() || ($UID && ($s['owner'] ?? null) === $UID); }
function vsongs() { return array_values(array_filter(songs(), 'visible')); }
function chs() { global $D; return jget("$D/channels.php"); }
function chById($id) { foreach (chs() as $c) if ($c['id'] === $id) return $c; return null; }
function chByName($n) { $n = mb_strtolower(trim((string)$n)); foreach (chs() as $c) if (mb_strtolower($c['name']) === $n) return $c; return null; }
function cleanLinks($t) { $o = []; foreach (preg_split('/\R/', (string)$t) as $l) { $l = trim($l); if ($l !== '' && strlen($l) <= 200 && preg_match('~^https?://~i', $l) && filter_var($l, FILTER_VALIDATE_URL)) $o[] = $l; if (count($o) >= 5) break; } return $o; }
function chView($c, $full = false) { global $UID, $UN; $v = ['id' => $c['id'], 'name' => $c['name'], 'bio' => $c['bio'] ?? '', 'links' => $c['links'] ?? [], 'status' => $c['status'], 'img' => (int)($c['img'] ?? 0), 'mine' => $c['owner'] === $UID ? 1 : 0]; if ($full || $c['owner'] === $UID) $v += ['proof' => $c['proof'] ?? '', 'note' => $c['note'] ?? '', 'pay' => array_slice($c['payouts'] ?? [], -10), 'paid' => round(array_sum(array_column($c['payouts'] ?? [], 'amount')), 2)]; if ($full) $v += ['owner' => $UN[$c['owner']] ?? '', 'created' => $c['created']]; return $v; }
function cmPurge($sid) { global $D; jmut("$D/comments.php", function (&$l) use ($sid) { $l = array_values(array_filter($l, fn($c) => $c['song'] !== $sid)); }); }
function notify($uid, $text) { global $D; jmut("$D/nt/$uid.php", function (&$l) use ($text) { array_unshift($l, ['id' => bin2hex(random_bytes(3)), 't' => time(), 'text' => $text, 'read' => 0]); $l = array_slice($l, 0, 50); }); }
function takedown($chid) { global $U; $n = 0; mutate(function (&$s) use ($chid, $U, &$n) { $keep = []; foreach ($s as $x) { if (($x['ch'] ?? '') === $chid) { @unlink("$U/{$x['id']}.{$x['ext']}"); foreach (glob("$U/{$x['id']}.cover.*") ?: [] as $o) @unlink($o); cmPurge($x['id']); $n++; } else $keep[] = $x; } $s = $keep; }); return $n; }
function uview($u) { return ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'admin' => !empty($u['admin']), 'created' => $u['created']]; }
function udata($uid) { global $D; $d = jget("$D/ud/$uid.php") ?: []; $d += ['likes' => [], 'plays' => [], 'recent' => [], 'pls' => [], 'subs' => []]; $d['plays'] = (object)$d['plays']; return $d; }
function udsave($uid, $d) { global $D; jmut("$D/ud/$uid.php", function (&$s) use ($d) { $s = $d; }, false); }
function meOut() { global $CSRF, $ME, $UID; return ['csrf' => $CSRF, 'user' => $ME ? uview($ME) : null, 'data' => $ME ? udata($UID) : null]; }
function loginAs($u) { global $CSRF, $UID, $ME; session_start(); session_regenerate_id(true); $_SESSION['uid'] = $u['id']; $CSRF = $_SESSION['csrf'] = bin2hex(random_bytes(16)); session_write_close(); $UID = $u['id']; $ME = $u; }
function rl($key, $add = 0, $max = 8, $win = 600) { global $D; return jmut("$D/rl.php", function (&$m) use ($key, $add, $max, $win) { $t = time(); foreach ($m as $k => $v) if ($v['t'] < $t - 3600) unset($m[$k]); $e = $m[$key] ?? ['n' => 0, 't' => $t]; if ($e['t'] < $t - $win) $e = ['n' => 0, 't' => $t]; $ok = $e['n'] < $max; $e['n'] += $add; $m[$key] = $e; return $ok; }, false); }
function rlclear($key) { global $D; jmut("$D/rl.php", function (&$m) use ($key) { unset($m[$key]); }, false); }
function cleanData($d) {
  $hex = fn($x) => preg_match('/^[a-f0-9]{6,20}$/', (string)$x);
  $ids = fn($a, $n) => array_slice(array_values(array_unique(array_filter(array_map('strval', (array)$a), $hex))), 0, $n);
  $plays = []; foreach ((array)($d['plays'] ?? []) as $k => $v) if ($hex($k)) $plays[(string)$k] = max(0, min(100000, (int)$v));
  $pls = []; foreach (array_slice((array)($d['pls'] ?? []), 0, 100) as $p) if (is_array($p)) $pls[] = ['id' => preg_replace('/[^a-z0-9]/i', '', (string)($p['id'] ?? '')) ?: bin2hex(random_bytes(4)), 'name' => mb_substr(strip_tags((string)($p['name'] ?? 'Playlist')), 0, 60), 'ids' => $ids($p['ids'] ?? [], 2000)];
  $subs = []; foreach (array_slice((array)($d['subs'] ?? []), 0, 500) as $x) if (is_array($x) && !empty($x['a'])) $subs[] = ['a' => mb_substr(strip_tags((string)$x['a']), 0, 100), 't' => (int)($x['t'] ?? 0), 'seen' => (int)($x['seen'] ?? 0)];
  return ['likes' => $ids($d['likes'] ?? [], 5000), 'plays' => $plays, 'recent' => $ids($d['recent'] ?? [], 30), 'pls' => $pls, 'subs' => $subs];
}
function saveCover($id, $f) { global $U; if (!$f || $f['error'] !== 0) return 0; $e = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)); if (!isset(IMG[$e]) || $f['size'] > 5242880 || !@getimagesize($f['tmp_name'])) return 0; foreach (glob("$U/$id.cover.*") as $o) @unlink($o); return move_uploaded_file($f['tmp_name'], "$U/$id.cover.$e") ? time() : 0; }

/* Recommendation: content-based taste profile (plays, likes, recency, seed) over genre/artist/album,
   blended with popularity, freshness, novelty and a daily jitter, then greedy diversity re-ranking. */
function recommend($all, $p, $seed, $n) {
  $by = []; foreach ($all as $s) $by[$s['id']] = $s; $w = [];
  $add = function ($id, $x) use (&$w, $by) { if (isset($by[$id])) $w[$id] = ($w[$id] ?? 0) + $x; };
  foreach ($p['plays'] ?? [] as $id => $c) $add($id, log(1 + (int)$c));
  foreach ($p['likes'] ?? [] as $id) $add($id, 3);
  foreach (array_values($p['recent'] ?? []) as $i => $id) $add($id, 2 * pow(.9, $i));
  if ($seed) $add($seed, 8);
  $F = fn($s) => ['g:'.mb_strtolower($s['genre']) => 1, 'a:'.mb_strtolower($s['artist']) => 1.4, 'l:'.mb_strtolower($s['album']) => .6];
  $prof = []; foreach ($w as $id => $x) foreach ($F($by[$id]) as $k => $t) $prof[$k] = ($prof[$k] ?? 0) + $x * $t;
  foreach ($p['subs'] ?? [] as $sa) { $k = 'a:'.mb_strtolower((string)$sa); $prof[$k] = ($prof[$k] ?? 0) + 4; }
  $mx = max($prof ?: [1]); $maxp = max(array_column($all, 'plays') ?: [0]); $now = time(); $c = [];
  foreach ($all as $s) {
    if ($s['id'] === $seed) continue;
    $sim = 0; $best = ''; $bv = 0;
    foreach ($F($s) as $k => $t) { $v = ($prof[$k] ?? 0) / $mx; $sim += $v * $t / 3; if ($v * $t > $bv) { $bv = $v * $t; $best = $k; } }
    $pop = log(1 + $s['plays']) / log(2 + $maxp); $fr = exp(-($now - $s['added']) / 2592000);
    $nov = 1 / (1 + ($p['plays'][$s['id']] ?? 0)); $j = (crc32(date('Ymd').$s['id']) % 100) / 1250;
    $sc = .5 * $sim + .15 * $pop + .1 * $fr + .2 * $nov + $j;
    $why = !$bv ? ($fr > .5 ? 'New in the library' : 'Popular here') : ($best[0] === 'a' ? 'More from '.$s['artist'] : ($best[0] === 'g' ? 'Because you like '.$s['genre'] : 'From '.$s['album']));
    $c[] = ['s' => pub($s) + ['why' => $why], 'sc' => $sc];
  }
  $o = [];
  while ($c && count($o) < $n) {
    foreach ($c as &$x) { $pen = 0; foreach ($o as $y) { if ($y['artist'] === $x['s']['artist']) $pen += .12; if ($y['genre'] === $x['s']['genre']) $pen += .04; } $x['m'] = $x['sc'] - $pen; } unset($x);
    usort($c, fn($a, $b) => $b['m'] <=> $a['m']); $o[] = array_shift($c)['s'];
  }
  return $o;
}

if (!is_file($DB) && is_file("$D/songs.json")) { rename("$D/songs.json", $DB); jmut($DB, function (&$s) {}); }
$CSRF = ''; $UID = null; $ME = null; $UN = []; $A0 = $_GET['api'] ?? '';
if ($A0 && !in_array($A0, ['manifest', 'icon', 'sw'])) {
  ini_set('session.use_strict_mode', 1); ini_set('session.gc_maxlifetime', 2592000); session_save_path("$D/sess"); session_name('mist');
  $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
  session_set_cookie_params(['lifetime' => 2592000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
  session_start(); if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
  $CSRF = $_SESSION['csrf']; $SUID = $_SESSION['uid'] ?? null; session_write_close(); /* release the lock so audio streaming never blocks other requests */
  foreach (jget($UF) as $u) { $UN[$u['id']] = $u['name']; if ($SUID && $u['id'] === $SUID) { $ME = $u; $UID = $u['id']; } }
}
if ($a = $_GET['api'] ?? null) {
  $find = fn($id) => current(array_filter(songs(), fn($s) => $s['id'] === $id)) ?: null;
  /* ---- accounts ---- */
  $open = ['manifest', 'icon', 'sw'];
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($a, $open) && ($CSRF === '' || !hash_equals($CSRF, $_SERVER['HTTP_X_CSRF'] ?? ''))) out(['error' => 'Session expired. Please reload the page.'], 403);
  $IP = $_SERVER['REMOTE_ADDR'] ?? '0';
  if ($a === 'me') out(meOut());
  if ($a === 'signup') {
    $name = trim(strip_tags($_POST['name'] ?? '')); $em = strtolower(trim($_POST['email'] ?? '')); $pw = (string)($_POST['password'] ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 30) out(['error' => 'Name must be 2 to 30 characters'], 400);
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) out(['error' => 'Enter a valid email address'], 400);
    if (strlen($pw) < 8 || strlen($pw) > 128) out(['error' => 'Password must be 8 to 128 characters'], 400);
    if (!rl("s:$IP", 1, 10, 3600)) out(['error' => 'Too many sign-ups from this network. Try again later.'], 429);
    $id = bin2hex(random_bytes(6)); $h = password_hash($pw, PASSWORD_DEFAULT);
    $new = null;
    $ok = jmut($UF, function (&$u) use ($id, $name, $em, $h, &$new) { foreach ($u as $x) if ($x['email'] === $em) return false; $new = ['id' => $id, 'name' => $name, 'email' => $em, 'hash' => $h, 'admin' => !$u, 'created' => time()]; $u[] = $new; return true; });
    if (!$ok) out(['error' => 'An account with this email already exists. Try logging in.'], 409);
    $imp = json_decode($_POST['import'] ?? '', true); if (is_array($imp)) udsave($id, cleanData($imp));
    loginAs($new); $UN[$id] = $name; out(meOut());
  }
  if ($a === 'login') {
    $em = strtolower(trim($_POST['email'] ?? '')); $pw = (string)($_POST['password'] ?? '');
    if (!rl("l:$IP", 0)) out(['error' => 'Too many failed attempts. Try again in a few minutes.'], 429);
    $u = null; foreach (jget($UF) as $x) if ($x['email'] === $em) $u = $x;
    if (!$u || !password_verify($pw, $u['hash'])) { rl("l:$IP", 1); usleep(400000); out(['error' => 'Incorrect email or password'], 401); }
    rlclear("l:$IP"); loginAs($u); out(meOut());
  }
  if ($a === 'logout') { session_start(); $_SESSION = []; session_destroy(); out(['ok' => 1]); }
  if (!$UID && !in_array($a, array_merge($open, ['list', 'stream', 'cover', 'avatar']))) out(['error' => 'Please log in', 'auth' => 1], 401);
  if ($a === 'avatar') { $id = preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? ''); $g = glob("$U/ch$id.cover.*"); if (!$g) { http_response_code(404); exit; } header('Content-Type: '.IMG[pathinfo($g[0], PATHINFO_EXTENSION)]); header('Cache-Control: public,max-age=31536000'); readfile($g[0]); exit; }
  if ($a === 'chcreate') {
    $n = mb_substr(trim(strip_tags($_POST['name'] ?? '')), 0, 60); if (mb_strlen($n) < 2) out(['error' => 'Artist name must be at least 2 characters'], 400);
    if (empty($_POST['rights'])) out(['error' => 'Please confirm you own the rights to the music you will release'], 400);
    $id = bin2hex(random_bytes(5)); $img = !empty($_FILES['avatar']) ? saveCover("ch$id", $_FILES['avatar']) : 0;
    $c = ['id' => $id, 'owner' => $UID, 'name' => $n, 'bio' => mb_substr(trim(strip_tags($_POST['bio'] ?? '')), 0, 600), 'links' => cleanLinks($_POST['links'] ?? ''), 'proof' => mb_substr(trim(strip_tags($_POST['proof'] ?? '')), 0, 800), 'status' => !empty($ME['admin']) ? 'verified' : 'pending', 'note' => '', 'img' => $img, 'created' => time()];
    $ok = jmut("$D/channels.php", function (&$l) use ($c) { foreach ($l as $x) if ($x['owner'] === $c['owner'] || mb_strtolower($x['name']) === mb_strtolower($c['name'])) return false; $l[] = $c; return true; });
    if (!$ok) { foreach (glob("$U/ch$id.cover.*") ?: [] as $o) @unlink($o); out(['error' => 'You already have a channel, or that artist name is taken'], 409); }
    if ($c['status'] === 'pending') foreach (jget($UF) as $ad) if (!empty($ad['admin'])) notify($ad['id'], "New artist channel request: {$c['name']} (from {$ME['name']})");
    out(chView($c));
  }
  if ($a === 'chupdate') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $c = chById($id); if (!$c || ($c['owner'] !== $UID && empty($ME['admin']))) out(['error' => 'Not allowed'], 403); if ($c['status'] === 'terminated' && empty($ME['admin'])) out(['error' => 'This channel was terminated by an admin'], 403);
    $u = ['bio' => mb_substr(trim(strip_tags($_POST['bio'] ?? '')), 0, 600), 'links' => cleanLinks($_POST['links'] ?? '')];
    if (!empty($_FILES['avatar'])) { $v = saveCover("ch$id", $_FILES['avatar']); if (!$v) out(['error' => 'Use a JPG, PNG, WebP or GIF under 5 MB'], 400); $u['img'] = $v; }
    if ($c['status'] === 'rejected' && $c['owner'] === $UID) { $u['status'] = 'pending'; $u['note'] = ''; }
    jmut("$D/channels.php", function (&$l) use ($id, $u) { foreach ($l as &$x) if ($x['id'] === $id) $x = $u + $x; }); out(chView(chById($id)));
  }
  if ($a === 'cmlist') {
    $sid = preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? ''); $s = $find($sid); if (!$s || !visible($s)) out(['error' => 'Song not found'], 404); $res = [];
    foreach (jget("$D/comments.php") as $c) if ($c['song'] === $sid) $res[] = ['id' => $c['id'], 'parent' => $c['parent'], 'name' => $UN[$c['user']] ?? $c['name'], 'text' => $c['text'], 't' => $c['t'], 'likes' => count($c['likes']), 'liked' => in_array($UID, $c['likes'], true) ? 1 : 0, 'canDel' => ($c['user'] === $UID || can($s)) ? 1 : 0, 'owner' => (($s['owner'] ?? '') !== '' && $s['owner'] === $c['user']) ? 1 : 0];
    out(['comments' => $res]);
  }
  if ($a === 'cmpost') {
    $sid = preg_replace('/[^a-f0-9]/', '', $_POST['song'] ?? ''); $s = $find($sid); if (!$s || !visible($s)) out(['error' => 'Song not found'], 404);
    $text = mb_substr(preg_replace("/\n{3,}/", "\n\n", strip_tags(trim(str_replace("\r", '', (string)($_POST['text'] ?? ''))))), 0, 500);
    if ($text === '') out(['error' => 'Write something first'], 400);
    if (!rl("cm:$UID", 1, 8, 60)) out(['error' => 'You are commenting too fast. Wait a minute and try again.'], 429);
    $parent = preg_replace('/[^a-f0-9]/', '', $_POST['parent'] ?? ''); $par = null;
    if ($parent !== '') { foreach (jget("$D/comments.php") as $c) if ($c['id'] === $parent && $c['song'] === $sid) $par = $c; if (!$par) out(['error' => 'The comment you replied to no longer exists'], 404); if ($par['parent'] !== '') $parent = $par['parent']; }
    $new = ['id' => bin2hex(random_bytes(5)), 'song' => $sid, 'user' => $UID, 'name' => $ME['name'], 'text' => $text, 't' => time(), 'parent' => $parent, 'likes' => []];
    jmut("$D/comments.php", function (&$l) use ($new) { $l[] = $new; if (count($l) > 20000) $l = array_slice($l, -20000); });
    if ($par && $par['user'] !== $UID) notify($par['user'], "{$ME['name']} replied to your comment on “{$s['title']}”");
    if (($s['owner'] ?? '') !== '' && $s['owner'] !== $UID && (!$par || $par['user'] !== $s['owner'])) notify($s['owner'], "{$ME['name']} commented on “{$s['title']}”");
    out(['ok' => 1, 'id' => $new['id']]);
  }
  if ($a === 'cmlike') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $res = null;
    jmut("$D/comments.php", function (&$l) use ($id, $UID, &$res) { foreach ($l as &$c) if ($c['id'] === $id) { $i = array_search($UID, $c['likes'], true); if ($i === false) $c['likes'][] = $UID; else array_splice($c['likes'], $i, 1); $res = ['likes' => count($c['likes']), 'liked' => $i === false ? 1 : 0]; } });
    if (!$res) out(['error' => 'Comment not found'], 404); out($res);
  }
  if ($a === 'cmdel') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $c = null; foreach (jget("$D/comments.php") as $x) if ($x['id'] === $id) $c = $x; if (!$c) out(['error' => 'Comment not found'], 404);
    $s = $find($c['song']); if ($c['user'] !== $UID && !($s && can($s)) && empty($ME['admin'])) out(['error' => 'Not allowed'], 403);
    jmut("$D/comments.php", function (&$l) use ($id) { $l = array_values(array_filter($l, fn($x) => $x['id'] !== $id && $x['parent'] !== $id)); }); out(['ok' => 1]);
  }
  if ($a === 'chpayout') {
    $c = null; foreach (chs() as $x) if ($x['owner'] === $UID) $c = $x; if (!$c || $c['status'] !== 'verified') out(['error' => 'Only verified artist channels can request payouts'], 403);
    $method = in_array($_POST['method'] ?? '', ['PayPal', 'Bank transfer', 'UPI'], true) ? $_POST['method'] : 'PayPal';
    if (!rl("po:$UID", 1, 5, 3600)) out(['error' => 'Too many payout requests. Try again later.'], 429);
    $plays = 0; foreach (songs() as $x) if (($x['ch'] ?? '') === $c['id'] || (($x['owner'] ?? '') === $UID && mb_strtolower($x['artist']) === mb_strtolower($c['name']))) $plays += (int)$x['plays'];
    $bal = round($plays * RATE - array_sum(array_column($c['payouts'] ?? [], 'amount')), 2);
    if ($bal < 1) out(['error' => 'You need at least $1.00 available to request a payout'], 400);
    $e = ['t' => time(), 'amount' => $bal, 'method' => $method, 'ref' => 'SIM-' . strtoupper(bin2hex(random_bytes(3)))]; $cid = $c['id'];
    jmut("$D/channels.php", function (&$l) use ($cid, $e) { foreach ($l as &$x) if ($x['id'] === $cid) { $x['payouts'][] = $e; if (count($x['payouts']) > 100) $x['payouts'] = array_slice($x['payouts'], -100); } });
    notify($UID, 'Simulated payout of $' . number_format($bal, 2) . " via $method (ref {$e['ref']}). No real money was sent."); out(['ok' => 1, 'amount' => $bal, 'ref' => $e['ref']]);
  }
  if ($a === 'notesread') { jmut("$D/nt/$UID.php", function (&$l) { foreach ($l as &$x) $x['read'] = 1; }); out(['ok' => 1]); }
  if ($a === 'chreview') {
    if (empty($ME['admin'])) out(['error' => 'Admins only'], 403); $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $dec = $_POST['decision'] ?? '';
    if (!in_array($dec, ['approve', 'reject', 'terminate', 'reinstate'], true)) out(['error' => 'Bad decision'], 400);
    $c = chById($id); if (!$c) out(['error' => 'Channel not found'], 404); $st = $c['status'];
    if (($dec === 'approve' && !in_array($st, ['pending', 'rejected'])) || ($dec === 'reject' && $st !== 'pending') || ($dec === 'terminate' && $st !== 'verified') || ($dec === 'reinstate' && $st !== 'terminated')) out(['error' => 'That action does not apply to this channel'], 400);
    $note = mb_substr(trim(strip_tags($_POST['note'] ?? '')), 0, 300); $new = ['approve' => 'verified', 'reinstate' => 'verified', 'reject' => 'rejected', 'terminate' => 'terminated'][$dec];
    jmut("$D/channels.php", function (&$l) use ($id, $new, $note, $dec) { foreach ($l as &$x) if ($x['id'] === $id) { $x['status'] = $new; $x['note'] = in_array($dec, ['approve', 'reinstate']) ? '' : $note; } });
    $removed = ($dec === 'terminate' && !empty($_POST['takedown'])) ? takedown($id) : 0; $n = $c['name']; $why = $note !== '' ? " Reason: $note" : '';
    notify($c['owner'], ['approve' => "Your Official Artist Channel “$n” was approved. You can now release music.", 'reinstate' => "Your Official Artist Channel “$n” was reinstated.", 'reject' => "Your Official Artist Channel request for “$n” was not approved.$why", 'terminate' => "Your Official Artist Channel “$n” was terminated by an admin.$why".($removed ? " $removed ".($removed > 1 ? 'songs were' : 'song was').' removed.' : '')][$dec]);
    out(['ok' => 1, 'removed' => $removed]);
  }
  if ($a === 'chdelete') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); $c = chById($id); if (!$c || ($c['owner'] !== $UID && empty($ME['admin']))) out(['error' => 'Not allowed'], 403); if ($c['status'] === 'terminated' && empty($ME['admin'])) out(['error' => 'A terminated channel can only be removed by an admin'], 403);
    jmut("$D/channels.php", function (&$l) use ($id) { $l = array_values(array_filter($l, fn($x) => $x['id'] !== $id)); });
    foreach (glob("$U/ch$id.cover.*") ?: [] as $o) @unlink($o);
    mutate(function (&$s) use ($id) { foreach ($s as &$x) if (($x['ch'] ?? '') === $id) $x['ch'] = ''; }); out(['ok' => 1]);
  }
  if ($a === 'relpub') {
    $rel = preg_replace('/[^a-f0-9]/', '', $_POST['rel'] ?? ''); $t = (int)($_POST['pub'] ?? 0); if ($t <= time() + 30) $t = 0; if ($t > time() + 366 * 86400) out(['error' => 'Release date is too far away (1 year maximum)'], 400);
    $adm = !empty($ME['admin']);
    $n = mutate(function (&$s) use ($rel, $t, $UID, $adm) { $n = 0; foreach ($s as &$x) if ($rel && ($x['rel'] ?? '') === $rel && (($x['owner'] ?? '') === $UID || $adm)) { $x['pub'] = $t; $x['added'] = $t ?: time(); $n++; } return $n; });
    out(['ok' => $n]);
  }
  if ($a === 'subcount') {
    $name = (string)($_GET['n'] ?? ''); $c = 0;
    foreach (glob("$D/ud/*.php") ?: [] as $f) { if (basename($f, '.php') === $UID) continue; foreach ((jget($f)['subs'] ?? []) as $x) if (($x['a'] ?? null) === $name) { $c++; break; } }
    out(['others' => $c]);
  }
  if ($a === 'savedata') { $raw = file_get_contents('php://input'); if (strlen($raw) > 900000) out(['error' => 'Too much data'], 413); $d = json_decode($raw, true); if (!is_array($d)) out(['error' => 'Bad data'], 400); udsave($UID, cleanData($d)); out(['ok' => 1]); }
  if ($a === 'account') {
    $op = $_POST['op'] ?? ''; $uid = $UID;
    if ($op === 'name') { $n = trim(strip_tags($_POST['name'] ?? '')); if (mb_strlen($n) < 2 || mb_strlen($n) > 30) out(['error' => 'Name must be 2 to 30 characters'], 400); jmut($UF, function (&$u) use ($uid, $n) { foreach ($u as &$x) if ($x['id'] === $uid) $x['name'] = $n; }); $ME['name'] = $n; out(meOut()); }
    if ($op === 'password' || $op === 'delete') {
      if (!password_verify((string)($_POST['current'] ?? ''), $ME['hash'])) { usleep(400000); out(['error' => 'Current password is incorrect'], 403); }
      if ($op === 'password') { $np = (string)($_POST['new'] ?? ''); if (strlen($np) < 8 || strlen($np) > 128) out(['error' => 'New password must be 8 to 128 characters'], 400); $h = password_hash($np, PASSWORD_DEFAULT); jmut($UF, function (&$u) use ($uid, $h) { foreach ($u as &$x) if ($x['id'] === $uid) $x['hash'] = $h; }); out(['ok' => 1]); }
      $was = !empty($ME['admin']);
      jmut($UF, function (&$u) use ($uid, $was) { $u = array_values(array_filter($u, fn($x) => $x['id'] !== $uid)); if ($was && $u && !array_filter($u, fn($x) => !empty($x['admin']))) $u[0]['admin'] = true; });
      jmut("$D/comments.php", function (&$l) use ($uid) { $ids = array_column(array_filter($l, fn($c) => $c['user'] === $uid), 'id'); $l = array_values(array_filter($l, fn($c) => $c['user'] !== $uid && !in_array($c['parent'], $ids, true))); });
      @unlink("$D/ud/$uid.php"); foreach (chs() as $cc) if ($cc['owner'] === $uid) foreach (glob("$U/ch{$cc['id']}.cover.*") ?: [] as $o) @unlink($o); jmut("$D/channels.php", function (&$l) use ($uid) { $l = array_values(array_filter($l, fn($x) => $x['owner'] !== $uid)); }); mutate(function (&$s) use ($uid) { foreach ($s as &$x) if (($x['owner'] ?? '') === $uid) $x['owner'] = ''; });
      session_start(); $_SESSION = []; session_destroy(); out(['ok' => 1]);
    }
    out(['error' => 'Unknown action'], 400);
  }
  if ($a === 'lyrics') { $s = $find(preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? '')); out(['lyrics' => ($s && visible($s)) ? ($s['lyrics'] ?? '') : '']); }
  if ($a === 'setmeta') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); if (!($sg = $find($id))) out(['error' => 'Song not found'], 404); if (!can($sg)) out(['error' => 'Only the uploader or an admin can edit this song'], 403); $u = [];
    if (isset($_POST['credits'])) $u['credits'] = mb_substr(trim(strip_tags($_POST['credits'])), 0, 600);
    if (isset($_POST['lyrics'])) $u['lyrics'] = mb_substr(trim($_POST['lyrics']), 0, 30000);
    mutate(function (&$s) use ($id, $u) { foreach ($s as &$x) if ($x['id'] === $id) $x = $u + $x; }); out(['ok' => 1]);
  }
  /* ---- PWA: manifest, service worker, icons (additive; nothing above/below depends on these) ---- */
  if ($a === 'manifest') {
    header('Content-Type: application/manifest+json'); $self = basename($_SERVER['SCRIPT_NAME']); $png = function_exists('imagecreatetruecolor');
    $ic = array_map(fn($z) => ['src' => "?api=icon&s=$z", 'sizes' => "{$z}x{$z}", 'type' => $png ? 'image/png' : 'image/svg+xml', 'purpose' => 'any maskable'], [192, 512]);
    echo json_encode(['name' => 'Mist', 'short_name' => 'Mist', 'description' => 'Your music, wrapped in mist.', 'id' => $self, 'start_url' => "$self#/home", 'scope' => './', 'display' => 'standalone', 'background_color' => '#10171c', 'theme_color' => '#10171c', 'categories' => ['music', 'entertainment'], 'icons' => $ic,
      'shortcuts' => [['name' => 'Upload music', 'url' => "$self#/upload", 'icons' => [$ic[0]]], ['name' => 'Library', 'url' => "$self#/library", 'icons' => [$ic[0]]]]]); exit;
  }
  if ($a === 'icon') {
    $z = (int)($_GET['s'] ?? 192) === 512 ? 512 : 192; header('Cache-Control: public,max-age=604800'); $bars = [.28, .5, .78, .5, .3];
    if (function_exists('imagecreatetruecolor')) {
      $i = imagecreatetruecolor($z, $z);
      for ($y = 0; $y < $z; $y++) { $t = $y / $z; imageline($i, 0, $y, $z, $y, imagecolorallocate($i, (int)(48 - 32 * $t), (int)(96 - 73 * $t), (int)(108 - 80 * $t))); }
      $c = imagecolorallocate($i, 154, 209, 230); $w = $z * .07; $g = $z * .045; $x0 = $z / 2 - (5 * $w + 4 * $g) / 2;
      foreach ($bars as $k => $h) { $hh = $z * .42 * $h * 1.25; $x = $x0 + $k * ($w + $g); imagefilledrectangle($i, (int)$x, (int)($z / 2 - $hh / 2), (int)($x + $w), (int)($z / 2 + $hh / 2), $c); }
      header('Content-Type: image/png'); imagepng($i); exit;
    }
    header('Content-Type: image/svg+xml'); echo "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><defs><linearGradient id='g' x1='0' y1='0' x2='0' y2='1'><stop offset='0' stop-color='#30606c'/><stop offset='1' stop-color='#10171c'/></linearGradient></defs><rect width='100' height='100' fill='url(#g)'/>";
    foreach ($bars as $k => $h) { $hh = 52 * $h; printf("<rect x='%.1f' y='%.1f' width='7' height='%.1f' rx='3' fill='#9ad1e6'/>", 28 + $k * 11.5, 50 - $hh / 2, $hh); } echo '</svg>'; exit;
  }
  if ($a === 'sw') {
    header('Content-Type: application/javascript'); header('Cache-Control: no-cache');
    echo <<<'JS'
const C='mist-v3';
self.addEventListener('install',()=>self.skipWaiting());
self.addEventListener('activate',e=>e.waitUntil(caches.keys().then(k=>Promise.all(k.filter(x=>x!==C).map(x=>caches.delete(x)))).then(()=>clients.claim())));
const put=(r,x)=>{if(x.ok){const c=x.clone();caches.open(C).then(k=>k.put(r,c))}return x};
self.addEventListener('fetch',e=>{
 const r=e.request,u=new URL(r.url);if(r.method!=='GET'||u.origin!==location.origin)return;
 const api=u.searchParams.get('api');
 if(api==='cover'||api==='icon'||api==='avatar'){e.respondWith(caches.match(r).then(h=>h||fetch(r).then(x=>put(r,x))));return}
 if(api&&api!=='list'&&api!=='manifest')return;
 if(!api&&r.mode!=='navigate')return;
 e.respondWith(fetch(r).then(x=>put(r,x)).catch(()=>caches.match(r).then(h=>h||new Response('Offline',{status:503}))));
});
JS;
    exit;
  }
  if ($a === 'list') out(['max' => MAX_MB, 'rate' => RATE, 'songs' => array_map('pub', vsongs()), 'notes' => jget("$D/nt/$UID.php"), 'channels' => array_values(array_map(fn($c) => chView($c, !empty($ME['admin'])), array_filter(chs(), fn($c) => $c['status'] === 'verified' || $c['owner'] === $UID || !empty($ME['admin']))))]);
  if ($a === 'recs') { $b = json_decode(file_get_contents('php://input'), true) ?: []; out(recommend(vsongs(), $b, $b['seed'] ?? null, min(30, (int)($b['n'] ?? 12)))); }
  if ($a === 'play') { $id = $_POST['id'] ?? ''; mutate(function (&$s) use ($id) { foreach ($s as &$x) if ($x['id'] === $id) { $x['plays']++; $k = gmdate('Ymd'); $x['d'][$k] = ($x['d'][$k] ?? 0) + 1; $cut = gmdate('Ymd', time() - 90 * 86400); foreach ($x['d'] as $dk => $dv) if ((string)$dk < $cut) unset($x['d'][$dk]); } }); out(['ok' => 1]); }
  if ($a === 'delete') { $id = $_POST['id'] ?? ''; $s = $find($id); if ($s && !can($s)) out(['error' => 'Only the uploader or an admin can delete this song'], 403); if ($s) { cmPurge($id); @unlink("$U/{$s['id']}.{$s['ext']}"); foreach (glob("$U/{$s['id']}.cover.*") as $o) @unlink($o); mutate(function (&$a) use ($id) { $a = array_filter($a, fn($x) => $x['id'] !== $id); }); } out(['ok' => 1]); }
  if ($a === 'cover') { $id = preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? ''); $g = glob("$U/$id.cover.*"); $sg = $find($id); if (!$g || !$sg || !visible($sg)) { http_response_code(404); exit; } header('Content-Type: '.IMG[pathinfo($g[0], PATHINFO_EXTENSION)]); header('Cache-Control: public,max-age=31536000'); readfile($g[0]); exit; }
  if ($a === 'setcover') {
    $id = preg_replace('/[^a-f0-9]/', '', $_POST['id'] ?? ''); if (!($sg = $find($id))) out(['error' => 'Song not found'], 404); if (!can($sg)) out(['error' => 'Only the uploader or an admin can edit this song'], 403);
    if (!empty($_FILES['cover'])) { $v = saveCover($id, $_FILES['cover']); if (!$v) out(['error' => 'Use a JPG, PNG, WebP or GIF under 5 MB'], 400); }
    else { foreach (glob("$U/$id.cover.*") as $o) @unlink($o); $v = 0; }
    mutate(function (&$s) use ($id, $v) { foreach ($s as &$x) if ($x['id'] === $id) $x['cover'] = $v; }); out(['cover' => $v]);
  }
  if ($a === 'upload') {
    $f = $_FILES['audio'] ?? null;
    if (!$f || $f['error'] !== 0) out(['error' => 'Upload failed. The file may exceed upload_max_filesize or post_max_size in php.ini.'], 400);
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset(MIME[$ext])) out(['error' => "Unsupported file type .$ext"], 415);
    if ($f['size'] > MAX_MB * 1048576) out(['error' => 'File is larger than '.MAX_MB.' MB'], 413);
    $art = mb_substr(trim(strip_tags($_POST['artist'] ?? '')), 0, 100) ?: 'Unknown artist'; $chid = ''; $relid = ''; $rtype = ''; $tn = 0; $pub = 0;
    if (!empty($_POST['ch'])) {
      $ch = chById(preg_replace('/[^a-f0-9]/', '', $_POST['ch']));
      if (!$ch || ($ch['owner'] !== $UID && empty($ME['admin']))) out(['error' => 'You do not own this artist channel'], 403);
      if ($ch['status'] !== 'verified') out(['error' => 'Your artist channel must be verified before you can release music'], 403);
      $art = $ch['name']; $chid = $ch['id']; $pub = (int)($_POST['pub'] ?? 0); if ($pub <= time() + 30) $pub = 0; if ($pub > time() + 366 * 86400) out(['error' => 'Release date is too far away (1 year maximum)'], 400);
      $relid = preg_replace('/[^a-f0-9]/', '', $_POST['rel'] ?? '') ?: bin2hex(random_bytes(4)); $rtype = in_array($_POST['rtype'] ?? '', ['single', 'ep', 'album'], true) ? $_POST['rtype'] : 'single'; $tn = max(1, min(99, (int)($_POST['tn'] ?? 1)));
    } elseif (($ch = chByName($art)) && $ch['owner'] !== $UID && empty($ME['admin'])) out(['error' => '“'.$ch['name'].'” is an Official Artist Channel. Upload under a different artist name.'], 403);
    $id = bin2hex(random_bytes(5));
    if (!move_uploaded_file($f['tmp_name'], "$U/$id.$ext")) out(['error' => 'Could not save the file. Check folder permissions.'], 500);
    $c = fn($k, $d) => mb_substr(trim(strip_tags($_POST[$k] ?? '')) ?: $d, 0, 100);
    $s = ['id' => $id, 'ext' => $ext, 'title' => $c('title', pathinfo($f['name'], PATHINFO_FILENAME)), 'artist' => $art, 'album' => $c('album', 'Single'), 'genre' => $c('genre', 'Other'), 'dur' => (float)($_POST['dur'] ?? 0), 'size' => $f['size'], 'added' => max(time(), $pub), 'plays' => 0, 'owner' => $UID, 'ch' => $chid, 'rel' => $relid, 'rtype' => $rtype, 'tn' => $tn, 'pub' => $pub, 'cover' => saveCover($id, $_FILES['cover'] ?? null), 'credits' => mb_substr(trim(strip_tags($_POST['credits'] ?? '')), 0, 600), 'lyrics' => mb_substr(trim($_POST['lyrics'] ?? ''), 0, 30000)];
    mutate(function (&$a) use ($s) { $a[] = $s; }); out(pub($s));
  }
  if ($a === 'stream') {
    $s = $find($_GET['id'] ?? ''); $p = $s ? "$U/{$s['id']}.{$s['ext']}" : ''; if (!$s || !visible($s) || !is_file($p)) { http_response_code(404); exit; }
    $sz = filesize($p);
    if (!$UID && $s['ext'] !== 'm4a') { $dur = (float)($s['dur'] ?? 0); $sz = min($sz, $dur > 0 ? max(65536, (int)ceil($sz * min(1, 31 / $dur))) : 520000); } /* guests only get the first ~30 seconds */
    $st = 0; $en = $sz - 1;
    header('Accept-Ranges: bytes'); header('Content-Type: '.MIME[$s['ext']]);
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
      if ($m[1] !== '') $st = (int)$m[1]; if ($m[2] !== '') $en = min((int)$m[2], $sz - 1);
      if ($m[1] === '' && $m[2] !== '') { $st = max(0, $sz - (int)$m[2]); $en = $sz - 1; }
      http_response_code(206); header("Content-Range: bytes $st-$en/$sz");
    }
    if ($st >= $sz) { http_response_code(416); header("Content-Range: bytes */$sz"); exit; }
    header('Content-Length: '.($en - $st + 1)); $h = fopen($p, 'rb'); fseek($h, $st); $left = $en - $st + 1;
    while ($left > 0 && !feof($h)) { $b = fread($h, min(65536, $left)); echo $b; $left -= strlen($b); flush(); } exit;
  }
  out(['error' => 'Unknown endpoint'], 404);
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mist</title>
<link rel="manifest" href="?api=manifest"><meta name="theme-color" content="#10171c"><link rel="icon" href="?api=icon&s=192"><link rel="apple-touch-icon" href="?api=icon&s=192">
<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Mist">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;800&family=Figtree:wght@400;500;700&display=swap" rel="stylesheet">
<style>
@property --h{syntax:'<number>';inherits:true;initial-value:195}
:root{--h:195;--bg:#10171c;--pn:#172128;--rs:#212e37;--ln:#2c3c47;--tx:#e8f0f3;--mu:#8ea3ae;--ac:hsl(var(--h) 65% 72%);transition:--h 1.5s}
*{box-sizing:border-box;margin:0}
body{font:15px/1.45 Figtree,system-ui,sans-serif;background:var(--bg);color:var(--tx);height:100dvh;overflow:hidden}
body::before{content:"";position:fixed;inset:-20%;background:radial-gradient(40% 35% at 25% 15%,hsl(var(--h) 55% 38%/.5),transparent),radial-gradient(35% 30% at 85% 35%,hsl(calc(var(--h) + 70) 50% 32%/.35),transparent),radial-gradient(45% 40% at 50% 100%,hsl(calc(var(--h) - 40) 45% 28%/.4),transparent);filter:blur(40px);animation:dr 28s ease-in-out infinite alternate}
@keyframes dr{to{transform:translate3d(4%,3%,0) scale(1.08)}}
@media(prefers-reduced-motion:reduce){body::before{animation:none}}
button,input,select{font:inherit;color:inherit}button{background:none;border:0;cursor:pointer}
:focus-visible{outline:2px solid var(--ac);outline-offset:2px}
#app{position:relative;display:grid;grid-template:"s m" 1fr "p p" 88px/232px 1fr;height:100dvh}
aside{grid-area:s;padding:22px 12px;overflow:auto;background:rgb(16 23 28/.6);backdrop-filter:blur(14px);border-right:1px solid var(--ln)}
.logo{font:800 26px 'Bricolage Grotesque';padding:0 12px 18px;letter-spacing:-.5px}
.nav a,.pls a{display:flex;gap:12px;align-items:center;padding:10px 12px;border-radius:10px;color:var(--mu);text-decoration:none;font-weight:500}
.nav a:hover,.pls a:hover{color:var(--tx)}.nav a.on{background:var(--rs);color:var(--tx)}
.pls{margin-top:20px;border-top:1px solid var(--ln);padding-top:14px}.pls h4{display:flex;justify-content:space-between;padding:0 12px 6px;color:var(--mu);font-weight:500}
.pls a{padding:7px 12px;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
main{grid-area:m;overflow:auto;padding:28px 32px 40px}
h1{font:800 34px 'Bricolage Grotesque';letter-spacing:-1px;margin-bottom:6px}h2{font:600 21px 'Bricolage Grotesque';margin:30px 0 12px}
.sub{color:var(--mu);margin-bottom:18px}
.ic{width:20px;height:20px;flex:none;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}.ic.f{fill:currentColor;stroke:none}
.shelf{display:grid;grid-auto-flow:column;grid-auto-columns:158px;gap:16px;overflow-x:auto;padding-bottom:8px}
.card{cursor:pointer;padding:10px;border-radius:12px;background:rgb(33 46 55/.5)}.card:hover{background:var(--rs)}
.card b{display:block;margin-top:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.card small{color:var(--mu);display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.art{aspect-ratio:1;border-radius:8px;background:linear-gradient(135deg,hsl(var(--h) 55% 48%),hsl(calc(var(--h) + 55) 60% 26%));display:grid;place-items:center;font:800 40px 'Bricolage Grotesque';color:#fff9;overflow:hidden}
.art.sm{width:44px;font-size:18px;border-radius:6px}.art.xs{width:52px;font-size:20px}.art img{width:100%;height:100%;object-fit:cover;display:block}
.pick{width:76px;height:76px;flex:none;border-radius:10px;border:1px dashed var(--ln);display:grid;place-items:center;overflow:hidden;cursor:pointer;color:var(--mu);font-size:12px;text-align:center;padding:4px}.pick:hover{border-color:var(--ac);color:var(--tx)}.pick img{width:100%;height:100%;object-fit:cover;border-radius:6px}.up .top{display:flex;gap:12px;margin-bottom:10px}.up .top .fl{flex:1;margin:0}.ar{color:inherit;text-decoration:none}.ar:hover{text-decoration:underline;color:var(--tx)}.ah{display:flex;gap:24px;align-items:flex-end;flex-wrap:wrap;margin-bottom:8px}.ah small{color:var(--mu)}.art.hero{width:200px;height:200px;aspect-ratio:1/1;font-size:80px;border-radius:12px;flex:none;box-shadow:0 14px 40px #0006}.acard{display:block;text-decoration:none;color:inherit;padding:10px;border-radius:12px;background:rgb(33 46 55/.5);text-align:center}.acard:hover{background:var(--rs)}.acard .art{border-radius:50%}.acard b{display:block;margin-top:10px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}.acard small{color:var(--mu)}
.tabs{display:flex;gap:6px;margin-bottom:10px}.tabs button{padding:6px 11px;font-size:13px;border-radius:99px;background:var(--rs);color:var(--mu)}.tabs .on{background:var(--ac);color:#0b1418}
#ly{position:relative;height:340px;overflow:auto;scroll-behavior:smooth;-webkit-mask-image:linear-gradient(transparent,#000 10%,#000 90%,transparent);mask-image:linear-gradient(transparent,#000 10%,#000 90%,transparent)}
#ly:not(.plain){padding:120px 2px}#ly p{font:600 21px/1.3 'Bricolage Grotesque';color:var(--mu);padding:7px 0;cursor:pointer;transition:color .3s,transform .3s;transform-origin:left}#ly p:hover{color:var(--tx)}#ly p.on{color:var(--ac);transform:scale(1.05)}#ly p.past{opacity:.5}
#ly.plain{mask-image:none;-webkit-mask-image:none}#ly.plain p{font:500 15px/1.5 Figtree;cursor:default;transform:none;color:var(--tx)}.lnote{color:var(--mu);text-align:center;padding:30px 10px;font-size:14px}
#modal{position:fixed;inset:0;z-index:20;background:#000a;display:grid;place-items:center;padding:16px}.mb{background:var(--pn);border:1px solid var(--ln);border-radius:16px;padding:22px;width:min(500px,100%);max-height:88dvh;overflow:auto}.mb h3{font:600 22px 'Bricolage Grotesque'}.mb h4{color:var(--mu);font-weight:500;margin-top:6px}
.mb dl{display:grid;grid-template-columns:104px 1fr;gap:8px 12px;margin:12px 0 16px}.mb dt{color:var(--mu)}.mb dd{margin:0;word-break:break-word}.mb textarea{width:100%;min-height:150px;background:var(--rs);border:1px solid var(--ln);border-radius:8px;padding:10px;font:13px/1.5 ui-monospace,monospace;color:inherit;resize:vertical}.mb .hd{margin-bottom:0}
.ex{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}.ex input[name]{flex:1;min-width:180px}.lyb{padding:8px 14px;border:1px solid var(--ln);border-radius:8px;cursor:pointer;white-space:nowrap;font-size:14px}.lyb:hover{border-color:var(--ac)}
.btns #bz{width:auto;min-width:34px;gap:4px;display:flex;align-items:center;justify-content:center;padding:0 6px;font-size:12px;font-variant-numeric:tabular-nums}.btns #bz.on{color:var(--ac)}
.agrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:16px}.nw{font-style:normal;color:var(--ac);font-weight:700}.subb.on{border-color:var(--ac);color:var(--ac)}.pls a .bd{margin-left:auto;background:var(--ac);color:#0b1418;font-size:11px;font-weight:700;border-radius:99px;padding:0 7px}.pls a .nm{overflow:hidden;text-overflow:ellipsis}
#me{position:fixed;top:12px;right:16px;z-index:6;width:38px;height:38px;border-radius:50%;background:var(--ac);color:#0b1418;font-weight:800;box-shadow:0 6px 24px #0006;display:grid;place-items:center}#me[hidden],#auth[hidden]{display:none}#me[data-n]::after{content:attr(data-n);position:absolute;top:-4px;right:-4px;background:#ff6b6b;color:#fff;font-size:11px;font-weight:700;min-width:17px;height:17px;border-radius:99px;display:grid;place-items:center;padding:0 4px}
#auth{position:fixed;inset:0;z-index:50;display:grid;place-items:center;background:rgb(16 23 28/.86);backdrop-filter:blur(10px);padding:16px;overflow:auto}
.ab{width:min(400px,100%);background:var(--pn);border:1px solid var(--ln);border-radius:18px;padding:28px}.ab label{display:grid;gap:5px;margin-bottom:12px;color:var(--mu);font-size:13px}.ab [hidden]{display:none}.ab .chk{display:flex;gap:8px;align-items:center}.ab input:not([type=checkbox]){padding:11px 12px;border-radius:10px;color:var(--tx)}#ae{color:#ff9b9b;min-height:20px;font-size:14px;margin-bottom:6px}.ab a{color:var(--ac)}
input[type=email],input[type=password]{background:var(--rs);border:1px solid var(--ln);border-radius:8px;padding:8px 10px;width:100%;min-width:0}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:12px;margin:18px 0}.stats div{background:rgb(33 46 55/.5);border-radius:12px;padding:14px}.stats b{display:block;font:800 26px 'Bricolage Grotesque'}.stats small{color:var(--mu)}.fm{display:grid;gap:10px;max-width:420px}.fm label{display:grid;gap:4px;color:var(--mu);font-size:13px}
.vf{display:inline-grid;place-items:center;width:22px;height:22px;border-radius:50%;background:var(--ac);color:#0b1418;font:800 13px Figtree,sans-serif;vertical-align:middle;margin-left:8px}.vf.sm{width:14px;height:14px;font-size:10px;margin-left:5px}
.bio{max-width:560px;margin:4px 0 12px}.bio p{margin:4px 0}.bio a{margin-right:4px}
.rel{display:flex;gap:22px;flex-wrap:wrap;align-items:flex-start}.rf{display:grid;gap:12px;flex:1;min-width:250px;max-width:520px}.rf label{display:grid;gap:4px;color:var(--mu);font-size:13px}.rf .chk{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.rf textarea,.rf select,.rf input:not([type=checkbox]):not([type=radio]){background:var(--rs);border:1px solid var(--ln);border-radius:8px;padding:8px 10px;width:100%;min-width:0;color:inherit;font:inherit}.mb .rf textarea{min-height:90px}
.pick.big{width:180px;height:180px;font-size:14px}fieldset{border:1px solid var(--ln);border-radius:10px;padding:10px 12px;display:grid;gap:8px;margin:0}legend{color:var(--mu);font-size:13px;padding:0 6px}
.rr{display:flex;gap:12px;align-items:center;padding:10px 12px;border-radius:12px;background:rgb(33 46 55/.45);margin-bottom:8px;flex-wrap:wrap}.rr .t{flex:1;min-width:160px}.rr small{color:var(--mu);display:block}
.stbadge{display:inline-block;padding:3px 12px;border-radius:99px;font-weight:700;font-size:13px}.stbadge.p{background:#e9c46a;color:#1a1a1a}.stbadge.r{background:#ff9b9b;color:#1a1a1a}.bd2{background:var(--ac);color:#0b1418;border-radius:99px;padding:0 9px;font-size:14px;margin-left:8px}
a.ghost,a.pri{text-decoration:none;display:inline-block}
.eqh{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:14px}.eqh select{flex:1;min-width:120px;width:auto}.eqh label{display:flex;gap:6px;align-items:center}
.eqg{display:flex;justify-content:space-between;margin-bottom:10px}.eqb{display:flex;flex-direction:column;align-items:center;gap:6px;width:30px}.eqb small{color:var(--mu);font-size:10px}.eqb .gv{color:var(--tx);font-variant-numeric:tabular-nums}
.eqs{position:relative;width:26px;height:130px}.eqs input{position:absolute;left:50%;top:50%;width:130px;height:4px;transform:translate(-50%,-50%) rotate(-90deg)}
.eqpa{display:flex;gap:10px;align-items:center;color:var(--mu);font-size:13px}.eqpa input{flex:1}.eqn{color:var(--mu);font-size:12px;margin-top:10px}
.cmh{display:flex;justify-content:space-between;align-items:center;margin:0 0 12px;color:var(--mu);font-size:13px}.cmh select{width:auto;padding:4px 8px}
.cc{display:grid;gap:8px;margin-bottom:14px}.cc textarea{width:100%;min-height:62px;background:var(--rs);border:1px solid var(--ln);border-radius:10px;padding:10px;color:inherit;font:inherit;resize:vertical}.cc .ca{display:flex;justify-content:flex-end;align-items:center;color:var(--mu);font-size:12px;gap:10px}.cc .pri{padding:7px 18px}
.cm{display:flex;gap:10px;padding:10px 0;border-top:1px solid var(--ln)}.cm.rp{margin-left:40px;border-top:0;padding:6px 0}.cm .av{width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,hsl(var(--h) 55% 48%),hsl(calc(var(--h) + 55) 60% 26%));display:grid;place-items:center;font-weight:700;flex:none;font-size:13px}
.cm .cb{min-width:0;flex:1}.cn{font-size:12px;color:var(--mu)}.cn b{color:var(--tx);font-size:14px;margin-right:6px}.cn .u2{font-size:10px;background:var(--rs);color:var(--ac);border-radius:99px;padding:1px 7px;margin-right:6px;font-weight:600}.ct{margin:3px 0 6px;word-break:break-word}
.cx{display:flex;gap:14px;font-size:12px;color:var(--mu);flex-wrap:wrap}.cx button{color:var(--mu);display:flex;gap:5px;align-items:center}.cx button:hover{color:var(--tx)}.cx .on{color:var(--ac)}.cx .on .ic{fill:currentColor}.cx .ic{width:15px;height:15px}
.demo{font-size:11px;background:var(--rs);color:var(--ac);border-radius:99px;padding:2px 9px;vertical-align:middle;font-weight:600;margin-left:6px}
.chart{display:flex;align-items:flex-end;gap:3px;height:96px;margin:10px 0 4px}.chart i{flex:1;background:var(--ac);border-radius:3px 3px 0 0;opacity:.8;min-height:3px}.chart i:hover{opacity:1}.cap{display:flex;justify-content:space-between;color:var(--mu);font-size:11px;margin-bottom:14px}
.erow{display:grid;grid-template-columns:1fr auto auto;gap:14px;padding:8px 0;border-top:1px solid var(--ln);align-items:center}.erow small{color:var(--mu)}.erow b{font-variant-numeric:tabular-nums}
.dh{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:26px 0 12px}.dh h2{margin:0}.dh .chips{margin:0}
.dgrid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;max-width:480px}
.dial{position:relative;aspect-ratio:1/1;border-radius:22px;overflow:hidden;padding:0;background:var(--rs);color:#fff;transition:transform .18s,box-shadow .18s}.dial:hover{transform:translateY(-3px);box-shadow:0 14px 30px #0006}
.dial .art{position:absolute;inset:0;width:100%;height:100%;aspect-ratio:auto;border-radius:0;font-size:52px}
.dial .dt{position:absolute;left:0;right:0;bottom:0;padding:26px 10px 9px;text-align:left;background:linear-gradient(transparent,rgb(8 12 15/.9))}.dial .dt b{display:block;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.dial .dt small{display:block;font-size:11px;color:#cfdce2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dial.on{box-shadow:0 0 0 2px var(--ac)}.dial .eqi{position:absolute;top:9px;right:9px;display:none;gap:2px;align-items:flex-end;height:20px;background:rgb(8 12 15/.65);padding:4px 5px;border-radius:8px}.dial.on .eqi{display:flex}.eqi u{display:block;width:3px;height:5px;background:var(--ac);border-radius:2px;text-decoration:none}
.playing .dial.on .eqi u{animation:eqb .9s ease-in-out infinite alternate}.playing .dial.on .eqi u:nth-child(2){animation-delay:.2s}.playing .dial.on .eqi u:nth-child(3){animation-delay:.4s}@keyframes eqb{from{height:3px}to{height:12px}}
@media(prefers-reduced-motion:reduce){.playing .dial.on .eqi u{animation:none}.dial:hover{transform:none}}
@media(max-width:760px){.dgrid{max-width:none;gap:10px}.dial{border-radius:18px}.dial .dt b{font-size:12px}}
#gb{position:fixed;top:12px;right:16px;z-index:6;display:flex;gap:8px}#gb[hidden]{display:none}#gb button{padding:8px 16px;border-radius:99px;font-weight:700}
.gbn{display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap;background:rgb(33 46 55/.6);border:1px solid var(--ln);border-radius:16px;padding:14px 18px;margin:12px 0 0;max-width:640px}.gbn b{display:block}.gbn span{color:var(--mu);font-size:14px}
.pvw{font-style:normal;font-size:11px;background:var(--rs);color:var(--ac);border-radius:99px;padding:1px 8px;margin-left:6px;font-weight:600}
body.guest .pls{display:none}body.guest .pwa{right:200px}
.rt .tx{font-size:13px;font-weight:600;padding:4px 12px;border-radius:99px;border:1px solid var(--ln)}.rt .tx:hover{color:var(--tx)}
.row{display:grid;grid-template-columns:28px 44px 1fr 1fr 32px 44px 32px;gap:12px;align-items:center;padding:6px 10px;border-radius:10px;cursor:pointer}
.row:hover{background:rgb(33 46 55/.7)}.row.on .t b{color:var(--ac)}.row .n,.row small,.row .al,.row .d{color:var(--mu);font-size:13px}.t{min-width:0}.t b,.al{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}.t small{display:block}
.lk{color:var(--mu)}.lk.on{color:var(--ac)}.lk.on .ic{fill:currentColor}
.pri{background:var(--ac);color:#0b1418;font-weight:700;padding:10px 22px;border-radius:99px}.pri:disabled{opacity:.5}
.ghost{border:1px solid var(--ln);padding:9px 18px;border-radius:99px;color:var(--tx)}
.bar{height:6px;border-radius:9px;background:var(--rs);overflow:hidden}.bar i{display:block;height:100%;width:0;background:var(--ac);transition:width .15s}.bar.big{height:10px}
.drop{display:grid;place-items:center;text-align:center;gap:4px;border:2px dashed var(--ln);border-radius:16px;padding:44px 20px;cursor:pointer;margin-bottom:16px}.drop.hot,.drop:hover{border-color:var(--ac);background:rgb(33 46 55/.4)}.drop b{font-size:18px}.drop small{color:var(--mu)}
.up{background:rgb(23 33 40/.8);border:1px solid var(--ln);border-radius:12px;padding:12px;margin-bottom:10px}.up .fl{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:10px}
input[type=text],input:not([type]),select{background:var(--rs);border:1px solid var(--ln);border-radius:8px;padding:8px 10px;width:100%;min-width:0}
.up small{color:var(--mu);display:block;margin-top:6px}.up small.err{color:#ff9b9b}.up small.ok{color:var(--ac)}.ubar{display:flex;justify-content:space-between;align-items:center;margin-top:12px;gap:12px}
.chips{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0}.chips button{padding:6px 14px;border-radius:99px;background:var(--rs)}.chips .on{background:var(--ac);color:#0b1418}
.search{max-width:520px;font-size:17px;padding:12px 16px!important;border-radius:99px!important}
.empty{text-align:center;padding:80px 20px;color:var(--mu)}.empty h1{color:var(--tx)}.empty .pri{display:inline-block;margin-top:18px;text-decoration:none}
.hd{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:6px 0 14px}
#player{grid-area:p;display:grid;grid-template-columns:1fr 1.4fr 1fr;align-items:center;gap:16px;padding:0 20px;background:rgb(16 23 28/.82);backdrop-filter:blur(18px);border-top:1px solid var(--ln)}
.pl{display:flex;gap:12px;align-items:center;min-width:0;cursor:pointer}.pl .t b{display:block}
.ctl{display:flex;flex-direction:column;align-items:center;gap:6px}.btns{display:flex;gap:14px;align-items:center}
.btns button{color:var(--mu);display:grid;place-items:center;width:34px;height:34px}.btns button:hover,.btns .on{color:var(--tx)}.btns .on{color:var(--ac)}
.btns .pp{background:var(--tx);color:#0b1418;border-radius:50%;width:42px;height:42px}.btns .pp:hover{color:#0b1418;transform:scale(1.06)}
.sk{display:flex;gap:10px;align-items:center;width:100%;font-size:12px;color:var(--mu)}
input[type=range]{-webkit-appearance:none;appearance:none;height:4px;border-radius:9px;background:linear-gradient(90deg,var(--ac) var(--p,0%),var(--ln) var(--p,0%));flex:1;cursor:pointer}
input[type=range]::-webkit-slider-thumb{-webkit-appearance:none;width:12px;height:12px;border-radius:50%;background:var(--tx)}
input[type=range]::-moz-range-thumb{width:12px;height:12px;border:0;border-radius:50%;background:var(--tx)}
.rt{display:flex;justify-content:flex-end;gap:10px;align-items:center;color:var(--mu)}.rt input{max-width:110px}
#np{position:fixed;right:0;top:62px;bottom:88px;width:360px;max-width:100%;background:rgb(16 23 28/.94);backdrop-filter:blur(20px);border-left:1px solid var(--ln);padding:20px;overflow:auto;transform:translateX(105%);transition:transform .3s;z-index:5}#np.open{transform:none}
#np .art{font-size:80px}#np h3{font:600 22px 'Bricolage Grotesque';margin-top:14px}#cv{width:100%;height:80px;margin:14px 0}
#np .row{grid-template-columns:44px 1fr;padding:6px}
#menu{position:fixed;z-index:9;background:var(--rs);border:1px solid var(--ln);border-radius:10px;padding:6px;min-width:200px;box-shadow:0 12px 40px #0008}#menu button{display:block;width:100%;text-align:left;padding:8px 12px;border-radius:6px}#menu button:hover{background:var(--ln)}#menu hr{border:0;border-top:1px solid var(--ln);margin:4px 0}
#toast{position:fixed;left:50%;bottom:104px;transform:translateX(-50%);background:var(--tx);color:#0b1418;padding:10px 18px;border-radius:99px;font-weight:600;z-index:10;opacity:0;pointer-events:none;transition:opacity .2s}#toast.on{opacity:1}
@media(max-width:760px){#app{grid-template:"m" 1fr "p" 72px "s" 58px/1fr}aside{padding:6px;border:0;border-top:1px solid var(--ln)}.logo,.pls{display:none}.nav{display:flex;justify-content:space-around}.nav a{flex-direction:column;gap:2px;font-size:10px;padding:4px 6px;min-width:0}
main{padding:20px 16px}#player{grid-template-columns:1fr auto;padding:0 12px}.rt,.sk,.btns .x{display:none}.row{grid-template-columns:28px 44px 1fr 32px 32px}.row .al,.row .d{display:none}.up .fl{grid-template-columns:1fr 1fr}#np{bottom:130px}.art.hero{width:132px;height:132px;font-size:52px}}
</style></head><body>
<div id="app">
<aside><div class="logo">Mist</div>
<nav class="nav" id="nav"><a href="#/home" data-r="home"></a><a href="#/search" data-r="search"></a><a href="#/library" data-r="library"></a><a href="#/liked" data-r="liked"></a><a href="#/upload" data-r="upload"></a></nav>
<div class="pls"><h4>Playlists <button data-a="newpl" title="New playlist" style="color:var(--ac)">+ New</button></h4><div id="pls"></div></div><div class="pls"><h4>Subscriptions</h4><div id="sublist"></div></div></aside>
<main id="view"></main>
<footer id="player">
<div class="pl" id="pl" data-a="np"><div id="pa" style="width:52px"></div><div class="t"><b id="pt">Nothing playing</b><small id="ps">Pick a song to start</small></div><button class="lk" data-a="like" id="ph" title="Like (L)"></button></div>
<div class="ctl"><div class="btns"><button id="bs" title="Shuffle" class="x"></button><button id="bp" title="Previous"></button><button id="bpp" class="pp" title="Play / pause (Space)"></button><button id="bn" title="Next"></button><button id="br" title="Repeat" class="x"></button><button id="bz" title="Sleep timer"></button></div>
<div class="sk"><span id="tc">0:00</span><input type="range" id="sk" min="0" max="1000" value="0" aria-label="Seek"><span id="td">0:00</span></div></div>
<div class="rt"><button id="bl" class="tx" title="Lyrics">Lyrics</button><button id="be" class="tx" title="Equalizer">EQ</button><button data-a="np" id="bq" title="Now playing and queue"></button><button id="bm" title="Mute (M)"></button><input type="range" id="vo" min="0" max="100" value="80" aria-label="Volume"></div>
</footer></div>
<aside id="np"><div id="na"></div><h3 id="nt">Nothing playing</h3><small id="nr" style="color:var(--mu)"></small><canvas id="cv" width="320" height="80"></canvas><div class="tabs"><button class="on" data-t="q">Up next</button><button data-t="l">Lyrics</button><button data-t="e">Equalizer</button><button data-t="c">Comments</button></div><div id="nq"></div><div id="ly" hidden></div><div id="eqp" hidden></div><div id="cmp" hidden></div></aside>
<button id="me" hidden aria-label="Account menu"></button>
<div id="gb" hidden><button class="ghost" data-gate="login">Log in</button><button class="pri" data-gate="signup">Sign up</button></div>
<div id="auth" hidden><div class="ab"><button id="ax" class="ghost" hidden aria-label="Close" style="float:right;padding:4px 12px">✕</button><div class="logo" style="padding:0 0 14px">Mist</div><h1 id="at">Welcome back</h1><p class="sub" id="as"></p>
<form id="af"><label id="an" hidden>Display name<input id="aname" maxlength="30" autocomplete="nickname"></label><label>Email<input type="email" id="aemail" required autocomplete="email"></label><label>Password<input type="password" id="ap" required autocomplete="current-password"></label><label class="chk"><input type="checkbox" id="asp"> Show password</label><p id="ae" role="alert"></p><button class="pri" id="ab" style="width:100%">Log in</button></form>
<p class="sub" id="asw" style="margin:16px 0 0;text-align:center"></p></div></div>
<audio id="au" preload="metadata"></audio><div id="toast"></div>
<script>
const $=(q,e=document)=>e.querySelector(q),$$=(q,e=document)=>[...e.querySelectorAll(q)];
const LS=(k,d)=>{try{return JSON.parse(localStorage.getItem('mist.'+k))??d}catch{return d}},SV=(k,v)=>{if(!ME)return;SV.p=1;clearTimeout(SV.t);SV.t=setTimeout(pushData,700)};
const S={songs:[],max:100,queue:[],qi:-1,likes:LS('likes',[]),plays:LS('plays',{}),recent:LS('recent',[]),pls:LS('pls',[]),shuf:0,rep:0},LISTS={};
const P={play:'M8 5v14l11-7z',pause:'M6 5h4v14H6zM14 5h4v14h-4z',prev:'M6 6h2v12H6zM9.5 12 18 6v12z',next:'M16 6h2v12h-2zM6 18V6l8.5 6z',
shuf:'M3 7h4l10 10h4M3 17h4l3-3M14 10l3-3h4M18 4l3 3-3 3M18 14l3 3-3 3',rep:'M4 12V9a3 3 0 0 1 3-3h12M16 3l3 3-3 3M20 12v3a3 3 0 0 1-3 3H5M8 21l-3-3 3-3',
heart:'M12 20s-7-4.5-7-10a4 4 0 0 1 7-2 4 4 0 0 1 7 2c0 5.5-7 10-7 10z',vol:'M4 9v6h4l5 4V5L8 9zM16 9a4 4 0 0 1 0 6',mute:'M4 9v6h4l5 4V5L8 9zM17 9l4 6M21 9l-4 6',home:'M4 11l8-7 8 7v9h-5v-6H9v6H4z',
search:'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-4-4',lib:'M5 4v16M10 4v16M15 6l5 13',up:'M12 16V4M7 9l5-5 5 5M4 20h16',q:'M4 6h16M4 12h16M4 18h9',dots:'M5 12h.01M12 12h.01M19 12h.01',moon:'M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z',bell:'M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4'};
const FILL=['play','pause','prev','next'];
const ic=n=>`<svg class="ic ${FILL.includes(n)?'f':''}" viewBox="0 0 24 24"><path d="${P[n]}"/></svg>`;
const aid=n=>{n=String(n);let h1=0xdeadbeef,h2=0x41c6ce57;for(let i=0,c;i<n.length;i++){c=n.charCodeAt(i);h1=Math.imul(h1^c,2654435761);h2=Math.imul(h2^c,1597334677)}
 h1=Math.imul(h1^(h1>>>16),2246822507)^Math.imul(h2^(h2>>>13),3266489909);h2=Math.imul(h2^(h2>>>16),2246822507)^Math.imul(h1^(h1>>>13),3266489909);return((h2>>>0)*2097152+(h1>>>11)).toString(36).slice(-8).padStart(8,'a')};
let AM={};const buildAM=()=>{AM={};[...S.songs.map(s=>s.artist),...(S.ch||[]).map(c=>c.name)].forEach(n=>{AM[aid(n)]=n})};
const arLink=s=>`<a class="ar" href="#/a/${aid(s.artist)}">${esc(s.artist)}</a>${chOf(s.artist)?VB('sm'):''}`;
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fmt=t=>isFinite(t)&&t>0?Math.floor(t/60)+':'+String(Math.floor(t%60)).padStart(2,'0'):'0:00';
const hue=s=>{let h=0;for(const c of s.title+s.artist)h=(h*31+c.charCodeAt(0))%360;return h};
const art=(s,c='')=>`<div class="art ${c}" style="--h:${hue(s)}">${s.cover?`<img src="?api=cover&id=${s.id}&v=${s.cover}" alt="" loading="lazy">`:`<span>${esc(s.title[0]||'?')}</span>`}</div>`;
const byId=id=>S.songs.find(s=>s.id===id),cur=()=>S.queue[S.qi];
const api=(a,body)=>fetch('?api='+a,body?{method:'POST',body,headers:{'X-CSRF':CSRF}}:{}).then(r=>{if(r.status===401){if(!GUEST){ME=null;showAuth()}return{error:'Please log in'}}return r.json()});
const profile=()=>({plays:S.plays,likes:S.likes,recent:S.recent.slice(0,20),subs:(S.subs||[]).map(x=>x.a)});
const recs=(seed,n=12)=>api('recs',JSON.stringify({...profile(),seed,n}));
function toast(t){const e=$('#toast');e.textContent=t;e.classList.add('on');clearTimeout(toast.t);toast.t=setTimeout(()=>e.classList.remove('on'),2200)}
async function refresh(){const r=await api('list');S.songs=r.songs;S.max=r.max;S.ch=r.channels||[];S.notes=r.notes||[];S.rate=r.rate||0.004;buildAM()}

/* ---------- player ---------- */
const A=$('#au');let ac,an;
function viz(){if(ac)return ac.resume();ac=new AudioContext();const s=ac.createMediaElementSource(A);an=ac.createAnalyser();an.fftSize=128;buildEQ(s);an.connect(ac.destination)}
const paint=()=>{const s=byId(cur());if(!s)return;$('#pa').innerHTML=art(s,'xs');$('#na').innerHTML=art(s)};
const coverHue=s=>new Promise(r=>{if(!s.cover)return r(hue(s));const i=new Image();i.onload=()=>{const c=document.createElement('canvas');c.width=c.height=1;const x=c.getContext('2d');x.drawImage(i,0,0,1,1);const[R,G,B]=x.getImageData(0,0,1,1).data,m=Math.max(R,G,B),d=m-Math.min(R,G,B);let h=0;if(d){h=m===R?((G-B)/d)%6:m===G?(B-R)/d+2:(R-G)/d+4;h=Math.round(h*60);if(h<0)h+=360}r(d<20?hue(s):h)};i.onerror=()=>r(hue(s));i.src=`?api=cover&id=${s.id}&v=${s.cover}`});
function play(list,i){S.queue=list.map(s=>s.id);S.qi=i;load()}
function load(){const s=byId(cur());if(!s)return;A.src='?api=stream&id='+s.id;viz();A.play().catch(()=>{});
 S.plays[s.id]=(S.plays[s.id]||0)+1;S.recent=[s.id,...S.recent.filter(x=>x!==s.id)].slice(0,30);SV('plays',S.plays);SV('recent',S.recent);
 const f=new FormData();f.append('id',s.id);api('play',f);s.plays++;
 coverHue(s).then(h=>document.documentElement.style.setProperty('--h',h));document.title=s.title+' · Mist';
 $('#pa').innerHTML=art(s,'xs');$('#pt').textContent=s.title;$('#ps').innerHTML=arLink(s)+(GUEST?' <em class="pvw">30s preview</em>':'');$('#ph').dataset.id=s.id;
 $('#na').innerHTML=art(s);$('#nt').textContent=s.title;$('#nr').innerHTML=arLink(s)+' · '+esc(s.album);
 if('mediaSession'in navigator){navigator.mediaSession.metadata=new MediaMetadata({title:s.title,artist:s.artist,album:s.album,artwork:s.cover?[{src:'?api=cover&id='+s.id+'&v='+s.cover}]:[]});
  navigator.mediaSession.setActionHandler('nexttrack',()=>next(0));navigator.mediaSession.setActionHandler('previoustrack',prev)}
 syncLikes();drawQ();lyr();if(!$('#cmp').hidden)cmShow($('#cmp'),cur());dialSync();$$('.row').forEach(r=>r.classList.toggle('on',r.dataset.id===s.id))}
async function next(auto){
 if(S.shuf&&S.queue.length>1){let j;do j=Math.random()*S.queue.length|0;while(j===S.qi);S.qi=j;return load()}
 if(S.qi+1<S.queue.length){S.qi++;return load()}
 if(S.rep===1){S.qi=0;return load()}
 const r=await recs(cur(),8);if(r.length){S.songs.forEach(x=>r.find(y=>y.id===x.id)&&(x.why=r.find(y=>y.id===x.id).why));S.queue.push(...r.map(s=>s.id));S.qi++;load();toast('Autoplay: similar songs')}}
function prev(){if(A.currentTime>3||S.qi<1){A.currentTime=0}else{S.qi--;load()}}
const toggle=()=>{if(!A.src)return;A.paused?A.play():A.pause()};
A.onended=()=>{if(GUEST){previewWall();return}if(SL.end){sleepOff(true);return}S.rep===2?(A.currentTime=0,A.play()):next(1)};
A.onplay=A.onpause=()=>{$('#bpp').innerHTML=ic(A.paused?'play':'pause')};
A.ontimeupdate=()=>{const p=A.duration?A.currentTime/A.duration*1000:0;const k=$('#sk');k.value=p;k.style.setProperty('--p',p/10+'%');$('#tc').textContent=fmt(A.currentTime);$('#td').textContent=fmt(A.duration)};
$('#sk').oninput=e=>{if(A.duration)A.currentTime=e.target.value/1000*A.duration};
$('#vo').oninput=e=>{A.volume=e.target.value/100;e.target.style.setProperty('--p',e.target.value+'%');$('#bm').innerHTML=ic(A.volume?'vol':'mute')};
$('#bm').onclick=()=>{A.muted=!A.muted;$('#bm').innerHTML=ic(A.muted?'mute':'vol')};
$('#bpp').onclick=toggle;$('#bn').onclick=()=>next(0);$('#bp').onclick=prev;
$('#bs').onclick=e=>{S.shuf=!S.shuf;e.currentTarget.classList.toggle('on',S.shuf)};
$('#br').onclick=e=>{S.rep=(S.rep+1)%3;e.currentTarget.classList.toggle('on',S.rep>0);e.currentTarget.title=['Repeat off','Repeat all','Repeat one'][S.rep];toast(e.currentTarget.title)};
function drawQ(){$('#nq').innerHTML=S.queue.slice(S.qi+1,S.qi+16).map((id,i)=>{const s=byId(id);return s?`<div class="row" data-q="${S.qi+1+i}">${art(s,'sm')}<div class="t"><b>${esc(s.title)}</b><small>${esc(s.artist)}</small></div></div>`:''}).join('')||'<small style="color:var(--mu)">Queue is empty. Similar songs will autoplay.</small>'}
(function loop(){requestAnimationFrame(loop);if(!an||!$('#np').classList.contains('open'))return;const c=$('#cv'),x=c.getContext('2d'),d=new Uint8Array(an.frequencyBinCount);an.getByteFrequencyData(d);x.clearRect(0,0,c.width,c.height);
 const w=c.width/48;x.fillStyle=getComputedStyle(document.documentElement).getPropertyValue('--ac')||'#9ad';x.fillStyle=`hsl(${getComputedStyle(document.documentElement).getPropertyValue('--h')} 65% 72%)`;
 for(let i=0;i<48;i++){const h=Math.max(3,d[i]/255*c.height);x.fillRect(i*w+1,c.height-h,w-3,h)}})();
addEventListener('keydown',e=>{if(/INPUT|SELECT|TEXTAREA/.test(e.target.tagName)&&e.target.type!=='range')return;
 if(e.code==='Space'){e.preventDefault();toggle()}else if(e.key==='ArrowRight')e.shiftKey?next(0):A.currentTime+=5;else if(e.key==='ArrowLeft')e.shiftKey?prev():A.currentTime-=5;else if(e.key==='m')$('#bm').click();else if(e.key==='l'&&cur())like(cur())});

/* ---------- likes, playlists, menu ---------- */
function like(id){if(!ME)return gate('like songs');const i=S.likes.indexOf(id);i<0?S.likes.push(id):S.likes.splice(i,1);SV('likes',S.likes);syncLikes();toast(i<0?'Added to Liked Songs':'Removed from Liked Songs');if(location.hash==='#/liked')route()}
const syncLikes=()=>$$('[data-a=like]').forEach(b=>b.classList.toggle('on',S.likes.includes(b.dataset.id)));
function savePls(){SV('pls',S.pls);drawPls()}
const drawPls=()=>$('#pls').innerHTML=S.pls.map(p=>`<a href="#/pl/${p.id}">${esc(p.name)}</a>`).join('')||'<small style="padding:0 12px;color:var(--mu)">No playlists yet</small>';
function newPl(ids=[]){const n=prompt('Playlist name');if(!n)return;const p={id:Date.now().toString(36),name:n.slice(0,60),ids};S.pls.push(p);savePls();toast('Created '+p.name);return p}
function menu(id,btn,plid){if(!ME)return gate('use song options');closeMenu();const m=document.createElement('div');m.id='menu';
 m.innerHTML=`<button data-m="artist">Go to artist</button><button data-m="sub">${isSub(byId(id)?.artist)?'Unsubscribe from':'Subscribe to'} artist</button><button data-m="credits">View credits</button><button data-m="cm">Comments</button><button data-m="next">Play next</button><button data-m="queue">Add to queue</button><hr>${S.pls.map(p=>`<button data-m="pl:${p.id}">Add to ${esc(p.name)}</button>`).join('')}<button data-m="newpl">New playlist with song</button><hr>${byId(id)?.mine?`<button data-m="art">Change artwork</button>${byId(id)?.cover?'<button data-m="noart">Remove artwork</button>':''}`:''}<hr>${plid?'<button data-m="rm">Remove from this playlist</button>':''}${byId(id)?.mine?'<button data-m="del" style="color:#ff9b9b">Delete from library</button>':''}`;
 document.body.appendChild(m);const r=btn.getBoundingClientRect();m.style.top=Math.min(r.bottom,innerHeight-m.offsetHeight-10)+'px';m.style.left=Math.max(8,Math.min(r.left-170,innerWidth-220))+'px';
 m.onclick=async e=>{const k=e.target.dataset.m;if(!k)return;closeMenu();
  if(k==='artist'){location.hash='#/a/'+aid(byId(id).artist)}
  else if(k==='sub'){toggleSub(byId(id).artist)}
  else if(k==='credits'){credits(id)}
  else if(k==='cm'){cmModal(id)}
  else if(k==='next'){S.queue.splice(S.qi+1,0,id);drawQ();toast('Plays next')}
  else if(k==='queue'){S.queue.push(id);drawQ();toast('Added to queue')}
  else if(k==='newpl')newPl([id]);
  else if(k.startsWith('pl:')){const p=S.pls.find(x=>x.id===k.slice(3));if(!p.ids.includes(id))p.ids.push(id);savePls();toast('Added to '+p.name)}
  else if(k==='art'){const i=document.createElement('input');i.type='file';i.accept='image/*';i.onchange=async()=>{const g=i.files[0];if(!g)return;if(g.size>5242880)return toast('Artwork must be under 5 MB');const f=new FormData();f.append('id',id);f.append('cover',g);const r=await api('setcover',f);if(r.error)return toast(r.error);await refresh();route();paint();toast('Artwork updated')};i.click()}
  else if(k==='noart'){const f=new FormData();f.append('id',id);await api('setcover',f);await refresh();route();paint();toast('Artwork removed')}
  else if(k==='rm'){const p=S.pls.find(x=>x.id===plid);p.ids=p.ids.filter(x=>x!==id);savePls();route()}
  else if(k==='del'&&confirm('Delete this song permanently?')){const f=new FormData();f.append('id',id);await api('delete',f);await refresh();route();toast('Song deleted')}}}
const closeMenu=()=>$('#menu')?.remove();

/* ---------- views ---------- */
const row=(s,i,l,pl='')=>`<div class="row${cur()===s.id?' on':''}" data-id="${s.id}" data-l="${l}" data-i="${i}" data-pl="${pl}"><span class="n">${i+1}</span>${art(s,'sm')}<div class="t"><b>${esc(s.title)}${sched(s)}</b><small>${arLink(s)}</small></div><span class="al">${esc(s.album)}</span><button class="lk ${S.likes.includes(s.id)?'on':''}" data-a="like" data-id="${s.id}" title="Like">${ic('heart')}</button><span class="d">${fmt(s.dur)}</span><button data-a="menu" data-id="${s.id}" data-pl="${pl}" title="More">${ic('dots')}</button></div>`;
const rows=(list,l,pl)=>(LISTS[l]=list,list.map((s,i)=>row(s,i,l,pl)).join(''));
const cards=(list,l)=>(LISTS[l]=list,list.map((s,i)=>`<div class="card" data-l="${l}" data-i="${i}">${art(s)}<b>${esc(s.title)}</b><small>${esc(s.why||s.artist)}</small></div>`).join(''));
const empty=()=>`<div class="empty"><h1>Your library is quiet</h1><p>Upload a few songs and Mist builds your home, search and recommendations.</p><a class="pri" href="#/upload">Upload music</a></div>`;
const artistCards=(names=[...new Set(S.songs.map(s=>s.artist))].sort())=>names.map(a=>{const ss=S.songs.filter(s=>s.artist===a);return `<a class="acard" href="#/a/${aid(a)}">${art(ss.find(s=>s.cover)||ss[0])}<b>${esc(a)}${chOf(a)?VB('sm'):''}</b><small>${ss.length} songs</small></a>`}).join('');
const playBtn=l=>`<button class="pri" data-a="playall" data-l="${l}">Play</button><button class="ghost" data-a="shufall" data-l="${l}">Shuffle</button>`;
const V={
 home(){const h=new Date().getHours();if(!S.songs.length)return $('#view').innerHTML=empty();
  const rc=S.recent.map(byId).filter(Boolean).slice(0,12),nw=[...S.songs].sort((a,b)=>b.added-a.added).slice(0,12),gs=[...new Set(S.songs.map(s=>s.genre))];
  $('#view').innerHTML=`<h1>${h<5?'Still up':h<12?'Good morning':h<18?'Good afternoon':'Good evening'}</h1><p class="sub">${S.songs.length} songs in your library</p>${guestBanner()}${dialSection()}<h2>${GUEST?'Popular now':'Made for you'}</h2><div class="shelf" id="sh-recs"></div>${rc.length?`<h2>Recently played</h2><div class="shelf">${cards(rc,'rc')}</div>`:''}${subShelf()}${vShelf()}<h2>New uploads</h2><div class="shelf">${cards(nw,'nw')}</div><h2>Browse by genre</h2><div class="chips">${gs.map(g=>`<button data-g="${esc(g)}">${esc(g)}</button>`).join('')}</div>`;
  (GUEST?Promise.resolve([...S.songs].sort((a,b)=>b.plays-a.plays||b.added-a.added).slice(0,12)):recs(null,12)).then(r=>{if(location.hash.match(/home|^$/))$('#sh-recs').innerHTML=cards(r,'recs')})},
 search(){const gs=[...new Set(S.songs.map(s=>s.genre))];window.G=window.G||'';
  $('#view').innerHTML=`<h1>Search</h1><input class="search" id="q" placeholder="Songs, artists, albums" autofocus><div class="chips">${gs.map(g=>`<button data-g="${esc(g)}" class="${G===g?'on':''}">${esc(g)}</button>`).join('')}</div><div id="res"></div>`;
  const go=()=>{const q=$('#q').value.toLowerCase(),r=S.songs.filter(s=>(!G||s.genre===G)&&(s.title+s.artist+s.album+s.genre).toLowerCase().includes(q));const ar=q?[...new Set(S.songs.filter(s=>s.artist.toLowerCase().includes(q)).map(s=>s.artist))].slice(0,8):[];$('#res').innerHTML=(ar.length?`<h2>Artists</h2><div class="shelf">${artistCards(ar)}</div><h2>Songs</h2>`:'')+(r.length?rows(r,'sr'):'<p class="sub">No matches. Try another word or clear the genre.</p>')};
  $('#q').oninput=go;go();$$('.chips button').forEach(b=>b.onclick=()=>{G=G===b.dataset.g?'':b.dataset.g;V.search()})},
 library(){const so=window.SO||'added';const l=[...S.songs].sort((a,b)=>so==='added'?b.added-a.added:so==='plays'?b.plays-a.plays:String(a[so]).localeCompare(b[so]));
  $('#view').innerHTML=`<h1>Library</h1><div class="hd">${playBtn('lib')}<select id="so" style="width:auto"><option value="added">Recently added</option><option value="title">Title</option><option value="artist">Artist</option><option value="plays">Most played</option></select></div>${S.songs.length?`<h2>Artists</h2><div class="shelf">${artistCards()}</div><h2>Songs</h2>`+rows(l,'lib'):empty()}`;
  $('#so').value=so;$('#so').onchange=e=>{SO=e.target.value;V.library()}},
 liked(){const l=S.likes.map(byId).filter(Boolean);$('#view').innerHTML=`<h1>Liked Songs</h1><p class="sub">${l.length} songs</p>${l.length?`<div class="hd">${playBtn('lk')}</div>`+rows(l,'lk'):'<p class="sub">Tap the heart on any song to save it here.</p>'}`},
 pl(id){const p=S.pls.find(x=>x.id===id);if(!p)return location.hash='#/home';const l=p.ids.map(byId).filter(Boolean);
  $('#view').innerHTML=`<h1>${esc(p.name)}</h1><p class="sub">${l.length} songs</p><div class="hd">${l.length?playBtn('pp'):''}<button class="ghost" data-a="ren">Rename</button><button class="ghost" data-a="delpl">Delete playlist</button></div>${rows(l,'pp',id)}`;
  $('[data-a=ren]').onclick=()=>{const n=prompt('Rename playlist',p.name);if(n){p.name=n;savePls();V.pl(id)}};
  $('[data-a=delpl]').onclick=()=>{if(confirm('Delete this playlist?')){S.pls=S.pls.filter(x=>x!==p);savePls();location.hash='#/library'}}},
 artist(n){const name=AM[n]||decodeURIComponent(n||''),l=S.songs.filter(s=>s.artist===name);markSeen(name);const ch=chOf(name);
  if(!l.length&&ch)return $('#view').innerHTML=chOnly(ch,name);
  if(!l.length)return $('#view').innerHTML=`<div class="empty"><h1>Artist not found</h1><p>No songs by this artist are in your library.</p><a class="pri" href="#/library">Back to library</a></div>`;
  const top=[...l].sort((a,b)=>b.plays-a.plays||b.added-a.added).slice(0,5),tp=l.reduce((a,s)=>a+s.plays,0),als=[...new Set(l.map(s=>s.album))],gs=[...new Set(l.map(s=>s.genre))];
  const sim=[...new Set(S.songs.map(s=>s.artist))].filter(a=>a!==name).map(a=>({a,n:S.songs.filter(s=>s.artist===a&&gs.includes(s.genre)).length})).filter(x=>x.n).sort((x,y)=>y.n-x.n).slice(0,8).map(x=>x.a);
  $('#view').innerHTML=`<div class="ah">${ch&&ch.img?chImg(ch,'hero'):art(l.find(s=>s.cover)||l[0],'hero')}<div><small>${ch?'Official Artist Channel':'Artist'}</small><h1>${esc(name)}${ch?VB():''}</h1><p class="sub">${l.length} songs · ${als.length} ${als.length>1?'albums':'album'} · ${gs.join(', ')} · ${tp} plays<span id="subc" data-n="${esc(name)}">${loadSubc(name)||''}</span></p>${ch?bioBlock(ch):''}<div class="hd">${playBtn('ar')}${subBtn(name)}<button class="ghost" data-share="${esc(name)}">Share</button>${ch&&ch.mine?'<a class="ghost" href="#/studio">Artist Studio</a>':''}</div></div></div>
  <h2>Popular</h2>${rows(top,'apop')}<h2>Albums</h2><div class="shelf">${als.map((al,i)=>{const a=l.filter(s=>s.album===al);LISTS['al'+i]=a;return `<div class="card" data-l="al${i}" data-i="0">${art(a.find(s=>s.cover)||a[0])}<b>${esc(al)}</b><small>${relTag(a)}</small></div>`}).join('')}</div>
  <h2>All songs</h2>${rows(l,'ar')}${sim.length?`<h2>Fans also like</h2><div class="shelf">${artistCards(sim)}</div>`:''}`},
 upload(){const items=[];const GN=['Pop','Rock','Hip-hop','Electronic','Jazz','Classical','Lo-fi','R&B','Folk','Indie','Bollywood','Other'];
  $('#view').innerHTML=`<h1>Upload</h1><p class="sub">MP3, M4A, WAV, OGG, FLAC, AAC or OPUS, up to ${S.max} MB each.</p><label class="drop" id="dz"><input type="file" id="fi" accept="audio/*,.flac,.opus,.m4a" multiple hidden><b>Drop songs here</b><small>or choose files from your device</small></label><datalist id="gl">${GN.map(g=>`<option>${g}</option>`).join('')}</datalist><div id="ul"></div><div id="ub" hidden><div class="bar big"><i id="ob"></i></div><div class="ubar"><small id="ot" style="color:var(--mu)"></small><button class="pri" id="go">Upload all</button></div></div>`;
  const dz=$('#dz');['dragover','dragenter'].forEach(e=>dz.addEventListener(e,x=>{x.preventDefault();dz.classList.add('hot')}));['dragleave','drop'].forEach(e=>dz.addEventListener(e,x=>{x.preventDefault();dz.classList.remove('hot')}));
  dz.addEventListener('drop',e=>add(e.dataTransfer.files));$('#fi').onchange=e=>add(e.target.files);
  function add(fs){for(const f of fs){if(!/\.(mp3|m4a|aac|wav|ogg|opus|flac)$/i.test(f.name)){toast('Skipped '+f.name+': unsupported type');continue}
   if(f.size>S.max*1048576){toast('Skipped '+f.name+': over '+S.max+' MB');continue}
   const base=f.name.replace(/\.[^.]+$/,''),[ar,ti]=base.includes(' - ')?base.split(/ - (.+)/):['',base],it={f,dur:0,done:0},el=document.createElement('div');el.className='up';
   el.innerHTML=`<div class="top"><label class="pick" title="Choose artwork"><span>Add artwork</span><input type="file" accept="image/*" hidden></label><div class="fl"><input name="title" placeholder="Title" value="${esc(ti)}"><input name="artist" placeholder="Artist" value="${esc(ar)}"><input name="album" placeholder="Album"><input name="genre" placeholder="Genre" list="gl"></div></div><div class="ex"><input name="credits" placeholder="Credits (e.g. Writer: A; Producer: B)"><label class="lyb">Add lyrics (.lrc / .txt)<input type="file" accept=".lrc,.txt,text/plain" hidden></label></div><div class="bar"><i></i></div><small>Ready · ${(f.size/1048576).toFixed(1)} MB</small>`;
   it.el=el;items.push(it);$('#ul').appendChild(el);
   const pk=$('.pick',el),pf=$('input',pk);pf.onchange=()=>{const g=pf.files[0];if(!g)return;if(!g.type.startsWith('image/')||g.size>5242880){toast('Artwork must be an image under 5 MB');return}it.cover=g;pk.innerHTML=`<img src="${URL.createObjectURL(g)}" alt="Selected artwork">`;pk.appendChild(pf)};
   const lb=$('.lyb',el),lf=$('input',lb);lf.onchange=async()=>{const g=lf.files[0];if(!g)return;if(g.size>200000){toast('Lyrics file is too large');return}it.lyrics=await g.text();lb.firstChild.textContent=/\[\d+:\d+/.test(it.lyrics)?'Synced lyrics added \u2713':'Lyrics added \u2713'};const a=new Audio(URL.createObjectURL(f));a.onloadedmetadata=()=>{it.dur=a.duration;URL.revokeObjectURL(a.src)}}
   $('#ub').hidden=!items.length;$('#ot').textContent=items.filter(i=>!i.done).length+' songs ready'}
  const send=(it,onp)=>new Promise(res=>{const x=new XMLHttpRequest(),fd=new FormData(),st=$('small',it.el),t0=Date.now();fd.append('audio',it.f);$$('input[name]',it.el).forEach(i=>fd.append(i.name,i.value));fd.append('dur',it.dur);if(it.cover)fd.append('cover',it.cover);if(it.lyrics)fd.append('lyrics',it.lyrics);
   x.open('POST','?api=upload');x.setRequestHeader('X-CSRF',CSRF);x.upload.onprogress=e=>{if(!e.lengthComputable)return;const p=e.loaded/e.total*100;$('.bar i',it.el).style.width=p+'%';const sp=e.loaded/1048576/((Date.now()-t0)/1000||1);st.textContent=`Uploading ${p.toFixed(0)}% · ${sp.toFixed(1)} MB/s`;onp(e.loaded)};
   x.onload=()=>{let r={};try{r=JSON.parse(x.responseText)}catch{}if(x.status===200){it.done=1;st.textContent='Uploaded';st.className='ok';$$('input',it.el).forEach(i=>i.disabled=true)}else{st.textContent=r.error||'Upload failed';st.className='err'}res()};
   x.onerror=()=>{st.textContent='Network error. Try again.';st.className='err';res()};x.send(fd)});
  $('#go').onclick=async()=>{const todo=items.filter(i=>!i.done);if(!todo.length)return;$('#go').disabled=true;const tot=todo.reduce((a,i)=>a+i.f.size,0);let base=0;
   for(const it of todo){await send(it,l=>{const p=(base+l)/tot*100;$('#ob').style.width=p+'%';$('#ot').textContent=`Overall ${p.toFixed(0)}%`});base+=it.f.size}
   const n=items.filter(i=>i.done).length;$('#ob').style.width='100%';$('#ot').textContent=`${n} uploaded`;$('#go').disabled=false;await refresh();toast(n+' songs added to your library')}}
};
const NAV=[['home','Home'],['search','Search'],['library','Library'],['liked','Liked'],['subs','Subscribed'],['upload','Upload']];
$('#nav').innerHTML=NAV.map(([r,t])=>`<a href="#/${r}" data-r="${r}">${ic({liked:'heart',upload:'up',library:'lib',subs:'bell'}[r]||r)}${t}</a>`).join('');
function route(){if(!ME&&!GUEST)return;const[r,a]=(location.hash.slice(2)||'home').split('/');$$('#nav a').forEach(x=>x.classList.toggle('on',x.dataset.r===r));if(GUEST&&!['home','search','library','a','artist'].includes(r))guestWall();else(V[r]||V.home)(a);$('#view').scrollTop=0;$('#np').classList.remove('open');syncLikes();drawSubs();dialSync()}
addEventListener('hashchange',route);

/* ---------- credits, sleep timer, synced lyrics ---------- */
S.lc={};
function modal(html){closeModal();const m=document.createElement('div');m.id='modal';m.innerHTML=`<div class="mb" role="dialog" aria-modal="true">${html}</div>`;m.onclick=e=>{if(e.target===m||e.target.closest('[data-x]'))closeModal()};document.body.appendChild(m);return m}
const closeModal=()=>$('#modal')?.remove();
addEventListener('keydown',e=>{if(e.key==='Escape'){closeModal();closeMenu()}});addEventListener('hashchange',closeModal);
function credits(id){const s=byId(id);if(!s)return;
 const f=[['Title',esc(s.title)],['Artist',arLink(s)],['Album',esc(s.album)],['Genre',esc(s.genre)],['Duration',fmt(s.dur)],['Format',esc(s.fmt||'')+' \u00b7 '+(s.size/1048576).toFixed(1)+' MB'],['Added',new Date(s.added*1000).toLocaleDateString(undefined,{dateStyle:'medium'})],['Plays',s.plays+' total \u00b7 '+(S.plays[id]||0)+' by you'],['Lyrics',s.lrc?'Available':'None'],['Uploaded by',esc(s.by||'Unknown')]];
 const cr=(s.credits||'').split(/\n|;/).map(x=>x.trim()).filter(Boolean).map(x=>{const i=x.indexOf(':');return i>0&&i<30?[esc(x.slice(0,i).trim()),esc(x.slice(i+1).trim())]:['Credit',esc(x)]});
 const m=modal(`<h3>${esc(s.title)}</h3><small style="color:var(--mu)">Song credits</small><dl>${cr.map(([a,b])=>`<dt>${a}</dt><dd>${b}</dd>`).join('')||'<dt>Credits</dt><dd style="color:var(--mu)">No credits added yet</dd>'}</dl><h4>Details</h4><dl>${f.map(([a,b])=>`<dt>${a}</dt><dd>${b}</dd>`).join('')}</dl><div class="hd">${s.mine?'<button class="pri" data-ed>Edit credits &amp; lyrics</button>':''}<button class="ghost" data-x>Close</button></div>`);
 const eb=$('[data-ed]',m);if(eb)eb.onclick=()=>editor(id)}
async function editor(id){const s=byId(id);if(!s)return;if(S.lc[id]===undefined)S.lc[id]=s.lrc?(await api('lyrics&id='+id)).lyrics:'';
 const m=modal(`<h3>Edit credits &amp; lyrics</h3><small style="color:var(--mu)">${esc(s.title)}</small><p style="margin:14px 0 4px">Credits <small style="color:var(--mu)">(one per line or split with ;, like Writer: Name)</small></p><textarea id="ec" style="min-height:80px">${esc(s.credits||'')}</textarea><p style="margin:14px 0 4px">Lyrics <small style="color:var(--mu)">(paste LRC for synced lines, like [01:23.45] words)</small></p><textarea id="elx">${esc(S.lc[id])}</textarea><div class="hd" style="margin-top:14px"><button class="pri" data-sv>Save</button><label class="ghost" style="cursor:pointer">Load .lrc / .txt<input type="file" id="ef" accept=".lrc,.txt,text/plain" hidden></label><button class="ghost" data-x>Cancel</button></div>`);
 $('#ef',m).onchange=async e=>{const g=e.target.files[0];if(g&&g.size<200000)$('#elx',m).value=await g.text()};
 $('[data-sv]',m).onclick=async()=>{const f=new FormData(),ly=$('#elx',m).value;f.append('id',id);f.append('credits',$('#ec',m).value);f.append('lyrics',ly);const r=await api('setmeta',f);if(r.error)return toast(r.error);
  S.lc[id]=ly;await refresh();closeModal();toast('Saved');if(cur()===id)lyr()}}
/* sleep timer: counts down from the chosen time, fades the last 10 s, then pauses */
const SL={end:0,t:0,iv:0};
const pad=n=>String(n).padStart(2,'0'),fmtL=ms=>{const s=Math.max(0,Math.ceil(ms/1000)),h=s/3600|0,m=s%3600/60|0;return h?`${h}:${pad(m)}:${pad(s%60)}`:`${m}:${pad(s%60)}`};
function sleepOff(fired){clearInterval(SL.iv);SL.t=0;SL.end=0;$('#bzt').textContent='';$('#bz').classList.remove('on');if(fired)toast('Sleep timer ended. Good night!')}
function sleepSet(min){sleepOff();SL.t=Date.now()+min*60000;$('#bz').classList.add('on');SL.iv=setInterval(tick,250);tick();toast('Sleep timer set for '+min+' min')}
function sleepEnd(){sleepOff();SL.end=1;$('#bz').classList.add('on');$('#bzt').textContent='End';toast('Will stop after this song')}
function tick(){const left=SL.t-Date.now();if(left<=0){A.pause();A.volume=$('#vo').value/100;return sleepOff(true)}
 $('#bzt').textContent=fmtL(left);const e=$('#slt');if(e)e.textContent=fmtL(left);if(left<10000)A.volume=$('#vo').value/100*left/10000}
function sleepMenu(btn){closeMenu();const m=document.createElement('div'),on=SL.t||SL.end;m.id='menu';
 m.innerHTML=`<div style="padding:8px 12px 4px;color:var(--mu);font-size:13px">${SL.end?'Stops after this song':SL.t?'Stops in <b id="slt" style="color:var(--ac)">'+fmtL(SL.t-Date.now())+'</b>':'Stop playback in\u2026'}</div>${SL.t?'<button data-s="+5">Add 5 minutes</button>':''}${on?'<button data-s="x" style="color:#ff9b9b">Cancel timer</button><hr>':''}${[5,10,15,30,45,60].map(n=>`<button data-s="${n}">${n} minutes</button>`).join('')}<button data-s="end">End of this song</button><hr><div style="display:flex;gap:6px;padding:4px 6px"><input id="slc" type="number" min="1" max="720" placeholder="Custom min" style="padding:6px 8px"><button data-s="c" style="width:auto;background:var(--ac);color:#0b1418;font-weight:700">Set</button></div>`;
 m.onclick=e=>{const k=e.target.dataset.s;if(!k)return;let v=k;if(k==='c'){v=+$('#slc').value;if(!(v>=1))return toast('Enter minutes (1 to 720)')}
  closeMenu();if(k==='x')sleepOff();else if(k==='+5'){SL.t+=300000;tick()}else if(k==='end')sleepEnd();else sleepSet(Math.min(720,+v))};
 document.body.appendChild(m);const r=btn.getBoundingClientRect();m.style.top=Math.max(8,r.top-m.offsetHeight-8)+'px';m.style.left=Math.max(8,Math.min(r.left-90,innerWidth-228))+'px'}
$('#bz').innerHTML=ic('moon')+'<span id="bzt"></span>';$('#bz').onclick=e=>{e.stopPropagation();sleepMenu(e.currentTarget)};
/* synced lyrics (LRC) */
const LY={id:null,lines:[],synced:false,idx:-1};
function parseLrc(t){const out=[],re=/\[(\d+):(\d+(?:[.:]\d+)?)\]/g;let off=0;
 for(const raw of t.split(/\r?\n/)){const o=raw.match(/^\[offset:\s*(-?\d+)\]/i);if(o){off=+o[1]/1000;continue}
  const ts=[...raw.matchAll(re)];if(!ts.length)continue;const text=raw.replace(re,'').replace(/<\d+:\d+(?:[.:]\d+)?>/g,'').trim();
  for(const m of ts)out.push({t:+m[1]*60+parseFloat(m[2].replace(':','.'))-off,text})}
 return out.sort((a,b)=>a.t-b.t)}
async function lyr(){const s=byId(cur()),ly=$('#ly');if(!s)return;if(GUEST){ly.className='';ly.innerHTML='<div class="lnote">Log in to see lyrics.</div>';return}LY.id=s.id;LY.idx=-1;LY.lines=[];LY.synced=false;
 if(!s.lrc){ly.className='';ly.innerHTML=`<div class="lnote">No lyrics for this song yet.${s.mine?`<br><button class="ghost" data-ed="${s.id}" style="margin-top:10px">Add lyrics</button>`:''}</div>`;return}
 ly.innerHTML='<div class="lnote">Loading lyrics\u2026</div>';
 if(S.lc[s.id]===undefined){try{S.lc[s.id]=(await api('lyrics&id='+s.id)).lyrics}catch{S.lc[s.id]=''}}
 if(LY.id!==s.id)return;const t=S.lc[s.id],l=parseLrc(t);
 if(l.length>1){LY.lines=l;LY.synced=true;ly.className='';ly.innerHTML=l.map((x,i)=>`<p data-i="${i}">${esc(x.text||'\u266a')}</p>`).join('');syncLy(true)}
 else{ly.className='plain';ly.innerHTML='<div class="lnote">Not time-synced. Add an .lrc file for line-by-line sync.</div>'+t.split(/\r?\n/).map(x=>`<p>${esc(x)||'&nbsp;'}</p>`).join('')}}
function syncLy(f){const ly=$('#ly');if(!LY.synced||ly.hidden)return;const t=A.currentTime+.2;let lo=0,hi=LY.lines.length-1,i=-1;
 while(lo<=hi){const m=lo+hi>>1;if(LY.lines[m].t<=t){i=m;lo=m+1}else hi=m-1}
 if(i===LY.idx&&!f)return;LY.idx=i;const ps=$$('p',ly);ps.forEach((p,k)=>p.className=k===i?'on':k<i?'past':'');const p=ps[i];
 if(p)ly.scrollTo({top:p.offsetTop-ly.clientHeight/2+p.offsetHeight/2,behavior:'smooth'})}
A.addEventListener('timeupdate',()=>syncLy());A.addEventListener('seeked',()=>syncLy());
function setTab(t){$$('#np .tabs button').forEach(b=>b.classList.toggle('on',b.dataset.t===t));$('#nq').hidden=t!=='q';$('#ly').hidden=t!=='l';$('#eqp').hidden=t!=='e';$('#cmp').hidden=t!=='c';if(t==='l'||t==='e'||t==='c')$('#np').classList.add('open');if(t==='l')syncLy(true);if(t==='e')drawEQ();if(t==='c')cmShow($('#cmp'),cur())}
$('#np .tabs').onclick=e=>{const b=e.target.closest('button');if(b)setTab(b.dataset.t)};$('#bl').onclick=()=>setTab('l');
$('#ly').addEventListener('click',e=>{const p=e.target.closest('p[data-i]');if(p&&LY.synced){A.currentTime=LY.lines[+p.dataset.i].t;A.play()}const b=e.target.closest('[data-ed]');if(b)editor(b.dataset.ed)});

/* ---------- subscriptions ---------- */
S.subs=LS('subs',[]);
const subIdx=a=>S.subs.findIndex(x=>x.a===a),isSub=a=>subIdx(a)>=0;
const newCount=x=>S.songs.filter(s=>s.artist===x.a&&s.added*1000>x.seen).length;
const subBtn=a=>`<button class="ghost subb${isSub(a)?' on':''}" data-sub="${esc(a)}">${isSub(a)?'Subscribed \u2713':'Subscribe'}</button>`;
function syncSub(){$$('.subb').forEach(b=>{const on=isSub(b.dataset.sub);b.classList.toggle('on',on);b.textContent=on?'Subscribed \u2713':'Subscribe'})}
function toggleSub(a){if(!ME)return gate('subscribe to artists');const i=subIdx(a);if(i>=0){S.subs.splice(i,1);toast('Unsubscribed from '+a)}else{S.subs.push({a,t:Date.now(),seen:Date.now()});toast('Subscribed to '+a)}
 SV('subs',S.subs);drawSubs();syncSub();showSubc(a);if(location.hash.startsWith('#/subs'))V.subs()}
function markSeen(a){const x=S.subs[subIdx(a)];if(x&&newCount(x)){x.seen=Date.now();SV('subs',S.subs)}}
const subsSorted=()=>[...S.subs].sort((a,b)=>a.a.localeCompare(b.a));
function drawSubs(){const e=$('#sublist');if(!e)return;
 e.innerHTML=subsSorted().map(x=>{const n=newCount(x);return `<a href="#/a/${aid(x.a)}"><span class="nm">${esc(x.a)}</span>${n?`<span class="bd">${n}</span>`:''}</a>`}).join('')||'<small style="padding:0 12px;color:var(--mu)">Subscribe to artists to see them here</small>'}
const subCards=()=>subsSorted().map(x=>{const ss=S.songs.filter(s=>s.artist===x.a),n=newCount(x);
 return `<a class="acard" href="#/a/${aid(x.a)}">${art(ss.find(s=>s.cover)||ss[0]||{title:x.a,artist:x.a})}<b>${esc(x.a)}</b><small>${ss.length} ${ss.length===1?'song':'songs'}${n?` \u00b7 <i class="nw">${n} new</i>`:''}</small></a>`}).join('');
const subSongs=()=>{const n=S.subs.map(x=>x.a);return S.songs.filter(s=>n.includes(s.artist)).sort((a,b)=>b.added-a.added)};
const subShelf=()=>{const l=subSongs().slice(0,12);return l.length?`<h2>From your subscriptions</h2><div class="shelf">${cards(l,'sbs')}</div>`:''};
V.subs=()=>{
 if(!S.subs.length){const sg=[...new Set(S.songs.map(s=>s.artist))].slice(0,8);
  $('#view').innerHTML=`<h1>Subscriptions</h1><p class="sub">Follow artists to keep their new songs one tap away.</p><div class="empty" style="padding:36px 10px"><p>You are not subscribed to anyone yet.<br>Open an artist page and tap Subscribe.</p></div>${sg.length?`<h2>Artists to explore</h2><div class="agrid">${artistCards(sg)}</div>`:''}`;return}
 const fresh=subSongs().slice(0,20);
 $('#view').innerHTML=`<h1>Subscriptions</h1><p class="sub">${S.subs.length} ${S.subs.length===1?'artist':'artists'} \u00b7 tap one to visit their page</p><div class="agrid">${subCards()}</div><h2>Latest from your artists</h2>${fresh.length?`<div class="hd">${playBtn('sn')}</div>`+rows(fresh,'sn'):'<p class="sub">No songs from your subscribed artists yet.</p>'}`};
document.addEventListener('click',e=>{const b=e.target.closest('[data-sub]');if(b)toggleSub(b.dataset.sub)});

/* ---------- accounts: login, sign up, per-user data ---------- */
let CSRF='',ME=null,mode='login',GUEST=false;
const userData=()=>({likes:S.likes,plays:S.plays,recent:S.recent,pls:S.pls,subs:S.subs});
function pushData(keep){clearTimeout(SV.t);SV.p=0;if(!ME)return Promise.resolve();return fetch('?api=savedata',{method:'POST',headers:{'X-CSRF':CSRF},body:JSON.stringify(userData()),keepalive:!!keep}).catch(()=>{})}
addEventListener('pagehide',()=>{if(SV.p)pushData(true)});document.addEventListener('visibilitychange',()=>{if(document.hidden&&SV.p)pushData(true)});
function authMode(m){mode=m;const L=m==='login';$('#at').textContent=L?'Welcome back':'Create your account';$('#as').textContent=L?'Log in to pick up where you left off.':'Your likes, playlists and subscriptions are saved to your account.';
 $('#an').hidden=L;$('#aname').required=!L;$('#ab').textContent=L?'Log in':'Sign up';$('#ap').autocomplete=L?'current-password':'new-password';$('#ap').minLength=L?1:8;$('#ap').placeholder=L?'':'8+ characters';$('#ae').textContent='';
 $('#asw').innerHTML=L?'New to Mist? <a href="#" data-m="signup">Create an account</a>':'Already have an account? <a href="#" data-m="login">Log in</a>'}
function showAuth(m){$('#auth').hidden=false;$('#app').inert=true;$('#me').hidden=true;$('#ax').hidden=!GUEST;authMode(m||'login');setTimeout(()=>$('#aemail').focus(),50)}
$('#asw').onclick=e=>{const a=e.target.closest('a[data-m]');if(a){e.preventDefault();authMode(a.dataset.m)}};
$('#asp').onchange=e=>{$('#ap').type=e.target.checked?'text':'password'};
$('#af').onsubmit=async e=>{e.preventDefault();const f=new FormData(),b=$('#ab');f.append('email',$('#aemail').value);f.append('password',$('#ap').value);
 if(mode==='signup'){f.append('name',$('#aname').value);f.append('import',JSON.stringify(userData()))}
 b.disabled=true;const r=await fetch('?api='+mode,{method:'POST',body:f,headers:{'X-CSRF':CSRF}}).then(x=>x.json()).catch(()=>({error:'Network error. Check your connection and try again.'}));b.disabled=false;
 if(r.error){$('#ae').textContent=r.error;return}
 $('#ap').value='';$('#asp').checked=false;$('#ap').type='password';['likes','plays','recent','pls','subs'].forEach(k=>localStorage.removeItem('mist.'+k));if(GUEST){location.reload();return}await enter(r)};
function drawMe(){const b=$('#me');b.hidden=!ME;if(ME){b.textContent=ME.name[0].toUpperCase();b.title=ME.name;const n=(S.notes||[]).filter(x=>!x.read).length;if(n)b.dataset.n=n;else delete b.dataset.n}}
async function enter(r){CSRF=r.csrf;ME=r.user;const d=r.data||{};S.likes=d.likes||[];S.plays=d.plays||{};S.recent=d.recent||[];S.pls=d.pls||[];S.subs=d.subs||[];
 $('#auth').hidden=true;$('#app').inert=false;drawMe();drawPls();await refresh();drawMe();route();drawSubs();const nn=(S.notes||[]).filter(x=>!x.read).length;if(nn)toast(nn===1?'You have 1 new notification':'You have '+nn+' new notifications')}
async function boot(){$('#app').inert=true;let r;try{r=await fetch('?api=me').then(x=>x.json())}catch{showAuth();$('#ae').textContent='Cannot reach the server. Connect to the internet to log in.';return}
 CSRF=r.csrf;if(!r.user)return enterGuest();await enter(r)}
async function logout(){await pushData();try{await api('logout',new FormData())}catch{}try{(await caches.keys()).forEach(k=>caches.delete(k))}catch{}location.hash='';location.reload()}
$('#me').onclick=e=>{e.stopPropagation();closeMenu();const m=document.createElement('div');m.id='menu';
 m.innerHTML=`<div style="padding:8px 12px"><b>${esc(ME.name)}</b><br><small style="color:var(--mu)">${esc(ME.email)}</small></div><hr><button data-u="nt">Notifications${(S.notes||[]).some(x=>!x.read)?' ('+S.notes.filter(x=>!x.read).length+')':''}</button><button data-u="acc">Account &amp; data</button><button data-u="stu">${myCh()?'Artist Studio':'Create Artist Channel'}${ME.admin&&S.ch.some(c=>c.status==='pending')?' ('+S.ch.filter(c=>c.status==='pending').length+')':''}</button><button data-u="out" style="color:#ff9b9b">Log out</button>`;
 m.onclick=x=>{const k=x.target.dataset.u;if(!k)return;closeMenu();k==='nt'?openNotes():k==='acc'?location.hash='#/account':k==='stu'?location.hash='#/studio':logout()};document.body.appendChild(m);m.style.top='58px';m.style.right='16px'};
V.account=()=>{const own=S.songs.filter(s=>s.own),tp=Object.values(S.plays).reduce((a,b)=>a+b,0);
 $('#view').innerHTML=`<div class="ah"><div class="art hero" style="--h:${hue({title:ME.name,artist:''})};border-radius:50%"><span>${esc(ME.name[0])}</span></div><div><small>${ME.admin?'Admin account':'Account'}</small><h1>${esc(ME.name)}</h1><p class="sub">${esc(ME.email)} \u00b7 Member since ${new Date(ME.created*1000).toLocaleDateString(undefined,{dateStyle:'medium'})}</p><div class="hd"><button class="ghost" id="lo">Log out</button></div></div></div>
 <div class="stats">${[['Uploads',own.length],['Liked',S.likes.length],['Playlists',S.pls.length],['Subscriptions',S.subs.length],['Plays',tp]].map(([a,b])=>`<div><b>${b}</b><small>${a}</small></div>`).join('')}</div>
 <h2>Profile</h2><div class="fm"><label>Display name<input id="acn" value="${esc(ME.name)}" maxlength="30"></label><button class="pri" id="acs">Save name</button></div>
 <h2>Password</h2><div class="fm"><label>Current password<input type="password" id="acc" autocomplete="current-password"></label><label>New password<input type="password" id="acw" autocomplete="new-password" placeholder="8+ characters"></label><button class="pri" id="acp">Change password</button></div>
 ${chBlock()}<h2>Your data</h2><p class="sub">Likes, playlists, subscriptions and listening history are saved to your account and follow you to any device.</p><div class="hd"><button class="ghost" id="acx">Export my data</button><button class="ghost" id="acd" style="color:#ff9b9b">Delete account</button></div>
 ${own.length?`<h2>Your uploads</h2>${rows(own,'own')}`:''}`;
 $('#lo').onclick=logout;
 $('#acs').onclick=async()=>{const f=new FormData();f.append('op','name');f.append('name',$('#acn').value);const r=await api('account',f);if(r.error)return toast(r.error);ME=r.user;drawMe();toast('Name updated');V.account()};
 $('#acp').onclick=async()=>{const f=new FormData();f.append('op','password');f.append('current',$('#acc').value);f.append('new',$('#acw').value);const r=await api('account',f);if(r.error)return toast(r.error);$('#acc').value=$('#acw').value='';toast('Password changed')};
 $('#acx').onclick=()=>{const b=new Blob([JSON.stringify({account:{name:ME.name,email:ME.email},...userData()},null,2)],{type:'application/json'}),a=document.createElement('a');a.href=URL.createObjectURL(b);a.download='mist-data.json';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),1000)};
 $('#acd').onclick=()=>{const m=modal(`<h3>Delete account</h3><p class="sub" style="margin-top:8px">This permanently deletes your account, playlists, likes and history. Songs you uploaded stay in the library without an owner.</p><input type="password" id="dpw" placeholder="Confirm your password" autocomplete="current-password"><div class="hd" style="margin-top:14px"><button class="pri" id="dgo" style="background:#ff9b9b">Delete forever</button><button class="ghost" data-x>Cancel</button></div>`);
  $('#dgo',m).onclick=async()=>{const f=new FormData();f.append('op','delete');f.append('current',$('#dpw',m).value);const r=await api('account',f);if(r.error)return toast(r.error);try{(await caches.keys()).forEach(k=>caches.delete(k))}catch{}location.hash='';location.reload()}}};

/* subscriber counts: other users from the server + you */
const SC={};
function showSubc(name){const e=$('#subc');if(!e||e.dataset.n!==name||SC[name]===undefined)return;const t=SC[name]+(isSub(name)?1:0);e.textContent=(e.dataset.f?'':' \u00b7 ')+t.toLocaleString()+(t===1?' subscriber':' subscribers')}
function loadSubc(name){api('subcount&n='+encodeURIComponent(name)).then(r=>{if(r.error)return;SC[name]=r.others;showSubc(name)})}

/* share artist page */
const artistUrl=n=>location.origin+location.pathname+'#/a/'+aid(n);
function shareArtist(name){const url=artistUrl(name);
 const m=modal(`<h3>Share ${esc(name)}</h3><p class="sub" style="margin:6px 0 12px">Anyone with an account on this Mist server can open this link.</p><input id="shu" readonly value="${esc(url)}" onfocus="this.select()"><div class="hd" style="margin-top:14px"><button class="pri" data-c>Copy link</button>${navigator.share?'<button class="ghost" data-n>Share\u2026</button>':''}<button class="ghost" data-x>Close</button></div>`);
 $('[data-c]',m).onclick=async()=>{try{await navigator.clipboard.writeText(url)}catch{const i=$('#shu',m);i.select();document.execCommand('copy')}toast('Link copied')};
 const nb=$('[data-n]',m);if(nb)nb.onclick=()=>navigator.share({title:name+' on Mist',text:'Listen to '+name+' on Mist',url}).catch(()=>{})}
document.addEventListener('click',e=>{const b=e.target.closest('[data-share]');if(b)shareArtist(b.dataset.share)});

/* ---------- Official Artist Channels: apply, verify, release ---------- */
S.ch=[];let CHIMG=null,RCV=null;
const GENRES=['Pop','Rock','Hip-hop','Electronic','Jazz','Classical','Lo-fi','R&B','Folk','Indie','Bollywood','Other'];
const myCh=()=>S.ch.find(c=>c.mine),chOf=n=>S.ch.find(c=>c.status==='verified'&&c.name.toLowerCase()===String(n).toLowerCase());
const VB=(c='')=>`<span class="vf ${c}" title="Official Artist Channel">\u2713</span>`;
const RT={single:'Single',ep:'EP',album:'Album'},dt=t=>new Date(t*1000).toLocaleString(undefined,{dateStyle:'medium',timeStyle:'short'});
const isLive=s=>!(s.pub*1000>Date.now()),sched=s=>isLive(s)?'':'<em class="nw" style="margin-left:8px;font-size:12px">Scheduled</em>';
const relTag=a=>{const f=a[0];return (f.rtype?RT[f.rtype]+' \u00b7 '+new Date((f.pub||f.added)*1000).getFullYear()+' \u00b7 ':'')+a.length+(a.length>1?' songs':' song')+(isLive(f)?'':' \u00b7 Scheduled')};
const chImg=(c,cls='')=>`<div class="art ${cls}" style="--h:${hue({title:c.name,artist:''})}">${c.img?`<img src="?api=avatar&id=${c.id}&v=${c.img}" alt="">`:`<span>${esc(c.name[0])}</span>`}</div>`;
const linkList=l=>(l||[]).filter(u=>/^https?:\/\//i.test(u)).map(u=>`<a class="ar" href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(u.replace(/^https?:\/\//i,'').replace(/\/$/,''))}</a>`).join(' \u00b7 ');
const bioBlock=c=>(c.bio||(c.links&&c.links.length))?`<div class="bio">${c.bio?`<p>${esc(c.bio)}</p>`:''}${c.links&&c.links.length?`<p>${linkList(c.links)}</p>`:''}</div>`:'';
const chOnly=(c,n)=>`<div class="ah">${chImg(c,'hero')}<div><small>Official Artist Channel</small><h1>${esc(n)}${VB()}</h1><p class="sub"><span id="subc" data-f="1" data-n="${esc(n)}">${loadSubc(n)||''}</span></p>${bioBlock(c)}<div class="hd">${subBtn(n)}<button class="ghost" data-share="${esc(n)}">Share</button>${c.mine?'<a class="ghost" href="#/studio">Artist Studio</a>':''}</div></div></div><p class="sub" style="margin-top:22px">No releases yet.</p>`;
function chBlock(){const c=myCh(),st={verified:'Verified',pending:'Under review',rejected:'Not approved',terminated:'Terminated'};
 return `<h2>Artist channel</h2><p class="sub">${c?`${esc(c.name)} \u00b7 ${st[c.status]}`:'Release your own music with an Official Artist Channel.'}</p><a class="ghost" href="#/studio">${c?'Open Artist Studio':'Create Artist Channel'}</a>`}
const profileFields=c=>`<div class="rel"><label class="pick big" id="chp">${c&&c.img?`<img src="?api=avatar&id=${c.id}&v=${c.img}" alt="">`:'<span>Artist photo<br>(square)</span>'}<input type="file" id="chimg" accept="image/*" hidden></label><div class="rf"><label>Bio<textarea id="chb" rows="4" maxlength="600" placeholder="Tell listeners about you">${esc(c?c.bio:'')}</textarea></label><label>Links (one per line)<textarea id="chl" rows="3" placeholder="https://...">${esc(c&&c.links?c.links.join('\n'):'')}</textarea></label></div></div>`;
const applyForm=()=>`<p class="sub">Create an Official Artist Channel to release your own songs under your artist name. New channels are reviewed by an admin before they can release music.</p><div class="rel"><label class="pick big" id="chp"><span>Artist photo<br>(square)</span><input type="file" id="chimg" accept="image/*" hidden></label><div class="rf"><label>Artist name<input id="chn" maxlength="60" placeholder="The name listeners will see"></label><label>Bio<textarea id="chb" rows="3" maxlength="600"></textarea></label><label>Links (one per line)<textarea id="chl" rows="3" placeholder="https://..."></textarea></label><label>How can we verify you?<textarea id="chv" rows="2" maxlength="800" placeholder="Link to your official profile, label or another proof"></textarea></label><label class="chk"><input type="checkbox" id="chr"> I own or control the rights to the music I will release</label><button class="pri" data-st="apply">Submit for review</button></div></div>`;
function dash(c){const mine=S.songs.filter(s=>s.ch===c.id||(s.own&&s.artist===c.name)),m=new Map();mine.forEach(s=>{const k=s.rel||'a:'+s.album;if(!m.has(k))m.set(k,[]);m.get(k).push(s)});
 const g=[...m.values()].map(a=>a.sort((x,y)=>(x.tn||0)-(y.tn||0))).sort((a,b)=>b[0].added-a[0].added),tp=mine.reduce((a,s)=>a+s.plays,0);
 return `<div class="ah">${chImg(c,'hero')}<div><small>Official Artist Channel</small><h1>${esc(c.name)}${VB()}</h1><p class="sub">${g.length} ${g.length===1?'release':'releases'} \u00b7 ${mine.length} songs \u00b7 ${tp} plays<span id="subc" data-n="${esc(c.name)}">${loadSubc(c.name)||''}</span></p>${bioBlock(c)}<div class="hd"><button class="pri" data-st="release">New release</button><a class="ghost" href="#/a/${aid(c.name)}">View public page</a><button class="ghost" data-st="edit">Edit profile</button></div></div></div>
 ${earn(c,mine)}<h2>Your releases</h2>${g.length?g.map((a,i)=>{LISTS['rg'+i]=a;const f=a[0];return `<div class="rr">${art(a.find(s=>s.cover)||f,'sm')}<div class="t"><b>${esc(f.album)}</b><small>${RT[f.rtype]||'Single'} \u00b7 ${a.length} ${a.length>1?'tracks':'track'} \u00b7 ${isLive(f)?'Live':'Scheduled for '+dt(f.pub)} \u00b7 ${a.reduce((x,s)=>x+s.plays,0)} plays \u00b7 ${$m(a.reduce((x,s)=>x+s.plays,0)*(S.rate||.004))}</small></div><button class="ghost" data-st="playg" data-i="${i}">Play</button>${f.rel?`<button class="ghost" data-st="dates" data-rel="${f.rel}">Change date</button>`:''}<button class="ghost" data-st="delrel" data-i="${i}" style="color:#ff9b9b">Delete</button></div>`}).join(''):'<p class="sub">No releases yet. Press New release to publish your first song.</p>'}`}
function review(){const rq=S.ch.filter(x=>x.status==='pending');
 return `<h2>Channel requests${rq.length?`<span class="bd2">${rq.length}</span>`:''}</h2>`+(rq.length?rq.map(x=>`<div class="up"><b>${esc(x.name)}</b><small>Requested by ${esc(x.owner||'')} \u00b7 ${dt(x.created)} \u00b7 ${S.songs.filter(s=>s.artist.toLowerCase()===x.name.toLowerCase()).length} existing songs under this name</small>${x.bio?`<p style="margin:8px 0">${esc(x.bio)}</p>`:''}${x.links&&x.links.length?`<p>${linkList(x.links)}</p>`:''}<p style="color:var(--mu);margin:8px 0">Proof: ${esc(x.proof||'none given')}</p><div class="hd" style="margin:0"><button class="pri" data-st="approve" data-id="${x.id}">Approve</button><button class="ghost" data-st="reject" data-id="${x.id}">Reject</button></div></div>`).join(''):'<p class="sub">No pending requests.</p>')}
V.studio=()=>{CHIMG=null;const c=myCh();let h='<h1>Artist Studio</h1>';
 if(!c)h+=applyForm();
 else if(c.status!=='verified'){const T=c.status==='terminated';h+=`<div class="rr"><div class="t"><span class="stbadge ${c.status==='pending'?'p':'r'}">${c.status==='pending'?'Under review':T?'Terminated':'Not approved'}</span><b style="display:block;margin-top:8px">${esc(c.name)}</b><small>${c.status==='pending'?'An admin will review your channel. You can release music as soon as it is approved.':T?'This channel was terminated by an admin. Reason: '+esc(c.note||'No reason given')+'. You can no longer release music under this name.':'Reason: '+esc(c.note||'No reason given')}</small></div>${c.status==='rejected'?'<button class="pri" data-st="edit">Edit &amp; resubmit</button>':''}${T?'':`<button class="ghost" data-st="withdraw" data-id="${c.id}">${c.status==='pending'?'Withdraw':'Delete'}</button>`}</div>`}
 else h+=dash(c);
 if(ME.admin)h+=review()+manage();
 $('#view').innerHTML=h};
V.release=()=>{const c=myCh();if(!c||c.status!=='verified'){location.hash='#/studio';return}
 RCV=null;const tr=[];let busy=0;const rid=Array.from(crypto.getRandomValues(new Uint8Array(4)),b=>b.toString(16).padStart(2,'0')).join('');
 $('#view').innerHTML=`<h1>New release</h1><p class="sub">Releasing as ${esc(c.name)} ${VB()}</p>
 <div class="rel"><label class="pick big" title="Square cover art"><span>Cover art<br>(square)</span><input type="file" id="rcvi" accept="image/*" hidden></label>
 <div class="rf"><label>Type<select id="rt"><option value="single">Single (1 track)</option><option value="ep">EP (2 to 6 tracks)</option><option value="album">Album (2 or more tracks)</option></select></label><label>Title<input id="rti" maxlength="100" placeholder="Release title"></label><label>Genre<input id="rg" list="gl2" maxlength="40" placeholder="Pop, Rock, Lo-fi\u2026"></label>
 <fieldset><legend>Release date</legend><label class="chk"><input type="radio" name="rd" value="now" checked> Release immediately</label><label class="chk"><input type="radio" name="rd" value="sch"> Schedule <input type="datetime-local" id="rdt" disabled></label></fieldset></div></div>
 <datalist id="gl2">${GENRES.map(g=>`<option>${g}</option>`).join('')}</datalist>
 <h2>Tracks</h2><label class="drop" id="rdz"><input type="file" id="rfi" accept="audio/*,.flac,.opus,.m4a" multiple hidden><b>Drop audio files here</b><small>or choose files. Tracks are released in the order listed.</small></label><div id="rtl"></div>
 <div id="rbx" hidden><div class="bar big"><i id="rob"></i></div><div class="ubar"><small id="rot" style="color:var(--mu)"></small><button class="pri" id="rgo">Release</button></div></div>`;
 $$('[name=rd]').forEach(r=>r.onchange=()=>{$('#rdt').disabled=$('[name=rd]:checked').value!=='sch';$('#rgo').textContent=$('#rdt').disabled?'Release':'Schedule release'});
 const num=()=>{tr.forEach((t,i)=>$('.tn',t.el).textContent=i+1);$('#rbx').hidden=!tr.length},dz=$('#rdz');
 ['dragover','dragenter'].forEach(e=>dz.addEventListener(e,x=>{x.preventDefault();dz.classList.add('hot')}));['dragleave','drop'].forEach(e=>dz.addEventListener(e,x=>{x.preventDefault();dz.classList.remove('hot')}));
 const add=fs=>{for(const f of fs){if(!/\.(mp3|m4a|aac|wav|ogg|opus|flac)$/i.test(f.name)){toast('Skipped '+f.name+': unsupported type');continue}if(f.size>S.max*1048576){toast(f.name+' is over '+S.max+' MB');continue}
  const t={f,dur:0,done:0,el:document.createElement('div')};t.el.className='up';
  t.el.innerHTML=`<div class="ex"><b class="tn" style="align-self:center;min-width:20px"></b><input name="title" value="${esc(f.name.replace(/\.[^.]+$/,''))}" placeholder="Track title"><input name="credits" placeholder="Credits (Writer: A; Producer: B)"><label class="lyb">Add lyrics<input type="file" accept=".lrc,.txt,text/plain" hidden></label><button class="ghost" title="Remove track">\u2715</button></div><div class="bar"><i></i></div><small>Ready \u00b7 ${(f.size/1048576).toFixed(1)} MB</small>`;
  const a=new Audio(URL.createObjectURL(f));a.onloadedmetadata=()=>{t.dur=a.duration;URL.revokeObjectURL(a.src)};
  const lb=$('.lyb',t.el),lf=$('input',lb);lf.onchange=async()=>{const g=lf.files[0];if(!g||g.size>200000)return;t.lyrics=await g.text();lb.firstChild.textContent=/\[\d+:\d+/.test(t.lyrics)?'Synced lyrics \u2713':'Lyrics \u2713'};
  $('button',t.el).onclick=()=>{if(busy)return;t.el.remove();tr.splice(tr.indexOf(t),1);num()};
  tr.push(t);$('#rtl').appendChild(t.el)}num()};
 $('#rfi').onchange=e=>add(e.target.files);dz.addEventListener('drop',e=>add(e.dataTransfer.files));
 const send=(t,tn,m,onp)=>new Promise(res=>{const x=new XMLHttpRequest(),fd=new FormData(),st=$('small',t.el),t0=Date.now();
  fd.append('audio',t.f);fd.append('title',$('[name=title]',t.el).value);fd.append('credits',$('[name=credits]',t.el).value);fd.append('artist',c.name);fd.append('album',m.title);fd.append('genre',$('#rg').value);fd.append('dur',t.dur);fd.append('ch',c.id);fd.append('rel',rid);fd.append('rtype',m.type);fd.append('tn',tn);fd.append('pub',m.pub);
  if(RCV)fd.append('cover',RCV);if(t.lyrics)fd.append('lyrics',t.lyrics);
  x.open('POST','?api=upload');x.setRequestHeader('X-CSRF',CSRF);
  x.upload.onprogress=e=>{if(!e.lengthComputable)return;const p=e.loaded/e.total*100;$('.bar i',t.el).style.width=p+'%';st.textContent=`Uploading ${p.toFixed(0)}% \u00b7 ${(e.loaded/1048576/((Date.now()-t0)/1000||1)).toFixed(1)} MB/s`;onp(e.loaded)};
  x.onload=()=>{let r={};try{r=JSON.parse(x.responseText)}catch{}if(x.status===200){t.done=1;st.textContent='Uploaded';st.className='ok';$$('input',t.el).forEach(i=>i.disabled=true);res(1)}else{st.textContent=r.error||'Upload failed';st.className='err';res(0)}};
  x.onerror=()=>{st.textContent='Network error. Try again.';st.className='err';res(0)};x.send(fd)});
 $('#rgo').onclick=async()=>{const type=$('#rt').value,title=$('#rti').value.trim(),n=tr.length;
  if(!title)return toast('Enter a release title');if(!n)return toast('Add at least one track');
  if(type==='single'&&n!==1)return toast('A single has exactly 1 track');if(type==='ep'&&(n<2||n>6))return toast('An EP has 2 to 6 tracks');if(type==='album'&&n<2)return toast('An album needs at least 2 tracks');
  let pub=0;if($('[name=rd]:checked').value==='sch'){const t=Date.parse($('#rdt').value);if(!t||t<Date.now()+120000)return toast('Pick a release date at least 2 minutes from now');pub=Math.floor(t/1000)}
  $('#rgo').disabled=true;busy=1;const todo=tr.filter(t=>!t.done),tot=todo.reduce((a,t)=>a+t.f.size,0);let base=0,failed=0;
  for(const t of todo){const ok=await send(t,tr.indexOf(t)+1,{type,title,pub},l=>{const p=(base+l)/tot*100;$('#rob').style.width=p+'%';$('#rot').textContent='Uploading '+p.toFixed(0)+'%'});base+=t.f.size;if(!ok)failed++}
  busy=0;$('#rgo').disabled=false;await refresh();
  if(failed){$('#rot').textContent=failed+' track(s) failed. Fix the problem and press the button again to retry only those.';return}
  toast(pub?'Release scheduled':'Released!');location.hash='#/studio'}};
document.addEventListener('change',e=>{const i=e.target;if(i.id!=='chimg'&&i.id!=='rcvi')return;const g=i.files[0];if(!g)return;if(!g.type.startsWith('image/')||g.size>5242880){toast('Image must be under 5 MB');return}
 const lb=i.closest('.pick');lb.innerHTML=`<img src="${URL.createObjectURL(g)}" alt="Selected image">`;lb.appendChild(i);if(i.id==='chimg')CHIMG=g;else RCV=g});
document.addEventListener('click',async e=>{const b=e.target.closest('[data-st]');if(!b)return;const a=b.dataset.st,c=myCh(),post=async(ep,f)=>{b.disabled=true;const r=await api(ep,f);b.disabled=false;return r};
 if(a==='release')location.hash='#/release';
 else if(a==='edit'){CHIMG=null;modal(`<h3>Edit artist profile</h3><p class="sub" style="margin:6px 0 14px">${esc(c.name)}</p>${profileFields(c)}<div class="hd" style="margin-top:16px"><button class="pri" data-st="save">${c.status==='rejected'?'Save &amp; resubmit':'Save'}</button><button class="ghost" data-x>Cancel</button></div>`)}
 else if(a==='apply'||a==='save'){const f=new FormData();
  if(a==='apply'){if(!$('#chn').value.trim())return toast('Enter your artist name');f.append('name',$('#chn').value);f.append('rights',$('#chr').checked?'1':'');f.append('proof',$('#chv').value)}else f.append('id',c.id);
  f.append('bio',$('#chb').value);f.append('links',$('#chl').value);if(CHIMG)f.append('avatar',CHIMG);
  const r=await post(a==='apply'?'chcreate':'chupdate',f);if(r.error)return toast(r.error);CHIMG=null;closeModal();await refresh();toast(a==='apply'?(r.status==='verified'?'Channel created and verified':'Application submitted for review'):'Profile saved');route()}
 else if(a==='withdraw'){if(!confirm('Remove this artist channel?'))return;const f=new FormData();f.append('id',b.dataset.id);const r=await post('chdelete',f);if(r.error)return toast(r.error);await refresh();route()}
 else if(a==='terminate'){modal(`<h3>Terminate artist channel</h3><p class="sub" style="margin:6px 0 12px">${esc(b.dataset.name)} will lose its verified badge and can no longer release music. The name stays reserved.</p><label class="fm" style="max-width:none"><span style="color:var(--mu);font-size:13px">Reason (shown to the artist)</span><textarea id="tnote" rows="3" maxlength="300"></textarea></label><label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" id="ttake"> Also remove every song released by this channel</label><div class="hd" style="margin-top:14px"><button class="pri" id="tgo" style="background:#ff9b9b">Terminate channel</button><button class="ghost" data-x>Cancel</button></div>`);
  $('#tgo').onclick=async()=>{const f=new FormData();f.append('id',b.dataset.id);f.append('decision','terminate');f.append('note',$('#tnote').value);if($('#ttake').checked)f.append('takedown','1');const r=await api('chreview',f);if(r.error)return toast(r.error);closeModal();await refresh();toast(r.removed?'Terminated. '+r.removed+(r.removed>1?' songs':' song')+' removed.':'Channel terminated');route()}}
 else if(a==='reinstate'){if(!confirm('Reinstate this channel? It becomes verified again.'))return;const f=new FormData();f.append('id',b.dataset.id);f.append('decision','reinstate');const r=await post('chreview',f);if(r.error)return toast(r.error);await refresh();toast('Channel reinstated');route()}
 else if(a==='remove'){if(!confirm('Delete this channel record? The artist name becomes available again.'))return;const f=new FormData();f.append('id',b.dataset.id);const r=await post('chdelete',f);if(r.error)return toast(r.error);await refresh();toast('Channel record deleted');route()}
 else if(a==='approve'||a==='reject'){const f=new FormData();f.append('id',b.dataset.id);f.append('decision',a);if(a==='reject'){const n=prompt('Reason for rejecting (shown to the applicant)');if(n===null)return;f.append('note',n)}const r=await post('chreview',f);if(r.error)return toast(r.error);await refresh();toast(a==='approve'?'Channel approved':'Channel rejected');route()}
 else if(a==='playg'){const l=LISTS['rg'+b.dataset.i];if(l)play(l,0)}
 else if(a==='delrel'){const l=LISTS['rg'+b.dataset.i];if(!l||!confirm('Delete this release and its '+l.length+' track(s)?'))return;for(const s of l){const f=new FormData();f.append('id',s.id);await api('delete',f)}await refresh();toast('Release deleted');route()}
 else if(a==='dates'){modal(`<h3>Change release date</h3><p class="sub" style="margin:6px 0 14px">Songs stay hidden from everyone else until the release date.</p><div class="rf"><fieldset><label class="chk"><input type="radio" name="rd2" value="now"> Release now</label><label class="chk"><input type="radio" name="rd2" value="sch" checked> Schedule <input type="datetime-local" id="rdt2"></label></fieldset></div><div class="hd" style="margin-top:16px"><button class="pri" data-st="dsave" data-rel="${b.dataset.rel}">Save</button><button class="ghost" data-x>Cancel</button></div>`)}
 else if(a==='dsave'){let pub=0;if($('[name=rd2]:checked').value==='sch'){const t=Date.parse($('#rdt2').value);if(!t||t<Date.now()+120000)return toast('Pick a date at least 2 minutes from now');pub=Math.floor(t/1000)}
  const f=new FormData();f.append('rel',b.dataset.rel);f.append('pub',pub);const r=await post('relpub',f);if(r.error)return toast(r.error);closeModal();await refresh();toast(pub?'Release rescheduled':'Released now');route()}});

/* ---------- notifications, verified shelf, admin channel management ---------- */
function openNotes(){const l=S.notes||[];modal(`<h3>Notifications</h3><div style="margin:12px 0">${l.length?l.map(x=>`<div class="up" style="${x.read?'opacity:.7':''}"><span>${esc(x.text)}</span><small>${dt(x.t)}${x.read?'':' \u00b7 new'}</small></div>`).join(''):'<p class="sub">Nothing yet. Updates about your artist channel appear here.</p>'}</div><div class="hd"><button class="ghost" data-x>Close</button></div>`);
 if(l.some(x=>!x.read))api('notesread',new FormData()).then(()=>{l.forEach(x=>x.read=1);drawMe()})}
const vShelf=()=>{const n=S.ch.filter(c=>c.status==='verified'&&S.songs.some(s=>s.artist===c.name&&isLive(s))).map(c=>c.name);return n.length?`<h2>Verified artists</h2><div class="shelf">${artistCards(n)}</div>`:''};
function manage(){const mg=S.ch.filter(x=>x.status!=='pending'),L={verified:'Verified',terminated:'Terminated',rejected:'Not approved'};
 const btns=x=>x.status==='verified'?`<a class="ghost" href="#/a/${aid(x.name)}" style="text-decoration:none">Open page</a><button class="ghost" data-st="terminate" data-id="${x.id}" data-name="${esc(x.name)}" style="color:#ff9b9b">Terminate</button>`:x.status==='terminated'?`<button class="pri" data-st="reinstate" data-id="${x.id}">Reinstate</button><button class="ghost" data-st="remove" data-id="${x.id}" style="color:#ff9b9b">Delete record</button>`:`<button class="pri" data-st="approve" data-id="${x.id}">Approve</button><button class="ghost" data-st="remove" data-id="${x.id}" style="color:#ff9b9b">Delete record</button>`;
 return `<h2>Artist channels</h2>`+(mg.length?mg.map(x=>`<div class="up"><b>${esc(x.name)}</b>${x.status==='verified'?VB():''}<small>${L[x.status]} \u00b7 ${esc(x.owner||'')} \u00b7 ${S.songs.filter(s=>s.ch===x.id).length} songs${x.note?' \u00b7 '+esc(x.note):''}</small><div class="hd" style="margin:8px 0 0">${btns(x)}</div></div>`).join(''):'<p class="sub">No channels yet.</p>')}

V.a=n=>V.artist(n);

/* ---------- equalizer (10-band, Web Audio) ---------- */
const EQF=[32,64,125,250,500,1000,2000,4000,8000,16000],EQL=['32','64','125','250','500','1k','2k','4k','8k','16k'];
const PRE={Flat:[0,0,0,0,0,0,0,0,0,0],'Bass boost':[6,5,4,2,0,0,0,0,0,0],'Treble boost':[0,0,0,0,0,1,3,5,6,7],Vocal:[-2,-2,-1,1,3,4,3,1,0,-1],Rock:[5,4,2,-1,-2,-1,2,4,5,5],Pop:[-1,2,4,5,3,0,-1,-1,-1,-1],Jazz:[3,2,1,2,-2,-2,0,1,2,3],Classical:[4,3,2,2,-1,-1,0,2,3,4],Electronic:[5,4,1,0,-2,2,1,1,4,5],'Lo-fi':[2,2,1,0,-1,-2,-3,-4,-6,-8]};
const EQ=(()=>{const d={on:true,pre:'Flat',g:PRE.Flat.slice(),preamp:0},v=LS('eq',{});if(v&&Array.isArray(v.g)&&v.g.length===10&&v.g.every(x=>typeof x==='number'))Object.assign(d,{on:v.on!==false,pre:String(v.pre||'Custom'),g:v.g.map(x=>Math.max(-12,Math.min(12,x))),preamp:Math.max(-12,Math.min(6,+v.preamp||0))});return d})();
const saveEQ=()=>localStorage.setItem('mist.eq',JSON.stringify({on:EQ.on,pre:EQ.pre,g:EQ.g,preamp:EQ.preamp}));
function buildEQ(src){EQ.nodes=EQF.map((f,i)=>{const n=ac.createBiquadFilter();n.type=i===0?'lowshelf':i===9?'highshelf':'peaking';n.frequency.value=f;n.Q.value=1.1;return n});
 EQ.gain=ac.createGain();let n=src;n.connect(EQ.gain);n=EQ.gain;EQ.nodes.forEach(x=>{n.connect(x);n=x});n.connect(an);applyEQ(true)}
function applyEQ(now){if(!EQ.nodes)return;const t=ac.currentTime,k=now?0:.02;EQ.nodes.forEach((n,i)=>n.gain.setTargetAtTime(EQ.on?EQ.g[i]:0,t,k||.001));
 const head=EQ.on?EQ.preamp-Math.max(0,...EQ.g)*.5:0;EQ.gain.gain.setTargetAtTime(Math.pow(10,head/20),t,k||.001)}
function drawEQ(){const e=$('#eqp'),names=Object.keys(PRE),cur=PRE[EQ.pre]&&PRE[EQ.pre].every((x,i)=>x===EQ.g[i])?EQ.pre:'Custom';
 e.innerHTML=`<div class="eqh"><label><input type="checkbox" id="eqon" ${EQ.on?'checked':''}> On</label><select id="eqpre">${[...names,'Custom'].map(n=>`<option${n===cur?' selected':''}>${n}</option>`).join('')}</select><button class="ghost" id="eqrs">Reset</button></div>
 <div class="eqg">${EQF.map((f,i)=>`<div class="eqb"><small class="gv" id="gv${i}">${EQ.g[i]>0?'+':''}${EQ.g[i]}</small><div class="eqs"><input type="range" min="-12" max="12" step="1" value="${EQ.g[i]}" data-i="${i}" aria-label="${EQL[i]} Hz"></div><small>${EQL[i]}</small></div>`).join('')}</div>
 <div class="eqpa">Preamp <input type="range" id="eqpa" min="-12" max="6" step="1" value="${EQ.preamp}"><span id="eqpv">${EQ.preamp>0?'+':''}${EQ.preamp} dB</span></div>
 <p class="eqn">Gains are in dB. The level is lowered automatically when you boost, so loud songs do not clip.</p>`;
 const fill=r=>r.style.setProperty('--p',(+r.value+12)/24*100+'%');$$('.eqs input',e).forEach(fill);fill($('#eqpa'));$('#eqpa').style.setProperty('--p',(EQ.preamp+12)/18*100+'%');
 e.oninput=ev=>{const t=ev.target;if(t.dataset.i!==undefined){const i=+t.dataset.i;EQ.g[i]=+t.value;EQ.pre='Custom';$('#gv'+i).textContent=(EQ.g[i]>0?'+':'')+EQ.g[i];fill(t);$('#eqpre').value='Custom'}
  else if(t.id==='eqpa'){EQ.preamp=+t.value;$('#eqpv').textContent=(EQ.preamp>0?'+':'')+EQ.preamp+' dB';t.style.setProperty('--p',(EQ.preamp+12)/18*100+'%')}
  else if(t.id==='eqon'){EQ.on=t.checked;toast(EQ.on?'Equalizer on':'Equalizer off')}
  else if(t.id==='eqpre'){if(PRE[t.value]){EQ.g=PRE[t.value].slice();EQ.pre=t.value;drawEQ()}}
  applyEQ();saveEQ()};
 $('#eqrs').onclick=()=>{EQ.g=PRE.Flat.slice();EQ.pre='Flat';EQ.preamp=0;EQ.on=true;applyEQ();saveEQ();drawEQ()}}
$('#be').onclick=()=>setTab('e');

/* ---------- comments: post, like, reply ---------- */
const cmWhen=t=>{const d=Date.now()/1000-t|0;return d<60?'just now':d<3600?(d/60|0)+'m ago':d<86400?(d/3600|0)+'h ago':d<2592000?(d/86400|0)+'d ago':new Date(t*1000).toLocaleDateString()};
const cmText=t=>esc(t).replace(/\n/g,'<br>');
function cmModal(id){const s=byId(id);if(!s)return;const m=modal(`<h3>Comments</h3><small style="color:var(--mu)">${esc(s.title)} \u00b7 ${esc(s.artist)}</small><div id="cmx" style="margin-top:12px"></div><div class="hd" style="margin-top:12px"><button class="ghost" data-x>Close</button></div>`);cmShow($('#cmx',m),id)}
async function cmShow(el,sid){if(GUEST){el.innerHTML='<div class="lnote">Log in to read and write comments.<br><button class="pri" data-gate="login" style="margin-top:12px">Log in</button></div>';return}if(!sid){el.innerHTML='<div class="lnote">Play a song to read and write comments.</div>';return}
 const st=el._cm&&el._cm.sid===sid?el._cm:(el._cm={sid,sort:'top',reply:null,prefill:'',open:new Set(),data:[]});
 if(!el._b){el._b=1;el.addEventListener('click',cmClick);el.addEventListener('change',e=>{if(e.target.dataset.cm==='sort'){el._cm.sort=e.target.value;cmDraw(el)}});
  el.addEventListener('input',e=>{if(e.target.matches('textarea')){const c=e.target.closest('.cc').querySelector('.cnt');if(c)c.textContent=500-e.target.value.length}});
  el.addEventListener('keydown',e=>{if((e.ctrlKey||e.metaKey)&&e.key==='Enter'&&e.target.matches('textarea')){const b=e.target.closest('.cc').querySelector('[data-cm=post]');if(b)b.click()}})}
 if(!st.data.length)el.innerHTML='<div class="lnote">Loading comments\u2026</div>';
 const r=await api('cmlist&id='+sid);if(el._cm!==st)return;if(r.error){el.innerHTML=`<div class="lnote">${esc(r.error)}</div>`;return}st.data=r.comments;cmDraw(el)}
function cmDraw(el){const st=el._cm,all=st.data,tops=all.filter(c=>!c.parent);
 tops.sort(st.sort==='top'?(a,b)=>b.likes-a.likes||b.t-a.t:(a,b)=>b.t-a.t);
 const keepM=$('.tm',el)?$('.tm',el).value:'',keepR=$('.rc',el)?$('.rc',el).value:null;
 const comp=(cls,parent,ph,val)=>`<div class="cc"><textarea class="${cls}" maxlength="500" placeholder="${ph}" rows="2"></textarea><div class="ca"><span class="cnt">${500-val.length}</span>${parent?'<button class="ghost" data-cm="cancel" style="padding:7px 14px">Cancel</button>':''}<button class="pri" data-cm="post"${parent?` data-parent="${parent}"`:''}>${parent?'Reply':'Comment'}</button></div></div>`;
 const one=(c,reply)=>`<div class="cm${reply?' rp':''}" data-id="${c.id}"><div class="av" style="--h:${hue({title:c.name,artist:''})}">${esc((c.name[0]||'?').toUpperCase())}</div><div class="cb"><div class="cn"><b>${esc(c.name)}</b>${c.owner?'<span class="u2">Uploader</span>':''}${cmWhen(c.t)}</div><div class="ct">${cmText(c.text)}</div><div class="cx"><button data-cm="like" class="${c.liked?'on':''}" aria-label="Like comment">${ic('heart')}<span>${c.likes||''}</span></button><button data-cm="reply" data-to="${esc(c.name)}">Reply</button>${c.canDel?'<button data-cm="del">Delete</button>':''}</div>${st.reply===c.id||(st.reply&&reply===false&&0)?comp('rc',c.parentId||c.id,'Write a reply\u2026',st.prefill):''}</div></div>`;
 const thread=c=>{const kids=all.filter(x=>x.parent===c.id).sort((a,b)=>a.t-b.t),open=st.open.has(c.id)||kids.length<=2||kids.some(k=>k.id===st.reply);
  return one(c,false).replace(/<\/div><\/div>$/,'</div></div>')+(kids.length?(open?kids.map(k=>one(k,true)).join(''):'')+(kids.length>2?`<div class="cm rp" data-id="${c.id}" style="padding:0 0 8px"><div class="cx"><button data-cm="more">${open?'Hide':'View'} ${kids.length} replies</button></div></div>`:''):'')};
 el.innerHTML=`${comp('tm',null,'Add a comment\u2026',keepM)}<div class="cmh"><span>${all.length} ${all.length===1?'comment':'comments'}</span><select data-cm="sort" aria-label="Sort comments"><option value="top"${st.sort==='top'?' selected':''}>Top</option><option value="new"${st.sort==='new'?' selected':''}>Newest</option></select></div>${tops.map(thread).join('')||'<div class="lnote">No comments yet. Start the conversation.</div>'}`;
 if(keepM)$('.tm',el).value=keepM;const rc=$('.rc',el);if(rc){rc.value=keepR!==null&&keepR!==''?keepR:st.prefill;const c=rc.closest('.cc').querySelector('.cnt');if(c)c.textContent=500-rc.value.length}
 if(el.id==='cmp'){const b=$('#np .tabs [data-t=c]');if(b)b.textContent='Comments'+(all.length?' ('+all.length+')':'')}}
async function cmClick(e){const el=e.currentTarget,st=el._cm,b=e.target.closest('[data-cm]');if(!b||!st)return;const act=b.dataset.cm,row=b.closest('[data-id]'),id=row&&row.dataset.id;
 if(act==='like'){const f=new FormData();f.append('id',id);const r=await api('cmlike',f);if(r.error)return toast(r.error);const c=st.data.find(x=>x.id===id);c.likes=r.likes;c.liked=r.liked;cmDraw(el)}
 else if(act==='reply'){st.reply=id;st.prefill=(st.data.find(x=>x.id===id)||{}).parent?'@'+b.dataset.to+' ':'';cmDraw(el);const t=$('.rc',el);if(t){t.focus();t.setSelectionRange(t.value.length,t.value.length)}}
 else if(act==='cancel'){st.reply=null;st.prefill='';cmDraw(el)}
 else if(act==='more'){st.open.has(id)?st.open.delete(id):st.open.add(id);cmDraw(el)}
 else if(act==='del'){if(!confirm('Delete this comment? Replies to it are removed too.'))return;const f=new FormData();f.append('id',id);const r=await api('cmdel',f);if(r.error)return toast(r.error);toast('Comment deleted');cmShow(el,st.sid)}
 else if(act==='post'){const ta=b.closest('.cc').querySelector('textarea'),t=ta.value.trim();if(!t)return toast('Write something first');b.disabled=true;
  const f=new FormData();f.append('song',st.sid);f.append('text',t);if(b.dataset.parent)f.append('parent',b.dataset.parent);const r=await api('cmpost',f);b.disabled=false;if(r.error)return toast(r.error);
  ta.value='';if(b.dataset.parent){st.reply=null;st.prefill='';const pc=st.data.find(x=>x.id===b.dataset.parent);st.open.add(pc&&pc.parent?pc.parent:b.dataset.parent)}else st.sort='new';await cmShow(el,st.sid);toast(b.dataset.parent?'Reply posted':'Comment posted')}}

/* ---------- simulated revenue (demo only) ---------- */
const $m=n=>'$'+n.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
const chSongs=c=>S.songs.filter(s=>s.ch===c.id||(s.own&&s.artist===c.name));
function earn(c,mine){const R=S.rate||.004,tp=mine.reduce((a,s)=>a+s.plays,0),all=tp*R,paid=c.paid||0,bal=Math.max(0,all-paid),days=[];
 for(let i=29;i>=0;i--){const d=new Date(Date.now()-i*864e5),k=d.toISOString().slice(0,10).replace(/-/g,'');days.push({d,n:mine.reduce((a,s)=>a+((s.d||{})[k]||0),0)})}
 const mx=Math.max(1,...days.map(x=>x.n)),n30=days.reduce((a,x)=>a+x.n,0),fd=x=>x.toLocaleDateString(undefined,{month:'short',day:'numeric'});
 const top=[...mine].sort((a,b)=>b.plays-a.plays).slice(0,5);
 return `<h2>Earnings<span class="demo">Demo</span></h2><div class="note"><b>Simulated earnings</b>These numbers are made up for demonstration. Mist does not pay real money. Revenue is estimated at ${$m(R*1000)} per 1,000 plays.</div>
 <div class="stats"><div><b>${$m(bal)}</b><small>Available balance</small></div><div><b>${$m(all)}</b><small>All-time earnings</small></div><div><b>${$m(n30*R)}</b><small>Last 30 days</small></div><div><b>${$m(paid)}</b><small>Paid out</small></div></div>
 <div class="chart" aria-label="Plays per day, last 30 days">${days.map(x=>`<i title="${fd(x.d)}: ${x.n} plays \u00b7 ${$m(x.n*R)}" style="height:${Math.max(3,x.n/mx*100)}%"></i>`).join('')}</div><div class="cap"><span>${fd(days[0].d)}</span><span>Daily plays, last 30 days</span><span>${fd(days[29].d)}</span></div>
 <div class="hd"><button class="pri" data-po ${bal<1?'disabled':''}>Request payout</button><small style="color:var(--mu)">${bal<1?'Minimum payout is $1.00':'Simulated payout'}</small></div>
 ${top.length?`<h2 style="font-size:17px">Top earning tracks</h2>${top.map(s=>`<div class="erow"><div><b>${esc(s.title)}</b><br><small>${esc(s.album)}</small></div><small>${s.plays} plays</small><b>${$m(s.plays*R)}</b></div>`).join('')}`:''}
 ${(c.pay||[]).length?`<h2 style="font-size:17px">Payout history</h2>${c.pay.slice().reverse().map(x=>`<div class="erow"><div><b>${esc(x.method)}</b><br><small>${esc(x.ref)} \u00b7 ${dt(x.t)}</small></div><small>Simulated</small><b>${$m(x.amount)}</b></div>`).join('')}`:''}`}
function payoutModal(){const c=myCh();if(!c)return;const bal=Math.max(0,chSongs(c).reduce((a,s)=>a+s.plays,0)*(S.rate||.004)-(c.paid||0));if(bal<1)return toast('You need at least $1.00 to request a payout');
 const m=modal(`<h3>Request payout</h3><p class="sub" style="margin:6px 0 12px">Available balance <b style="color:var(--tx)">${$m(bal)}</b></p><label class="fm" style="max-width:none"><span style="color:var(--mu);font-size:13px">Payout method</span><select id="pom"><option>PayPal</option><option>Bank transfer</option><option>UPI</option></select></label><p class="eqn">This is a simulated payout for demonstration. No real money is sent and no account details are collected.</p><div class="hd" style="margin-top:14px"><button class="pri" id="pogo">Withdraw ${$m(bal)}</button><button class="ghost" data-x>Cancel</button></div>`);
 $('#pogo',m).onclick=async()=>{const f=new FormData();f.append('method',$('#pom',m).value);const r=await api('chpayout',f);if(r.error)return toast(r.error);closeModal();await refresh();toast('Payout of '+$m(r.amount)+' recorded (simulated)');V.studio()}}
document.addEventListener('click',e=>{if(e.target.closest('[data-po]'))payoutModal()});

/* ---------- 3x3 dial: rounded square tiles built from what you play ---------- */
const DIAL={mode:(m=>['songs','artists','albums'].includes(m)?m:'songs')(localStorage.getItem('mist.dial')),items:[]};
const dialScore=s=>{const i=S.recent.indexOf(s.id);return Math.log(1+(S.plays[s.id]||0))*2+(i<0?0:3*Math.pow(.88,i))+(S.likes.includes(s.id)?.8:0)};
const dialRank=(a,f)=>[...a].sort((x,y)=>f(y)-f(x));
function dialItems(mode){const live=S.songs.filter(isLive);if(!live.length)return[];
 if(mode==='songs'){const base=[...dialRank(live.filter(s=>dialScore(s)>0),dialScore),...[...live].sort((a,b)=>b.plays-a.plays||b.rel-a.rel)],out=[],cnt={};
  for(const s of base){if(out.length>=9)break;if(out.includes(s)||(cnt[s.artist]||0)>=2)continue;out.push(s);cnt[s.artist]=(cnt[s.artist]||0)+1}
  for(const s of base){if(out.length>=9)break;if(!out.includes(s))out.push(s)}
  return out.map((s,i)=>({art:art(s),title:s.title,sub:s.artist,list:out,start:i,match:x=>x.id===s.id}))}
 const key=mode==='artists'?s=>s.artist:s=>s.artist+'\u0001'+s.album,g=new Map();
 live.forEach(s=>{const k=key(s);if(!g.has(k))g.set(k,[]);g.get(k).push(s)});
 const rows=[...g.values()].map(ss=>({ss,sc:ss.reduce((a,s)=>a+dialScore(s),0),gp:ss.reduce((a,s)=>a+s.plays,0)})).sort((a,b)=>b.sc-a.sc||b.gp-a.gp);
 return rows.slice(0,9).map(r=>{const f=r.ss[0];return mode==='artists'
  ?{art:(chOf(f.artist)&&chOf(f.artist).img?chImg(chOf(f.artist)):art(r.ss.find(s=>s.cover)||f)),title:f.artist,sub:r.ss.length+(r.ss.length===1?' song':' songs'),list:dialRank(r.ss,dialScore),start:0,match:x=>x.artist===f.artist}
  :{art:art(r.ss.find(s=>s.cover)||f),title:f.album,sub:f.artist,list:[...r.ss].sort((a,b)=>a.rel-b.rel||a.title.localeCompare(b.title)),start:0,match:x=>x.artist===f.artist&&x.album===f.album}})}
function dialInner(){DIAL.items=dialItems(DIAL.mode);const T=[['songs','Songs'],['artists','Artists'],['albums','Albums']];
 return `<div class="dh"><h2>Your dial</h2><div class="chips" role="tablist">${T.map(([k,t])=>`<button role="tab" aria-selected="${DIAL.mode===k}" data-dm="${k}" class="${DIAL.mode===k?'on':''}">${t}</button>`).join('')}</div></div><div class="dgrid">${DIAL.items.map((it,i)=>`<button class="dial" data-k="${i}" aria-label="Play ${esc(it.title)}">${it.art}<span class="dt"><b>${esc(it.title)}</b><small>${esc(it.sub)}</small></span><i class="eqi"><u></u><u></u><u></u></i></button>`).join('')}</div>`}
const dialSection=()=>{try{return S.songs.some(isLive)?`<div id="dialbox">${dialInner()}</div>`:''}catch(e){console.error('dial',e);DIAL.mode='songs';localStorage.removeItem('mist.dial');return''}};
function dialSync(){document.body.classList.toggle('playing',!A.paused);const c=byId(cur());$$('.dial').forEach(t=>{const it=DIAL.items[+t.dataset.k];t.classList.toggle('on',!!(c&&it&&it.match(c)))})}
document.addEventListener('click',e=>{const m=e.target.closest('[data-dm]');
 if(m){const b=$('#dialbox'),old=DIAL.mode;DIAL.mode=m.dataset.dm;try{if(b){b.innerHTML=dialInner();dialSync()}localStorage.setItem('mist.dial',DIAL.mode)}catch(err){console.error('dial',err);DIAL.mode=old;toast('Could not switch the dial')}return}
 const t=e.target.closest('.dial');if(!t)return;const it=DIAL.items[+t.dataset.k];if(!it)return;const c=byId(cur());
 if(c&&it.match(c)){A.paused?A.play():A.pause()}else play(it.list,it.start)});
A.addEventListener('play',dialSync);A.addEventListener('pause',dialSync);

/* ---------- guest mode: 30 second previews without an account ---------- */
const PV=30;
const guestBanner=()=>GUEST?`<div class="gbn"><div><b>You are previewing Mist</b><span>Every song plays for 30 seconds. Sign up free to hear full songs, like tracks and make playlists.</span></div><div class="hd" style="margin:0"><button class="pri" data-gate="signup">Sign up free</button><button class="ghost" data-gate="login">Log in</button></div></div>`:'';
function gate(what){modal(`<h3>Log in to ${esc(what)}</h3><p class="sub" style="margin:8px 0 14px">Create a free account to save your music, build playlists and hear full songs.</p><div class="hd"><button class="pri" data-gate="signup">Sign up free</button><button class="ghost" data-gate="login">Log in</button><button class="ghost" data-x>Not now</button></div>`)}
const guestWall=()=>{$('#view').innerHTML=`<div class="empty"><h1>Log in to continue</h1><p>Create a free account to like songs, build playlists, subscribe to artists and upload music.</p><p style="margin-top:16px"><button class="pri" data-gate="signup">Sign up free</button> <button class="ghost" data-gate="login">Log in</button></p></div>`};
function previewWall(){A.pause();if(A._w){toast('Preview ended. Log in to keep listening.');return}A._w=1;
 modal(`<h3>Enjoying the preview?</h3><p class="sub" style="margin:8px 0 14px">That was a 30 second preview. Sign up free to hear the full song, or log in if you already have an account.</p><div class="hd"><button class="pri" data-gate="signup">Sign up free</button><button class="ghost" data-gate="login">Log in</button><button class="ghost" data-x>Not now</button></div>`)}
A.addEventListener('loadstart',()=>{A._w=0});
A.addEventListener('timeupdate',()=>{if(!GUEST)return;const t=Math.min(A.currentTime,PV);$('#td').textContent='0:30';const k=$('#sk');k.value=t/PV*1000;k.style.setProperty('--p',t/PV*100+'%');if(A.currentTime>=PV)previewWall()});
$('#sk').parentNode.addEventListener('input',e=>{if(GUEST&&e.target.id==='sk'){e.stopPropagation();A.currentTime=e.target.value/1000*PV}},true);
async function enterGuest(){GUEST=true;document.body.classList.add('guest');$('#app').inert=false;$('#auth').hidden=true;$('#gb').hidden=false;
 $$('#nav a').forEach(a=>{if(['liked','subs','upload'].includes(a.dataset.r))a.style.display='none'});await refresh();route()}
document.addEventListener('click',e=>{const b=e.target.closest('[data-gate]');if(b){closeModal();showAuth(b.dataset.gate)}});
$('#ax').onclick=()=>{$('#auth').hidden=true;$('#app').inert=false};
addEventListener('keydown',e=>{if(e.key==='Escape'&&GUEST&&!$('#auth').hidden)$('#ax').click()});

/* ---------- events ---------- */
document.addEventListener('click',e=>{const t=e.target;if(!t.closest('#menu')&&!t.closest('[data-a=menu]'))closeMenu();if(t.closest('a'))return;
 const b=t.closest('[data-a]');if(b){const a=b.dataset.a;
  if(a==='like'){e.stopPropagation();return like(b.dataset.id)}
  if(a==='menu'){e.stopPropagation();return menu(b.dataset.id,b,b.dataset.pl)}
  if(a==='np')return $('#np').classList.toggle('open');
  if(a==='newpl')return newPl();
  if(a==='playall'||a==='shufall'){const l=LISTS[b.dataset.l];if(a==='shufall'){S.shuf=1;$('#bs').classList.add('on')}return play(l,a==='shufall'?Math.random()*l.length|0:0)}}
 const g=t.closest('[data-g]');if(g&&!g.closest('#view .chips')?.querySelector('#q')&&location.hash!=='#/search'){window.G=g.dataset.g;location.hash='#/search';return}
 const c=t.closest('.card,.row[data-l]');if(c)return play(LISTS[c.dataset.l],+c.dataset.i);
 const q=t.closest('[data-q]');if(q){S.qi=+q.dataset.q;load()}});
$('#bpp').innerHTML=ic('play');$('#bp').innerHTML=ic('prev');$('#bn').innerHTML=ic('next');$('#bs').innerHTML=ic('shuf');$('#br').innerHTML=ic('rep');$('#bq').innerHTML=ic('q');$('#bm').innerHTML=ic('vol');$('#ph').innerHTML=ic('heart');
$('#vo').dispatchEvent(new Event('input'));A.volume=.8;drawPls();
boot();
</script>
<script>
/* PWA: service worker + install button (self-contained; does not touch the app code above) */
(()=>{
 const standalone=matchMedia('(display-mode: standalone)').matches||navigator.standalone;
 if('serviceWorker'in navigator&&isSecureContext)navigator.serviceWorker.register('?api=sw').catch(()=>{});
 const css=document.createElement('style');css.textContent='.pwa{position:fixed;top:12px;right:64px;z-index:6;display:flex;align-items:center;background:var(--ac);color:#0b1418;border-radius:99px;font-weight:700;box-shadow:0 6px 24px #0006}.pwa button{padding:8px 14px}.pwa .x{padding:8px 12px 8px 0;opacity:.7}';document.head.appendChild(css);
 let dp=null;
 function show(){if(standalone||localStorage.getItem('mist.pwaX')||document.querySelector('.pwa'))return;
  const b=document.createElement('div');b.className='pwa';b.innerHTML='<button class="i">Install app</button><button class="x" aria-label="Dismiss">\u2715</button>';
  b.querySelector('.i').onclick=async()=>{if(dp){dp.prompt();await dp.userChoice;dp=null;b.remove()}else toast('Tap Share, then Add to Home Screen')};
  b.querySelector('.x').onclick=()=>{localStorage.setItem('mist.pwaX','1');b.remove()};document.body.appendChild(b)}
 addEventListener('beforeinstallprompt',e=>{e.preventDefault();dp=e;show()});
 addEventListener('appinstalled',()=>{document.querySelector('.pwa')?.remove();toast('Mist installed')});
 if(/iphone|ipad|ipod/i.test(navigator.userAgent))show();
 addEventListener('offline',()=>toast('You are offline. Cached pages only.'));addEventListener('online',()=>toast('Back online'));
})();
</script>
</body></html>
