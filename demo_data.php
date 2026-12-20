<?php
/* بيانات تجريبية وهمية بالكامل (Demo mode)
   بتشتغل بدل الداتابيس لما يكون 'demo' => true بـ config.php.
   كل الأسماء والأرقام مولّدة، وثابتة لنفس اليوم عشان الأرقام ما تتغير كل مرة.
   Fully synthetic data used instead of SQL Server when 'demo' => true. */

const DEMO_REPS = [
    2 => ['الإدارة العامة', 130000], 10 => ['الصالة', 50000],
    1 => ['أحمد خليل', 125000], 4 => ['محمد سعيد', 125000], 5 => ['خالد ناصر', 125000], 6 => ['يوسف عمر', 125000],
    7 => ['سامر حداد', 125000], 9 => ['رامي يوسف', 125000], 12 => ['طارق منصور', 125000], 13 => ['باسل حسن', 125000], 14 => ['ليث عادل', 125000],
    40 => ['زيد كمال', 200000], 41 => ['مهند فؤاد', 200000], 42 => ['نادر سليم', 200000],
];
// قوة كل مندوب (كم بيحقق من هدفه تقريباً)
const DEMO_FORM = [2 => 1.15, 10 => 0.95, 1 => 1.22, 4 => 1.05, 5 => 0.98, 6 => 0.9, 7 => 0.84, 9 => 0.78, 12 => 0.7, 13 => 0.62, 14 => 0.55, 40 => 0.92, 41 => 0.74, 42 => 0.6];
const DEMO_CATS = [
    '001' => ['السكر', 15, 0.03], '002' => ['الأرز', 16, 0.05], '003' => ['الشاي والقهوة', 9, 0.04], '004' => ['الحبوب والمعكرونة', 5, 0.06],
    '005' => ['المعلبات', 22, 0.06], '006' => ['الحليب والأجبان', 11, 0.04], '007' => ['الزيوت', 8, 0.05], '008' => ['العصائر والمياه', 4, 0.04],
    '009' => ['الورق الصحي', 3, 0.05], '010' => ['المنظفات', 4, 0.06], '011' => ['البهارات', 1.5, 0.08], '012' => ['أرز مستورد', 1.5, 0.05],
];
const DEMO_ITEMS = [
    '001' => ['سكر أبيض 10 كغ', 'سكر أبيض 1 كغ', 'سكر ناعم 2 كغ'], '002' => ['أرز حبة طويلة 10 كغ', 'أرز حبة متوسطة 5 كغ', 'أرز بني 2 كغ'],
    '003' => ['شاي أسود 100 كيس', 'قهوة عربية 500 غ', 'شاي أخضر 50 كيس'], '004' => ['عدس أحمر 1 كغ', 'معكرونة 500 غ', 'حمص حب 1 كغ'],
    '005' => ['تونا 160 غ', 'فول مدمس 400 غ', 'ذرة حلوة 340 غ', 'معجون طماطم 135 غ'], '006' => ['حليب بودرة 2.25 كغ', 'جبنة بيضاء 500 غ', 'حليب طويل الأجل 1 لتر'],
    '007' => ['زيت دوار الشمس 1.8 لتر', 'زيت ذرة 1.5 لتر', 'سمن نباتي 2 كغ'], '008' => ['عصير برتقال 1 لتر', 'مياه 6×1.5 لتر'],
    '009' => ['محارم 10 رول', 'مناديل وجه 200'], '010' => ['مسحوق غسيل 3 كغ', 'سائل جلي 1 لتر'], '011' => ['بهارات مشكلة 100 غ', 'كمون مطحون 100 غ'],
    '012' => ['أرز مستورد 4.5 كغ'],
];
const DEMO_EXP = ['510000001' => 900, '510000002' => 300, '510000003' => 550, '510000004' => 520, '510000005' => 15500, '510000006' => 480,
    '510000007' => 430, '510000008' => 260, '510000009' => 1050, '510000012' => 350, '520000001' => 27500, '520000002' => 3000, '520000003' => 200,
    '520000004' => 3150, '530' => 260, '540' => 2600, '550' => 4000, '560' => 1900];

