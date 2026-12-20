<?php
require_once __DIR__ . '/db.php';

// الأردن على UTC+3 طول السنة من 2022، وبعض الاستضافات لسا عندها التوقيت الشتوي القديم
function set_timezone(array $cfg): void {
    date_default_timezone_set($cfg['timezone'] === 'Asia/Amman' ? 'Etc/GMT-3' : $cfg['timezone']);
}

/* ---------- كاش على ملفات ---------- */
const CACHE_HEAD = "<?php exit; ?>\n";   // لو انفتح الملف من المتصفح ما بيطلع إشي

function cached(string $key, int $ttl, callable $build): array {
    $file = __DIR__ . "/cache/$key.php";
    $read = function () use ($file) {
        if (!is_file($file)) return null;
        $v = json_decode(substr((string)file_get_contents($file), strlen(CACHE_HEAD)), true);
        return is_array($v) ? $v : null;
    };
    $fresh = fn($v) => $v && time() - $v['at'] < $ttl;

    $v = $read();
    if ($fresh($v)) return $v + ['error' => null];

    // شخص واحد بس بيقرأ من الداتابيس، والباقي بياخدوا آخر نسخة
    $lock = fopen(__DIR__ . "/cache/$key.lock", 'c');
    if (!$lock) throw new RuntimeException('مجلد cache مش قابل للكتابة');
    if (!flock($lock, LOCK_EX | ($v ? LOCK_NB : 0))) return $v + ['error' => null];
    try {
        $v = $read();
        if ($fresh($v)) return $v + ['error' => null];
        $new = ['at' => time(), 'data' => $build()];
        $tmp = $file . '.tmp';
        if (file_put_contents($tmp, CACHE_HEAD . json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('مجلد cache مش قابل للكتابة');
        }
        rename($tmp, $file);
        return $new + ['error' => null];
    } catch (Throwable $e) {
        error_log('dashboard: ' . $e->getMessage());
        if ($v) return $v + ['error' => $e->getMessage()];   // آخر نسخة ناجحة مع تنبيه
        throw $e;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/* ---------- الاستعلامات ----------
   المبيعات  = InvHistoryDF.Sell لسندات 9 (مبيعات، مخزنة بالسالب) و 2 (مردودات)، قبل الضريبة. الكلفة = InvHistoryDF.Cost.
               مش من NetAmount: فواتير الكاش بالصالة قيمتها هناك صفر.
   التحصيل   = سندات القبض (نوع 1) من القيود، حسب رقم المحصل.
   الشيكات   = الصادرة من ChqMasterF، والواردة اللي آخر حركة إلها إيداع برسم التحصيل.        */
function int_list(array $a): string { return implode(',', array_map('intval', $a ?: [-1])); }
function ymd(string $d): string { return str_replace('-', '', $d); }   // YYYYMMDD ما بيتأثر بلغة السيرفر
function next_day(string $d): string { return date('Y-m-d', strtotime("$d +1 day")); }

// رقم المحصل => [رقم المندوب، متجاوز؟]
function rep_of_collector(array $cfg, int $col): array {
    if (isset($cfg['overdue_collectors'][$col])) return [$cfg['overdue_collectors'][$col], 1];
    return $col > 1000 ? [$col - 1000, 1] : [$col, 0];
}
// VouYear موجود بالمفتاح الأساسي، وبدونه الاستعلام بصير أبطأ 15 مرة. التجميع حسب اليوم والفئة بصير هون بـ PHP لنفس السبب
const SALES_JOIN = "FROM InvHistoryHF h
  JOIN InvHistoryDF d ON d.CompNo = h.CompNo AND d.VouYear = h.VouYear AND d.VouType = h.VouType AND d.VouNo = h.VouNo
  WHERE h.CompNo = ? AND h.VouType IN (2, 9) AND h.VouYear IN (%s) AND h.VouDate >= ? AND h.VouDate < ?";
function sales_join(string $from, string $to): string {
    return sprintf(SALES_JOIN, int_list(range((int)substr($from, 0, 4), (int)date('Y', strtotime("$to -1 day")))));
}

function load_items(array $cfg): array {
    $c = (int)$cfg['company_no'];
    $items = $cats = [];
    foreach (db_rows($cfg, "SELECT ItemNo, ItemDesc_Ara, Categ FROM InvItemsMF WHERE CompNo = ?", [$c]) as $r) {
        $items[trim((string)$r['ItemNo'])] = [trim((string)$r['ItemDesc_Ara']), trim((string)$r['Categ'])];
    }
    foreach (db_rows($cfg, "SELECT Cat1ID, MAX(Cat1Desc) AS name FROM [VW-Categ1] WHERE CompID = ? GROUP BY Cat1ID", [$c]) as $r) {
        $cats['c' . trim((string)$r['Cat1ID'])] = trim((string)$r['name']);
    }
    return compact('items', 'cats');
}

function load_month(array $cfg, array $items, string $from, string $to): array {
    $p = [(int)$cfg['company_no'], ymd($from), ymd($to)];
    $rows = db_rows($cfg, "SELECT h.SalseMan AS sm, CONVERT(char(10), h.VouDate, 120) AS d, d.ItemNo AS item,
        SUM(CASE WHEN h.VouType = 9 THEN -d.Sell ELSE 0 END) AS gross,
        SUM(CASE WHEN h.VouType = 2 THEN d.Sell ELSE 0 END) AS ret, SUM(-d.Cost) AS cost
        " . sales_join($from, $to) . " GROUP BY h.SalseMan, CONVERT(char(10), h.VouDate, 120), d.ItemNo", $p);
    $reps = $days = $top = $cats = [];
    foreach ($rows as $r) {
        $sm = (int)$r['sm']; $gross = (float)$r['gross']; $ret = (float)$r['ret']; $net = $gross - $ret;
        $reps[$sm]['gross'] = ($reps[$sm]['gross'] ?? 0) + $gross;
        $reps[$sm]['ret'] = ($reps[$sm]['ret'] ?? 0) + $ret;
        $days[$sm][$r['d']] = ($days[$sm][$r['d']] ?? 0) + $net;
        $no = trim((string)$r['item']);
        $top[$no] = ($top[$no] ?? 0) + $net;
        $k = 'c' . ($items[$no][1] ?? '');
        $cats[$k]['net'] = ($cats[$k]['net'] ?? 0) + $net;
        $cats[$k]['cost'] = ($cats[$k]['cost'] ?? 0) + (float)$r['cost'];
    }
    arsort($top);
    $topItems = [];
    foreach (array_slice($top, 0, 10, true) as $no => $net) $topItems[] = ['name' => $items[$no][0] ?? (string)$no, 'net' => $net];
    $collect = [];
    foreach (db_rows($cfg, "SELECT Emp_Collect AS col, SUM(vod_amount) AS amt FROM glvodmf
        WHERE vod_comp = ? AND vod_type = 1 AND vod_side = 0 AND vod_date >= ? AND vod_date < ? GROUP BY Emp_Collect", $p) as $r) {
        $collect[(int)$r['col']] = (float)$r['amt'];
    }
    return compact('reps', 'days', 'collect', 'cats') + ['items' => $topItems];
}

// أسماء المندوبين وأهداف النظام لكل أشهر السنة
function load_alpha(array $cfg, int $year): array {
    $c = (int)$cfg['company_no'];
    $men = $targets = [];
    foreach (db_rows($cfg, "SELECT SalesmanNo AS sm, SalesmanName AS name FROM Salesman WHERE CompNo = ?", [$c]) as $r) {
        $men[(int)$r['sm']] = trim((string)$r['name']);
    }
    foreach (db_rows($cfg, "SELECT * FROM AR_SalesManTargets WHERE CompNo = ? AND ForCastYear = ?", [$c, $year]) as $r) {
        for ($m = 1; $m <= 12; $m++) $targets[(int)$r['SalesManNo']][$m] = ['s' => (float)$r["M{$m}Sales"], 'c' => (float)$r["M{$m}Col"]];
    }
    return compact('men', 'targets');
}

// لكل شهر: صافي كل مندوب، وتحصيل كل محصل
function load_trend(array $cfg, string $from, string $to): array {
    $p = [(int)$cfg['company_no'], ymd($from), ymd($to)];
    $out = [];
    foreach (db_rows($cfg, "SELECT h.SalseMan AS sm, YEAR(h.VouDate) AS y, MONTH(h.VouDate) AS m, SUM(-d.Sell) AS net " . sales_join($from, $to) .
        " GROUP BY h.SalseMan, YEAR(h.VouDate), MONTH(h.VouDate)", $p) as $r) {
        $out[sprintf('%04d-%02d', $r['y'], $r['m'])]['net'][(int)$r['sm']] = (float)$r['net'];
    }
    foreach (db_rows($cfg, "SELECT Emp_Collect AS col, YEAR(vod_date) AS y, MONTH(vod_date) AS m, SUM(vod_amount) AS amt FROM glvodmf
        WHERE vod_comp = ? AND vod_type = 1 AND vod_side = 0 AND vod_date >= ? AND vod_date < ? GROUP BY YEAR(vod_date), MONTH(vod_date), Emp_Collect", $p) as $r) {
        $out[sprintf('%04d-%02d', $r['y'], $r['m'])]['col'][(int)$r['col']] = (float)$r['amt'];
    }
    ksort($out);
    return $out;
}

function load_year(array $cfg, array $items, string $from, string $to): array {
    $reps = $cats = [];
    foreach (db_rows($cfg, "SELECT h.SalseMan AS sm, d.ItemNo AS item, SUM(-d.Sell) AS net, SUM(-d.Cost) AS cost " . sales_join($from, $to) .
        " GROUP BY h.SalseMan, d.ItemNo", [(int)$cfg['company_no'], ymd($from), ymd($to)]) as $r) {
        $k = 'c' . ($items[trim((string)$r['item'])][1] ?? '');
        foreach (['net', 'cost'] as $c) {
            $reps[(int)$r['sm']][$c] = ($reps[(int)$r['sm']][$c] ?? 0) + (float)$r[$c];
            $cats[$k][$c] = ($cats[$k][$c] ?? 0) + (float)$r[$c];
        }
    }
    return compact('reps', 'cats');
}

// المصاريف: حسابات 5xxxxxxxx ما عدا قيود كلفة المبيعات وإغلاق الفترات
function load_expenses(array $cfg, string $year, string $month, string $to): array {
    $rows = [];
    // x.d: يوم الحركة بالشهر الحالي، وفاضي للأشهر اللي قبل
    foreach (db_rows($cfg, "SELECT v.vod_acc AS acc, x.d, SUM(CASE WHEN v.vod_side = 1 THEN v.vod_amount ELSE -v.vod_amount END) AS amt FROM glvodmf v
        CROSS APPLY (SELECT CASE WHEN v.vod_date >= ? THEN CONVERT(char(10), v.vod_date, 120) ELSE '' END AS d) x
        WHERE v.vod_comp = ? AND v.vod_acc >= 500000000 AND v.vod_acc < 600000000 AND v.vod_type NOT IN (18, 19, 91) AND v.vod_date >= ? AND v.vod_date < ?
        GROUP BY v.vod_acc, x.d", [ymd($month), (int)$cfg['company_no'], ymd($year), ymd($to)]) as $r) {
        $rows[] = [(string)(int)$r['acc'], trim((string)$r['d']), (float)$r['amt']];
    }
    return $rows;
}

// «ما قبل»: شيكات استحقاقها قبل يوم الرصيد وكانت لسا معلقة يومها [واردة، صادرة]
function load_old_cheques(array $cfg, string $start): array {
    $c = (int)$cfg['company_no']; $out = [];
    $out['oldOut'] = (float)(db_rows($cfg, "SELECT SUM(Amnt) AS amt FROM ChqMasterF WHERE CompNo = ? AND ChqType = 2 AND LastStat = 0 AND DueDate < ?", [$c, ymd($start)])[0]['amt'] ?? 0);
    $out['oldIn'] = (float)(db_rows($cfg, "SELECT SUM(m.Amnt) AS amt FROM ChqMasterF m
        CROSS APPLY (SELECT TOP 1 t.TransType, t.ToBank, t.TransDate FROM ChqTrans t WHERE t.CompNo = m.CompNo AND t.DepNo = m.DepNo AND t.AccNo = m.AccNo
            AND t.ChqNo = m.ChqNo AND t.ChqType = m.ChqType AND t.Bank = m.Bank AND t.Branch = m.Branch ORDER BY t.TransDate DESC, t.Serial DESC) t
        WHERE m.CompNo = ? AND m.ChqType = 1 AND m.DueDate < ? AND t.ToBank = ? AND ((m.LastStat = 2 AND t.TransType = 2)
            OR (m.LastStat = 3 AND t.TransType = 3 AND t.TransDate >= ?))", [$c, ymd($start), (int)$cfg['cash']['collection_bank'], ymd($start)])[0]['amt'] ?? 0);
    return [$out['oldIn'], $out['oldOut']];
}
// الشيكات من يوم إدخال رصيد البنك ($start). الواردة: اللي لسا برسم التحصيل، واللي تحصلت من بعد إدخال الرصيد
function load_cheques(array $cfg, string $start, string $today): array {
    $c = (int)$cfg['company_no'];
    $out = ['start' => $start, 'in' => [], 'out' => [], 'oldIn' => 0.0, 'oldOut' => 0.0];
    foreach (db_rows($cfg, "SELECT CONVERT(char(10), DueDate, 120) AS d, SUM(Amnt) AS amt FROM ChqMasterF
        WHERE CompNo = ? AND ChqType = 2 AND DueDate >= ? AND (LastStat = 0 OR DueDate < ?) GROUP BY CONVERT(char(10), DueDate, 120)", [$c, ymd($start), ymd($today)]) as $r) {
        $out['out'][trim($r['d'])] = (float)$r['amt'];
    }
    foreach (db_rows($cfg, "SELECT CONVERT(char(10), m.DueDate, 120) AS d, SUM(m.Amnt) AS amt FROM ChqMasterF m
        CROSS APPLY (SELECT TOP 1 t.TransType, t.ToBank, t.TransDate FROM ChqTrans t WHERE t.CompNo = m.CompNo AND t.DepNo = m.DepNo AND t.AccNo = m.AccNo
            AND t.ChqNo = m.ChqNo AND t.ChqType = m.ChqType AND t.Bank = m.Bank AND t.Branch = m.Branch ORDER BY t.TransDate DESC, t.Serial DESC) t
        WHERE m.CompNo = ? AND m.ChqType = 1 AND m.DueDate >= ? AND t.ToBank = ? AND ((m.LastStat = 2 AND t.TransType = 2)
            OR (m.LastStat = 3 AND t.TransType = 3 AND m.DueDate < ? AND t.TransDate >= ?))
        GROUP BY CONVERT(char(10), m.DueDate, 120)", [$c, ymd($start), (int)$cfg['cash']['collection_bank'], ymd($today), ymd($start)]) as $r) {
        $out['in'][trim($r['d'])] = (float)$r['amt'];
    }
    return $out;
}

/* ---------- تجهيز بيانات الصفحة ---------- */
function workdays(string $from, string $to, int $holiday): int {   // شامل اليومين
    $n = 0;
    for ($t = new DateTimeImmutable($from), $e = new DateTimeImmutable($to); $t <= $e; $t = $t->modify('+1 day')) {
        if ((int)$t->format('N') !== $holiday) $n++;
    }
    return $n;
}

/* ---------- الأهداف اللي بتحطها الإدارة ----------
   data/targets.php: لكل شهر القيم اللي تغيرت فيه بس. القيمة بتضل ماشية للأشهر اللي بعده لحد ما تتغير. */
function store_read(array $cfg): array {
    $file = __DIR__ . '/data/targets.php';
    if (!is_file($file)) return ['hidden' => $cfg['hidden_reps'] ?? [], 'months' => [], 'settings' => [], 'lineup' => []];
    $v = json_decode(substr((string)file_get_contents($file), strlen(CACHE_HEAD)), true);
    if (!is_array($v) || !isset($v['hidden'], $v['months'])) throw new RuntimeException('ملف الأهداف data/targets.php خربان');
    return $v + ['settings' => [], 'lineup' => []];
}
function store_update(array $cfg, callable $change): void {
    $lock = @fopen(__DIR__ . '/data/targets.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('مجلد data مش قابل للكتابة');
    try {
        $v = $change(store_read($cfg));
        ksort($v['months']);
        $v['months'] = (object)array_map(fn($m) => (object)$m, $v['months']);
        $v['settings'] = (object)array_map(fn($m) => (object)$m, $v['settings']);
        if (isset($v['lineup']['merge'])) $v['lineup']['merge'] = (object)$v['lineup']['merge'];
        if (isset($v['lineup']['catmerge'])) $v['lineup']['catmerge'] = (object)$v['lineup']['catmerge'];
        $v['lineup'] = (object)$v['lineup'];
        $file = __DIR__ . '/data/targets.php'; $tmp = $file . '.tmp';
        if (file_put_contents($tmp, CACHE_HEAD . json_encode($v, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false || !rename($tmp, $file)) {
            throw new RuntimeException('مجلد data مش قابل للكتابة');
        }
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

/* ---------- مين بيظهر ----------
   groups: أرقام المندوبين بكل مجموعة. merge: مبيعات الأول بتنضاف على الثاني. cats: أرقام الفئات المعروضة.
   catmerge: مبيعات الفئة الأولى وكلفتها بتنضاف على الثانية.
   لحد ما الإدارة تعدل من الصفحة، الأساسي من config.php */
const DEFAULT_MERGE = [];      // [رقم مندوب => رقم مندوب ثاني] مبيعاته بتنضاف عليه
const DEFAULT_CATMERGE = ['012' => '002'];   // مثال: الأرز المستورد => الأرز
function lineup(array $cfg, array $store): array {
    $l = $store['lineup'];
    $groups = [];
    foreach ($cfg['groups'] as $k => $g) $groups[$k] = array_map('intval', $l['groups'][$k] ?? array_values(array_diff($g['reps'], $store['hidden'])));
    return ['groups' => $groups, 'merge' => array_map('intval', $l['merge'] ?? DEFAULT_MERGE),
            'cats' => array_map('strval', $l['cats'] ?? array_keys($cfg['categories'])), 'catmerge' => array_map('strval', $l['catmerge'] ?? DEFAULT_CATMERGE)];
}
function merge_cats(array $cats, array $lineup): array {
    foreach ($lineup['catmerge'] as $id => $to) {
        if (!isset($cats["c$id"]) || in_array((string)$id, $lineup['cats'], true) || !in_array($to, $lineup['cats'], true)) continue;
        foreach (['net', 'cost'] as $k) $cats["c$to"][$k] = ($cats["c$to"][$k] ?? 0) + $cats["c$id"][$k];
        unset($cats["c$id"]);
    }
    return $cats;
}
function shown_reps(array $lineup): array { return array_merge(...array_values($lineup['groups'])); }
// مبيعات المندوب بتنحسب لمين؟ null = مش معروض. بالتقارير السنوية المندوبين القدام بيروحوا على الإدارة
function owner(array $cfg, array $lineup, int $sm, bool $yearly): ?int {
    $show = shown_reps($lineup);
    if (in_array($sm, $show, true)) return $sm;
    $to = $lineup['merge'][$sm] ?? ($yearly && in_array($sm, $cfg['former_reps'], true) ? (int)$cfg['former_reps_to'] : null);
    return $to !== null && in_array($to, $show, true) ? $to : null;
}

// الأساسي: config.php، وإذا مش موجود فيه فمن النظام
function base_target(array $cfg, array $alpha, string $month, int $sm): array {
    $d = $cfg['default_targets'][$sm] ?? [];
    $a = $alpha['targets'][$sm][(int)substr($month, 5)] ?? ['s' => 0, 'c' => 0];
    return ['s' => (float)($d['sales'] ?? $a['s']), 'c' => (float)($d['collection'] ?? $a['c'])];
}
function target_for(array $cfg, array $alpha, array $store, string $month, int $sm): array {
    $t = base_target($cfg, $alpha, $month, $sm);
    foreach (['s', 'c'] as $k) {
        $best = '';
        foreach ($store['months'] as $m => $reps) {
            if ($m <= $month && $m > $best && array_key_exists($k, $reps[$sm] ?? [])) {
                $best = $m;
                $val = $reps[$sm][$k];          // null = ارجع للأساسي
            }
        }
        if ($best !== '' && $val !== null) $t[$k] = (float)$val;
    }
    return $t;
}

function clean_num(string $s): string {
    $s = strtr($s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.','٬'=>'',','=>'','،'=>'',' '=>'',
        '−'=>'-','–'=>'-','—'=>'-','‐'=>'-','‑'=>'-','﹣'=>'-','－'=>'-']);
    $s = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{061C}\x{00A0}\x{FEFF}\s]/u', '', $s) ?? $s;
    // الإشارة بالآخر أو بأول الرقم أو بين قوسين، كلهم سالب
    if (preg_match('/^\((.*)\)$/', $s, $m) || preg_match('/^(.*\d)-$/', $s, $m)) $s = '-' . ltrim($m[1], '-');
    return $s;
}
// إعدادات عامة بتتعدل من صفحة الإدارة وبتغطي على config.php
function cfg_live(array $cfg): array {
    try { $g = store_read($cfg)['settings']['gen'] ?? []; } catch (Throwable $x) { return $cfg; }
    if (isset($g['holiday'])) $cfg['weekly_holiday_iso'] = (int)$g['holiday'];
    if (isset($g['cashdays']) && is_array($g['cashdays'])) $cfg['cash']['cash_days_iso'] = array_map('intval', $g['cashdays']);
    if (isset($g['horizon'])) $cfg['cash']['days'] = (int)$g['horizon'];
    $cfg['tv_seconds'] = (int)($g['tvsec'] ?? $cfg['tv_seconds'] ?? 15);
    return $cfg;
}
function setting(array $store, string $sec, string $key, $default) { return $store['settings'][$sec][$key] ?? $default; }

// أيام الدوام: لو تاريخ التقرير هو اليوم وما في مبيعات اليوم، منحسب لآخر يوم فيه مبيعات
function days_done(array $cfg, string $asof, ?string $lastSale): string {
    return $asof === date('Y-m-d') && $lastSale !== null && $lastSale < $asof ? $lastSale : $asof;
}

// أعمدة تقرير المتابعة الشهري (نفس الورقي)
function follow(float $target, float $actual, int $all, int $done): array {
    $left = $all - $done; $need = $all ? $target / $all : 0; $avg = $done ? $actual / $done : 0;
    return ['target' => $target, 'due' => $need * $done, 'need' => $need, 'avg' => $avg, 'expect' => $avg * $all, 'gap' => $need - $avg,
            'actual' => $actual, 'rest' => $target - $actual, 'needNow' => $left > 0 ? ($target - $actual) / $left : null];
}

function build_month(array $cfg, string $asof, array $d, array $alpha, array $store, array $cats, bool $admin): array {
    $month = substr($asof, 0, 7);
    $line = lineup($cfg, $store);
    $show = shown_reps($line);
    $h = (int)$cfg['weekly_holiday_iso'];
    $daily = [];
    foreach ($d['days'] as $sm => $days) if (owner($cfg, $line, (int)$sm, false) !== null) foreach ($days as $k => $v) $daily[$k] = ($daily[$k] ?? 0) + $v;
    ksort($daily);
    $d['days'] = $daily;
    $lastDay = $daily ? array_key_last($daily) : null;
    $all = workdays("$month-01", date('Y-m-t', strtotime($asof)), $h);
    $upto = days_done($cfg, $asof, $lastDay);
    $done = workdays("$month-01", $upto, $h);

    $collect = []; $outside = ['net' => 0, 'col' => 0];
    foreach ($d['collect'] as $col => $amt) {
        [$sm, $over] = rep_of_collector($cfg, (int)$col);
        if (in_array($sm, $show, true)) $collect[$sm][$over] = ($collect[$sm][$over] ?? 0) + $amt;
        else $outside['col'] += $amt;
    }
    $sales = [];
    foreach ($d['reps'] as $sm => $r) {
        $o = owner($cfg, $line, (int)$sm, false);
        if ($o === null) { $outside['net'] += $r['gross'] - $r['ret']; continue; }
        foreach (['gross', 'ret'] as $k) $sales[$o][$k] = ($sales[$o][$k] ?? 0) + $r[$k];
    }
    $row = function (int $sm) use ($cfg, $month, $sales, $alpha, $store, $collect): array {
        $s = $sales[$sm] ?? ['gross' => 0, 'ret' => 0];
        $t = target_for($cfg, $alpha, $store, $month, $sm);
        return ['name' => $alpha['men'][$sm] ?? "مندوب $sm", 'gross' => $s['gross'], 'ret' => $s['ret'], 'net' => $s['gross'] - $s['ret'],
                'target' => $t['s'], 'ctarget' => $t['c'], 'col' => $collect[$sm][0] ?? 0, 'over' => $collect[$sm][1] ?? 0];
    };
    $sum = function (array $rows): array {
        $t = [];
        foreach (['gross', 'ret', 'net', 'target', 'ctarget', 'col', 'over'] as $k) $t[$k] = array_sum(array_column($rows, $k));
        return $t;
    };
    $add = fn(array $r) => $r + ['s' => follow($r['target'], $r['net'], $all, $done), 'c' => follow($r['ctarget'], $r['col'], $all, $done)];
    $groups = [];
    foreach ($cfg['groups'] as $key => $g) {
        $rows = array_map($row, $line['groups'][$key]);
        if (!$rows) continue;
        usort($rows, fn($a, $b) => $b['net'] <=> $a['net']);
        $groups[] = ['label' => $g['label'], 'rows' => array_map($add, $rows), 'total' => $add($sum($rows))];
    }
    $total = $add($sum(array_column($groups, 'total')));
    $mcats = [];
    foreach (merge_cats($d['cats'], $line) as $k => $v) {
        if (!in_array(substr($k, 1), $line['cats'], true) || (abs($v['net']) < 0.5 && abs($v['cost']) < 0.5)) continue;
        $mcats[] = ['name' => cat_name($cats, $k), 'net' => $v['net']] + ($admin ? ['cost' => $v['cost']] : []);
    }
    usort($mcats, fn($a, $b) => $b['net'] <=> $a['net']);
    return [
        'asof' => $asof, 'upto' => $upto, 'month' => $month, 'current' => $month === date('Y-m') && $done < $all, 'groups' => $groups, 'total' => $total, 'outside' => $outside,
        'items' => $d['items'], 'cats' => $mcats, 'days' => array_map(fn($k, $v) => ['d' => $k, 'net' => $v], array_keys($d['days']), $d['days']),
        'lastDay' => $lastDay, 'lastDayNet' => $lastDay ? $d['days'][$lastDay] : 0, 'today' => date('Y-m-d'), 'workdays' => $all, 'workdaysDone' => $done,
    ];
}
function cat_name(array $cats, string $k): string { return $cats[$k] ?? ($k === 'c' ? 'بدون فئة' : 'فئة ' . substr($k, 1)); }

// التقرير السنوي: المندوبين والفئات
function build_year(array $cfg, string $asof, array $d, array $alpha, array $store, array $cats, bool $admin): array {
    $y = substr($asof, 0, 4); $month = substr($asof, 0, 7); $h = (int)$cfg['weekly_holiday_iso'];
    $all = workdays("$y-01-01", "$y-12-31", $h); $done = workdays("$y-01-01", $asof, $h); $left = $all - $done;
    $calc = function (string $name, float $target, float $profitDue, float $net, float $cost) use ($all, $done, $left, $admin): array {
        $due = $target * $done / $all;
        $r = ['name' => $name, 'target' => $target, 'due' => $due, 'short' => $due - $net, 'needDay' => $left ? ($due - $net) / $left : null,
              'expect' => $done ? $net / $done * $all : 0, 'net' => $net];
        return $admin ? $r + ['profitDue' => $profitDue, 'cost' => $cost, 'profit' => $net - $cost] : $r;
    };
    $total = function (string $name, array $rows) use ($calc, $all, $done): array {
        $s = fn($k) => array_sum(array_column($rows, $k));
        return $calc($name, $s('target'), $s('profitDue'), $s('net'), $s('cost'));
    };
    $line = lineup($cfg, $store);
    $reps = []; $outside = 0.0;
    foreach ($d['reps'] as $sm => $r) {
        $o = owner($cfg, $line, (int)$sm, true);
        if ($o === null) { $outside += $r['net']; continue; }
        foreach (['net', 'cost'] as $k) $reps[$o][$k] = ($reps[$o][$k] ?? 0) + $r[$k];
    }
    $groups = [];
    foreach ($cfg['groups'] as $key => $g) {
        $pct = (float)setting($store, 'profit', $key, $cfg['profit_pct'][$key] ?? 0);
        $rows = [];
        foreach ($line['groups'][$key] as $sm) {
            $t = target_for($cfg, $alpha, $store, $month, $sm)['s'] * 12;
            $v = $reps[$sm] ?? ['net' => 0, 'cost' => 0];
            $rows[] = $calc($alpha['men'][$sm] ?? "مندوب $sm", $t, $t * $done / $all * $pct / 100, $v['net'], $v['cost']);
        }
        if (!$rows) continue;
        usort($rows, fn($a, $b) => $b['net'] <=> $a['net']);
        $groups[] = ['label' => $g['label'], 'rows' => $rows, 'total' => $total($g['label'], $rows)];
    }
    $crows = [];
    $d['cats'] = merge_cats($d['cats'], $line);
    foreach ($line['cats'] as $id) {
        $k = "c$id"; $def = $cfg['categories'][$id] ?? [0, 0]; $v = $d['cats'][$k] ?? ['net' => 0, 'cost' => 0];
        $t = (float)setting($store, 'cat', $id, $def[0]);
        $crows[] = $calc(cat_name($cats, $k), $t, $t * $done / $all * (float)setting($store, 'catp', $id, $def[1]) / 100, $v['net'], $v['cost']);
        unset($d['cats'][$k]);
    }
    return ['asof' => $asof, 'all' => $all, 'done' => $done, 'left' => $left, 'groups' => $groups, 'total' => $total('المجموع', array_merge(...array_column($groups, 'rows'))),
            'outside' => $outside, 'cats' => $crows, 'catOutside' => array_sum(array_column($d['cats'], 'net')), 'catTotal' => $total('مجموع الفئات', $crows)];
}

function build_trend(array $cfg, array $raw, array $store): array {
    $line = lineup($cfg, $store); $show = shown_reps($line); $out = [];
    foreach ($raw as $m => $v) {
        $net = $col = 0.0;
        foreach ($v['net'] ?? [] as $sm => $x) if (owner($cfg, $line, (int)$sm, true) !== null) $net += $x;
        foreach ($v['col'] ?? [] as $c => $x) { [$sm, $over] = rep_of_collector($cfg, (int)$c); if (!$over && in_array($sm, $show, true)) $col += $x; }
        $out[$m] = ['net' => $net, 'col' => $col];
    }
    return $out;
}

function build_expenses(array $cfg, string $asof, array $rows, array $store): array {
    $out = []; $map = [];
    foreach ($cfg['expenses'] as $key => [$name, $accs, $bud]) {
        foreach ($accs as $a) $map[$a] = $key;
        $out[$key] = ['name' => $name, 'ytd' => 0.0, 'month' => 0.0, 'days' => [], 'budget' => (float)setting($store, 'exp_year', $key, $bud)];
    }
    foreach ($rows as [$acc, $day, $amt]) {
        $k = $map[$acc] ?? $map[substr($acc, 0, 3)] ?? 'other';
        $out[$k]['ytd'] += $amt;
        if ($day !== '') { $out[$k]['month'] += $amt; $n = (int)substr($day, 8); $out[$k]['days'][$n] = ($out[$k]['days'][$n] ?? 0) + $amt; }
    }
    foreach ($out as &$o) $o['days'] = (object)$o['days'];
    $y = substr($asof, 0, 4); $h = (int)$cfg['weekly_holiday_iso'];
    return ['asof' => $asof, 'all' => workdays("$y-01-01", "$y-12-31", $h), 'done' => workdays("$y-01-01", $asof, $h), 'rows' => array_values($out)];
}

// الحسبة بتبلش من يوم إدخال رصيد البنك (رصيد أول النهار) وبتكمل لحالها
function cash_start(array $store, string $today): string {
    $d = setting($store, 'cash', 'balance', null) === null ? null : setting($store, 'cash', 'date', null);
    return $d !== null && $d < $today ? $d : $today;
}
function build_cash(array $cfg, string $today, array $chq, array $store): array {
    $c = $cfg['cash']; $bal = setting($store, 'cash', 'balance', null); $date = setting($store, 'cash', 'date', null);
    $daily = (float)setting($store, 'cash', 'daily', $c['daily_cash']);
    $first = $bal !== null && $date > $today ? $date : $today;      // الرصيد تحدث والتحديث موقوف من قبل
    $day = function (DateTimeImmutable $t) use ($c, $daily, $chq): array {
        $k = $t->format('Y-m-d');
        return ['d' => $k, 'cash' => in_array((int)$t->format('N'), $c['cash_days_iso'], true) ? $daily : 0, 'in' => $chq['in'][$k] ?? 0, 'out' => $chq['out'][$k] ?? 0];
    };
    $start = cash_start($store, $first);
    $bank = setting($store, 'cash', 'bank', null);   // رصيد البنك للعرض بس، زي الملف
    $run = $bal; $carry = null;
    if ($bal !== null && $start < $first) {
        $carry = ['from' => $start, 'cash' => 0, 'in' => 0, 'out' => 0];
        for ($t = new DateTimeImmutable($start), $e = new DateTimeImmutable($first); $t < $e; $t = $t->modify('+1 day')) {
            $r = $day($t);
            foreach (['cash', 'in', 'out'] as $k) $carry[$k] += $r[$k];
        }
        $run += $carry['cash'] + $carry['in'] - $carry['out'];
    }
    $opening = $run; $rows = [];
    for ($i = 0, $t = new DateTimeImmutable($first); $i < (int)$c['days']; $i++, $t = $t->modify('+1 day')) {
        $r = $day($t);
        if ($run !== null) $run += $r['cash'] + $r['in'] - $r['out'];
        $rows[] = $r + ['run' => $run];
    }
    $inAll = array_sum(array_filter($chq['in'], fn($k) => $k >= $first, ARRAY_FILTER_USE_KEY));
    return ['balance' => $bal, 'balanceDate' => $date, 'bank' => $bank, 'old' => $bank === null || $bal === null ? null : ['before' => $start, 'diff' => $bal - $bank], 'opening' => $opening, 'carry' => $carry, 'today' => $first, 'rows' => $rows, 'inAll' => $inAll,
            'cover' => ($b = $bank ?? $bal) ? $inAll / abs($b) * 100 : null, 'age' => $date ? (int)((strtotime($first) - strtotime($date)) / 86400) : 0];
}

/* ---------- القراءة والتوقيت ---------- */
// كل جزء من البيانات كيف بينقرأ. $ttl: عمر النسخة المحفوظة المقبول بالثواني
function read_part(array $cfg, string $part, string $asof, int $ttl): array {
    $from = substr($asof, 0, 7) . '-01'; $y = substr($asof, 0, 4); $to = next_day($asof);
    $items = fn() => cached('items', 1800, fn() => load_items($cfg))['data']['items'];
    switch ($part) {
        case 'alpha': return cached("alpha-$y", $ttl, fn() => load_alpha($cfg, (int)$y));
        case 'items': return cached('items', $ttl, fn() => load_items($cfg));
        case 'month': return cached("m2-$asof", $ttl, fn() => load_month($cfg, $items(), $from, $to));
        case 'trend': return cached("t2-$asof", $ttl, fn() => load_trend($cfg, date('Y-m-d', strtotime("$from -11 months")), $to));
        case 'year':  return cached("year-$asof", $ttl, fn() => load_year($cfg, $items(), "$y-01-01", $to));
        case 'exp':   return cached("exp-$asof", $ttl, fn() => load_expenses($cfg, "$y-01-01", $from, $to));
        case 'cash':
            $start = cash_start(store_read($cfg), $asof);
            return cached("cash3-$start-$asof", $ttl, fn() => load_cheques($cfg, $start, $asof));
    }
    throw new InvalidArgumentException('part');
}
const PARTS = ['items', 'alpha', 'month', 'trend', 'year', 'exp', 'cash'];
const EVERY = [60 => 'كل دقيقة', 120 => 'كل دقيقتين', 300 => 'كل 5 دقايق', 600 => 'كل 10 دقايق', 900 => 'كل ربع ساعة', 1800 => 'كل نص ساعة',
               3600 => 'كل ساعة', 7200 => 'كل ساعتين', 14400 => 'كل 4 ساعات', 28800 => 'كل 8 ساعات', 86400 => 'مرة باليوم'];

// دقايق من بداية اليوم => 5:00 PM
function clock(int $m): string { return "\u{2066}" . (intdiv($m, 60) % 12 ?: 12) . sprintf(':%02d ', $m % 60) . ($m < 720 ? 'AM' : 'PM') . "\u{2069}"; }

// شو وضع التحديث هلأ؟ stop = اللحظة اللي وقفت فيها البيانات
function control(array $store, ?int $now = null): array {
    $now = $now ?? time();
    $g = fn($k, $d) => setting($store, 'ctl', $k, $d);
    $every = (int)$g('every', 60);
    $c = ['every' => isset(EVERY[$every]) ? $every : 60, 'mode' => $g('mode', 'on'), 'from' => (int)$g('from', 480), 'to' => (int)$g('to', 1020),
          'stopAt' => (int)$g('stop_at', 0), 'frozen' => false, 'stop' => 0, 'why' => ''];
    $hm = fn($m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    if ($c['mode'] === 'off') {
        return ['frozen' => true, 'stop' => (int)$g('off_at', $now), 'why' => 'التحديث موقوف من الإدارة'] + $c;
    }
    if ($c['stopAt'] && $now >= $c['stopAt']) return ['frozen' => true, 'stop' => $c['stopAt'], 'why' => 'التحديث وقف بالموعد المحدد'] + $c;
    if ($c['mode'] === 'window' && $c['from'] !== $c['to']) {
        $m = (int)date('G', $now) * 60 + (int)date('i', $now);
        $on = $c['from'] < $c['to'] ? $m >= $c['from'] && $m < $c['to'] : $m >= $c['from'] || $m < $c['to'];
        if (!$on) {
            $stop = strtotime(date('Y-m-d', $now) . ' ' . $hm($c['to']));
            if ($stop > $now) $stop = strtotime('-1 day', $stop);
            return ['frozen' => true, 'stop' => $stop, 'why' => 'التحديث شغال من ' . clock($c['from']) . ' لـ ' . clock($c['to']) . ' بس'] + $c;
        }
    }
    return $c;
}

// لقطة كاملة من كل التقارير. بتضل معروضة طول ما التحديث موقوف، بدون أي قراءة من الداتابيس
function snapshot_read(): ?array {
    $f = __DIR__ . '/data/snapshot.php';
    $v = is_file($f) ? json_decode(substr((string)file_get_contents($f), strlen(CACHE_HEAD)), true) : null;
    return is_array($v) ? $v : null;
}
function snapshot(array $cfg, int $stop, bool $force = false): array {
    $v = snapshot_read();
    if ($v && $v['stop'] === $stop && !$force) return $v;
    $lock = @fopen(__DIR__ . '/data/snapshot.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('مجلد data مش قابل للكتابة');
    try {
        $v = snapshot_read();
        if ($v && $v['stop'] === $stop && !$force) return $v;
        $asof = date('Y-m-d', $force ? time() : $stop);
        // وقفنا هلأ: قراءة جديدة. وقفنا من زمان: آخر نسخة كانت محفوظة قبل الوقف
        $ttl = $force || time() - $stop <= 900 ? 0 : PHP_INT_MAX;
        $new = ['stop' => $stop, 'asof' => $asof, 'parts' => []];
        foreach (PARTS as $p) { $r = read_part($cfg, $p, $asof, $ttl); $new['parts'][$p] = ['at' => $r['at'], 'data' => $r['data']]; }
        $f = __DIR__ . '/data/snapshot.php';
        if (file_put_contents("$f.tmp", CACHE_HEAD . json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false || !rename("$f.tmp", $f)) throw new RuntimeException('مجلد data مش قابل للكتابة');
        return $new;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

/* ---------- الدخول ---------- */
function start_session(): void {
    // مجلد جلسات خاص، عشان الاستضافة ما تمسحها بعد 24 دقيقة. الدخول بيضل 12 ساعة من آخر استعمال
    $dir = __DIR__ . '/data/sessions';
    if (is_dir($dir) || @mkdir($dir, 0700, true)) {
        session_save_path($dir);
        ini_set('session.gc_maxlifetime', '43200');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '200');
    }
    session_name('fsdash');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']), 'path' => '/']);
    session_start();
}
function password_ok(string $want, $given): bool {
    return $want !== '' && is_string($given) && hash_equals(hash('sha256', $want), hash('sha256', $given));
}
