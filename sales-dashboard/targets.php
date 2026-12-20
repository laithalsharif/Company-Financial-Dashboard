<?php
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';
$cfg = cfg_live($cfg);
set_timezone($cfg);
start_session();
if (empty($_SESSION['ok'])) { header('Location: ./'); exit; }
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$want = (string)($cfg['admin_password'] ?? '');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$err = ''; $msg = '';

if ($post && isset($_POST['password'])) {
    if (password_ok($want, $_POST['password'])) {
        session_regenerate_id(true);
        $_SESSION['admin'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16));
        $go = $_POST['go'] ?? '';
        header('Location: ' . (in_array($go, ['exp', 'cash'], true) ? "./#$go" : 'targets.php')); exit;
    }
    sleep(1);
    $err = $want === '' ? 'لازم تحط admin_password في config.php أول.' : 'الباسورد غلط.';
}
$admin = !empty($_SESSION['admin']);

$mn = [1=>'كانون الثاني','شباط','آذار','نيسان','أيار','حزيران','تموز','آب','أيلول','تشرين الأول','تشرين الثاني','كانون الأول'];
$months = [];
for ($i = 3, $b = new DateTimeImmutable('first day of this month'); $i >= -11; $i--) {
    $t = $b->modify("$i month"); $months[$t->format('Y-m')] = $mn[(int)$t->format('n')] . ' ' . $t->format('Y');
}
$month = $_REQUEST['m'] ?? date('Y-m');
if (!is_string($month) || !isset($months[$month])) $month = date('Y-m');