function demo_rand(string $key): float { return (crc32($key) % 100000) / 100000; }   // رقم ثابت بين 0 و1 لنفس المفتاح
function demo_today(): string { return date('Y-m-d'); }
function demo_workday(string $d): bool { return (int)date('N', strtotime($d)) !== 5; }   // الجمعة عطلة

// مبيعات مندوب بيوم: [صنف => [إجمالي، مرتجع، كلفة]]
function demo_day(int $sm, string $d): array {
    if (!demo_workday($d) || $d > demo_today() || !isset(DEMO_REPS[$sm])) return [];
    $season = 1 + 0.18 * sin((int)date('z', strtotime($d)) / 365 * 6.283 + 1.2);
    $base = DEMO_REPS[$sm][1] / 26 * DEMO_FORM[$sm] * 1.4 * $season * (0.55 + 0.9 * demo_rand("$sm|$d"));
    $out = [];
    $w = array_sum(array_column(DEMO_CATS, 1));
    foreach (DEMO_CATS as $c => [$n, $share, $mg]) {
        $amt = $base * $share / $w * (0.4 + 1.2 * demo_rand("$sm|$d|$c"));
        if (demo_rand("x$sm|$d|$c") < 0.25) continue;
        $items = DEMO_ITEMS[$c];
        $i = $c . '-' . (int)floor(demo_rand("i$sm|$d|$c") * count($items));
        $ret = demo_rand("r$sm|$d|$c") < 0.08 ? $amt * 0.05 : 0;
        $out[$i] = [$amt, $ret, ($amt - $ret) * (1 - $mg * (0.6 + 0.8 * demo_rand("m$sm|$c")))];
    }
    return $out;
}
function demo_days(string $from, string $to): array {
    $o = []; for ($t = strtotime($from), $e = strtotime($to); $t < $e; $t += 86400) $o[] = date('Y-m-d', $t); return $o;
}
function demo_col(int $sm, string $d): array {   // [تحصيل عادي، متجاوز]
    if (!demo_workday($d) || $d > demo_today() || !isset(DEMO_REPS[$sm])) return [0, 0];
    $a = DEMO_REPS[$sm][1] / 26 * DEMO_FORM[$sm] * 1.3 * (0.3 + 1.1 * demo_rand("c$sm|$d"));
    return [$a * 0.9, $a * 0.1];
}

