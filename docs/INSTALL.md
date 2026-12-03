# تركيب Gibbon وQuranHifz

يعتمد هذا المسار حزمة [Gibbon v30.0.03](https://github.com/GibbonEdu/core/releases/tag/v30.0.03) عند التزام المصدر `8eeae085791787d1a631250da2b321e727a800ef`. اخترنا حزمة الإصدار المستقر لتثبيت يعتمد على حزمة تتضمن تبعيات Composer. يتحقق سكربت التنزيل من SHA-256 قبل فك الحزمة. تبقى النواة في `core/`، وتحمّل الحاوية الوحدة من `modules/QuranHifz`.

## بيئة Linux محلية

تتطلب Git وBash وcurl وOpenSSL وDocker Engine مع Compose v2. تستخدم الحاويات PHP 8.3 مع Apache وMySQL 8.0. يستمع ويب الاختبار على `127.0.0.1:8090`، وتصل حاوية الويب إلى MySQL على `db:3306` داخل شبكة Compose.

شغّل من جذر المستودع الجديد:

```bash
bash scripts/install-local.sh
umask 077
(
  set -o noclobber
  printf 'ERTHI_DB_PASSWORD=%s\nERTHI_DB_ROOT_PASSWORD=%s\n' \
    "$(openssl rand -hex 24)" "$(openssl rand -hex 24)" > .env
)
docker compose build web
docker compose run --rm --no-deps web sh -ec '
  test ! -s config.php
  touch config.php
  chown www-data:www-data config.php uploads
  chmod 600 config.php
  chmod 750 uploads
'
docker compose up -d
```

1. افتح `http://127.0.0.1:8090/installer/install.php`. اختر اللغة، ثم تابع فحص المتطلبات.
2. أدخل `db` لخادم MySQL و`erthi` لاسم القاعدة والمستخدم، واستعمل قيمة `ERTHI_DB_PASSWORD` من `.env`. اختر **No** لبيانات Gibbon التجريبية.
3. أنشئ حساب مدير، واضبط عنوان النظام على `http://127.0.0.1:8090` ومساره على `/var/www/html`. أكمل بيانات المؤسسة والمنطقة الزمنية. سجّل دخول المدير.
4. في **System Admin → Manage Modules** اختر تثبيت **QuranHifz**. تظهر الوحدة في قائمة **Learn**. أضف مستخدم معلم وطالب إلى Gibbon بحسابات اصطناعية عند الاختبار.
5. افتح **الحلقات والطلاب** لإنشاء حلقة وإسناد المعلم وإلحاق الطالب. استخدم **الجلسات** لإنشاء الجلسة، ثم افتحها لإدخال الحضور والحفظ والمراجعة. افتح **التقارير** للتحقق من نتيجة الطالب.

احتفظ بملف `.env` وملف `core/config.php` خارج التحكم بالإصدارات. استخدم عنوان HTTPS للإتاحة على شبكة الدار.

## تشغيل الدار على Linux عبر HTTPS

استخدم خادم Linux مع Docker Engine وCompose v2.24.4 أو أحدث، وباسم DNS ثابت يصل إليه الهاتف والمتصفح من شبكة الدار. جهّز شهادة لذلك الاسم وسلسلة شهاداتها في `fullchain.pem` والمفتاح الخاص في `privkey.pem`. احتفظ بهما في مجلد خارج المستودع يمكن لخدمة Docker قراءته. يحتاج Android إلى سلسلة ثقة صالحة في نظام الجهاز. في ملفات الاعتماد استخدم [الحزمة الرسمية وإشعارات Gibbon](https://github.com/GibbonEdu/core/tree/v30.0.03)، و[صورة PHP الرسمية](https://hub.docker.com/_/php)، و[صورة MySQL الرسمية](https://hub.docker.com/_/mysql). يصف [دليل التطبيق](../android/README.md) أصل خط Amiri وترخيصه.

أضف إلى `.env` بعد ضبط أسرار MySQL كما سبق، مع استبدال الأمثلة بإعدادات الدار:

```dotenv
COMPOSE_FILE=compose.yaml:compose.https.yaml
ERTHI_TLS_BIND=192.168.1.20
ERTHI_TLS_PORT=443
ERTHI_TLS_DIR=/srv/erthi-tls
```

نفّذ إعداد الملفات وخطوات التركيب كما في المسار المحلي، وافتح المعالج من عنوان HTTPS الصحيح واضبط **Absolute URL** عليه. في تركيب قائم غيّر **Absolute URL** في إعدادات Gibbon قبل التحويل. انشر TCP 443 لشبكة الدار فقط حسب عنوان الربط والجدار الناري؛ يتصل الويب بقاعدة البيانات على `db:3306` في شبكة الحاويات. يتصل التطبيق والمتصفح باسم DNS نفسه. عند استخدام مضيف افتراضي بمعمارية x86-64، تحقق من أن نموذج المعالج يوفّر تعليمات x86-64-v2 التي تتطلبها صورة MySQL 8.0 المختبرة. راجع منافذ الحاويات عبر `docker compose ps`. بعد تجديد الشهادة، أعد تحميل Apache بـ `docker compose exec web apache2ctl graceful`.

على خادم يستخدم Docker مع systemd، فعّل خدمة Docker عند الإقلاع بـ `sudo systemctl enable --now docker`. تستخدم الحاويتان سياسة `unless-stopped`. شغّل `docker compose up -d --wait` للتركيب الأول أو بعد إيقاف الحاويات صراحة، وتحقق بعد إعادة إقلاع الخادم من أن الخدمة نشطة وأن تسجيل الدخول وقراءة جلسة من الويب والتطبيق يعملان.

### اختبار إقلاع Linux

استخدم دليل إعادة إقلاع Debian 12 في [سجل القبول](ACCEPTANCE.md) ما دامت ملفات تشغيل الخدمات والنشر على مضيف الدار تطابق النسخة المؤهلة. إذا تغيّر مسار تشغيل الخدمات على مضيف الدار، نفّذ اختبار الإقلاع عليه قبل اعتماد التجربة.

1. على مضيف المختبر المصرّح بإعادة إقلاعه، سجّل التزام المصدر وإصدارات النظام وDocker وCompose. ثبّت الوحدة وسجّل حضور طالب اصطناعي. دوّن معرّف الجلسة والطالب وسجل الحضور وحالته كما تظهر في الويب وAPI.
2. احفظ معرّف الإقلاع وحالة Docker والحاويتين قبل إعادة الإقلاع.

   ```bash
   git rev-parse HEAD
   cat /proc/sys/kernel/random/boot_id
   systemctl is-enabled docker
   systemctl is-active docker
   docker compose ps
   ```

3. أعد إقلاع مضيف المختبر. نفّذ أوامر التحقق نفسها بعد عودته، قبل تشغيل Docker أو Compose يدويًا. تحقّق من تغير معرّف الإقلاع، وصحة MySQL وعودة الويب وAPI عبر HTTPS، ثم اقرأ سجل الحضور نفسه وطابق معرّفه وحالته في الواجهتين. سجّل حالة كل تحقق.

### بروفة هاتف فعلي على شبكة الدار

1. يجهّز مسؤول الخادم اسم DNS وشهادة HTTPS المطابقة له، ويتيح مسؤول الأجهزة هاتف Android فعليًا منفصلًا على شبكة الدار. من متصفح الهاتف افتح العنوان نفسه وتحقق من تطابق اسم المضيف وسلسلة الشهادة باستخدام مخزن الثقة الافتراضي.
2. استخرج `erthi-debug.apk` من حزمة المرشح في [سجل القبول](ACCEPTANCE.md). طابق التزام البناء مع المرشح، ثم افحص التوقيع وقارن SHA-256 للـAPK المستخرج بالبصمة المسجلة. سجّل SHA الخادم وإصدار Android ونتيجتي DNS وHTTPS.

   ```bash
   sha256sum erthi-debug.apk
   apksigner verify --print-certs erthi-debug.apk
   ```

3. ثبّت الـAPK القياسي، واربط حساب معلم اصطناعي برمز أحادي الاستخدام. افتح حلقة مسندة إليه، وسجّل حضورًا، ثم طابق معرّف السجل وحالته في الويب على الخادم نفسه. عدّل الحالة من الويب وتأكد من ظهورها في التطبيق.
4. اقطع اتصال الهاتف مدة قصيرة أثناء الحفظ، ثم أعد المحاولة بعد عودة الاتصال. طابق الحالة النهائية وتحقق من وجود سجل واحد للجلسة والطالب. كرّر البروفة على Android 15 إذا كان ضمن الأجهزة المستهدفة.
5. بعد إعادة المحاولة اقرأ صفوف الحضور من مجلد المشروع على خادم الدار بحساب مخوّل بتشغيل Docker. استخدم `sudo` عند الحاجة. شغّل الاستعلام للطالب والجلسة الاصطناعيين فقط، واستعمل معرّفيهما العدديين مكان قيم المثال. قارن المعرّف والحالة بالويب والتطبيق وتحقق من أن العدد `1`.

   ```bash
   docker compose exec -T db sh -ec '
     MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE" -N
   ' <<'SQL'
   SET @meeting_id = 0;
   SET @student_id = 0;
   SELECT COUNT(*) AS attendance_count,
          MIN(qhAttendanceID) AS attendance_id,
          MIN(status) AS attendance_status
   FROM qhAttendance
   WHERE meetingID = @meeting_id AND studentPersonID = @student_id;
   SQL
   ```

6. سلّم المالك SHA الخادم وبصمة APK وإصدار Android ونتيجتَي DNS وHTTPS ومعرّف الحضور وحالته قبل تعديل الويب وبعده وعدد الصفوف بعد إعادة المحاولة. استخدم المعرفات الاصطناعية فقط في أدلة القبول واحفظ رموز الربط والجلسات خارجها. تبقى بيانات الاختبار اصطناعية حتى يعتمد المالك بدء تجربة دار واحدة على Linux.

### النسخ والاستعادة

يحفظ السكربت MySQL وملف Gibbon config.php والملفات المرفوعة. يوقف الويب مؤقتًا لضمان اتساق البيانات والملفات، ويعيد تشغيله إذا كان يعمل. نفّذ النسخ في نافذة صيانة، واحفظ الأرشيف مشفرًا خارج الخادم في مخزن مقيّد الوصول، لأنه يتضمن بيانات الدار واعتماد قاعدة البيانات.

```bash
bash scripts/data-archive.sh backup /path/to/private/erthi-backup.tar.gz
```

للاستعادة استخدم نسخة عمل جديدة للإصدار نفسه ومساحة MySQL مستقلة. نزّل Gibbon وشغّل بناء الصورة. اضبط `.env` لنطاق Compose مستقل وعنوان HTTPS مختلف، مع نفس قيمة `ERTHI_DB_PASSWORD` التي يستخدمها ملف Gibbon في النسخة، وأسرار مستقلة لحساب MySQL root. جهز شهادة عنوان الاستعادة. استخدم الأرشيف الموثوق من هذه الدار، ثم نفّذ:

```bash
bash scripts/install-local.sh
docker compose build web
bash scripts/data-archive.sh restore /path/to/private/erthi-backup.tar.gz https://restore.example.org
docker compose up -d --wait
```

تتطلب الاستعادة قاعدة تطبيق فارغة وتعيد ضبط عنوان Gibbon. تنتهي جلسات الويب والتطبيق التي كانت في النسخة، ويعيد المستخدمون تسجيل الدخول. قارِن تقرير طالب وحضور جلسة وملفًا تجريبيًا مرفوعًا بالنظام المصدر. تحقق أيضًا من بقاء قاعدة المصدر مستقلة ومن رفض رمز التطبيق القديم. كرر اختبار الاستعادة قبل اعتماد التشغيل.

## مسار Windows 11 عبر WSL2

يستخدم هذا المسار Ubuntu داخل WSL2 وDocker Engine مع Compose داخل التوزيعة. يتطلب مسؤول Windows صلاحية إعداد WSL2 واختيار شبكة mirrored على Windows 11 22H2 أو أحدث مع WSL حديث. نفّذ `wsl --install -d Ubuntu` و`wsl --update` عند التجهيز. فعّل systemd في `/etc/wsl.conf` داخل Ubuntu. اضبط `networkingMode=mirrored` تحت `[wsl2]` في ملف `.wslconfig` الخاص بمستخدم Windows، ثم أعد تشغيل WSL بـ `wsl --shutdown`. [دليل شبكة WSL](https://learn.microsoft.com/windows/wsl/networking) · [دعم systemd](https://learn.microsoft.com/windows/wsl/systemd)

ثبّت Docker Engine وCompose داخل Ubuntu، واحتفظ بالمستودع وبياناته في نظام ملفات Linux الخاص بالتوزيعة. عيّن عنوان DNS لعنوان جهاز الدار، واضبط `ERTHI_TLS_BIND=0.0.0.0` في WSL، واسمح لـ TCP 443 في جدار Windows وجدار Hyper-V لشبكة الدار. اتبع إعداد HTTPS نفسه. فعّل Docker عبر systemd، وأنشئ مهمة بدء في Windows Task Scheduler لحساب التوزيعة لتشغيل `wsl.exe -d Ubuntu --exec /bin/sleep infinity`. تبقى عملية WSL نشطة لهذه المهمة مع إبقاء النظام موصولًا بالطاقة وتفعيل استئنافه وفق سياسة الدار.

اختبار قبول Windows المطلوب على الجهاز نفسه هو تركيب جديد، والوصول من متصفح وهاتف منفصلين، ثم إعادة إقلاع Windows والتحقق من بدء WSL وDocker والوصول دون تشغيل يدوي. سجّل وقت إقلاع Windows قبل الاختبار وبعده بـ `(Get-CimInstance Win32_OperatingSystem).LastBootUpTime`. أخيرًا أنشئ نسخة احتياطية واستعدها إلى مشروع Compose مستقل وطابق سجل الحضور في الويب وAPI. يسجل [سجل القبول](ACCEPTANCE.md) حالة التأهيل.
