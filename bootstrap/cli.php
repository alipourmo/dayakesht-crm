<?php
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require __DIR__ . '/app.php';