function demo_rows(array $cfg, string $sql, array $p): array {
    $o = [];
    if (str_contains($sql, 'FROM InvItemsMF')) {
        foreach (DEMO_ITEMS as $c => $list) foreach ($list as $i => $n) $o[] = ['ItemNo' => "$c-$i", 'ItemDesc_Ara' => $n, 'Categ' => $c];
        return $o;
    }
    if (str_contains($sql, '[VW-Categ1]')) { foreach (DEMO_CATS as $c => $x) $o[] = ['Cat1ID' => $c, 'name' => $x[0]]; return $o; }
    if (str_contains($sql, 'FROM Salesman')) { foreach (DEMO_REPS as $sm => $x) $o[] = ['sm' => $sm, 'name' => $x[0]]; return $o; }
    if (str_contains($sql, 'AR_SalesManTargets')) {
        foreach (DEMO_REPS as $sm => $x) { $r = ['SalesManNo' => $sm]; for ($m = 1; $m <= 12; $m++) { $r["M{$m}Sales"] = $x[1]; $r["M{$m}Col"] = $x[1]; } $o[] = $r; }
        return $o;
    }
    // المبيعات: [شركة، من، لـ]
    if (str_contains($sql, 'FROM InvHistoryHF')) {
        [, $from, $to] = $p; $byDay = str_contains($sql, 'AS d, d.ItemNo'); $byMonth = str_contains($sql, 'YEAR(h.VouDate)'); $acc = [];
        foreach (demo_days($from, $to) as $d) foreach (DEMO_REPS as $sm => $x) foreach (demo_day($sm, $d) as $i => [$g, $r, $c]) {
            if ($byDay) { $o[] = ['sm' => $sm, 'd' => $d, 'item' => $i, 'gross' => $g, 'ret' => $r, 'cost' => $c]; continue; }
            $k = $byMonth ? "$sm|" . substr($d, 0, 7) : "$sm|$i";
            $acc[$k]['net'] = ($acc[$k]['net'] ?? 0) + $g - $r; $acc[$k]['cost'] = ($acc[$k]['cost'] ?? 0) + $c;
        }
        foreach ($acc as $k => $v) { [$sm, $b] = explode('|', $k);
            $o[] = $byMonth ? ['sm' => $sm, 'y' => (int)substr($b, 0, 4), 'm' => (int)substr($b, 5), 'net' => $v['net']] : ['sm' => $sm, 'item' => $b, 'net' => $v['net'], 'cost' => $v['cost']]; }
        return $o;
    }
    // التحصيل: المحصل فوق 1000 = متجاوز للمندوب (رقم - 1000)
    if (str_contains($sql, 'Emp_Collect')) {
        [, $from, $to] = $p; $byMonth = str_contains($sql, 'YEAR(vod_date)'); $acc = [];
        foreach (demo_days($from, $to) as $d) foreach (DEMO_REPS as $sm => $x) { [$a, $b] = demo_col($sm, $d);
            $m = $byMonth ? '|' . substr($d, 0, 7) : '';
            $acc["$sm$m"] = ($acc["$sm$m"] ?? 0) + $a; $acc[($sm + 1000) . $m] = ($acc[($sm + 1000) . $m] ?? 0) + $b; }
        foreach ($acc as $k => $v) { $q = explode('|', $k);
            $o[] = $byMonth ? ['col' => (int)$q[0], 'y' => (int)substr($q[1], 0, 4), 'm' => (int)substr($q[1], 5), 'amt' => $v] : ['col' => (int)$q[0], 'amt' => $v]; }
        return $o;
    }
    // المصاريف: [أول الشهر، شركة، أول السنة، لـ]
    if (str_contains($sql, 'vod_acc AS acc')) {
        [$month, , $year, $to] = $p; $prev = [];
        foreach (demo_days($year, $to) as $d) foreach (DEMO_EXP as $a => $m) {
            if (demo_rand("e$a|$d") > 0.12 && !in_array($a, ['520000001', '520000002', '520000003'], true)) continue;
            if (in_array($a, ['520000001', '520000002', '520000003'], true) && (int)substr($d, 8) !== 28) continue;
            $amt = in_array($a, ['520000001', '520000002', '520000003'], true) ? $m : $m / 3.5 * (0.5 + demo_rand("v$a|$d"));
            if ($d >= $month) $o[] = ['acc' => $a, 'd' => $d, 'amt' => $amt]; else $prev[$a] = ($prev[$a] ?? 0) + $amt;
        }
        foreach ($prev as $a => $v) $o[] = ['acc' => $a, 'd' => '', 'amt' => $v];
        return $o;
    }
    // الشيكات
    if (str_contains($sql, 'ChqMasterF')) {
        $out = str_contains($sql, 'ChqType = 2'); $start = $p[1];
        if (!str_contains($sql, 'GROUP BY')) return [['amt' => $out ? 6200 : 21400]];   // «ما قبل»: شيكات فات استحقاقها
        foreach (demo_days($start, date('Y-m-d', strtotime(demo_today() . ' +120 days'))) as $d) {
            $r = demo_rand(($out ? 'o' : 'i') . $d);
            if ($r < ($out ? 0.45 : 0.25)) continue;
            $o[] = ['d' => $d, 'amt' => round(($out ? 9000 : 6000) + $r * ($out ? 42000 : 14000), 3)];
        }
        return $o;
    }
    throw new RuntimeException('demo: استعلام مش معروف');
}
