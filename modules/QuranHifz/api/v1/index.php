<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__ . '/../../AppSessions.php';

function qhResponse(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function qhError(int $status, string $code): never
{
    qhResponse($status, ['error'=>['code'=>$code]]);
}

function qhJson(): array
{
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        qhError(415, 'json_required');
    }
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if ($raw === false || strlen($raw) > 8192) {
        qhError(413, 'body_too_large');
    }
    $data = json_decode($raw, false, 8);
    if (!$data instanceof stdClass) {
        qhError(400, 'invalid_json');
    }
    return (array)$data;
}

function qhQueryId(string $key): int
{
    $value = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>4294967295]]);
    if (!$value) {
        qhError(422, 'invalid_input');
    }
    return $value;
}

if (!qhIsHttps()) {
    qhError(403, 'https_required');
}

$resource = $_GET['resource'] ?? '';
$methods = ['session'=>['POST','DELETE'], 'circles'=>['GET'], 'meetings'=>['GET'], 'roster'=>['GET'], 'attendance'=>['PUT']];
if (!is_string($resource) || !isset($methods[$resource])) {
    qhError(404, 'route_not_found');
}
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, $methods[$resource], true)) {
    header('Allow: ' . implode(', ', $methods[$resource]));
    qhError(405, 'method_not_allowed');
}

$headers = function_exists('getallheaders') ? array_change_key_case(getallheaders()) : [];
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $headers['authorization'] ?? '';

require_once __DIR__ . '/../../../../gibbon.php';
try {
    $sessions = new QhAppSessions($connection2);
    if ($resource === 'session' && $method === 'POST') {
        $data = qhJson();
        $token = is_string($data['code'] ?? null) ? $sessions->exchange($data['code']) : null;
        if ($token === null) {
            qhError(401, 'invalid_or_expired_session');
        }
        qhResponse(201, ['accessToken'=>$token, 'expiresIn'=>QhAppSessions::ACCESS_SECONDS]);
    }
    if (!preg_match('/\ABearer ([a-f0-9]{48})\z/iD', $authorization, $auth)
        || ($records = $sessions->records($auth[1])) === null) {
        header('WWW-Authenticate: Bearer');
        qhError(401, 'invalid_or_expired_session');
    }

    if ($resource === 'session') {
        $sessions->revoke($auth[1]);
        qhResponse(200, ['revoked'=>true]);
    }
    if ($resource === 'circles') {
        $circles = array_map(static fn(array $row): array => [
            'id'=>(int)$row['qhCircleID'], 'name'=>$row['name'],
        ], $records->circles());
        qhResponse(200, ['circles'=>$circles]);
    }
    if ($resource === 'meetings') {
        $circle = qhQueryId('circleId');
        if (!$records->circleExists($circle)) {
            qhError(404, 'record_not_found');
        }
        $meetings = array_map(static fn(array $row): array => [
            'id'=>(int)$row['qhMeetingID'], 'date'=>$row['meetingDate'], 'topic'=>$row['topic'],
        ], $records->meetings($circle));
        qhResponse(200, ['meetings'=>$meetings]);
    }
    if ($resource === 'roster') {
        $meeting = qhQueryId('meetingId');
        if ($records->meeting($meeting) === null) {
            qhError(404, 'record_not_found');
        }
        $students = array_map(static fn(array $row): array => [
            'id'=>(int)$row['id'],
            'name'=>$row['preferredName'] . ' ' . $row['surname'],
            'attendance'=>$row['attendanceID'] === null ? null
                : ['id'=>(int)$row['attendanceID'], 'status'=>$row['attendanceStatus']],
        ], $records->roster($meeting));
        qhResponse(200, ['students'=>$students]);
    }

    $data = qhJson();
    foreach (['meetingId','studentId'] as $key) {
        if (!is_int($data[$key] ?? null) || $data[$key] < 1 || $data[$key] > 4294967295) {
            qhError(422, 'invalid_input');
        }
    }
    if (!is_string($data['status'] ?? null) || !is_string($data['requestId'] ?? null)) {
        qhError(422, 'invalid_input');
    }
    qhResponse(200, ['attendance'=>$records->saveAttendance(
        $data['meetingId'], $data['studentId'], $data['status'], $data['requestId'])]);
} catch (QhRecordError $error) {
    qhError($error->status, $error->getMessage());
} catch (Throwable $error) {
    error_log('QuranHifz API failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
    qhError(503, 'service_unavailable');
}
