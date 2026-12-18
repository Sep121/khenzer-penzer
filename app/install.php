<?php
if (PHP_SAPI !== "cli") {
    exit();
}
chdir(dirname(__DIR__));
if (file_exists("private/config.php")) {
    exit("Already installed\n");
}
$root = new PDO(
    "mysql:host=localhost;charset=utf8mb4",
    "root",
    getenv("MYSQL_PWD"),
);
$pw = bin2hex(random_bytes(24));
$base = rtrim(getenv("STORE_URL") ?: "http://localhost/khenzer-penzer", "/");
$email = getenv("ADMIN_EMAIL") ?: "admin@example.test";
$admin = getenv("ADMIN_PASSWORD") ?: bin2hex(random_bytes(12));
if (strlen($admin) < 12) {
    exit("Admin password must contain at least 12 characters");
}
$dir = getenv("STORE_FILES") ?: getcwd() . "/private/files";
if (!is_dir($dir)) {
    mkdir($dir, 0700, true);
}
file_put_contents($dir . "/.htaccess", "Require all denied\n");
$root->exec(
    "CREATE DATABASE khenzer CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
);
$root->exec("CREATE USER 'kp_store'@'localhost' IDENTIFIED BY '$pw'");
$root->exec(
    "GRANT SELECT,INSERT,UPDATE,DELETE ON khenzer.* TO 'kp_store'@'localhost'",
);
$root->exec("USE khenzer");
$root->exec("SET default_storage_engine=InnoDB");
foreach (explode(";", file_get_contents("app/schema.sql")) as $sql) {
    if (trim($sql)) {
        $root->exec($sql);
    }
}
$root
    ->prepare("INSERT INTO users(email,pass,admin,verified) VALUES(?,?,1,1)")
    ->execute([$email, password_hash($admin, PASSWORD_DEFAULT)]);
$config = [
    "url" => $base,
    "files" => realpath($dir),
    "key" => bin2hex(random_bytes(32)),
    "password" => $pw,
    "local" => parse_url($base, PHP_URL_HOST) === "localhost",
];
file_put_contents(
    "private/config.php",
    "<?php return " . var_export($config, true) . ";",
);
if (!getenv("ADMIN_PASSWORD")) {
    file_put_contents(
        "private/initial.php",
        "<?php exit; ?>\n$email\n$admin\n",
    );
}
foreach (
    [
        "title" => "خنزر پنزر",
        "shipping" => "65000",
        "banner" => "p0.jpg",
        "headline" => "صدای تازه، حال تازه",
        "link" => "1",
        "mode" => $config["local"] ? "local" : "off",
        "port" => "587",
        "tls" => "tls",
    ]
    as $k => $v
) {
    $root->prepare("INSERT INTO settings VALUES(?,?)")->execute([$k, $v]);
}
foreach (
    [
        ["هدفون بی‌سیم آفتاب", 1, 1490000, 1190000],
        ["کفش ورزشی قرمز", 2, 2350000, 1950000],
        ["ساعت مینیمال سفید", 2, 980000, 790000],
        ["دوربین عکاسی", 1, 15400000, 0],
        ["کیف روزمره", 2, 850000, 0],
        ["دفتر یادداشت", 3, 175000, 0],
        ["راهنمای بازی‌های کلاسیک", 4, 75000, 49000],
        ["راهنمای چیدمان میز کار", 4, 59000, 0],
    ]
    as $i => [$t, $c, $p, $s]
) {
    $f = $c === 4 ? bin2hex(random_bytes(20)) : null;
    if ($f) {
        file_put_contents("$dir/$f", "$t\nنمونهٔ آزمایشی فروشگاه خنزر پنزر");
    }
    $root
        ->prepare(
            "INSERT INTO products(title,cat,kind,price,sale,stock,weight,details,spec,image,file,filename,days) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)",
        )
        ->execute([
            $t,
            $c,
            $f ? "digital" : "physical",
            $p,
            $s,
            $f ? 0 : 12,
            $f ? 0 : 350,
            "{$t}، محصول نمونه فروشگاه خنزر پنزر",
            $f ? "متن فارسی" : "مدل نمونه",
            "p$i.jpg",
            $f,
            $f ? "sample.txt" : null,
            3,
        ]);
}
echo "Installed $base\n";
