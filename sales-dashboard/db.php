<?php
// الاتصال بالداتابيس: قراءة فقط

// إعدادات pdo_dblib. صفحة check.php بتلاقي اللي بيشتغل مع السيرفر وبتحفظه في data/driver.php
const DBLIB_TRIES = [
    'v74'   => ['7.4', ''],
    'v73'   => ['7.3', ''],
    'v71'   => ['7.1', ''],
    'v74s1' => ['7.4', "encryption = require\n\topenssl ciphers = DEFAULT@SECLEVEL=0"],
    'v74r'  => ['7.4', 'encryption = require'],
];
// مسافة أو رمز مخفي بيلزق مع الباسورد وقت النسخ
function pass_problem(string $p): string {
    return preg_match('/^\s|\s$|[^\x20-\x7E]/', $p) ? 'باسورد الداتابيس في config.php فيه مسافة أو رمز مخفي زيادة. امسحه واكتبه من جديد.' : '';
}
function dblib_saved(): string {
    $f = __DIR__ . '/data/driver.php';
    $k = is_file($f) ? trim(substr((string)file_get_contents($f), strlen("<?php exit; ?>\n"))) : '';
    return isset(DBLIB_TRIES[$k]) ? $k : 'v74';
}
function dblib_connect(array $d, string $key): PDO {
    [$ver, $extra] = DBLIB_TRIES[$key];
    if ($extra !== '') {
        $conf = __DIR__ . '/cache/freetds-' . $key . '.conf';
        if (!is_file($conf)) file_put_contents($conf, "[global]\n\ttds version = $ver\n\t$extra\n\tclient charset = UTF-8\n");
        putenv("FREETDSCONF=$conf");
    }
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 50];
    return new PDO("dblib:version=$ver;charset=UTF-8;host={$d['host']}:{$d['port']};dbname={$d['name']}", $d['user'], $d['pass'], $opt);
}
function db_rows(array $cfg, string $sql, array $params = []): array {
    if (!empty($cfg['demo'])) { require_once __DIR__ . '/demo_data.php'; return demo_rows($cfg, $sql, $params); }
    static $pdo = null;
    if ($pdo === null) {
        $d = $cfg['db'];
        if ($d['pass'] === '') throw new RuntimeException('باسورد الداتابيس فاضي في config.php');
        if (pass_problem($d['pass'])) throw new RuntimeException(pass_problem($d['pass']));
        if (extension_loaded('pdo_dblib')) {
            $pdo = dblib_connect($d, dblib_saved());
            $pdo->exec('SET ANSI_NULLS, ANSI_WARNINGS, ANSI_PADDING, QUOTED_IDENTIFIER, CONCAT_NULL_YIELDS_NULL ON');
        } elseif (extension_loaded('pdo_sqlsrv')) {
            $pdo = new PDO("sqlsrv:Server={$d['host']},{$d['port']};Database={$d['name']};LoginTimeout=10;Encrypt=yes;TrustServerCertificate=yes;ApplicationIntent=ReadOnly", $d['user'], $d['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
            $pdo->setAttribute(PDO::SQLSRV_ATTR_QUERY_TIMEOUT, 50);
        } else {
            throw new RuntimeException('الاستضافة ما فيها pdo_dblib ولا pdo_sqlsrv. فعّل pdo_dblib من Select PHP Version.');
        }
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
        $pdo->exec('SET LOCK_TIMEOUT 8000');
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