$alpha = $store = null;
if ($admin) try {
    $year = (int)substr($month, 0, 4);
    $alpha = cached("alpha-$year", 300, fn() => load_alpha($cfg, $year))['data'];
    $cats = cached('items', 1800, fn() => load_items($cfg))['data']['cats'];
    $name = fn(int $sm) => $alpha['men'][$sm] ?? "مندوب $sm";
    $line = lineup($cfg, store_read($cfg));
    $guard = function () { if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('انتهت الجلسة، حدّث الصفحة وجرب كمان مرة.'); };
    $done = function (string $m, string $at = '') use ($month) { $_SESSION['saved'] = $m; header("Location: targets.php?m=$month" . ($at ? "#$at" : '')); exit; };
    $save_line = function (callable $f) use ($cfg) {
        store_update($cfg, function (array $v) use ($cfg, $f) { $v['lineup'] = $f(lineup($cfg, $v)); return $v; });
    };

    /* --- هدف المندوبين --- */
    if ($post && isset($_POST['save'])) {
        $guard();
        $in = is_array($_POST['t'] ?? null) ? $_POST['t'] : [];
        $new = [];
        foreach (shown_reps($line) as $sm) foreach (['s', 'c'] as $k) {
            $raw = $in[$sm][$k] ?? null;
            if (!is_string($raw)) throw new RuntimeException('البيانات وصلت ناقصة، ما انحفظ إشي.');
            $raw = clean_num($raw);
            if ($raw === '') { $new[$sm][$k] = null; continue; }
            if (!preg_match('/^\d{1,9}(\.\d{1,3})?$/', $raw)) throw new RuntimeException('رقم غلط عند ' . $name($sm) . '، ما انحفظ إشي.');
            $new[$sm][$k] = (float)$raw;
        }
        store_update($cfg, function (array $v) use ($cfg, $alpha, $month, $new) {
            foreach ($new as $sm => $t) {
                $now = target_for($cfg, $alpha, $v, $month, $sm);
                foreach ($t as $k => $x) if ($x === null || abs($x - $now[$k]) > 0.0005) $v['months'][$month][$sm][$k] = $x;
            }
            return $v;
        });
        $done('انحفظت الأهداف.', 'reps');
    }
    /* --- إضافة وحذف أسماء --- */
    if ($post && isset($_POST['add_rep'])) {
        $guard(); $sm = (int)($_POST['sm'] ?? 0); $g = (string)($_POST['group'] ?? '');
        if (!isset($alpha['men'][$sm]) || !isset($cfg['groups'][$g])) throw new RuntimeException('اختار المندوب والمجموعة.');
        $save_line(function (array $l) use ($sm, $g) {
            unset($l['merge'][$sm]);
            foreach ($l['groups'] as $k => $x) $l['groups'][$k] = array_values(array_diff($x, [$sm]));
            $l['groups'][$g][] = $sm;
            return $l;
        });
        $done('انضاف ' . $name($sm) . '. تأكد من هدفه بالجدول.', 'reps');
    }
    if ($post && isset($_POST['del_rep'])) {
        $guard(); $sm = (int)$_POST['del_rep'];
        if (count(shown_reps($line)) < 2) throw new RuntimeException('لازم يضل اسم واحد على الأقل.');
        if (in_array($sm, $line['merge'], true)) throw new RuntimeException('في أسماء مبيعاتها مضافة على ' . $name($sm) . '. احذفها من قائمة الإضافة أول.');
        $save_line(function (array $l) use ($sm) { foreach ($l['groups'] as $k => $x) $l['groups'][$k] = array_values(array_diff($x, [$sm])); return $l; });
        $done('انحذف ' . $name($sm) . ' من الداشبورد. بياناته في النظام زي ما هي.', 'reps');
    }
    if ($post && isset($_POST['add_merge'])) {
        $guard(); $sm = (int)($_POST['sm'] ?? 0); $to = (int)($_POST['to'] ?? 0);
        if (!isset($alpha['men'][$sm]) || $sm === $to || in_array($sm, shown_reps($line), true) || !in_array($to, shown_reps($line), true)) throw new RuntimeException('اختار الاسم ولمين بدك تنضاف مبيعاته.');
        $save_line(function (array $l) use ($sm, $to) { $l['merge'][$sm] = $to; return $l; });
        $done('مبيعات ' . $name($sm) . ' صارت محسوبة مع ' . $name($to) . '.', 'merge');
    }
    if ($post && isset($_POST['del_merge'])) {
        $guard(); $sm = (int)$_POST['del_merge'];
        $save_line(function (array $l) use ($sm) { unset($l['merge'][$sm]); return $l; });
        $done('انشالت إضافة ' . $name($sm) . '.', 'merge');
    }
    if ($post && isset($_POST['add_cat'])) {
        $guard(); $id = (string)($_POST['cat'] ?? '');
        if (!isset($cats["c$id"]) || in_array($id, $line['cats'], true)) throw new RuntimeException('اختار الفئة.');
        $save_line(function (array $l) use ($id) { $l['cats'][] = $id; unset($l['catmerge'][$id]); return $l; });
        $done('انضافت فئة ' . $cats["c$id"] . '. حط هدفها السنوي بالجدول.', 'cats');
    }
    if ($post && isset($_POST['del_cat'])) {
        $guard(); $id = (string)$_POST['del_cat'];
        if (count($line['cats']) < 2) throw new RuntimeException('لازم تضل فئة واحدة على الأقل.');
        if (in_array($id, $line['catmerge'], true)) throw new RuntimeException('في فئات مبيعاتها مضافة على ' . cat_name($cats, "c$id") . '. احذفها من قائمة الإضافة أول.');
        $save_line(function (array $l) use ($id) { $l['cats'] = array_values(array_diff($l['cats'], [$id])); return $l; });
        $done('انحذفت فئة ' . cat_name($cats, "c$id") . ' من الداشبورد.', 'cats');
    }
    if ($post && isset($_POST['add_cmerge'])) {
        $guard(); $id = (string)($_POST['cat'] ?? ''); $to = (string)($_POST['to'] ?? '');
        if (!isset($cats["c$id"]) || in_array($id, $line['cats'], true) || !in_array($to, $line['cats'], true)) throw new RuntimeException('اختار الفئة ولوين بدك تنضاف مبيعاتها.');
        $save_line(function (array $l) use ($id, $to) { $l['catmerge'][$id] = $to; return $l; });
        $done('مبيعات ' . $cats["c$id"] . ' صارت محسوبة مع ' . cat_name($cats, "c$to") . '.', 'cats');
    }
    if ($post && isset($_POST['del_cmerge'])) {
        $guard(); $id = (string)$_POST['del_cmerge'];
        $save_line(function (array $l) use ($id) { unset($l['catmerge'][$id]); return $l; });
        $done('انشالت إضافة ' . cat_name($cats, "c$id") . '.', 'cats');
    }
    /* --- توقيت التحديث --- */
    $put = function (array $x) use ($cfg) {
        store_update($cfg, function (array $v) use ($x) { $v['settings']['ctl'] = $x + ($v['settings']['ctl'] ?? []); return $v; });
    };
    if ($post && isset($_POST['ctl_save'])) {
        $guard();
        $every = (int)($_POST['every'] ?? 0); $mode = ($_POST['mode'] ?? '') === 'window' ? 'window' : 'on';
        if (!isset(EVERY[$every])) throw new RuntimeException('اختار كل كم يتحدث.');
        $min = function ($t) { if (!is_string($t) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $t, $m)) throw new RuntimeException('حدد ساعة البداية والنهاية.'); return (int)$m[1] * 60 + (int)$m[2]; };
        $f = $min($_POST['from'] ?? ''); $t = $min($_POST['to'] ?? '');
        if ($mode === 'window' && $f === $t) throw new RuntimeException('ساعة البداية والنهاية لازم يكونوا مختلفين.');
        $at = 0; $raw = (string)($_POST['stop_at'] ?? '');
        if ($raw !== '') {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw);
            if (!$dt || $dt->getTimestamp() <= time()) throw new RuntimeException('موعد الوقف لازم يكون بالمستقبل. فضّي الخانة إذا ما بدك إياه.');
            $at = $dt->getTimestamp();
        }
        // إذا كان موقوف يدوي بيضل موقوف لحد ما تكبس «شغّل»
        $now = control(store_read($cfg));
        $put(['every' => $every, 'from' => $f, 'to' => $t, 'stop_at' => $at] + ($now['mode'] === 'off' ? ['after' => $mode] : ['mode' => $mode]));
        $done('انحفظ توقيت التحديث.', 'ctl');
    }
    if ($post && isset($_POST['ctl_stop'])) {
        $guard(); $t = time(); $c = control(store_read($cfg));
        if (!$c['frozen']) snapshot($cfg, $t);           // اللقطة أول، وإذا فشلت ما بيوقف إشي
        else { $s = snapshot($cfg, $c['stop']); $t = $s['stop']; }
        $put(['mode' => 'off', 'off_at' => $t, 'after' => $c['mode'] === 'off' ? 'on' : $c['mode']]);
        $done('التحديث وقف. الداشبورد رح يضل يعرض آخر بيانات.', 'ctl');
    }
    if ($post && isset($_POST['ctl_start'])) {
        $guard(); $c = store_read($cfg)['settings']['ctl'] ?? [];
        $put(['mode' => ($c['mode'] ?? 'on') === 'off' ? ($c['after'] ?? 'on') : ($c['mode'] ?? 'on'), 'stop_at' => 0]);
        $done('التحديث رجع اشتغل.', 'ctl');
    }
    if ($post && isset($_POST['ctl_now'])) {
        $guard(); $c = control(store_read($cfg));
        if ($c['frozen']) snapshot($cfg, $c['stop'], true);
        else foreach (PARTS as $p) read_part($cfg, $p, date('Y-m-d'), 0);
        $done('انقرأت بيانات جديدة من الداتابيس.', 'ctl');
    }
    if ($post && isset($_POST['settings'])) {
        $guard();
        $old = store_read($cfg); $set = $old['settings'];
        $read = function (string $sec, string $key, string $label, float $max, bool $neg = false) use (&$set) {
            $raw = $_POST['x'][$sec][$key] ?? null;
            if (!is_string($raw)) throw new RuntimeException('البيانات وصلت ناقصة، ما انحفظ إشي.');
            $raw = clean_num($raw);
            if ($raw === '') { unset($set[$sec][$key]); return; }
            if (!preg_match($neg ? '/^-?\d{1,9}(\.\d{1,3})?$/' : '/^\d{1,9}(\.\d{1,3})?$/', $raw) || abs((float)$raw) > $max) throw new RuntimeException("رقم غلط عند $label، ما انحفظ إشي.");
            $set[$sec][$key] = (float)$raw;
        };
        foreach ($line['cats'] as $k) { $read('cat', $k, 'هدف فئة', 1e9); $read('catp', $k, 'نسبة ربح فئة', 100); }
        $set['ui']['open'] = isset($_POST['open']) ? 1 : 0;
        foreach ($cfg['groups'] as $k => $g) $read('profit', $k, 'نسبة ربح ' . $g['label'], 100);
        foreach ($cfg['expenses'] as $k => $x) $read('exp_year', $k, $x[0], 1e9);
        $read('cash', 'daily', 'المبيعات النقدية', 1e9);
        $before = $old['settings']['cash']['balance'] ?? null;
        $read('cash', 'balance', 'رصيد البنك', 1e9, true);
        $read('cash', 'bank', 'رصيد البنك', 1e9, true);
        $bd = (string)($_POST['bal_date'] ?? ''); $today = date('Y-m-d'); $min = date('Y-m-d', strtotime("$today -90 days"));
        if ($bd === '') $bd = $today;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd) || $bd > $today || $bd < $min) throw new RuntimeException('تاريخ الرصيد لازم يكون من آخر 90 يوم ولغاية اليوم، ما انحفظ إشي.');
        unset($set['cash']['oldFor'], $set['cash']['oldIn'], $set['cash']['oldOut']);
        if (!isset($set['cash']['balance'])) unset($set['cash']['date']);
        elseif ($set['cash']['balance'] !== $before || $bd !== ($old['settings']['cash']['date'] ?? null)) $set['cash']['date'] = $bd;
        $hol = (int)($_POST['gen_holiday'] ?? -1); $hz = (int)($_POST['gen_horizon'] ?? 0); $ts = (int)($_POST['gen_tvsec'] ?? 0);
        $cd = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['gen_cashdays'] ?? [])), fn($d) => $d >= 1 && $d <= 7)));
        if ($hol < 0 || $hol > 7) throw new RuntimeException('اختار يوم العطلة، ما انحفظ إشي.');
        if ($hz < 7 || $hz > 120) throw new RuntimeException('أيام السيولة المعروضة لازم تكون بين 7 و120، ما انحفظ إشي.');
        if ($ts < 5 || $ts > 120) throw new RuntimeException('مدة الشريحة لازم تكون بين 5 و120 ثانية، ما انحفظ إشي.');
        sort($cd); $set['gen'] = ['holiday' => $hol, 'cashdays' => $cd, 'horizon' => $hz, 'tvsec' => $ts];
        store_update($cfg, function (array $v) use ($set) { $v['settings'] = $set + $v['settings']; $v['settings']['ctl'] = $v['settings']['ctl'] ?? []; return $v; });
        $done('انحفظت الإعدادات.', 'set');
    }
    $store = store_read($cfg);
} catch (Throwable $x) {
    error_log('targets: ' . $x->getMessage());
    $err = $x instanceof PDOException ? 'تعذرت قراءة الأسماء من الداتابيس. جرب بعد شوي.' : $x->getMessage();
    if ($alpha && isset($cats)) try { $store = store_read($cfg); } catch (Throwable $y) {}
}
if (!empty($_SESSION['saved'])) { $msg = (string)$_SESSION['saved']; unset($_SESSION['saved']); }
$show = fn($n) => rtrim(rtrim(number_format($n, 3, '.', ','), '0'), '.');
?>
<!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>الإدارة | <?= $e($cfg['company_name']) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6fb;color:#182338;font:14px/1.6 "Segoe UI",Tahoma,Arial,sans-serif}
header{background:#12203a;color:#fff;padding:14px 24px;display:flex;gap:16px;align-items:center}header h1{font-size:18px;margin:0;flex:1}header a{color:#fff;border:1px solid #ffffff38;background:#ffffff1c;border-radius:8px;padding:6px 12px;text-decoration:none}
main{max-width:860px;margin:0 auto;padding:20px 16px 90px}.card{background:#fff;border:1px solid #e4eaf2;border-radius:14px;padding:18px}
.alert,.ok{border-radius:10px;padding:10px 14px;margin-bottom:14px}.alert{background:#fff0ef;color:#8c1d18}.ok{background:#e8f6ec;color:#006c10}
select,input,button{font:inherit}select,input[type=text],input[type=password]{border:1px solid #c9d3e0;border-radius:8px;padding:8px 10px;background:#fff}
input[type=text]{width:100%;direction:ltr;text-align:right}input[type=checkbox]{width:19px;height:19px}
table{border-collapse:collapse;width:100%;margin-top:14px}th{text-align:right;font-size:13px;color:#5f6b7e;padding:8px 6px}td{padding:6px;border-top:1px solid #f0f3f8}
tr.g td{background:#edf3fb;font-weight:700}tr.off td:not(:last-child){opacity:.45}.reps td:last-child,.reps th:last-child{text-align:center;width:70px}
.save{background:#12203a;color:#fff;border:0;border-radius:9px;padding:11px 26px;cursor:pointer;margin-top:16px}.sub{color:#5f6b7e;font-size:13px;margin:8px 0 0}
h2{font-size:16px;margin:26px 0 0}form.card h2:first-of-type{margin-top:0}form.card table td:last-child{text-align:right;width:auto;opacity:1!important}
.card{margin-bottom:16px;scroll-margin-top:12px}.jump{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}.jump a{background:#fff;border:1px solid #e4eaf2;border-radius:20px;padding:6px 14px;color:#182338;text-decoration:none}
.card>h2:first-child,.card>form:first-child>h2:first-child{margin-top:0}.del{background:#fff;color:#b3261e;border:1px solid #e8c4c1;border-radius:8px;padding:6px 12px;cursor:pointer}.act{display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:14px}.act label{flex:1 1 190px;color:#5f6b7e;font-size:13px}.act select,.act input{width:100%;margin-top:4px;color:#182338;font-size:14px}.act .save,.act .b2{margin:0}
.b2{background:#fff;color:#12203a;border:1px solid #12203a;border-radius:9px;padding:10px 20px;cursor:pointer}.b3{background:#b3261e;color:#fff;border:0;border-radius:9px;padding:11px 22px;cursor:pointer}.b4{background:#00751a;color:#fff;border:0;border-radius:9px;padding:11px 22px;cursor:pointer}
.st{border-radius:10px;padding:12px 14px;margin-top:12px;background:#e8f6ec;color:#00570f}.st.h{background:#fff6df;color:#6b4700}.rd{display:block;padding:7px 0}.rd input{margin-inline-end:8px}input[type=number],input[type=date],input[type=time],input[type=datetime-local]{border:1px solid #c9d3e0;border-radius:8px;padding:8px 10px}
table td.x{width:84px;text-align:center!important}
.login{max-width:360px;margin:12vh auto}.login input,.login button{width:100%}
</style></head><body>
<header><h1>الإدارة</h1><a href="./">رجوع للداشبورد</a></header><main>
<?php if ($err): ?><div class="alert"><?= $e($err) ?></div><?php endif ?><?php if ($msg): ?><div class="ok" role="status"><?= $e($msg) ?></div><?php endif ?>
<?php if (!$admin): ?>
<form class="card login" method="post"><input type="hidden" name="go" value="<?= $e(is_string($_GET['go'] ?? null) ? $_GET['go'] : '') ?>"><label for="pw">باسورد الإدارة</label><input id="pw" type="password" name="password" autocomplete="off" required autofocus><button class="save">دخول</button></form>
<?php elseif ($alpha && $store): ?>
<?php $ctl = control($store); $line = lineup($cfg, $store); $shown = shown_reps($line); $cs = $store['settings']['ctl'] ?? []; $snap = $ctl['frozen'] ? snapshot_read() : null;
$hid = '<input type="hidden" name="csrf" value="' . $e($_SESSION['csrf']) . '"><input type="hidden" name="m" value="' . $month . '">';
$hm = fn($m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
$wmode = $ctl['mode'] === 'off' ? ($cs['after'] ?? 'on') : $ctl['mode'];
$men = $alpha['men']; asort($men);
$free = array_filter($men, fn($sm) => !in_array($sm, $shown, true), ARRAY_FILTER_USE_KEY); ?>
<nav class="jump"><a href="#ctl">تحديث البيانات</a><a href="#reps">المندوبين وأهدافهم</a><a href="#merge">مبيعات مضافة على غيرها</a><a href="#cats">الفئات</a><a href="#set">السيولة والموازنة والربح</a></nav>

<section class="card" id="ctl"><h2>تحديث البيانات</h2>
<div class="st<?= $ctl['frozen'] ? ' h' : '' ?>"><?php if ($ctl['frozen']): ?><b>موقوف.</b> <?= $e($ctl['why']) ?>.<?php if ($snap && isset($snap['parts']['month'])): ?> الداشبورد بيعرض بيانات <span dir="ltr"><?= date('Y-m-d g:i A', $snap['parts']['month']['at']) ?></span>.<?php endif ?><?php else: ?><b>شغال.</b> البيانات بتتجدد <?= EVERY[$ctl['every']] ?><?= $ctl['mode'] === 'window' ? '، من ' . clock($ctl['from']) . ' لـ ' . clock($ctl['to']) : '' ?>.<?php if ($ctl['stopAt']): ?> رح يوقف بتاريخ <span dir="ltr"><?= date('Y-m-d g:i A', $ctl['stopAt']) ?></span>.<?php endif ?><?php endif ?></div>
<form method="post" action="targets.php" class="act"><?= $hid ?>
<?php if ($ctl['frozen'] && ($ctl['mode'] === 'off' || $ctl['stopAt'])): ?><button class="b4" name="ctl_start" value="1">شغّل التحديث</button><?php endif ?>
<?php if ($ctl['mode'] !== 'off'): ?><button class="b3" name="ctl_stop" value="1">وقّف التحديث هلأ</button><?php endif ?>
<button class="b2" name="ctl_now" value="1">اقرأ بيانات جديدة هلأ</button></form>
<form method="post" action="targets.php"><?= $hid ?>
<div class="act"><label>البيانات تتجدد<select name="every"><?php foreach (EVERY as $k => $l): ?><option value="<?= $k ?>"<?= $k === $ctl['every'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></label></div>
<div style="margin-top:12px"><label class="rd"><input type="radio" name="mode" value="on"<?= $wmode !== 'window' ? ' checked' : '' ?>>طول اليوم</label>
<label class="rd"><input type="radio" name="mode" value="window"<?= $wmode === 'window' ? ' checked' : '' ?>>بس بين ساعتين كل يوم، وبعدها يضل يعرض آخر نتائج</label></div>
<div class="act"><label>من الساعة<input type="time" name="from" value="<?= $hm($ctl['from']) ?>" required></label><label>لـ الساعة<input type="time" name="to" value="<?= $hm($ctl['to']) ?>" required></label>
<label>وقّف مرة وحدة بموعد محدد (اختياري)<input type="datetime-local" name="stop_at" value="<?= $ctl['stopAt'] > time() ? date('Y-m-d\TH:i', $ctl['stopAt']) : '' ?>"></label></div>
<button class="save" name="ctl_save" value="1">حفظ التوقيت</button><p class="sub">بعد موعد محدد، التحديث بيضل موقوف لحد ما تكبس «شغّل التحديث».</p></form></section>

<section class="card" id="reps"><h2>المندوبين وأهدافهم</h2>
<form method="get" action="targets.php#reps"><p><label>الشهر <select name="m" onchange="this.form.submit()"><?php foreach ($months as $k => $l): ?><option value="<?= $k ?>"<?= $k === $month ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></label></p></form>
<p class="sub">الهدف اللي بتحفظه بيمشي من هالشهر ولقدام، لحد ما تغيره بشهر بعده. الأشهر اللي قبله ما بتتأثر. لو تركت الخانة فاضية بيرجع الهدف الأساسي.</p>
<form method="post" action="targets.php"><?= $hid ?><button name="save" value="1" hidden></button>
<table class="reps"><thead><tr><th>المندوب</th><th>هدف المبيعات (دينار)</th><th>هدف التحصيل (دينار)</th><th></th></tr></thead><tbody>
<?php foreach ($cfg['groups'] as $gk => $g): if (!$line['groups'][$gk]) continue; ?><tr class="g"><td colspan="4"><?= $e($g['label']) ?></td></tr>
<?php foreach ($line['groups'][$gk] as $sm): $t = target_for($cfg, $alpha, $store, $month, $sm); $n = $name($sm); ?>
<tr><td><?= $e($n) ?></td>
<td><input type="text" inputmode="decimal" name="t[<?= $sm ?>][s]" value="<?= $show($t['s']) ?>" aria-label="هدف مبيعات <?= $e($n) ?>"></td>
<td><input type="text" inputmode="decimal" name="t[<?= $sm ?>][c]" value="<?= $show($t['c']) ?>" aria-label="هدف تحصيل <?= $e($n) ?>"></td>
<td class="x"><button class="del" name="del_rep" value="<?= $sm ?>" data-ask="حذف <?= $e($n) ?> من الداشبورد؟ التعديلات اللي ما حفظتها بالجدول بتروح.">حذف</button></td></tr>
<?php endforeach; endforeach ?></tbody></table>
<button class="save" name="save" value="1">حفظ الأهداف</button></form>
<form method="post" action="targets.php" class="act"><?= $hid ?>
<label>إضافة مندوب<select name="sm" required><option value="">اختار من أسماء النظام</option><?php foreach ($free as $sm => $n): ?><option value="<?= $sm ?>"><?= $e($n) ?> (<?= $sm ?>)</option><?php endforeach ?></select></label>
<label>المجموعة<select name="group"><?php foreach ($cfg['groups'] as $k => $g): ?><option value="<?= $k ?>"<?= $k === 'group_a' ? ' selected' : '' ?>><?= $e($g['label']) ?></option><?php endforeach ?></select></label>
<button class="save" name="add_rep" value="1">إضافة</button></form>
<p class="sub">الحذف والإضافة بيأثروا على كل الأشهر، وما بيغيروا إشي في النظام. المحذوف بتقدر ترجعه بأي وقت وهدفه محفوظ.</p></section>

<section class="card" id="merge"><h2>مبيعات مضافة على غيرها</h2><p class="sub">أسماء ما بتظهر لحالها، ومبيعاتها بتنحسب مع اسم ثاني. التحصيل ما بينضاف.</p>
<form method="post" action="targets.php"><?= $hid ?><table><tbody><?php foreach ($line['merge'] as $sm => $to): ?><tr><td><?= $e($name((int)$sm)) ?></td><td>بتنضاف على <b><?= $e($name($to)) ?></b></td><td class="x"><button class="del" name="del_merge" value="<?= $sm ?>">حذف</button></td></tr><?php endforeach ?><?php if (!$line['merge']): ?><tr><td>ما في أسماء مضافة.</td></tr><?php endif ?></tbody></table></form>
<form method="post" action="targets.php" class="act"><?= $hid ?>
<label>مبيعات<select name="sm" required><option value="">اختار الاسم</option><?php foreach ($free as $sm => $n): if (isset($line['merge'][$sm])) continue; ?><option value="<?= $sm ?>"><?= $e($n) ?> (<?= $sm ?>)</option><?php endforeach ?></select></label>
<label>تنضاف على<select name="to"><?php foreach ($shown as $sm): ?><option value="<?= $sm ?>"<?= $sm === 2 ? ' selected' : '' ?>><?= $e($name($sm)) ?></option><?php endforeach ?></select></label>
<button class="save" name="add_merge" value="1">إضافة</button></form></section>

<section class="card" id="cats"><h2>إضافة وحذف الفئات</h2><p class="sub">أهداف الفئات بتتعدل من القسم اللي تحت. الفئة المحذوفة ما بتنحسب بمجموع الفئات.</p>
<form method="post" action="targets.php"><?= $hid ?><table><tbody><?php foreach ($line['cats'] as $id): ?><tr><td><?= $e(cat_name($cats, "c$id")) ?></td><td class="x"><button class="del" name="del_cat" value="<?= $e($id) ?>" data-ask="حذف فئة <?= $e(cat_name($cats, "c$id")) ?> من الداشبورد؟">حذف</button></td></tr><?php endforeach ?></tbody></table></form>
<form method="post" action="targets.php" class="act"><?= $hid ?><label>إضافة فئة<select name="cat" required><option value="">اختار من فئات النظام</option><?php foreach ($cats as $k => $n): $id = substr($k, 1); if (in_array($id, $line['cats'], true)) continue; ?><option value="<?= $e($id) ?>"><?= $e($n) ?> (<?= $e($id) ?>)</option><?php endforeach ?></select></label>
<button class="save" name="add_cat" value="1">إضافة</button></form>
<h2>فئات مبيعاتها مضافة على فئة ثانية</h2><p class="sub">ما بتظهر لحالها، ومبيعاتها وربحها بينحسبوا مع الفئة الثانية.</p>
<form method="post" action="targets.php"><?= $hid ?><table><tbody><?php foreach ($line['catmerge'] as $id => $to): ?><tr><td><?= $e(cat_name($cats, "c$id")) ?></td><td>بتنضاف على <b><?= $e(cat_name($cats, "c$to")) ?></b></td><td class="x"><button class="del" name="del_cmerge" value="<?= $e($id) ?>">حذف</button></td></tr><?php endforeach ?><?php if (!$line['catmerge']): ?><tr><td>ما في فئات مضافة.</td></tr><?php endif ?></tbody></table></form>
<form method="post" action="targets.php" class="act"><?= $hid ?><label>مبيعات فئة<select name="cat" required><option value="">اختار الفئة</option><?php foreach ($cats as $k => $n): $id = substr($k, 1); if (in_array($id, $line['cats'], true) || isset($line['catmerge'][$id])) continue; ?><option value="<?= $e($id) ?>"><?= $e($n) ?> (<?= $e($id) ?>)</option><?php endforeach ?></select></label>
<label>تنضاف على<select name="to"><?php foreach ($line['cats'] as $id): ?><option value="<?= $e($id) ?>"><?= $e(cat_name($cats, "c$id")) ?></option><?php endforeach ?></select></label>
<button class="save" name="add_cmerge" value="1">إضافة</button></form></section>
<?php $inp = fn($sec, $k, $def, $l) => '<input type="text" inputmode="decimal" name="x[' . $sec . '][' . $e($k) . ']" value="' . (($v = setting($store, $sec, (string)$k, $def)) === null ? '' : $show($v)) . '" aria-label="' . $e($l) . '">'; ?>
<form class="card" id="set" method="post" action="targets.php"><?= $hid ?>
<h2>السيولة</h2><table><tr><td>رصيد السيولة أول النهار (بالسالب إذا مكشوف)<br><span class="sub">من ملف السيولة: رصيد البنك مع شيكات «ما قبل». عليه بتمشي الحسبة</span></td><td><?= $inp('cash', 'balance', null, 'رصيد السيولة') ?></td></tr>
<tr><td>رصيد البنك (للعرض)<br><span class="sub">زي ما هو بالبنك، بيطلع بخانة لحاله وما بيغيّر الحسبة</span></td><td><?= $inp('cash', 'bank', null, 'رصيد البنك') ?></td></tr>
<tr><td>تاريخ الرصيد<br><span class="sub">رصيد أول نهار أي يوم من آخر 90 يوم، والحسبة بتكمل منه لليوم</span></td><td><input type="date" name="bal_date" value="<?= $e(setting($store, 'cash', 'date', null) ?? date('Y-m-d')) ?>" min="<?= date('Y-m-d', strtotime('-90 days')) ?>" max="<?= date('Y-m-d') ?>" aria-label="تاريخ الرصيد"></td></tr>
<tr><td>مبيعات نقدية متوقعة باليوم</td><td><?= $inp('cash', 'daily', $cfg['cash']['daily_cash'], 'مبيعات نقدية متوقعة') ?></td></tr></table>
<h2>إعدادات عامة</h2><?php $wd = [6 => 'السبت', 7 => 'الأحد', 1 => 'الإثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة']; ?>
<table><tr><td>العطلة الأسبوعية<br><span class="sub">ما بتنحسب يوم دوام بالأهداف</span></td><td><select name="gen_holiday" aria-label="العطلة الأسبوعية"><option value="0"<?= (int)$cfg['weekly_holiday_iso'] === 0 ? ' selected' : '' ?>>ما في عطلة</option><?php foreach ($wd as $n => $l): ?><option value="<?= $n ?>"<?= (int)$cfg['weekly_holiday_iso'] === $n ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></td></tr>
<tr><td>أيام المبيعات النقدية بالسيولة<br><span class="sub">الأيام اللي بتنضاف فيها المبيعات النقدية المتوقعة</span></td><td style="text-align:right"><?php foreach ($wd as $n => $l): ?><label class="rd" style="display:inline-block;margin:2px 8px"><input type="checkbox" name="gen_cashdays[]" value="<?= $n ?>"<?= in_array($n, $cfg['cash']['cash_days_iso'], true) ? ' checked' : '' ?>> <?= $l ?></label><?php endforeach ?></td></tr>
<tr><td>عدد أيام السيولة المعروضة</td><td><input type="number" name="gen_horizon" min="7" max="120" value="<?= (int)$cfg['cash']['days'] ?>" aria-label="عدد أيام السيولة"></td></tr>
<tr><td>مدة كل شريحة بشاشة العرض (ثانية)</td><td><input type="number" name="gen_tvsec" min="5" max="120" value="<?= (int)$cfg['tv_seconds'] ?>" aria-label="مدة الشريحة"></td></tr></table>
<h2>أهداف الفئات السنوية</h2><table><thead><tr><th>الفئة</th><th>الهدف السنوي (دينار)</th><th>نسبة الربح المطلوبة %</th></tr></thead>
<?php foreach ($line['cats'] as $k): $c = $cfg['categories'][$k] ?? [0, 0]; $n = cat_name($cats, "c$k"); ?><tr><td><?= $e($n) ?></td><td><?= $inp('cat', $k, $c[0], "هدف $n") ?></td><td><?= $inp('catp', $k, $c[1], "ربح $n") ?></td></tr><?php endforeach ?></table>
<h2>نسبة الربح المطلوبة من المندوبين %</h2><table><?php foreach ($cfg['groups'] as $k => $g): ?><tr><td><?= $e($g['label']) ?></td><td><?= $inp('profit', $k, $cfg['profit_pct'][$k] ?? 0, 'ربح ' . $g['label']) ?></td></tr><?php endforeach ?></table>
<h2>موازنة المصاريف السنوية (دينار)</h2><table><?php foreach ($cfg['expenses'] as $k => $x): ?><tr><td><?= $e($x[0]) ?></td><td><?= $inp('exp_year', $k, $x[2], 'موازنة ' . $x[0]) ?></td></tr><?php endforeach ?></table>
<h2>مين بيشوف الربح والمصاريف والسيولة؟</h2><label class="rd"><input type="checkbox" name="open" value="1"<?= setting($store, 'ui', 'open', 0) ? ' checked' : '' ?>>كل اللي معه باسورد الدخول (بدون باسورد الإدارة)</label>
<button class="save" name="settings" value="1">حفظ الإعدادات</button><p class="sub">أي خانة بتتركها فاضية بترجع للرقم الأساسي. هالإعدادات بتنطبق على كل التواريخ.</p></form>
<script>document.addEventListener('click', e => { const b = e.target.closest('[data-ask]'); if (b && !confirm(b.dataset.ask)) e.preventDefault(); });</script>
<?php endif ?></main></body></html>
