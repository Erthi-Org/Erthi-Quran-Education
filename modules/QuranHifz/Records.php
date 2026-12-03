<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__ . '/validation.php';

final class QhRecordError extends RuntimeException
{
    public function __construct(public readonly int $status)
    {
        parent::__construct(match ($status) {
            404 => 'record_not_found',
            409 => 'request_conflict',
            default => 'invalid_input',
        });
    }
}

final class QhRecords
{
    public const ADMIN = 1;
    public const TEACHER = 2;
    public const ATTENDANCE_ACTION = 'Attendance and Recitation';

    public function __construct(private PDO $db, private int $person, int $role)
    {
        if ($person <= 0 || !in_array($role, [self::ADMIN, self::TEACHER], true)) {
            throw new InvalidArgumentException('Invalid QuranHifz actor');
        }
        $this->teacher = $role === self::TEACHER ? $person : null;
    }

    private ?int $teacher;

    public function isAdmin(): bool
    {
        return $this->teacher === null;
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $query = $this->db->prepare($sql);
        $query->execute($params);
        return $query;
    }

    public function circles(): array
    {
        return $this->query("SELECT c.qhCircleID, c.name FROM qhCircle c
            WHERE c.status='Active' AND c.teacherPersonID=COALESCE(:teacher,c.teacherPersonID)
            ORDER BY c.name, c.qhCircleID", ['teacher' => $this->teacher])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function meetings(?int $circle = null): array
    {
        $params = ['teacher' => $this->teacher];
        $circleFilter = '';
        if ($circle !== null) {
            $circleFilter = 'AND c.qhCircleID=:circle';
            $params['circle'] = $circle;
        }
        return $this->query("SELECT m.qhMeetingID, m.meetingDate, m.topic, c.name AS circleName
            FROM qhMeeting m JOIN qhCircle c ON c.qhCircleID=m.circleID
            WHERE c.teacherPersonID=COALESCE(:teacher,c.teacherPersonID)
                AND (c.status='Active' OR :admin=1) $circleFilter
            ORDER BY m.meetingDate DESC, m.qhMeetingID DESC LIMIT 100",
            $params + ['admin' => (int)$this->isAdmin()])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function circleExists(int $circle): bool
    {
        return (bool)$this->query("SELECT c.qhCircleID FROM qhCircle c
            WHERE c.qhCircleID=:circle AND c.status='Active'
                AND c.teacherPersonID=COALESCE(:teacher,c.teacherPersonID)",
            ['circle' => $circle, 'teacher' => $this->teacher])->fetchColumn();
    }

    public function meeting(int $id): ?array
    {
        $meeting = $this->query("SELECT m.*, c.name AS circleName
            FROM qhMeeting m JOIN qhCircle c ON c.qhCircleID=m.circleID
            WHERE m.qhMeetingID=:id AND c.teacherPersonID=COALESCE(:teacher,c.teacherPersonID)
                AND (c.status='Active' OR :admin=1)",
            ['id' => $id, 'teacher' => $this->teacher, 'admin' => (int)$this->isAdmin()])->fetch(PDO::FETCH_ASSOC);
        return $meeting ?: null;
    }

    public function roster(int $meeting): array
    {
        return $this->query("SELECT p.gibbonPersonID AS id, p.preferredName, p.surname,
              a.qhAttendanceID AS attendanceID, a.status AS attendanceStatus
            FROM qhMeeting m JOIN qhCircle c ON c.qhCircleID=m.circleID
            JOIN qhEnrollment e ON e.circleID=c.qhCircleID AND e.status='Active'
            JOIN gibbonPerson p ON p.gibbonPersonID=e.studentPersonID
            LEFT JOIN qhAttendance a ON a.meetingID=m.qhMeetingID AND a.studentPersonID=e.studentPersonID
            WHERE m.qhMeetingID=:meeting AND c.teacherPersonID=COALESCE(:teacher,c.teacherPersonID)
                AND (c.status='Active' OR :admin=1)
            ORDER BY p.surname, p.preferredName, p.gibbonPersonID",
            ['meeting'=>$meeting, 'teacher'=>$this->teacher, 'admin'=>(int)$this->isAdmin()])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function openMeeting(int $circle, string $date, string $topic): void
    {
        if (!qhValidDate($date) || mb_strlen($topic) > 160) {
            throw new QhRecordError(422);
        }
        $result = $this->query("INSERT INTO qhMeeting (circleID,meetingDate,topic)
            SELECT c.qhCircleID,:date,:topic FROM qhCircle c
            WHERE c.qhCircleID=:circle AND c.status='Active'
                AND c.teacherPersonID=COALESCE(:teacher,c.teacherPersonID)",
            ['circle'=>$circle, 'date'=>$date, 'topic'=>$topic, 'teacher'=>$this->teacher]);
        if ($result->rowCount() === 0) {
            throw new QhRecordError(404);
        }
    }

    private function lockEnrollment(int $meeting, int $student): void
    {
        if (!$this->query("SELECT e.qhEnrollmentID FROM qhMeeting m
            JOIN qhCircle c ON c.qhCircleID=m.circleID
            JOIN qhEnrollment e ON e.circleID=c.qhCircleID
            WHERE m.qhMeetingID=:meeting AND e.studentPersonID=:student AND e.status='Active'
                AND c.status='Active' AND c.teacherPersonID=COALESCE(:teacher,c.teacherPersonID) FOR UPDATE",
            ['meeting'=>$meeting, 'student'=>$student, 'teacher'=>$this->teacher])->fetchColumn()) {
            throw new QhRecordError(404);
        }
    }

    public function saveAttendance(int $meeting, int $student, string $status, ?string $requestId = null): array
    {
        if (!qhValidAttendance($status) || ($requestId !== null && !preg_match('/\A[a-f0-9]{32}\z/D', $requestId))) {
            throw new QhRecordError(422);
        }
        $this->db->beginTransaction();
        try {
            $this->lockEnrollment($meeting, $student);
            $receipt = $requestId === null ? null : $this->reserveReceipt($requestId, $meeting, $student, $status);
            if ($receipt !== null) {
                $this->db->commit();
                return $receipt + ['meetingId'=>$meeting, 'studentId'=>$student, 'status'=>$status];
            }

            $this->query("INSERT INTO qhAttendance (meetingID,studentPersonID,status)
                VALUES (:meeting,:student,:status)
                ON DUPLICATE KEY UPDATE status=:replacement",
                ['meeting'=>$meeting, 'student'=>$student, 'status'=>$status, 'replacement'=>$status]);
            $id = (int)$this->query("SELECT qhAttendanceID FROM qhAttendance
                WHERE meetingID=:meeting AND studentPersonID=:student",
                ['meeting'=>$meeting, 'student'=>$student])->fetchColumn();
            if ($requestId !== null) {
                $this->query("UPDATE qhAttendanceRequest SET attendanceID=:id
                    WHERE personID=:person AND requestID=:request",
                    ['id'=>$id, 'person'=>$this->person, 'request'=>$requestId]);
            }
            $this->db->commit();
            return ['id'=>$id, 'meetingId'=>$meeting, 'studentId'=>$student, 'status'=>$status];
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function reserveReceipt(string $request, int $meeting, int $student, string $status): ?array
    {
        $payload = hash('sha256', "$meeting:$student:$status");
        $params = ['person'=>$this->person, 'request'=>$request];
        $this->query("INSERT INTO qhAttendanceRequest (personID, requestID, payloadHash)
            VALUES (:person,:request,:payload) ON DUPLICATE KEY UPDATE requestID=qhAttendanceRequest.requestID",
            $params + ['payload'=>$payload]);
        $receipt = $this->query("SELECT payloadHash, attendanceID FROM qhAttendanceRequest
            WHERE personID=:person AND requestID=:request FOR UPDATE", $params)->fetch(PDO::FETCH_ASSOC);
        if (!hash_equals($receipt['payloadHash'], $payload)) {
            throw new QhRecordError(409);
        }
        return $receipt['attendanceID'] === null ? null : ['id'=>(int)$receipt['attendanceID']];
    }

    public function saveRecitation(int $meeting, int $student, array $data): void
    {
        if (!qhValidRecitationType($data['type']) || $data['surah'] === '' || mb_strlen($data['surah']) > 80
            || !qhValidVerseRange($data['fromVerse'], $data['toVerse']) || !qhValidScore($data['score'])
            || mb_strlen($data['remarks']) > 500) {
            throw new QhRecordError(422);
        }
        $this->db->beginTransaction();
        try {
            $this->lockEnrollment($meeting, $student);
            $this->query("INSERT INTO qhRecitation
                (meetingID,studentPersonID,recitationType,surahName,verseFrom,verseTo,score,remarks,createdBy)
                VALUES (:meeting,:student,:type,:surah,:fromVerse,:toVerse,:score,:remarks,:createdBy)",
                $data + ['meeting'=>$meeting, 'student'=>$student, 'createdBy'=>$this->person]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
