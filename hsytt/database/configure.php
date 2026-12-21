<?php
// 从发行样例生成本地配置。密钥只生成一次，后续运行绝不覆盖已有配置。
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
$dir = dirname(__DIR__) . '/include';
$path = $dir . '/hotel_config.php';
if (is_file($path)) {
    echo "Local configuration already exists. No changes.\n";
    exit(0);
}
$template = file_get_contents($dir . '/hotel_config.example.php');
$local = str_replace(['REPLACE_LOCAL_CRYPTO_KEY', 'REPLACE_LOCAL_HMAC_KEY'],
    [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))], $template, $replacements);
if ($replacements !== 2) { fwrite(STDERR, "Invalid configuration template.\n"); exit(1); }
umask(0077);
$file = fopen($path, 'xb');
if (!$file) { exit(1); }
$written = fwrite($file, $local);
if (!fclose($file) || $written !== strlen($local)) {
    unlink($path);
    fwrite(STDERR, "Cannot write local configuration.\n");
    exit(1);
}
echo "Created hsytt/include/hotel_config.php. Set your MySQL connection there or via HOTEL_DB_* variables.\n";
