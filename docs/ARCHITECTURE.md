# المعمارية والأمان — v0.1

## اختيار القاعدة

يعتمد المشروع على [Gibbon](https://github.com/GibbonEdu/core) كمنصة إدارة مدرسية قائمة بذاتها. ترخيصه GPL-3.0. لا ننسخ إلى المستودع الحالي ملفات Gibbon؛ تُجلب في `core/` بشكل مستقل عند التشغيل. وحدة `modules/QuranHifz/` تطوير مخصص وفق [دليل بناء الإضافات](https://docs.gibbonedu.org/explanation/development/module-development).

## حدود المسؤولية

| وحدة | الجهة المالكة للبيانات | الوضع الحالي |
| --- | --- | --- |
| الطلاب والأسر والعاملون والسنة الدراسية | Gibbon | اختُبر تركيب النواة واستخدام سجلات المعلم والطالب |
| حلقات التحفيظ | qhCircle | CRUD: إنشاء/عرض فقط |
| انتساب الطلاب للحلقات | qhEnrollment | إضافة/إعادة تفعيل/عرض أعداد فقط |
| الجلسات | qhMeeting | إنشاء/عرض فقط |
| الحضور | qhAttendance | حفظ وتحديث الحالة عبر خدمة مشتركة، وعرضها في الجلسة والتقرير |
| الحفظ والمراجعة | qhRecitation | إضافة وعرض وتقرير متوسط الدرجات |
| الميزانيات والبوابة والرسائل | غير منفذ | مراحل مستقبلية |

## مفاتيح الربط

- `qhCircle.teacherPersonID`, `qhEnrollment.studentPersonID`, `qhRecitation.createdBy` = `gibbonPerson.gibbonPersonID` (من دون قيود FK عبر الجداول الأساسية، للحفاظ على استقلال التطوير).
- `qhMeeting.circleID` و`qhEnrollment.circleID` = `qhCircle.qhCircleID`.
- `qhRecitation.meetingID` و`qhAttendance.meetingID` = `qhMeeting.qhMeetingID`.
- جداول QuranHifz تستخدم InnoDB وutf8mb4 ومفاتيح فريدة حيث يلزم.

## الصلاحيات وحماية السجلات

- يصل المدير إلى إدارة الدار، ويصل المعلم إلى الجلسات والتسجيل والتقارير لحلقاته النشطة. يوثّق [عقد API](API.md) الأدوار الحالية والمؤجلة.
- تستخدم معالجة POST استعلامات مجهزة مع CSRF، تحقق السيرفر من القيم، وتحويل HTTP 303 بعد العملية.
- يحفظ مفتاح فريد صف حضور واحد لكل طالب وجلسة. يخزّن API إيصالًا للعملية عند تكرار الطلب، وتحافظ الإعادة على التعديلات الأحدث.
- صفحة التقارير تحسب الحضور المسجّل فقط؛ الجلسات غير المسجلة لا تُفسر تلقائيًا كغياب.
- لم تُنفذ بعد: مراقبة التدقيق، آليات الحذف، اختبار الاختراق، ضبط تصدير البيانات، حماية مؤسسات متعددة، ملفات مرفوعة.
- **لا تُدخل بيانات الطلاب الحقيقية أو بيانات أولياء الأمور قبل الاختبارات الأمنية ومراجعة النشر والإجراءات القانونية المحلية.**

## بنية الكود

```text
Erthi-Quran-Education/
├── modules/QuranHifz/
│   ├── manifest.php       # Gibbon module and MySQL schema
│   ├── moduleFunctions.php # authorization/CSRF/helpers
│   ├── Records.php         # shared circle and attendance service
│   ├── AppSessions.php     # app pairing and session lifecycle
│   ├── api/v1/index.php    # HTTPS API
│   ├── validation.php      # pure validation
│   ├── index.php           # dashboard
│   ├── circles.php         # circles/enrollment
│   ├── meetings.php        # meeting list/create
│   ├── meeting.php         # attendance/recitation forms
│   ├── save.php            # POST handlers
│   └── report.php          # summaries
├── android/
├── compose.yaml
├── compose.https.yaml
├── scripts/install-local.sh
├── tests/validation_test.php
├── .github/workflows/php-checks.yml
└── docs/
```

## التشغيل والتحقق

يغطي [دليل التركيب](INSTALL.md) الحزمة المثبتة وHTTPS والنسخ والاستعادة ومسار Windows. يوضح [سجل القبول](ACCEPTANCE.md) الاختبارات المنفذة وحدود التأهيل قبل تجربة دار واحدة.

## أمثلة الوظائف التجارية

لا تُستخدم شفرات أو صور أو أصول InfixEdu/Smart School داخل المستودع. المستهدف الاستفادة من متطلبات ERP الشائعة كالإدارة الأكاديمية والمالية والبوابات والرسائل، وإعادة تنفيذها أصلًا حسب الحاجة.
