<?php
// Gibbon module upgrades use SQL delimited by ;end.
$sql = [];
$count = 0;
$sql[$count][0] = '1.0.00';
$sql[$count][1] = '-- Initial install handled by manifest.php';

$sql[++$count][0] = '1.1.00';
$permissionUpgrade = [
    "UPDATE gibbonAction a JOIN gibbonModule m ON m.gibbonModuleID=a.gibbonModuleID
        SET a.URLList='meeting.php,app.php'
        WHERE m.name='QuranHifz' AND a.name='Attendance and Recitation' AND a.URLList='meeting.php'",
    "INSERT INTO gibbonPermission (gibbonRoleID,gibbonActionID)
        SELECT 2,a.gibbonActionID FROM gibbonAction a
        JOIN gibbonModule m ON m.gibbonModuleID=a.gibbonModuleID
        LEFT JOIN gibbonPermission p ON p.gibbonActionID=a.gibbonActionID AND p.gibbonRoleID=2
        WHERE m.name='QuranHifz' AND a.name IN ('Meetings','Attendance and Recitation','Quran Reports')
          AND p.permissionID IS NULL",
];
$tables = array_map(
    static fn(string $statement): string => str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $statement),
    require __DIR__ . '/schema_110.php'
);
$sql[$count][1] = implode(";end\n", array_merge($tables, $permissionUpgrade)) . ';end';
