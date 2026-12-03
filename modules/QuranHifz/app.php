<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__ . '/moduleFunctions.php';
require_once __DIR__ . '/AppSessions.php';

if (!qhGuard('meeting.php')) {
    return;
}
header('Cache-Control: no-store');
qhNav();
echo '<main class="qh-shell" dir="rtl"><section class="qh-panel"><h1>ربط تطبيق إرثي</h1>';

if (!qhIsHttps()) {
    echo '<p role="alert">افتح نظام الدار عبر HTTPS لربط التطبيق.</p></section></main>';
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!qhCheckToken()) {
        http_response_code(403);
        echo '<p role="alert">انتهت صلاحية النموذج. أعد فتح الصفحة.</p></section></main>';
        return;
    }
    $sessions = new QhAppSessions($connection2);
    $person = (int)$gibbon->session->get('gibbonPersonID');
    if (($_POST['operation'] ?? '') === 'revoke') {
        $sessions->revokeAll($person);
        echo '<p role="status">أُلغيت جلسات التطبيق لهذا الحساب.</p>';
    } else {
        $code = $sessions->pair($person, (int)$gibbon->session->get('gibbonRoleIDCurrent'));
        if ($code === null) {
            http_response_code(403);
            echo '<p role="alert">تعذر ربط التطبيق بهذا الحساب.</p>';
        } else {
            echo '<p>انسخ رمز الربط إلى التطبيق خلال خمس دقائق. يُستخدم الرمز مرة واحدة.</p>'
                . '<output id="qh-pair-code" dir="ltr" style="overflow-wrap:anywhere">' . qhEsc($code) . '</output>';
        }
    }
}
echo '<form method="post" class="qh-form" action="' . qhEsc(qhUrl('app.php')) . '">'
    . '<input type="hidden" name="qh_csrf" value="' . qhEsc(qhToken()) . '">'
    . '<button type="submit" name="operation" value="pair">إنشاء رمز ربط</button>'
    . '<button type="submit" name="operation" value="revoke">إلغاء جميع جلسات التطبيق</button>'
    . '</form></section></main>';
