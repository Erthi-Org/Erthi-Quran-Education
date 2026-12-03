<?php
/** MySQL contract tests for QuranHifz schema without requiring a live Gibbon install. */
require_once __DIR__ . '/../modules/QuranHifz/validation.php';

$host = getenv('MYSQL_HOST') ?: '127.0.0.1';
$dbName = getenv('MYSQL_DATABASE') ?: 'quran_test';
$user = getenv('MYSQL_USER') ?: 'root';
$password = getenv('MYSQL_PASSWORD') ?: '';
$db = new PDO("mysql:host={$host};dbname={$dbName};charset=utf8mb4", $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
require __DIR__ . '/../modules/QuranHifz/manifest.php';
foreach (['qhAppSession','qhAttendanceRequest','qhRecitation','qhAttendance','qhMeeting','qhEnrollment','qhCircle'] as $table) {
    $db->exec('DROP TABLE IF EXISTS ' . $table);
}
foreach ($moduleTables as $query) {
    $db->exec($query);
}
$db->exec("INSERT INTO qhCircle (name,teacherPersonID) VALUES ('حلقة الإتقان', 12)");
$circle = (int)$db->lastInsertId();
$db->prepare("INSERT INTO qhEnrollment (circleID,studentPersonID) VALUES (?,?)")->execute([$circle, 45]);
$db->prepare("INSERT INTO qhMeeting (circleID,meetingDate,topic) VALUES (?,?,?)")->execute([$circle, '2026-10-12', 'سورة البقرة']);
$meeting = (int)$db->lastInsertId();
$attendance = $db->prepare("INSERT INTO qhAttendance (meetingID,studentPersonID,status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status)");
$attendance->execute([$meeting,45,'present']);
$attendance->execute([$meeting,45,'excused']);
$db->prepare("INSERT INTO qhRecitation (meetingID,studentPersonID,recitationType,surahName,verseFrom,verseTo,score,remarks,createdBy) VALUES (?,?,?,?,?,?,?,?,?)")
    ->execute([$meeting,45,'review','البقرة',1,5,92,'مراجعة قوية',12]);
$counts = $db->query("SELECT (SELECT COUNT(*) FROM qhCircle) AS circles,
    (SELECT COUNT(*) FROM qhEnrollment) AS enrollments,
    (SELECT COUNT(*) FROM qhMeeting) AS meetings,
    (SELECT COUNT(*) FROM qhAttendance) AS attendance,
    (SELECT COUNT(*) FROM qhRecitation) AS recitations")->fetch();
foreach ($counts as $key => $value) {
    if ((int)$value !== 1) throw new RuntimeException("Count mismatch: $key");
}
$actual = $db->query("SELECT a.status, r.surahName, r.score, c.name AS circleName
 FROM qhAttendance a JOIN qhMeeting m ON m.qhMeetingID=a.meetingID
 JOIN qhCircle c ON c.qhCircleID=m.circleID
 JOIN qhRecitation r ON r.meetingID=m.qhMeetingID AND r.studentPersonID=a.studentPersonID")->fetch();
if ($actual['status'] !== 'excused' || $actual['surahName'] !== 'البقرة'
    || (int)$actual['score'] !== 92 || $actual['circleName'] !== 'حلقة الإتقان') {
    throw new RuntimeException('Database roundtrip mismatch');
}
$duplicatePrevented = false;
try {
    $db->prepare("INSERT INTO qhMeeting (circleID,meetingDate) VALUES (?,?)")->execute([$circle, '2026-10-12']);
} catch (PDOException $e) {
    $duplicatePrevented = $e->getCode() === '23000';
}
if (!$duplicatePrevented) throw new RuntimeException('Unique meeting constraint missing');
echo "MySQL QuranHifz schema tests passed\n";

require_once __DIR__ . '/../modules/QuranHifz/Records.php';
$db->exec("INSERT INTO qhCircle (name,teacherPersonID) VALUES ('Other synthetic circle', 13)");
$otherCircle = (int)$db->lastInsertId();
$db->prepare("INSERT INTO qhEnrollment (circleID,studentPersonID) VALUES (?,?)")->execute([$otherCircle, 46]);
$db->prepare("INSERT INTO qhMeeting (circleID,meetingDate) VALUES (?,?)")->execute([$otherCircle, '2026-10-12']);
$otherMeeting = (int)$db->lastInsertId();
$db->exec("CREATE TEMPORARY TABLE gibbonPerson (gibbonPersonID INT PRIMARY KEY, preferredName VARCHAR(60), surname VARCHAR(60))");
$db->exec("INSERT INTO gibbonPerson VALUES (45,'Learner Alpha','Synthetic'), (46,'Learner Beta','Synthetic')");
$teacher = new QhRecords($db, 12, QhRecords::TEACHER);
$admin = new QhRecords($db, 1, QhRecords::ADMIN);
if (count($teacher->circles()) !== 1 || $teacher->meeting($otherMeeting) !== null
    || $teacher->roster($otherMeeting) !== [] || count($admin->circles()) !== 2) {
    throw new RuntimeException('Circle scope mismatch');
}
$expect = static function (int $status, callable $operation): void {
    try {
        $operation();
    } catch (QhRecordError $error) {
        if ($error->status === $status) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException("Expected status $status");
};
$expect(404, fn() => $teacher->saveAttendance($otherMeeting, 46, 'present'));
$expect(404, fn() => $teacher->saveAttendance($meeting, 46, 'present'));
$expect(404, fn() => $teacher->openMeeting($otherCircle, '2026-10-13', ''));
$request = bin2hex(random_bytes(16));
$first = $teacher->saveAttendance($meeting, 45, 'present', $request);
$admin->saveAttendance($meeting, 45, 'absent');
$replayed = $teacher->saveAttendance($meeting, 45, 'present', $request);
if ($first !== $replayed || $teacher->roster($meeting)[0]['attendanceStatus'] !== 'absent'
    || (int)$db->query('SELECT COUNT(*) FROM qhAttendance')->fetchColumn() !== 1) {
    throw new RuntimeException('Attendance replay overwrote a newer change or duplicated a record');
}
$expect(409, fn() => $teacher->saveAttendance($meeting, 45, 'excused', $request));
echo "Record scope and attendance idempotency tests passed\n";
