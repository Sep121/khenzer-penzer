<?php
if (PHP_SAPI !== "cli") {
    exit();
}
require __DIR__ . "/core.php";
require "app/orders.php";
foreach (
    q(
        "SELECT authority FROM payments WHERE state='checking' AND mode<>'local' AND created>NOW()-INTERVAL 1 DAY ORDER BY RAND() LIMIT 10",
    )
    as $p
) {
    finishPayment($p["authority"], true);
}
expireOrders();
sendMailQueue();
q("DELETE FROM throttle WHERE until_at<NOW()");
