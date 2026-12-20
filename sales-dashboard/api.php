<?php
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';
$cfg = cfg_live($cfg);
set_timezone($cfg);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
start_session();
$ok = !empty($_SESSION['ok']);
$admin = $ok && !empty($_SESSION['admin']);
session_write_close();
$fail = function (int $code, string $msg) { http_response_code($code); exit(json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE)); };
if (!$ok) $fail(401, 'login');

$today = date('Y-m-d');
$asof = $_GET['d'] ?? $today;
$dt = is_string($asof) ? DateTimeImmutable::createFromFormat('!Y-m-d', $asof) : false;
if (!$dt || $dt->format('Y-m-d') !== $asof || $asof > $today || $asof < '2020-01-01') $fail(400, 'تاريخ غلط');
$part = $_GET['part'] ?? 'month';
if (!in_array($part, ['month', 'trend', 'year', 'exp', 'cash'], true)) $fail(400, 'part');
set_time_limit(150);
try {
    $store = store_read($cfg);
    $see = $admin || setting($store, 'ui', 'open', 0);
    if (in_array($part, ['exp', 'cash'], true) && !$see) $fail(403, 'هالتقرير للإدارة بس.');
    $ctl = control($store);
    if ($ctl['frozen']) {
        $snap = snapshot($cfg, $ctl['stop']);
        $asof = $snap['asof'];
        $get = fn($p) => $snap['parts'][$p] + ['error' => null];
    } else {
        if ($part === 'cash') $asof = $today;
        $e = $ctl['every'] - 5; $now = $asof === $today;
        $ttl = ['items' => 1800, 'alpha' => 300, 'month' => $now ? $e : max(600, $e), 'trend' => max(1800, $e), 'year' => max($now ? 300 : 1800, $e), 'exp' => max($now ? 300 : 1800, $e), 'cash' => max(120, $e)];
        $get = fn($p) => read_part($cfg, $p, $asof, $ttl[$p]);
    }
    $r = $get($part);
    $names = fn() => $get('alpha')['data'];
    $cats = fn() => $get('items')['data']['cats'];
    switch ($part) {
        case 'trend': $out = ['trend' => build_trend($cfg, $r['data'], $store)]; break;
        case 'year':  $out = build_year($cfg, $asof, $r['data'], $names(), $store, $cats(), $see); break;
        case 'exp':   $out = build_expenses($cfg, $asof, $r['data'], $store); break;
        case 'cash':  $out = build_cash($cfg, $asof, $r['data'], $store); break;
        default:      $out = build_month($cfg, $asof, $r['data'], $names(), $store, $cats(), $see);
    }
    $out += ['asof' => $asof, 'readAt' => date('Y-m-d H:i:s', $r['at']), 'stale' => $r['error'] !== null,
             'ctl' => ['frozen' => $ctl['frozen'], 'why' => $ctl['why'], 'every' => EVERY[$ctl['every']], 'today' => $today]];
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (mt_rand(1, 200) === 1) foreach (glob(__DIR__ . '/cache/*-*') as $f) if (filemtime($f) < time() - 172800) @unlink($f);

    // طول ما الصفحة مفتوحة، باقي التقارير بتنحفظ كل ربع ساعة، عشان لو وقف التحديث يكون في نسخة قريبة منها
    if (!$ctl['frozen'] && $part === 'month' && $asof === $today) {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        try { foreach (['trend', 'year', 'exp', 'cash'] as $p) read_part($cfg, $p, $today, max(900, $ttl[$p])); }
        catch (Throwable $x) { error_log('dashboard warm: ' . $x->getMessage()); }
    }
} catch (Throwable $e) {
    error_log('dashboard: ' . $e->getMessage());
    $fail(503, $e instanceof PDOException ? (preg_match('/login|connection failed/i', $e->getMessage()) ? 'الداتابيس ما قبلت الدخول. تأكد من pass في config.php، وبعدها افتح check.php.' : 'تعذر الاتصال بالداتابيس أو قراءة البيانات. التفاصيل بسجل أخطاء الاستضافة (error_log).') : $e->getMessage());
}
