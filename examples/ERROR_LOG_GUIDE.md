# WordPress Error Log Guide

## كيفية الوصول إلى ملف الأخطاء في WordPress

### الطريقة 1: استخدام ملف Viewer (الأسهل)

1. **انسخ الملف:**
   ```bash
   cp examples/view-error-log.php /path/to/wordpress/
   ```

2. **افتح في المتصفح:**
   ```
   https://yoursite.com/view-error-log.php
   ```

3. **⚠️ مهم:** احذف الملف بعد الاستخدام!

---

### الطريقة 2: تفعيل WordPress Debug Log

1. **افتح `wp-config.php`** في جذر WordPress

2. **أضف هذه الأسطر** قبل `/* That's all, stop editing! */`:

```php
// Enable WordPress Debug Log
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
@ini_set( 'display_errors', 0 );
```

3. **احفظ الملف**

4. **الملف سيُنشأ تلقائياً في:**
   ```
   wp-content/debug.log
   ```

---

### الطريقة 3: الوصول عبر cPanel

1. سجل الدخول إلى **cPanel**
2. اذهب إلى **Error Log** في قسم **Metrics**
3. ستجد ملف الأخطاء هناك

---

### الطريقة 4: الوصول عبر FTP/SFTP

1. اتصل بالخادم عبر **FileZilla** أو أي FTP client
2. اذهب إلى جذر WordPress
3. ابحث عن:
   - `wp-content/debug.log` (WordPress debug log)
   - `error_log` (PHP error log)
   - `php_error.log` (PHP error log)

---

### الطريقة 5: الوصول عبر SSH (Command Line)

```bash
# عرض آخر 50 سطر من error log
tail -n 50 wp-content/debug.log

# متابعة error log في الوقت الفعلي
tail -f wp-content/debug.log

# البحث عن أخطاء OAPI
grep -i "OAPI" wp-content/debug.log

# البحث عن أخطاء محددة
grep -i "error\|fatal\|warning" wp-content/debug.log

# عرض آخر 100 سطر مع ألوان
tail -n 100 wp-content/debug.log | grep --color=always -i "error\|fatal\|oapi"
```

---

### الطريقة 6: استخدام WordPress Plugin

يمكنك استخدام plugins مثل:
- **WP Log Viewer**
- **Error Log Monitor**
- **Query Monitor** (للمطورين)

---

## مواقع ملفات الأخطاء الشائعة

### WordPress Debug Log
```
/wp-content/debug.log
```

### PHP Error Log
```
/error_log
/php_error.log
/var/log/php_errors.log
```

### Server Error Log
```
/var/log/apache2/error.log  (Apache)
/var/log/nginx/error.log     (Nginx)
```

---

## البحث عن أخطاء Order API Integration

### في WordPress Debug Log:
```bash
# البحث عن جميع أخطاء OAPI
grep -i "OAPI" wp-content/debug.log

# البحث عن أخطاء Push Order
grep -i "push.*order\|OAPI.*Push" wp-content/debug.log

# عرض آخر 20 خطأ متعلق بـ OAPI
grep -i "OAPI" wp-content/debug.log | tail -n 20
```

### في المتصفح (view-error-log.php):
1. افتح `view-error-log.php`
2. اضغط على زر **"Show OAPI Only"**
3. أو ابحث عن "OAPI" في صندوق البحث

---

## أمثلة على أخطاء شائعة

### خطأ الاتصال:
```
OAPI Error: HTTP request failed: Failed to connect to API server
```
**الحل:** تحقق من API URL واتصال الإنترنت

### خطأ Authentication:
```
OAPI Error: API Error [401]: Invalid Token
```
**الحل:** سجل دخول جديد في Order API settings

### خطأ Validation:
```
OAPI Error: Invalid input - Consignee Area is required for Oman
```
**الحل:** تأكد من وجود Area في عنوان الشحن

---

## نصائح مهمة

1. **فعّل Debug Mode في البلجين:**
   - Order API → Settings → Enable "Debug Mode"
   - هذا يسجل كل الطلبات والاستجابات

2. **راقب حجم الملف:**
   - ملفات الأخطاء قد تكبر بسرعة
   - احذفها أو افرغها بانتظام

3. **الأمان:**
   - لا تترك `view-error-log.php` في production
   - احذفه بعد الاستخدام

4. **النسخ الاحتياطي:**
   - احفظ نسخة من error log قبل حذفه
   - قد تحتاجها للتحليل لاحقاً

---

## استكشاف الأخطاء السريع

### إذا لم تجد error log:

1. **تحقق من `wp-config.php`:**
   ```php
   define( 'WP_DEBUG', true );
   define( 'WP_DEBUG_LOG', true );
   ```

2. **تحقق من الصلاحيات:**
   ```bash
   chmod 755 wp-content/
   chmod 644 wp-content/debug.log
   ```

3. **تحقق من PHP error_log:**
   ```php
   <?php
   echo ini_get('error_log');
   ?>
   ```

---

## روابط مفيدة

- [WordPress Debug Documentation](https://wordpress.org/support/article/debugging-in-wordpress/)
- [PHP Error Logging](https://www.php.net/manual/en/errorfunc.configuration.php)

