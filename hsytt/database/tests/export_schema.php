<?php
require __DIR__ . '/bootstrap.php';
$db = Yii::app()->db;
$schema = array();
$tables = $db->createCommand('SELECT TABLE_NAME,TABLE_COMMENT FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->queryAll();
foreach ($tables as $table) {
    $name = $table['TABLE_NAME'];
    $schema[$name] = array('comment'=>$table['TABLE_COMMENT']);
    $schema[$name]['columns'] = $db->createCommand('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,
        COLUMN_DEFAULT,COLUMN_KEY,EXTRA,COLUMN_COMMENT FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:t ORDER BY ORDINAL_POSITION')->queryAll(true,array(':t'=>$name));
    $schema[$name]['foreign_keys'] = $db->createCommand('SELECT COLUMN_NAME,REFERENCED_TABLE_NAME,
        REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME=:t AND REFERENCED_TABLE_NAME IS NOT NULL')->queryAll(true,array(':t'=>$name));
    $schema[$name]['indexes'] = $db->createCommand('SELECT INDEX_NAME,NON_UNIQUE,
        GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_list FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:t GROUP BY INDEX_NAME,NON_UNIQUE')->queryAll(true,array(':t'=>$name));
}
$dir = ROOT_PATH . '/runtime/hotel-v2-test';
if (!is_dir($dir) && !mkdir($dir, 0755, true)) { exit(1); }
$path = $dir . '/schema.json';
if (file_put_contents($path,json_encode($schema, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)) === false) { exit(1); }
echo count($schema) . " tables exported (structure only).\n";
