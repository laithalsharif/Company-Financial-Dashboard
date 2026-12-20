<?php
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';
$cfg = cfg_live($cfg);
set_timezone($cfg);
start_session();
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['logout'])) { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
    if ($cfg['login_password'] === '') $err = 'لازم تحط login_password في config.php أول.';
    elseif (password_ok($cfg['login_password'], $_POST['password'] ?? null)) { session_regenerate_id(true); $_SESSION['ok'] = 1; header('Location: ./'); exit; }
    else { sleep(1); $err = 'الباسورد غلط.'; }
}
$in = !empty($_SESSION['ok']);
$admin = $in && !empty($_SESSION['admin']);
$see = $admin;
if ($in && !$admin) try { $see = (bool)setting(store_read($cfg), 'ui', 'open', 0); } catch (Throwable $e) {}
$tabs = ['tv' => 'شاشة العرض', 'home' => 'الملخص', 'sales' => 'أهداف المبيعات', 'collect' => 'أهداف التحصيل', 'cats' => 'الفئات', 'year' => 'المندوبين سنوي', 'exp' => 'المصاريف', 'cash' => 'السيولة'];
$locked = $see ? [] : ['exp', 'cash'];
$name = htmlspecialchars($cfg['company_name'], ENT_QUOTES, 'UTF-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$mn = [1=>'كانون الثاني','شباط','آذار','نيسان','أيار','حزيران','تموز','آب','أيلول','تشرين الأول','تشرين الثاني','كانون الأول'];
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>لوحة الأداء | <?= $name ?></title>
<style>
:root{--navy:#12203a;--bg:#f3f6fb;--card:#fff;--ink:#182338;--mut:#5f6b7e;--line:#e4eaf2;--sales:#257de0;--col:#f47230;--ret:#a3adbb;--good:#006c10;--bad:#b3261e}
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.6 "Segoe UI",Tahoma,Arial,sans-serif}
.cur{font-size:.72em;font-weight:500;color:var(--mut)}td .cur,.tk .cur,.vl .cur{display:none}.n{direction:ltr;unicode-bidi:isolate;display:inline-block;font-variant-numeric:tabular-nums}
header{background:var(--navy);color:#fff;padding:14px 24px;display:flex;gap:16px;align-items:center;flex-wrap:wrap;position:sticky;top:0;z-index:5}
header h1{font-size:18px;margin:0}header .sp{flex:1}
header select,header button,header .btn{text-decoration:none;font:inherit;color:#fff;background:#ffffff1c;border:1px solid #ffffff38;border-radius:8px;padding:6px 12px;cursor:pointer}
header select option{color:#182338}
.live{font-size:13px;display:flex;align-items:center;gap:8px}.live i{width:9px;height:9px;border-radius:50%;background:#37c871}.live.off i{background:#ff7a70}.live.hold i{background:#ffc24d}.hold-note{background:#fff6df;color:#6b4700;border:1px solid #f0d9a0;border-radius:10px;padding:10px 14px;margin-bottom:16px}header input:disabled{opacity:.6}
main{max-width:1400px;margin:0 auto;padding:20px 24px 40px}
.alert{background:#fff0ef;color:#8c1d18;border:1px solid #f3c9c6;border-radius:10px;padding:10px 14px;margin-bottom:16px}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:18px;min-width:0}
.card h2{font-size:16px;margin:0}.card .sub{color:var(--mut);font-size:13px;margin:0 0 12px}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:14px}
.kpi .l{color:var(--mut)}.kpi .v{font-size:27px;font-weight:700;line-height:1.3}.kpi .s{font-size:13px;color:var(--mut)}
.two{display:grid;grid-template-columns:3fr 2fr;gap:14px;margin-bottom:14px}.two.eq{grid-template-columns:1fr 1fr}
.bar{height:8px;border-radius:4px;background:#e9eef5;overflow:hidden;margin:8px 0 6px}.bar b{display:block;height:100%;border-radius:4px;background:var(--sales)}.bar.c b{background:var(--col)}
svg{display:block;width:100%;height:auto;direction:ltr}svg text{font:12px "Segoe UI",Tahoma,Arial,sans-serif;fill:var(--mut)}svg .ink{fill:var(--ink);font-weight:600}
.lg{display:flex;gap:16px;font-size:13px;color:var(--mut)}.lg i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-inline-end:6px}
.tw{overflow-x:auto}table{border-collapse:collapse;width:100%;min-width:820px}
th{font-size:13px;color:var(--mut);font-weight:600;text-align:right;padding:8px 10px;border-bottom:1px solid var(--line);white-space:nowrap}
td{padding:9px 10px;border-bottom:1px solid #f0f3f8;white-space:nowrap}
tr.g td{background:#edf3fb;font-weight:700}tr.t td{background:var(--navy);color:#fff;font-weight:700}
td .bar{width:110px;display:inline-block;vertical-align:middle;margin:0 0 0 8px}
tr.g .bar{background:#d5e0ef}tr.t .bar{background:#ffffff30}
.it{display:grid;grid-template-columns:minmax(0,1.3fr) 1fr 86px;gap:10px;align-items:center;padding:6px 0}.it span:first-child{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.it .bar{margin:0}.it .n{text-align:left}
nav{background:#fff;border-bottom:1px solid var(--line);padding:0 20px;display:flex;gap:4px;overflow-x:auto}
nav a{text-decoration:none}nav button,nav a{font:inherit;background:none;border:0;border-bottom:3px solid transparent;padding:12px 14px;cursor:pointer;color:var(--mut);white-space:nowrap}nav button[aria-selected=true]{color:var(--ink);font-weight:700;border-color:var(--sales)}
.dl{font-size:13px;display:flex;gap:8px;align-items:center}header input{font:inherit;color:#fff;background:#ffffff1c;border:1px solid #ffffff38;border-radius:8px;padding:5px 10px;color-scheme:dark}
.days{display:flex;gap:22px;flex-wrap:wrap;margin:4px 0 14px;color:var(--mut);font-size:13px}.days b{color:var(--ink)}
table.r td,table.r th{padding:8px 9px}table.r th{white-space:normal;min-width:74px;vertical-align:bottom}table.r td:first-child,table.r th:first-child{position:sticky;right:0;background:#fff;min-width:130px}table.r tr.g td:first-child{background:#edf3fb}table.r tr.t td:first-child{background:var(--navy)}
.neg{color:var(--bad)}tr.t .neg{color:#ffb4ad}.pos{color:var(--good)}h3{font-size:15px;margin:24px 0 8px}tr.today td{background:#fff8e8!important}
/* رسم نسبة التحقيق */
.pc{margin:6px 0 22px}.pc .row{display:grid;grid-template-columns:150px minmax(0,1fr) 150px;gap:12px;align-items:center;padding:5px 0;cursor:pointer;border-radius:6px}.pc .row:hover{background:#f6f9fd}
.pc .nm{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.pc .tk{position:relative;height:18px;background:#eef2f8;border-radius:4px}.pc .tk b{position:absolute;inset-block:0;right:0;border-radius:4px}
.pc .tk u,.pc .tk s{position:absolute;inset-block:-3px;width:2px}.pc .tk u{background:var(--ink)}.pc .tk s{background:repeating-linear-gradient(#5f6b7e 0 3px,transparent 3px 6px)}
.pc .vl{font-weight:700}.pc .vl small{font-weight:400;color:var(--mut);font-size:13px;margin-inline-start:6px}
.k1{background:#008a17}.k2{background:var(--sales)}.k3{background:#dc3c3d}.k4{background:#e09a00}
.lg2{display:flex;gap:18px;flex-wrap:wrap;font-size:13px;color:var(--mut);margin-bottom:8px}.lg2 i{display:inline-block;width:11px;height:11px;border-radius:3px;margin-inline-end:6px;vertical-align:-1px}.lg2 i.ln{width:2px;height:14px;border-radius:0;background:var(--ink)}.lg2 i.ds{width:2px;height:14px;border-radius:0;background:repeating-linear-gradient(#5f6b7e 0 3px,transparent 3px 6px)}
.sum{font-size:16px;margin:2px 0 14px}.sum b{font-size:20px}
/* الدائرة */
.dn{display:grid;grid-template-columns:340px minmax(0,1fr);gap:34px;align-items:center;margin:6px 0 22px}.dn svg{max-width:340px;margin:auto}.dn path{cursor:pointer;transition:opacity .15s}.dn .dim{opacity:.28}
.dn .c1{font-size:15px;fill:var(--ink);font-weight:700}.dn .c2{font-size:25px;fill:var(--ink);font-weight:700}.dn .c3{font-size:13px}
.dl2{display:grid;gap:2px}.dl2 button{font:inherit;text-align:right;background:none;border:0;border-radius:8px;padding:7px 10px;cursor:pointer;display:grid;grid-template-columns:14px minmax(0,1fr) 90px 60px;gap:10px;align-items:center;color:var(--ink)}.dl2 button:hover,.dl2 button[aria-pressed=true]{background:#edf3fb}.dl2 i{width:13px;height:13px;border-radius:3px}.dl2 .n{text-align:left}
.info{background:#f6f9fd;border-radius:10px;padding:11px 14px;margin-top:8px;display:flex;gap:6px 22px;flex-wrap:wrap}
@media(max-width:760px){.dn{grid-template-columns:1fr;gap:14px}.pc .row{grid-template-columns:96px minmax(0,1fr) 62px;gap:8px}.pc .vl small{display:none}}
@media print{header,nav,.note{display:none}body{background:#fff}.card{border:0;padding:0}}
#flow{overflow-x:auto}#flow svg{min-width:520px}
#tip{position:fixed;pointer-events:none;background:var(--navy);color:#fff;border-radius:8px;padding:8px 12px;font-size:13px;display:none;z-index:9;max-width:260px}
.login{max-width:360px;margin:14vh auto;padding:28px}.login input,.login button{font:inherit;width:100%;padding:11px;border-radius:9px;border:1px solid #c9d3e0;margin-top:10px}.login button{background:var(--navy);color:#fff;cursor:pointer}
.note{color:var(--mut);font-size:13px;margin-top:16px}
@media(max-width:1000px){.kpis{grid-template-columns:1fr 1fr}.two,.two.eq{grid-template-columns:1fr}}
@media(max-width:560px){main{padding:14px 12px}.kpi .v{font-size:20px}.card{padding:14px}header{padding:12px;position:static}}

/* شاشة العرض */
body.tvmode{background:#0b1426;overflow:hidden}body.tvmode header,body.tvmode #tabs,body.tvmode #outside,body.tvmode #hold{display:none!important}body.tvmode main{max-width:none;padding:0;margin:0}
#p-tv[hidden]{display:none!important}#p-tv{position:fixed;inset:0;color:#eef3fb;display:flex;flex-direction:column;padding:2.2vw 3vw 1.6vw;font-size:1.25vw;background:radial-gradient(1200px 700px at 85% -10%,#1d3a6b 0,#0b1426 60%)}
.tv-top{display:flex;align-items:center;gap:1.5vw}.tv-brand{font-weight:700;font-size:1.5vw;opacity:.9}.tv-sp{flex:1}.tv-clock{font-size:1.6vw;font-weight:600;direction:ltr}.tv-date{opacity:.7;font-size:1.05vw}
.tv-btn{font:inherit;font-size:.9vw;color:#cfe0ff;background:#ffffff12;border:1px solid #ffffff2a;border-radius:.5vw;padding:.4vw .9vw;cursor:pointer}
.tv-title{font-size:2.6vw;font-weight:800;margin:1.6vw 0 .4vw}.tv-story{font-size:1.55vw;color:#b9cbe6;margin-bottom:1.4vw;min-height:2vw}.tv-story b{color:#fff}
.tv-body{flex:1;min-height:0;display:flex;gap:2vw;align-items:stretch;animation:tvin .7s ease}@keyframes tvin{from{opacity:0;transform:translateY(1.2vw)}to{opacity:1;transform:none}}
.tv-card{background:#ffffff0d;border:1px solid #ffffff1c;border-radius:1.2vw;padding:1.6vw;flex:1;min-width:0;display:flex;flex-direction:column}
.tv-card h3{margin:0 0 1vw;font-size:1.35vw;color:#9fb4d4;font-weight:600}
.tv-big{font-size:3.3vw;white-space:nowrap;font-weight:800;line-height:1.05;direction:ltr;unicode-bidi:isolate;font-variant-numeric:tabular-nums}.tv-big small{font-size:.35em;font-weight:600;color:#9fb4d4;margin-inline-start:.4vw}
.tv-sub{color:#9fb4d4;font-size:1.2vw;margin-top:.5vw}.tv-sub .n{color:#fff;font-weight:700}
.tv-gauges{display:flex;justify-content:space-around;align-items:center;flex:1}.tv-g{text-align:center}.tv-g svg{width:17vw;height:17vw}.tv-g .gl{font-size:1.5vw;font-weight:700;margin-top:.6vw}
.tv-leg{color:#9fb4d4;font-size:1.05vw;margin-top:.5vw}.tv-leg i{display:inline-block;width:.8vw;height:.8vw;border-radius:50%;margin-inline-end:.35vw;vertical-align:middle}.tv-leg .n{color:#fff;font-weight:700}.tv-row{display:grid;grid-template-columns:3vw minmax(0,13vw) 1fr 7vw 9vw;gap:1vw;align-items:center;padding:.38vw 0;border-bottom:1px solid #ffffff12;font-size:1.3vw}
.tv-row:last-child{border:0}.tv-rk{font-size:1.6vw;text-align:center}.tv-nm{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}
.tv-tr{height:1.3vw;background:#ffffff14;border-radius:1vw;position:relative;overflow:hidden}.tv-tr b{position:absolute;inset:0 0 0 auto;border-radius:1vw}.tv-tr s{position:absolute;top:-.3vw;bottom:-.3vw;width:.2vw;background:#fff9;border-radius:1px}
.tv-pc{font-weight:800;text-align:left;direction:ltr}.tv-vl{color:#9fb4d4;text-align:left;direction:ltr;font-size:1.1vw}
.tv-foot{display:flex;align-items:center;gap:1.2vw;margin-top:1.2vw}.tv-dots{display:flex;gap:.6vw}.tv-dots i{width:.8vw;height:.8vw;border-radius:50%;background:#ffffff33;cursor:pointer}.tv-dots i.on{background:#4ea1ff;width:2.2vw;border-radius:1vw}
.tv-prog{flex:1;height:.3vw;background:#ffffff14;border-radius:1vw;overflow:hidden}.tv-prog i{display:block;height:100%;width:0;background:#4ea1ff;animation:tvp linear forwards}@keyframes tvp{to{width:100%}}
.tv-kpis{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.4vw;flex:1}.tv-kpis .tv-card{overflow:hidden}.tv-card .tv-card{padding:0}.tv-body>.tv-card+.tv-card .tv-row,.tv-grp .tv-row{grid-template-columns:2.5vw minmax(0,10vw) 1fr 6vw 8.5vw}.tv-body .tv-grp.tv-wide .tv-row{grid-template-columns:2.5vw minmax(0,14vw) 1fr 5.5vw 8vw}.tv-grp{overflow:hidden;display:flex;flex-direction:column}.tv-grp .tv-row{flex:1 1 0;min-height:0;padding:0;max-height:5.2vw}.tv-kpis .tv-card{justify-content:center}
.tv-trend svg{width:100%;height:100%}.tv-trend text{fill:#9fb4d4;font-size:13px}
</style>
</head>
<body>
<?php if (!$in): ?>
<form class="card login" method="post"><h2>لوحة الأداء</h2><div class="sub"><?= $name ?></div>
<?php if ($err): ?><div class="alert"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div><?php endif ?>
<label for="pw">الباسورد</label><input id="pw" type="password" name="password" autocomplete="current-password" required autofocus><button>دخول</button></form>
<?php else: ?>
<header><h1>لوحة الأداء · <?= $name ?></h1>
<label class="dl">لغاية <input id="asof" type="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" min="2020-01-01"></label>
<span class="sp"></span><span class="live" id="live" role="status"><i></i><span>جاري التحميل…</span></span>
<a class="btn" href="targets.php"><?= $admin ? 'الإدارة' : 'دخول الإدارة' ?></a><form method="post"><button name="logout" value="1">خروج</button></form></header>
<nav id="tabs" role="tablist"><?php foreach ($tabs as $k => $l): ?><?php if (in_array($k, $locked, true)): ?><a href="targets.php?go=<?= $k ?>" title="بده باسورد الإدارة">🔒 <?= $l ?></a><?php else: ?><button role="tab" data-tab="<?= $k ?>"><?= $l ?></button><?php endif; endforeach ?></nav>
<main><div class="alert" id="alert" hidden></div><div class="hold-note" id="hold" hidden></div><div id="wait">جاري التحميل…</div>
<div class="pane" id="p-tv" hidden></div>
<div class="pane" id="p-home" hidden>
<section class="kpis" id="kpis"></section>
<section class="two">
 <div class="card"><h2>مسار المبيعات</h2><p class="sub">بالدينار، قبل الضريبة</p><div id="flow"></div></div>
 <div class="card"><h2>تحقيق الهدف حسب المجموعة</h2><p class="sub">المبيعات والتحصيل كنسبة من هدف الشهر</p><div id="groups"></div></div>
</section>
<section class="two eq">
 <div class="card"><h2>المبيعات والتحصيل بالشهر</h2><p class="sub">آخر 12 شهر، بالدينار</p><div class="lg"><span><i style="background:var(--sales)"></i>صافي المبيعات</span><span><i style="background:var(--col)"></i>التحصيل</span></div><div id="trend"></div></div>
 <div class="card"><h2>صافي المبيعات اليومي</h2><p class="sub">أيام الشهر، بالدينار</p><div id="daily"></div></div>
</section>
<section class="two eq"><div class="card"><h2>الفئات هالشهر</h2><p class="sub">صافي مبيعات كل الشركة حسب الفئة</p><div id="cats"></div></div>
<div class="card"><h2>أعلى 10 أصناف</h2><p class="sub">صافي مبيعات كل الشركة هالشهر</p><div id="items"></div></div></section>
</div>
<div class="pane card" id="p-sales" hidden></div><div class="pane card" id="p-collect" hidden></div><div class="pane card" id="p-cats" hidden></div>
<div class="pane card" id="p-year" hidden></div><div class="pane card" id="p-exp" hidden></div><div class="pane card" id="p-cash" hidden></div>
<p class="note" id="outside" hidden></p>
</main><div id="tip"></div>
<script>
// الصفحة بتسأل السيرفر كل دقيقة، والسيرفر بيقرر متى يقرأ من الداتابيس حسب إعدادات الإدارة
const REFRESH = 60000, ADMIN = <?= $see ? 'true' : 'false' ?>;
const $ = id => document.getElementById(id), MON = <?= json_encode(array_values($mn), JSON_UNESCAPED_UNICODE) ?>;
const esc = s => String(s).replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);
const f = v => (Math.round(v) || 0).toLocaleString('en-US'), F = v => f(v) + ' JD', num = v => v === null || v === undefined ? '—' : `<span class="n">${f(v)}<small class="cur"> JD</small></span>`;
const pct = (a, b) => b > 0 ? a / b * 100 : null, P = p => p === null ? '—' : `<span class="n">${p.toFixed(1)}%</span>`;
const bar = (p, c = '') => `<div class="bar ${c}"><b style="width:${Math.max(0, Math.min(100, p || 0))}%"></b></div>`;
// 2026-12-15 15:28:43 => 3:28 PM (ومع التاريخ إذا لزم)
const when = (t, date) => { const h = +t.slice(11, 13); return `\u2066${date ? t.slice(0, 10) + ' ' : ''}${h % 12 || 12}:${t.slice(14, 16)} ${h < 12 ? 'AM' : 'PM'}\u2069`; };
const K = v => Math.abs(v) >= 1e6 ? (v / 1e6).toFixed(1) + 'M' : Math.round(v / 1e3) + 'K';
const sg = v => v === null ? '—' : `<span class="${v < -0.5 ? 'neg' : ''}">${num(v)}</span>`;
const PART = {tv: 'month', home: 'month', sales: 'month', collect: 'month', cats: 'year', year: 'year', exp: 'exp', cash: 'cash'};
let tab = PART[location.hash.slice(1)] && $('p-' + location.hash.slice(1)) && document.querySelector(`[data-tab="${location.hash.slice(1)}"]`) ? location.hash.slice(1) : 'home';
let view = null, trend = null, seq = 0;

async function get(part, d) {
  const r = await fetch(`api.php?part=${part}&d=${d}`, {cache: 'no-store'});
  if (r.status === 401) { location.reload(); throw new Error('login'); }
  const j = await r.json().catch(() => ({error: 'رد غير مفهوم من السيرفر'}));
  if (!r.ok) throw new Error(j.error);
  return j;
}
let shown = '';                       // التبويب والتاريخ المعروضين حالياً
async function load() {
  const my = ++seq, t = tab; let d = $('asof').value, id = t + d;
  document.body.classList.toggle('tvmode', t === 'tv');
  if (!d) return;
  if (shown !== id) { document.querySelectorAll('.pane').forEach(p => p.hidden = true); $('outside').hidden = true; $('wait').hidden = false; }
  try {
    const v = await get(PART[t], d);
    if (my !== seq) return;
    const c = v.ctl, box = $('asof');
    if (c.frozen) { d = box.value = v.asof; box.disabled = true; id = t + d; }
    else if (box.disabled) { box.disabled = false; box.max = box.value = day = c.today; return load(); }
    if (trend && trend.d !== d) trend = null;
    $('wait').hidden = true; $('p-' + t).hidden = false; shown = id;
    if (PART[t] === 'month') view = v;
    DRAW[t](v);
    status(!v.stale, c.frozen ? `موقوف · بيانات ${when(v.readAt, 1)}` : v.stale ? `آخر قراءة ناجحة ${when(v.readAt, 1)}` : `آخر قراءة ${when(v.readAt)} · ${c.every}`);
    if (c.frozen) $('live').className = 'live hold';
    $('hold').hidden = !c.frozen; $('hold').textContent = c.frozen ? `${c.why}. المعروض هو آخر بيانات محفوظة: ${when(v.readAt, 1)}.` : '';
    note(v.stale ? 'الداتابيس ما ردت، فالأرقام المعروضة من آخر قراءة ناجحة.' : '');
    if (t !== 'home' && t !== 'tv') return;
    const q = await get('trend', d);
    if (my !== seq) return;
    trend = {d, rows: q.trend}; if (t === 'tv') tvShow(); else drawTrend();
  } catch (e) { if (my !== seq) return; $('wait').hidden = true; status(false, 'في مشكلة بالقراءة'); note(e.message); }
}
function status(ok, t) { $('live').className = 'live' + (ok ? '' : ' off'); $('live').lastChild.textContent = t; }
function note(t) { $('alert').hidden = !t; $('alert').textContent = t; }
function out(a, c) { $('outside').hidden = true; return;
  $('outside').innerHTML = `مش محسوب فوق (أسماء غير معروضة): مبيعات ${num(a)}${c === undefined ? '' : `، تحصيل ${num(c)}`}.`; }
const days = (all, done) => `<div class="days"><span>أيام الدوام <b>${all}</b></span><span>الأيام الفعلية <b>${done}</b></span><span>الأيام الباقية <b>${all - done}</b></span><span>نسبة الوقت ${P(done / all * 100)}</span></div>`;
const table = (heads, body) => `<div class="tw"><table class="r"><thead><tr>${heads.map(h => `<th>${h}</th>`).join('')}</tr></thead><tbody>${body}</tbody></table></div>`;
const tr = (cls, name, cells) => `<tr${cls ? ` class="${cls}"` : ''}><td>${esc(name)}</td>${cells.map(c => `<td>${c}</td>`).join('')}</tr>`;
const grouped = (v, cells) => v.groups.map(g => tr('g', g.label, cells(g.total)) + (g.rows.length > 1 ? g.rows.map(r => tr('', r.name, cells(r))).join('') : '')).join('') + tr('t', 'المجموع الكلي', cells(v.total));

/* نسبة التحقيق لكل اسم. الخط المتصل = 100%، والمتقطع = وين لازم نكون اليوم */
const CAP = 150, KIND = {good: [['k1', 'حقق الهدف'], ['k2', 'ماشي حسب المطلوب'], ['k3', 'متأخر عن المطلوب']], cost: [['k3', 'تجاوز الموازنة'], ['k4', 'الصرف أسرع من الوقت'], ['k2', 'ضمن الموازنة']]};
function bars(rows, time, kind = 'good') {
  const r = rows.filter(x => x.target > 0).map(x => ({...x, p: x.actual / x.target * 100})).sort((a, b) => b.p - a.p), K3 = KIND[kind];
  const cls = p => p >= 100 && (kind === 'good' || p > 100) ? 0 : p >= time && kind === 'good' || p > time ? 1 : 2;
  const n = [0, 1, 2].map(i => r.filter(x => cls(x.p) === i).length), x = v => Math.max(0, Math.min(CAP, v)) / CAP * 100;
  return {n, total: r.length, html: `<div class="lg2">${K3.map((k, i) => `<span><i class="${k[0]}"></i>${k[1]} (${n[i]})</span>`).join('')}<span><i class="ln"></i>${kind === 'good' ? 'الهدف' : 'الموازنة'} 100%</span><span><i class="ds"></i>المفروض لليوم ${P(time)}</span></div>
  <div class="pc">${r.map(v => `<div class="row" data-t="${esc(`${v.name}\n${kind === 'good' ? 'الفعلي' : 'المصروف'}: ${F(v.actual)}\n${kind === 'good' ? 'الهدف' : 'الموازنة'}: ${F(v.target)}\nالباقي: ${F(v.target - v.actual)}\n${K3[cls(v.p)][1]}`)}"><span class="nm">${esc(v.name)}</span><span class="tk"><b class="${K3[cls(v.p)][0]}" style="width:${x(v.p)}%"></b><u style="right:${x(100)}%"></u><s style="right:${x(time)}%"></s></span><span class="vl">${P(v.p)}<small>${num(v.actual)}</small></span></div>`).join('')}</div>`};
}
const people = (v, k) => v.groups.flatMap(g => g.rows.map(r => ({name: g.rows.length > 1 ? r.name : g.label, ...k(r)})));
const paceLine = b => `<p class="sum"><b class="n">${b.n[0] + b.n[1]}</b> من <span class="n">${b.total}</span> على المطلوب أو أعلى، و<b class="n">${b.n[2]}</b> متأخرين</p>`;

/* دائرة الفئات: أعلى 7 فئات بألوان ثابتة، والباقي «فئات أخرى» */
const HUES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2'], hue = {};
let sel = null, donutData = null;
function donut(v) {
  const all = v.cats.filter(c => c.net > 0).sort((a, b) => b.net - a.net), top = all.slice(0, 7), rest = all.slice(7), total = all.reduce((a, c) => a + c.net, 0);
  const free = HUES.filter(h => !top.some(c => hue[c.name] === h));
  top.forEach(c => { if (!hue[c.name]) hue[c.name] = free.shift() || '#257de0'; });
  Object.keys(hue).forEach(k => { if (!top.some(c => c.name === k)) delete hue[k]; });
  const add = k => rest.reduce((a, c) => a + (c[k] || 0), 0);
  const S = top.map(c => ({...c, color: hue[c.name]}));
  if (rest.length) S.push({name: 'فئات أخرى', color: '#a3adbb', net: add('net'), target: add('target'), profit: rest[0].profit === undefined ? undefined : add('profit'), list: rest});
  donutData = {S, total};
  if (!S.some(c => c.name === sel)) sel = null;
  return '<div class="dn" id="dn"></div>';
}
function paintDonut() {
  if (!donutData || !$('dn')) return;
  const {S, total} = donutData, R0 = 158, r0 = 96, C = 170, pt = (r, a) => `${C + r * Math.sin(a)},${C - r * Math.cos(a)}`;
  let a = 0, arcs = '';
  S.forEach((c, i) => { const w = c.net / total * 2 * Math.PI, b = a + Math.min(w, 2 * Math.PI - .0001), L = w > Math.PI ? 1 : 0;
    arcs += `<path data-i="${i}" class="${sel && sel !== c.name ? 'dim' : ''}" fill="${c.color}" stroke="#fff" stroke-width="2" d="M${pt(R0, a)}A${R0},${R0} 0 ${L} 1 ${pt(R0, b)}L${pt(r0, b)}A${r0},${r0} 0 ${L} 0 ${pt(r0, a)}Z"/>`; a += w; });
  const c = S.find(x => x.name === sel), p = v => P(v / total * 100);
  const info = c ? `<div class="info"><b>${esc(c.name)}</b><span>باع ${num(c.net)}</span>${c.target ? `<span>الهدف السنوي ${num(c.target)}</span><span>التحقيق ${P(pct(c.net, c.target))}</span>` : ''}${c.profit === undefined ? '' : `<span>الربح ${sg(c.profit)} (${P(c.profit / c.net * 100)})</span>`}${c.list ? `<span>${c.list.map(x => `${esc(x.name)} ${num(x.net)}`).join('، ')}</span>` : ''}</div>` : '<div class="info">اكبس على أي لون أو اسم بتطلع تفاصيله هون.</div>';
  $('dn').innerHTML = `<svg viewBox="0 0 340 340" role="img" aria-label="حصة كل فئة من المبيعات">${arcs}<text class="c1" x="170" y="148" text-anchor="middle">${esc(c ? c.name : 'كل الفئات')}</text><text class="c2" x="170" y="181" text-anchor="middle">${F(c ? c.net : total)}</text><text class="c3" x="170" y="205" text-anchor="middle">${c ? (c.net / total * 100).toFixed(1) + '% من المبيعات' : 'من أول السنة'}</text></svg>
  <div><div class="dl2">${S.map((x, i) => `<button data-i="${i}" aria-pressed="${x.name === sel}"><i style="background:${x.color}"></i><span>${esc(x.name)}</span>${num(x.net)}${p(x.net)}</button>`).join('')}</div>${info}</div>`;
}
$('p-cats').addEventListener('click', e => { const t = e.target.closest('[data-i]'); if (!t) return; const n = donutData.S[+t.dataset.i].name; sel = sel === n ? null : n; paintDonut(); });

function cashLine(v) {
  if (v.balance === null) return '';
  const r = v.rows, W = 1200, H = 270, L = 66, B = 28, ys = r.map(x => x.run).concat(0), raw = (Math.max(...ys) - Math.min(...ys)) / 4 || 1, p = 10 ** Math.floor(Math.log10(raw)), st = [1, 2, 2.5, 5, 10].find(q => q * p >= raw) * p;
  const lo = Math.floor(Math.min(...ys) / st) * st, hi = Math.ceil(Math.max(...ys) / st) * st, y = q => 12 + (H - B - 12) * (hi - q) / (hi - lo || 1), sw = (W - L) / r.length, x = i => L + sw * (i + .5);
  let s = ''; for (let q = lo; q <= hi + st / 2; q += st) s += `<line x1="${L}" x2="${W}" y1="${y(q)}" y2="${y(q)}" stroke="${Math.abs(q) < 1 ? '#8a94a3' : '#e7e7e7'}"/><text x="${L - 8}" y="${y(q) + 4}" text-anchor="end">${K(q)}</text>`;
  s += `<polyline fill="none" stroke="#257de0" stroke-width="2.5" points="${r.map((d, i) => `${x(i)},${y(d.run)}`).join(' ')}"/>`;
  r.forEach((d, i) => { if (i % 5 === 0) s += `<text x="${x(i)}" y="${H - 8}" text-anchor="middle">${+d.d.slice(8)}/${+d.d.slice(5, 7)}</text>`; s += `<rect x="${x(i) - sw / 2}" y="0" width="${sw}" height="${H - B}" fill="transparent" data-t="${d.d}\nالرصيد المتوقع: ${F(d.run)}\nداخل: ${F(d.cash + d.in)}\nشيكات مدفوعة: ${F(d.out)}"/>`; });
  const low = r.reduce((m, d) => d.run < m.run ? d : m);
  return `<p class="sum">أقل رصيد متوقع <b>${sg(low.run)}</b> بتاريخ <span class="n">${low.d}</span></p><div class="tw" style="margin-bottom:20px"><svg viewBox="0 0 ${W} ${H}" style="min-width:640px" role="img" aria-label="الرصيد المتوقع باليوم">${s}</svg></div>`;
}


/* ---------- شاشة العرض: شرائح بتتبدل لحالها، والأرقام بتتحدث كل دقيقة ---------- */
const TV_SEC = <?= max(5, (int)$cfg['tv_seconds']) ?>; let tvI = 0, tvV = null, tvTimer = null, tvYear = null;
const TVC = {s: '#4ea1ff', c: '#ff8a4c', good: '#2fd27a', bad: '#ff5d5d', mid: '#ffc247'};
const tvN = v => (Math.round(v) || 0).toLocaleString('en-US'), tvJ = v => `<span class="tv-big">${tvN(v)}<small>JD</small></span>`;
const tvPct = (a, b) => b > 0 ? a / b * 100 : 0;
function tvGauge(p, time, color, label, sub) {
  const r = 82, r2 = 60, C = 2 * Math.PI * r, C2 = 2 * Math.PI * r2, q = Math.max(0, Math.min(100, p)), tq = Math.max(0, Math.min(100, time));
  return `<div class="tv-g"><svg viewBox="0 0 200 200"><circle cx="100" cy="100" r="${r}" fill="none" stroke="#ffffff14" stroke-width="16"/>
  <circle cx="100" cy="100" r="${r}" fill="none" stroke="${color}" stroke-width="16" stroke-linecap="round" stroke-dasharray="${C * q / 100} ${C}" transform="rotate(-90 100 100)"/>
  <circle cx="100" cy="100" r="${r2}" fill="none" stroke="#ffffff10" stroke-width="7"/>
  <circle cx="100" cy="100" r="${r2}" fill="none" stroke="#e6edf7" stroke-opacity=".75" stroke-width="7" stroke-linecap="round" stroke-dasharray="${C2 * tq / 100} ${C2}" transform="rotate(-90 100 100)"/>
  <text x="100" y="104" text-anchor="middle" style="fill:#fff;font-size:30px;font-weight:800">${p.toFixed(1)}%</text><text x="100" y="126" text-anchor="middle" style="fill:#9fb4d4;font-size:11px">من الهدف</text></svg>
  <div class="gl">${label}</div><div class="tv-sub">${sub}</div><div class="tv-leg"><i style="background:${color}"></i>المحقق <span class="n">${p.toFixed(1)}%</span> &nbsp; <i style="background:#e6edf7"></i>الوقت <span class="n">${time.toFixed(1)}%</span></div></div>`;
}
function tvReps(v) {
  const gs = v.groups.filter(g => g.rows.length > 1), src = (gs.length ? gs : v.groups).flatMap(g => g.rows);
  return src.filter(r => r.target > 0).map(r => ({name: r.name, net: r.net, target: r.target, p: tvPct(r.net, r.target), col: r.col, ct: r.ctarget, cp: tvPct(r.col, r.ctarget)}));
}
function tvBars(rows, time, key = 'p', val = 'net', color = TVC.s, max = 10) {
  const medal = ['🥇', '🥈', '🥉'];
  return rows.slice(0, max).map((r, i) => { const p = r[key], c = p >= 100 ? TVC.good : p >= time ? color : TVC.bad;
    return `<div class="tv-row"><span class="tv-rk">${medal[i] || (i + 1)}</span><span class="tv-nm">${esc(r.name)}</span><span class="tv-tr"><b style="width:${Math.min(100, p)}%;background:${c}"></b><s style="right:${Math.min(100, time)}%"></s></span><span class="tv-pc">${p.toFixed(1)}%</span><span class="tv-vl">${tvN(r[val])} JD</span></div>`; }).join('');
}
function tvSlides(v) {
  const t = v.total, s = t.s, time = tvPct(v.workdaysDone, v.workdays), sp = tvPct(t.net, t.target), cp = tvPct(t.col, t.ctarget), out = [];
  const ahead = s.actual - s.due, mon = MON[+v.month.slice(5) - 1];
  out.push({title: `${mon} بلمحة`, story: v.current ? (ahead >= 0 ? `المبيعات <b>سابقة</b> المطلوب لتاريخه بـ <b class="n">${tvN(ahead)} JD</b> 👏` : `باقي <b class="n">${tvN(-ahead)} JD</b> لنلحق المطلوب لتاريخه، والمطلوب باليوم <b class="n">${tvN(s.needNow || 0)} JD</b>`) : `الشهر خلص على <b>${sp.toFixed(1)}%</b> من هدف المبيعات`,
    html: `<div class="tv-card"><div class="tv-gauges">${tvGauge(sp, v.current ? time : 100, TVC.s, 'المبيعات', `${tvN(t.net)} من ${tvN(t.target)} JD`)}${tvGauge(cp, v.current ? time : 100, TVC.c, 'التحصيل', `${tvN(t.col)} من ${tvN(t.ctarget)} JD`)}</div></div>
      <div class="tv-kpis" style="flex:1"><div class="tv-card"><h3>صافي المبيعات</h3>${tvJ(t.net)}</div><div class="tv-card"><h3>${v.lastDay === v.today ? 'مبيعات اليوم' : 'آخر يوم مسجل'}</h3>${tvJ(v.lastDayNet)}<div class="tv-sub">${v.lastDay || ''}</div></div>
      <div class="tv-card"><h3>المتوقع لآخر الشهر</h3>${tvJ(v.current ? s.expect : t.net)}<div class="tv-sub">${v.current ? `<span class="n">${tvPct(s.expect, t.target).toFixed(0)}%</span> من الهدف` : ''}</div></div><div class="tv-card"><h3>أيام الدوام</h3><span class="tv-big">${v.workdaysDone}<small>من ${v.workdays}</small></span><div class="tv-sub">باقي <span class="n">${v.workdays - v.workdaysDone}</span> يوم</div></div></div>`});
  // مسابقة المندوبين: كل مجموعة فيها أكثر من مندوب بعمود لحالها، وكل المندوبين ظاهرين
  const T = v.current ? time : 100, rg = v.groups.filter(g => g.rows.length > 1).map(g => ({label: g.label, rows: g.rows.filter(r => r.target > 0 || r.ctarget > 0)
    .map(r => ({name: r.name, net: r.net, p: tvPct(r.net, r.target), col: r.col, cp: tvPct(r.col, r.ctarget)}))})).filter(g => g.rows.length);
  if (rg.length) {
    const lead = k => rg.map(g => { const r = [...g.rows].sort((a, b) => b[k] - a[k])[0]; return `${esc(g.label)}: <b>${esc(r.name)}</b> <b class="n">${r[k].toFixed(1)}%</b>`; }).join(' &nbsp;·&nbsp; ');
    const col = (k, val, c) => rg.map(g => `<div class="tv-card tv-grp"><h3>${esc(g.label)}</h3>${tvBars([...g.rows].sort((a, b) => b[k] - a[k]), T, k, val, c, 99)}</div>`).join('');
    const won = rg.flatMap(g => g.rows).filter(r => r.p >= 100).length;
    out.push({title: 'مسابقة المندوبين · المبيعات', story: `المتصدرين: ${lead('p')}${won ? ` &nbsp;·&nbsp; <b class="n">${won}</b> حققوا الهدف 🎯` : ''}`, html: col('p', 'net', TVC.s)});
    out.push({title: 'مسابقة المندوبين · التحصيل', story: `المتصدرين: ${lead('cp')}`, html: col('cp', 'col', TVC.c)});
  }
  const gr = v.groups.filter(g => g.total.target > 0).map(g => ({name: g.label, net: g.total.net, p: tvPct(g.total.net, g.total.target), col: g.total.col, cp: tvPct(g.total.col, g.total.ctarget)})).sort((a, b) => b.p - a.p);
  if (gr.length) out.push({title: 'المجموعات', story: `<b>${esc(gr[0].name)}</b> بالمقدمة بـ <b>${gr[0].p.toFixed(1)}%</b> من هدف المبيعات`,
    html: `<div class="tv-card"><h3>المبيعات</h3>${tvBars(gr, v.current ? time : 100)}</div><div class="tv-card"><h3>التحصيل</h3>${tvBars([...gr].sort((a, b) => b.cp - a.cp), v.current ? time : 100, 'cp', 'col', TVC.c)}</div>`});
  if (v.cats.length) { const tot = v.cats.reduce((a, c) => a + c.net, 0), cs = v.cats.filter(c => c.net > 0.5).map(c => ({name: c.name, net: c.net, p: tvPct(c.net, tot)})), mx = cs[0].p || 1;
    out.push({title: 'الفئات وأعلى الأصناف هالشهر', story: `<b>${esc(cs[0].name)}</b> أكثر فئة مبيعاً، <b>${cs[0].p.toFixed(1)}%</b> من مبيعات الشهر`,
      html: `<div class="tv-card tv-grp tv-wide">${cs.map((c, i) => `<div class="tv-row"><span class="tv-rk">${i + 1}</span><span class="tv-nm">${esc(c.name)}</span><span class="tv-tr"><b style="width:${c.p / mx * 100}%;background:${TVC.s}"></b></span><span class="tv-pc">${c.p.toFixed(1)}%</span><span class="tv-vl">${tvN(c.net)} JD</span></div>`).join('')}</div>
        <div class="tv-card tv-grp" style="flex:.75"><h3>أعلى 10 أصناف مبيعاً</h3>${v.items.slice(0, 10).map((it, i) => `<div class="tv-row" style="grid-template-columns:2vw minmax(0,1fr) 8vw"><span class="tv-rk">${i + 1}</span><span class="tv-nm">${esc(it.name)}</span><span class="tv-vl">${tvN(it.net)} JD</span></div>`).join('')}</div>`}); }
  const days = v.days.filter(d => d.net > 0);
  if (days.length > 1) { const best = days.reduce((a, d) => d.net > a.net ? d : a), avg = days.reduce((a, d) => a + d.net, 0) / days.length;
    out.push({title: 'المبيعات يوم بيوم', story: `أحسن يوم هالشهر <b>${best.d.slice(8)}/${+best.d.slice(5, 7)}</b> بـ <b class="n">${tvN(best.net)} JD</b>، والمعدل اليومي <b class="n">${tvN(avg)} JD</b>`, html: `<div class="tv-card tv-trend">${tvDays(v)}</div>`}); }
  if (trend && trend.rows) { const ks = Object.keys(trend.rows).sort(), cur = trend.rows[ks.at(-1)] || {net: 0}, prev = trend.rows[ks.at(-2)] || {net: 0}, best = ks.reduce((a, k) => (trend.rows[k].net || 0) > (trend.rows[a].net || 0) ? k : a, ks[0]);
    out.push({title: 'آخر 12 شهر', story: `أعلى شهر كان <b>${MON[+best.slice(5) - 1]} ${best.slice(0, 4)}</b> بـ <b class="n">${tvN(trend.rows[best].net)} JD</b>${v.current ? '' : `، و${MON[+ks.at(-1).slice(5) - 1]} ${cur.net >= prev.net ? 'أعلى' : 'أقل'} من الشهر اللي قبله بـ <b class="n">${tvN(Math.abs(cur.net - prev.net))} JD</b>`}`, html: `<div class="tv-card tv-trend">${tvTrend(ks)}</div>`}); }
  return out;
}
function tvAxis(W, H, L, B, top) { const st = top / 4; let s = ''; for (let q = 0; q <= 4; q++) { const y = 10 + (H - B - 10) * (1 - q / 4); s += `<line x1="${L}" x2="${W}" y1="${y}" y2="${y}" stroke="#ffffff14"/><text x="${L - 8}" y="${y + 4}" text-anchor="end">${K(st * q)}</text>`; } return s; }
function tvDays(v) {
  const W = 1200, H = 420, L = 60, B = 30, n = new Date(+v.month.slice(0, 4), +v.month.slice(5), 0).getDate(), by = {}; v.days.forEach(d => by[+d.d.slice(8)] = d.net);
  const mx = Math.max(1, ...Object.values(by)) * 1.1, sw = (W - L) / n, y = q => 10 + (H - B - 10) * (1 - q / mx); let s = tvAxis(W, H, L, B, mx);
  for (let i = 1; i <= n; i++) { const c = L + sw * (i - .5), q = by[i] || 0; if (q > 0) s += `<rect x="${c - sw * .32}" y="${y(q)}" width="${sw * .64}" height="${y(0) - y(q)}" rx="4" fill="${TVC.s}"/>`; if (i === 1 || i % 5 === 0) s += `<text x="${c}" y="${H - 8}" text-anchor="middle">${i}</text>`; }
  return `<svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none">${s}</svg>`;
}
function tvTrend(ks) {
  const W = 1200, H = 420, L = 60, B = 30, mx = Math.max(1, ...ks.flatMap(k => [trend.rows[k].net || 0, trend.rows[k].col || 0])) * 1.1, sw = (W - L) / ks.length, y = q => 10 + (H - B - 10) * (1 - q / mx); let s = tvAxis(W, H, L, B, mx);
  ks.forEach((k, i) => { const c = L + sw * (i + .5), a = trend.rows[k].net || 0, b = trend.rows[k].col || 0, bw = sw * .3;
    s += `<rect x="${c - bw - 2}" y="${y(a)}" width="${bw}" height="${y(0) - y(a)}" rx="4" fill="${TVC.s}"/><rect x="${c + 2}" y="${y(b)}" width="${bw}" height="${y(0) - y(b)}" rx="4" fill="${TVC.c}"/><text x="${c}" y="${H - 8}" text-anchor="middle">${+k.slice(5)}/${k.slice(2, 4)}</text>`; });
  return `<svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none">${s}</svg><div class="tv-sub"><span style="color:${TVC.s}">■</span> المبيعات &nbsp; <span style="color:${TVC.c}">■</span> التحصيل</div>`;
}
function tvClock() { const c = document.querySelector('.tv-clock'); if (!c) return; const d = new Date(Date.now() + 3 * 36e5), h = d.getUTCHours(); c.textContent = `${h % 12 || 12}:${String(d.getUTCMinutes()).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`; }
function tvShow() {
  if (!tvV) return; const sl = tvSlides(tvV); if (!sl.length) return; tvI = (tvI % sl.length + sl.length) % sl.length; const x = sl[tvI];
  $('p-tv').innerHTML = `<div class="tv-top"><span class="tv-brand">لوحة الأداء · ${esc(<?= json_encode($cfg['company_name'], JSON_UNESCAPED_UNICODE) ?>)}</span><span class="tv-date">لغاية ${tvV.upto}</span><span class="tv-sp"></span><span class="tv-clock"></span>
    <button class="tv-btn" id="tvfs">ملء الشاشة</button><button class="tv-btn" id="tvx">رجوع</button></div>
    <div class="tv-title">${x.title}</div><div class="tv-story">${x.story}</div><div class="tv-body">${x.html}</div>
    <div class="tv-foot"><div class="tv-dots">${sl.map((_, i) => `<i data-i="${i}" class="${i === tvI ? 'on' : ''}"></i>`).join('')}</div><div class="tv-prog"><i style="animation-duration:${TV_SEC}s"></i></div></div>`;
  tvClock();
  $('tvfs').onclick = () => document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen().catch(() => {});
  $('tvx').onclick = () => { if (document.fullscreenElement) document.exitFullscreen(); pick('home'); };
  document.querySelectorAll('.tv-dots i').forEach(d => d.onclick = () => { tvI = +d.dataset.i; tvRestart(); tvShow(); });
}
function tvRestart() { clearInterval(tvTimer); tvTimer = setInterval(() => { if (tab !== 'tv' || document.hidden) return; tvI++; tvShow(); }, TV_SEC * 1000); }
function drawTv(v) { const first = !tvV; tvV = v; if (first || !tvTimer) tvRestart(); tvShow(); }
setInterval(tvClock, 10000);
const DRAW = {tv: drawTv, home: drawHome, sales: v => follow(v, 's'), collect: v => follow(v, 'c'), cats: drawCats, year: drawYear, exp: drawExp, cash: drawCash};

function follow(v, k) {
  const S = k === 's', w = S ? 'المبيعات' : 'التحصيل';
  const heads = ['المندوب', `هدف ${w} الشهري`, 'المطلوب لتاريخه', 'المطلوب اليومي', `${w} اليومي لتاريخه`, 'المتوقع الشهري', 'نسبة المتوقع', 'الانحراف اليومي', `${w} الفعلي`, ...(S ? [] : ['التحصيل المتجاوز']), 'المتبقي من الهدف', 'المطلوب اليومي للباقي', 'نسبة التحقيق'];
  const b = bars(people(v, r => ({target: r[k].target, actual: r[k].actual})), v.workdaysDone / v.workdays * 100);
  const cells = r => { const x = r[k], p = pct(x.actual, x.target); return [num(x.target), num(x.due), num(x.need), num(x.avg), num(x.expect), P(pct(x.expect, x.target)), sg(-x.gap), `<b>${num(x.actual)}</b>`, ...(S ? [] : [num(r.over)]), x.rest <= 0 ? '<b class="pos">تحقق</b>' : num(x.rest), x.needNow === null || x.needNow <= 0 ? '—' : num(x.needNow), bar(p, S ? '' : 'c') + P(p)]; };
  $('p-' + (S ? 'sales' : 'collect')).innerHTML = `<h2>متابعة أهداف ${w} للمندوبين</h2><p class="sub">${MON[+v.month.slice(5) - 1]} ${v.month.slice(0, 4)}، لغاية <span class="n">${v.upto}</span></p>${days(v.workdays, v.workdaysDone)}${paceLine(b)}${b.html}<h3>التفاصيل <small class="cur" style="display:inline">(JD)</small></h3>${table(heads, grouped(v, cells))}`;
  out(v.outside.net, v.outside.col);
}
const YH = n => [n, 'الهدف السنوي', 'المطلوب لتاريخه', 'الفرق عن المطلوب', 'الهدف اليومي للباقي', 'المتوقع السنوي', 'نسبة المتوقع', 'صافي المبيعات', 'نسبة التحقيق', ...(ADMIN ? ['الربح المستهدف لتاريخه', 'كلفة المبيعات', 'إجمالي الربح', 'نسبة الربح'] : [])];
const ycells = r => { const p = pct(r.net, r.target); return [num(r.target), num(r.due), sg(-r.short), r.needDay > 0 ? num(r.needDay) : '—', num(r.expect), P(pct(r.expect, r.target)), `<b>${num(r.net)}</b>`, bar(p) + P(p), ...(r.cost === undefined ? [] : [num(r.profitDue), num(r.cost), sg(r.profit), r.net > 0 ? `<span class="${r.profit < 0 ? 'neg' : ''}"><span class="n">${(r.profit / r.net * 100).toFixed(2)}%</span></span>` : '—'])]; };
const YN = '';
function drawCats(v) { $('p-cats').innerHTML = `<h2>المبيعات والأهداف حسب الفئة</h2><p class="sub">من أول السنة لغاية <span class="n">${v.asof}</span>، كل الشركة</p>${donut(v)}<h3>تحقيق هدف كل فئة</h3>${days(v.all, v.done)}${bars(v.cats.map(c => ({name: c.name, target: c.target, actual: c.net})), v.done / v.all * 100).html}<h3>التفاصيل <small class="cur" style="display:inline">(JD)</small></h3>${table(YH('الفئة'), v.cats.map(r => tr('', r.name, ycells(r))).join('') + tr('t', 'مجموع الفئات', ycells(v.catTotal)))}${YN}`; paintDonut(); const o = Math.round(v.catOutside); $('outside').hidden = true; $('outside').innerHTML = `مش محسوب فوق (فئات غير معروضة): ${num(v.catOutside)}.`; }
function drawYear(v) { const b = bars(people(v, r => ({target: r.target, actual: r.net})), v.done / v.all * 100); $('p-year').innerHTML = `<h2>متابعة المبيعات السنوية للمندوبين</h2><p class="sub">من أول السنة لغاية <span class="n">${v.asof}</span></p>${days(v.all, v.done)}${paceLine(b)}${b.html}<h3>التفاصيل <small class="cur" style="display:inline">(JD)</small></h3>${table(YH('المندوب'), grouped(v, ycells))}${YN}`; out(v.outside); }
function drawExp(v) {
  const s = k => v.rows.reduce((a, r) => a + r[k], 0), n = +v.asof.slice(8), cells = r => [num(r.month), num(r.ytd), num(r.budget), sg(r.budget - r.ytd), bar(pct(r.ytd, r.budget)) + P(pct(r.ytd, r.budget))];
  let d = ''; for (let i = 1; i <= n; i++) d += tr('', `${i}/${+v.asof.slice(5, 7)}`, [num(v.rows.reduce((a, r) => a + (r.days[i] || 0), 0)), ...v.rows.map(r => r.days[i] ? num(r.days[i]) : '')]);
  $('p-exp').innerHTML = `<h2>المصاريف مقابل الموازنة</h2><p class="sub">لغاية <span class="n">${v.asof}</span>، بالدينار</p>${days(v.all, v.done)}${bars(v.rows.map(r => ({name: r.name, target: r.budget, actual: r.ytd})), v.done / v.all * 100, 'cost').html}<h3>التفاصيل <small class="cur" style="display:inline">(JD)</small></h3>${table(['نوع المصروف', 'هالشهر', 'من أول السنة', 'الموازنة السنوية', 'الباقي من الموازنة', 'المصروف منها'], v.rows.map(r => tr('', r.name, cells(r))).join('') + tr('t', 'المجموع', cells({month: s('month'), ytd: s('ytd'), budget: s('budget')})))}<h3>المصاريف اليومية هالشهر <small class="cur" style="display:inline">(JD)</small></h3>${table(['اليوم', 'المجموع', ...v.rows.map(r => esc(r.name))], d + tr('t', 'المجموع', [num(s('month')), ...v.rows.map(r => num(r.month))]))}`; $('outside').hidden = true;
}
function drawCash(v) {
  const s = k => v.rows.reduce((a, r) => a + r[k], 0), D = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
  const b = v.balance === null ? '<div class="alert">رصيد البنك مش مدخل. حطه من صفحة «الإدارة» عشان يطلع الرصيد المتوقع.</div>' : `<div class="days">${v.bank === null ? '' : `<span>رصيد البنك <b>${num(Math.abs(v.bank))}</b>${v.bank < -0.5 ? ' <span class="neg">مكشوف</span>' : ''}</span>`}<span>رصيد السيولة اللي دخلته <b>${sg(v.balance)}</b> بتاريخ <b class="n">${v.balanceDate}</b></span>${v.carry ? `<span>رصيد السيولة لأول اليوم <b>${sg(v.opening)}</b></span>` : ''}<span>شيكات برسم التحصيل <b>${num(v.inAll)}</b></span><span>نسبة التغطية <b>${P(v.cover)}</b></span></div>`;
  const o = v.old, c = v.carry, first = (o ? tr('g', 'رصيد البنك', ['', '', '', '', sg(v.bank)]) + tr('g', `ما قبل ${o.before.split('-').reverse().join('/')}`, ['<span class="sub">صافي شيكات فات استحقاقها</span>', '', sg(o.diff), '', sg(v.balance)]) : '') + (c ? tr('g', 'مرحّل', [`من <span class="n">${c.from}</span> لمبارح`, num(c.cash), num(c.in), num(c.out), sg(v.opening)]) : '');
  $('p-cash').innerHTML = `<h2>الوضع المالي والسيولة المتوقعة</h2><p class="sub">من اليوم لـ ${v.rows.length} يوم، بالدينار (JD)</p>${b}${cashLine(v)}${table(['اليوم', 'التاريخ', 'مبيعات نقدية متوقعة', 'شيكات برسم التحصيل', 'شيكات مؤجلة الدفع', 'الرصيد المتوقع'], first + v.rows.map(r => tr('', D[new Date(r.d + 'T12:00').getDay()], [`<span class="n">${r.d}</span>`, r.cash ? num(r.cash) : '', r.in ? num(r.in) : '', r.out ? num(r.out) : '', sg(r.run)])).join('') + tr('t', 'المجموع', ['', num(s('cash')), num(s('in')), num(s('out')), sg(v.rows.at(-1).run)]))}`; $('outside').hidden = true;
}
function list(id, rows) { const mx = Math.max(1, ...rows.map(i => i.net)); $(id).innerHTML = rows.map(i => `<div class="it"><span title="${esc(i.name)}">${esc(i.name)}</span>${bar(i.net / mx * 100)}${num(i.net)}</div>`).join('') || 'لا يوجد مبيعات'; }

function drawHome(v) {
  const t = v.total, isToday = v.lastDay === v.today;
  const card = (l, val, body) => `<div class="card kpi"><div class="l">${l}</div><div class="v">${val}</div>${body}</div>`;
  $('kpis').innerHTML =
    card('صافي المبيعات', num(t.net), bar(pct(t.net, t.target)) + `<div class="s">${P(pct(t.net, t.target))} من هدف ${num(t.target)}</div>`) +
    card('التحصيل', num(t.col), bar(pct(t.col, t.ctarget), 'c') + `<div class="s">${P(pct(t.col, t.ctarget))} من هدف ${num(t.ctarget)}، والمتجاوز ${num(t.over)}</div>`) +
    card(isToday ? 'مبيعات اليوم' : 'مبيعات آخر يوم مسجل', num(v.lastDayNet), `<div class="s">${v.lastDay ? `<span class="n">${v.lastDay}</span>` : 'لا يوجد'}${!isToday && v.asof === v.today ? '، ولسا ما في فواتير مسجلة اليوم' : ''}</div>`) +
    (v.current ? card('المتوقع لآخر الشهر', num(t.s.expect), `<div class="s">على نفس الوتيرة، بعد ${v.workdaysDone} من ${v.workdays} يوم دوام</div>`)
      : card('المرتجعات', num(t.ret), `<div class="s">${P(pct(t.ret, t.gross))} من إجمالي الفواتير</div>`));
  drawFlow(); drawTrend(); drawDaily(); list('cats', v.cats); list('items', v.items);
  $('groups').innerHTML = v.groups.filter(g => g.total.target > 0).map(g => { const s = g.total, a = pct(s.net, s.target), b = pct(s.col, s.ctarget);
    return `<div style="margin-bottom:14px"><b>${esc(g.label)}</b><div class="s">المبيعات ${P(a)} · ${num(s.net)} من ${num(s.target)}</div>${bar(a)}<div class="s">التحصيل ${P(b)} · ${num(s.col)} من ${num(s.ctarget)}</div>${bar(b, 'c')}</div>`; }).join('');
  out(v.outside.net, v.outside.col);
}

/* المسار: من اليمين (الإجمالي) للشمال (المجموعات)، والعرض بنسبة القيمة */
function drawFlow() {
  const t = view.total, W = 760, H = 520, top = 34, gap = 12, bw = 14;
  const gs = view.groups.map(g => ({l: g.label, v: g.total.net})).filter(g => g.v > 0).sort((a, b) => b.v - a.v);
  if (t.gross <= 0 || !gs.length) { $('flow').textContent = 'لا يوجد مبيعات بهالشهر'; return; }
  const k = (H - top - 10 - gap * gs.length) / t.gross, h = v => Math.max(2, v * k);
  const x1 = W - bw, x2 = 440, x3 = 190;
  const rib = (xa, ya, xb, yb, hh, c, tip) => { const m = (xa + xb) / 2; return `<path data-t="${esc(tip)}" fill="${c}" fill-opacity=".28" d="M${xa},${ya}C${m},${ya} ${m},${yb} ${xb},${yb}L${xb},${yb + hh}C${m},${yb + hh} ${m},${ya + hh} ${xa},${ya + hh}Z"/>`; };
  const node = (x, y, hh, c) => `<rect x="${x}" y="${y}" width="${bw}" height="${hh}" rx="3" fill="${c}"/>`;
  const B = '#257de0', G = '#a3adbb';
  let s = rib(x1, top, x2 + bw, top, h(t.net), B, `الصافي: ${F(t.net)}`) + node(x1, top, h(t.gross), B) + node(x2, top, h(t.net), B);
  const ry = top + h(t.net) + gap * gs.length;
  s += rib(x1, top + h(t.net), x2 + bw, ry, h(t.ret), G, `المرتجعات: ${F(t.ret)}`) + node(x2, ry, h(t.ret), G);
  s += `<text class="ink" x="${W}" y="20" text-anchor="end">الإجمالي ${F(t.gross)}</text><text class="ink" x="${x2 + bw / 2}" y="20" text-anchor="middle">الصافي ${F(t.net)}</text>`;
  s += `<text x="${x2 - 8}" y="${Math.min(H - 4, ry + h(t.ret) / 2 + 4)}" text-anchor="end">مرتجعات ${f(t.ret)}</text>`;
  let a = top, b = top, ly = 0;
  for (const g of gs) { const hh = h(g.v); s += rib(x2, a, x3 + bw, b, hh, B, `${g.l}: ${F(g.v)}`) + node(x3, b, hh, B);
    ly = Math.max(b + hh / 2 + 4, ly + 16); s += `<text class="ink" x="${x3 - 8}" y="${ly}" text-anchor="end">${esc(g.l)} ${F(g.v)}</text>`; a += hh; b += hh + gap; }
  $('flow').innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="مسار المبيعات من الإجمالي إلى المجموعات">${s}</svg>`;
}
function axis(max, W, H, L, B) { const raw = max / 4 || 1, p = 10 ** Math.floor(Math.log10(raw)), st = [1, 2, 2.5, 5, 10].find(q => q * p >= raw) * p, top = Math.ceil(max / st) * st || 1;
  const y = v => 12 + (H - B - 12) * (1 - v / top); let s = ''; for (let v = 0; v <= top + .1; v += st) s += `<line x1="${L}" x2="${W}" y1="${y(v)}" y2="${y(v)}" stroke="${v ? '#e7e7e7' : '#c2c2c2'}"/><text x="${L - 6}" y="${y(v) + 4}" text-anchor="end">${K(v)}</text>`; return {y, s}; }
function drawTrend() {
  if (!trend || !view || trend.d !== $('asof').value) { $('trend').innerHTML = '<p class="sub">جاري التحميل…</p>'; return; }
  const rows = {...trend.rows}; rows[view.month] = {net: view.total.net, col: view.total.col};
  const ks = Object.keys(rows).sort(), W = 640, H = 260, L = 44, ax = axis(Math.max(...ks.flatMap(k => [rows[k].net || 0, rows[k].col || 0])), W, H, L, 26);
  const sw = (W - L) / ks.length, bw = Math.min(16, sw * .36); let s = ax.s;
  ks.forEach((k, i) => { const r = rows[k], c = L + sw * (i + .5), m = +k.slice(5), b = (x, v, col) => `<rect x="${x}" y="${ax.y(Math.max(0, v))}" width="${bw}" height="${ax.y(0) - ax.y(Math.max(0, v))}" rx="3" fill="${col}"/>`;
    s += b(c - bw - 1, r.net || 0, '#257de0') + b(c + 1, r.col || 0, '#f47230') + `<text x="${c}" y="${H - 8}" text-anchor="middle">${m}/${k.slice(2, 4)}</text><rect x="${c - sw / 2}" y="0" width="${sw}" height="${H}" fill="transparent" data-t="${MON[m - 1]} ${k.slice(0, 4)}\nالمبيعات: ${F(r.net || 0)}\nالتحصيل: ${F(r.col || 0)}"/>`; });
  $('trend').innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="المبيعات والتحصيل بالشهر">${s}</svg>`;
}
function drawDaily() {
  const d = view.days; if (!d.length) { $('daily').textContent = 'لا يوجد مبيعات بهالشهر'; return; }
  const n = new Date(+view.month.slice(0, 4), +view.month.slice(5), 0).getDate(), W = 640, H = 282, L = 44, ax = axis(Math.max(1, ...d.map(r => r.net)), W, H, L, 26);
  const sw = (W - L) / n, bw = Math.min(16, sw - 4), by = Object.fromEntries(d.map(r => [+r.d.slice(8), r.net])); let s = ax.s;
  for (let i = 1; i <= n; i++) { const v = by[i], c = L + sw * (i - .5);
    if (v > 0) s += `<rect x="${c - bw / 2}" y="${ax.y(v)}" width="${bw}" height="${ax.y(0) - ax.y(v)}" rx="3" fill="#257de0"/>`;
    if (v !== undefined) s += `<rect x="${c - sw / 2}" y="0" width="${sw}" height="${H}" fill="transparent" data-t="${view.month}-${String(i).padStart(2, '0')}\nالصافي: ${F(v)}"/>`;
    if (i === 1 || i % 5 === 0) s += `<text x="${c}" y="${H - 8}" text-anchor="middle">${i}</text>`; }
  $('daily').innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="صافي المبيعات اليومي">${s}</svg>`;
}
const tip = e => { const t = e.target.closest && e.target.closest('[data-t]'), p = $('tip'); if (!t) { p.style.display = 'none'; return; }
  p.style.whiteSpace = 'pre-line'; p.textContent = t.dataset.t; p.style.display = 'block'; p.style.left = Math.min(innerWidth - p.offsetWidth - 8, e.clientX + 14) + 'px'; p.style.top = Math.min(innerHeight - p.offsetHeight - 8, e.clientY + 14) + 'px'; };
['pointermove', 'pointerdown'].forEach(n => document.addEventListener(n, tip));
function pick(t) { tab = t; history.replaceState(null, '', '#' + t); document.querySelectorAll('#tabs button').forEach(b => b.setAttribute('aria-selected', b.dataset.tab === t)); status(true, 'جاري التحميل…'); load(); }
addEventListener('hashchange', () => { const h = location.hash.slice(1); if (h !== tab && PART[h] && document.querySelector(`[data-tab="${h}"]`)) pick(h); });
$('tabs').onclick = e => { if (e.target.dataset.tab) pick(e.target.dataset.tab); };
let day = $('asof').max;
$('asof').onchange = () => { status(true, 'جاري التحميل…'); load(); };
function tick() {                     // الشاشة اللي بتضل مفتوحة لبكرا بتنتقل ليوم جديد لحالها
  if (document.hidden) return;
  const n = new Date(Date.now() + 3 * 36e5).toISOString().slice(0, 10);   // توقيت الأردن
  if (n > day && !$('asof').disabled) { if ($('asof').value === day) { $('asof').max = n; $('asof').value = n; } else $('asof').max = n; day = n; }
  load();
}
pick(tab); setInterval(tick, REFRESH); document.addEventListener('visibilitychange', tick);
</script>
<?php endif ?>
</body></html>
