<?php
if (PHP_SAPI !== "cli") {
    exit();
}
require __DIR__ . "/core.php";
if (!$cfg["local"]) {
    exit();
}
foreach (
    q("SELECT * FROM mail WHERE sent IS NULL ORDER BY id DESC LIMIT 10")
    as $m
) {
    echo $m["recipient"] . "\n" . secret($m["body"], true) . "\n";
}
