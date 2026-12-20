<?php
// صفحة فحص الاتصال. بتفتح بعد الدخول بباسورد الإدارة. احذفها بعد ما يشتغل الداشبورد
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';
set_timezone($cfg);
start_session();
if (empty($_SESSION['ok'])) { header('Location: ./'); exit; }
if (empty($_SESSION['admin'])) { header('Location: targets.php'); exit; }
session_write_close();
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
set_time_limit(180);
$d = $cfg['db'];
$hide = fn($s) => $d['pass'] === '' ? $s : str_replace($d['pass'], '***', $s);
echo "فحص الاتصال بالداتابيس (check 2)\n\nPHP " . PHP_VERSION . "\n";
foreach (['pdo_dblib', 'pdo_sqlsrv'] as $x) echo "$x: " . (extension_loaded($x) ? 'موجود' : 'مش موجود') . "\n";
echo 'باسورد الداتابيس: ' . ($d['pass'] === '' ? 'فاضي!' : 'معبّى') . "\n" . (pass_problem($d['pass']) ? '!! ' . pass_problem($d['pass']) . "\n" : '') . 'الساعة: ' . date('Y-m-d H:i') . "\n\n";

$t = microtime(true);
$s = @fsockopen($d['host'], (int)$d['port'], $no, $er, 10);
echo '1) البورت: ' . ($s ? 'مفتوح' : "مسكر ($no $er)") . ' ' . round(microtime(true) - $t, 2) . "s\n";
if ($s) {
    // أول رسالة ببروتوكول SQL Server (PRELOGIN)، بدون يوزر ولا باسورد
    stream_set_timeout($s, 10);
    $body = "\x00\x00\x0B\x00\x06\x01\x00\x11\x00\x01\xFF" . "\x0F\x00\x00\x00\x00\x00" . "\x00";
    fwrite($s, "\x12\x01" . pack('n', strlen($body) + 8) . "\x00\x00\x00\x00" . $body);
    $r = (string)fread($s, 4096);
    fclose($s);
    $enc = null; $ver = null;
    for ($p = 8; strlen($r) > $p + 4 && ord($r[$p]) !== 255; $p += 5) {
        $off = unpack('n', substr($r, $p + 1, 2))[1] + 8;
        if (ord($r[$p]) === 0 && strlen($r) >= $off + 4) $ver = ord($r[$off]) . '.' . ord($r[$off + 1]);
        if (ord($r[$p]) === 1 && strlen($r) > $off) $enc = ord($r[$off]);
    }
    echo '2) رد السيرفر: ' . (strlen($r) ? strlen($r) . " بايت، نسخة " . ($ver ?? '?') . '، تشفير ' . ($enc ?? '?') : 'ما رد! يعني في جدار حماية ماسك الاتصال') . "\n";
}
if (extension_loaded('pdo_dblib') && $d['pass'] !== '') {
    echo "3) تجربة الإعدادات:\n";
    foreach (DBLIB_TRIES as $k => $_) {
        try {
            $q = dblib_connect($d, $k)->query('SELECT COUNT(*) FROM Salesman')->fetchColumn();
            file_put_contents(__DIR__ . '/data/driver.php', "<?php exit; ?>\n$k");
            echo "   $k: نجح، وقرأ $q مندوب\n\nتمام! انحفظ الإعداد. ارجع للداشبورد وحدّث الصفحة.\n";
            exit;
        } catch (Throwable $e) {
            echo "   $k: " . $hide($e->getMessage()) . "\n";
            if (stripos($e->getMessage(), 'login') !== false) { echo "\nالسيرفر رفض اليوزر أو الباسورد. تأكد من pass في config.php.\n"; exit; }
        }
    }
    echo "\nولا إعداد نجح. انسخ كل هالصفحة وابعتها.\n";
}
