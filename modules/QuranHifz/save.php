<?php
/**
 * Administrative POST dispatcher. No GET mutations, CSRF, authorization, or raw SQL inputs.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__ . '/../../gibbon.php';
require_once __DIR__ . '/moduleFunctions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
$kind = is_string($_POST['kind'] ?? null) ? $_POST['kind'] : '';
$destination = in_array($kind, ['circle','enrollment'], true) ? 'circles.php'
    : (in_array($kind, ['meeting'], true) ? 'meetings.php' : 'meeting.php');
$allowedPage = $destination;
$meetingID = filter_var($_POST['meeting'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$redirectArgs = $destination === 'meeting.php' && $meetingID ? ['id' => $meetingID] : [];
$redirect = static function (string $status) use ($destination, $redirectArgs): void {
    header('Location: ' . qhUrl($destination, array_merge($redirectArgs, ['return' => $status])), true, 303);
    exit;
};
if (!qhActionAllowed($allowedPage) || !qhCheckToken()) {
    http_response_code(403);
    exit('Forbidden');
}
$getInt = static function (string $key): int {
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false || $value === null ? 0 : $value;
};
$getText = static fn(string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$circleID = $getInt('circle');
$studentID = $getInt('student');
try {
    if ($kind === 'circle') {
        $name = $getText('name');
        $teacherID = $getInt('teacher');
        if ($name === '' || mb_strlen($name) > 120 || $teacherID === 0) $redirect('error');
        $check = $connection2->prepare("SELECT COUNT(*) FROM gibbonPerson p JOIN gibbonRole r ON r.gibbonRoleID=p.gibbonRoleIDPrimary WHERE p.gibbonPersonID=:id AND p.status='Full' AND r.category='Staff'");
        $check->execute(['id' => $teacherID]);
        if (!$check->fetchColumn()) $redirect('error');
        $stmt = $connection2->prepare("INSERT INTO qhCircle (name, teacherPersonID) VALUES (:name, :teacher)");
        $stmt->execute(['name' => $name, 'teacher' => $teacherID]);
    } elseif ($kind === 'enrollment') {
        if (!$circleID || !$studentID) $redirect('error');
        $check = $connection2->prepare("SELECT COUNT(*) FROM qhCircle WHERE qhCircleID=:id AND status='Active'");
        $check->execute(['id' => $circleID]);
        if (!$check->fetchColumn()) $redirect('error');
        $check = $connection2->prepare("SELECT COUNT(*) FROM gibbonPerson p JOIN gibbonRole r ON r.gibbonRoleID=p.gibbonRoleIDPrimary WHERE p.gibbonPersonID=:id AND p.status='Full' AND r.category='Student'");
        $check->execute(['id' => $studentID]);
        if (!$check->fetchColumn()) $redirect('error');
        $stmt = $connection2->prepare("INSERT INTO qhEnrollment (circleID,studentPersonID) VALUES (:circle,:student) ON DUPLICATE KEY UPDATE status='Active'");
        $stmt->execute(['circle' => $circleID,'student' => $studentID]);
    } elseif ($kind === 'meeting') {
        qhRecords()->openMeeting($circleID, $getText('date'), $getText('topic'));
    } elseif ($kind === 'attendance' || $kind === 'recitation') {
        $records = qhRecords();
        if ($kind === 'attendance') {
            $records->saveAttendance((int)$meetingID, $studentID, $getText('status'));
        } else {
            $score = filter_var($_POST['score'] ?? null, FILTER_VALIDATE_INT);
            if ($score === false || $score === null) {
                $redirect('error');
            }
            $records->saveRecitation((int)$meetingID, $studentID, [
                'type'=>$getText('type'), 'surah'=>$getText('surah'),
                'fromVerse'=>$getInt('from'), 'toVerse'=>$getInt('to'),
                'score'=>$score, 'remarks'=>$getText('remarks'),
            ]);
        }
    } else {
        http_response_code(400); exit('Unsupported operation');
    }
    $redirect('success');
} catch (QhRecordError $error) {
    if ($error->status === 404) {
        http_response_code(404);
        exit('Not found');
    }
    $redirect('error');
} catch (PDOException $e) {
    error_log('QuranHifz database operation failed: ' . $e->getCode());
    $redirect($e->getCode() === '23000' ? 'duplicate' : 'error');
}
