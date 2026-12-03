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
