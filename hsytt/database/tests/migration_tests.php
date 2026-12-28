<?php
require __DIR__ . '/bootstrap.php';
require dirname(__DIR__) . '/migrate.php';
$pdo = Yii::app()->db->getPdoInstance();
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$before = array();
foreach ($tables as $table) { $before[$table] = $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn(); }
migrateHotelV2($pdo, Yii::app()->params['hotel']['business']['initial_business_date']);
foreach ($tables as $table) {
    if ($pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== $before[$table]) {
        fwrite(STDERR,"FAIL migration changed row count: {$table}\n");
        exit(1);
    }
}
echo "PASS repeated migration preserves rows in all " . count($tables) . " tables.\n";
