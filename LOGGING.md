# Order API Integration - Logging System

## نظرة عامة

تم إضافة نظام logging متكامل يستخدم **WooCommerce WC_Logger** لإنشاء ملفات log تظهر في:
**WooCommerce → Status → Logs**

---

## كيفية الوصول إلى Logs

### الطريقة 1: من WooCommerce Admin

1. اذهب إلى **WooCommerce → Status**
2. اضغط على تبويب **Logs**
3. ابحث عن **`order-api-integration`** في قائمة Log Files
4. اضغط على الملف لعرضه

### الطريقة 2: من الملف مباشرة

الملفات موجودة في:
```
wp-content/uploads/wc-logs/order-api-integration-[date].log
```

---

## أنواع Logs

### 1. Info Logs (معلومات)
- عمليات ناجحة (Push Order, Track Order, etc.)
- معلومات عامة عن العمليات

### 2. Error Logs (أخطاء)
- فشل الاتصال بالـ API
- أخطاء التحقق من البيانات
- أخطاء Authentication

### 3. Warning Logs (تحذيرات)
- تحذيرات حول البيانات
- مشاكل محتملة

### 4. Debug Logs (للتصحيح)
- تفاصيل الطلبات والاستجابات (عند تفعيل Debug Mode)
- معلومات تقنية مفصلة

---

## أمثلة على Log Entries

### Push Order Success:
```
[2025-12-15T17:32:09+00:00] Order Push: Order #29317 - SUCCESS - External Order ID: F963044068
```

### Push Order Error:
```
[2025-12-15T17:32:09+00:00] Order Push: Order #29317 - ERROR - Failed to push order to API: Invalid input
```

### API Request:
```
[2025-12-15T17:32:09+00:00] API Request: POST /v2/orders/fulfillment
```

### API Response:
```
[2025-12-15T17:32:09+00:00] API Response: /v2/orders/fulfillment SUCCESS (Status: 201)
```

### Cron Job:
```
[2025-12-15T17:32:09+00:00] Cron: Status sync completed. Synced: 5, Errors: 0
```

---

## تفعيل Debug Mode

لتفعيل logging مفصل:

1. اذهب إلى **Order API → Settings**
2. فعّل **Debug Mode**
3. احفظ الإعدادات

**ملاحظة:** Debug Mode يسجل:
- كل API requests (URL, Method, Headers, Body)
- كل API responses (Status Code, Response Body)
- تفاصيل إضافية عن العمليات

---

## استخدام Logger في الكود

### مثال بسيط:
```php
OAPI_Logger::info( 'Order processed successfully' );
OAPI_Logger::error( 'Failed to connect to API' );
OAPI_Logger::warning( 'Missing optional field' );
OAPI_Logger::debug( 'Detailed debug information' );
```

### مثال مع Context:
```php
OAPI_Logger::log_order_operation( 'push', $order_id, 'success', 'Order pushed', array(
    'external_id' => $external_id,
    'api_response' => $response,
) );
```

### مثال API Request/Response:
```php
OAPI_Logger::log_request( '/v2/orders/fulfillment', 'POST', $data );
OAPI_Logger::log_response( '/v2/orders/fulfillment', 201, $response_data );
```

---

## تنظيف Logs

### من WooCommerce Admin:
1. اذهب إلى **WooCommerce → Status → Logs**
2. اختر الملفات المراد حذفها
3. استخدم **Bulk Actions → Delete**

### من الكود:
```php
// حذف logs أقدم من 30 يوم
wc_get_logger()->delete( 'order-api-integration', array(
    'days' => 30,
) );
```

---

## نصائح

1. **راقب حجم الملفات:**
   - Logs قد تكبر بسرعة مع Debug Mode
   - احذف الملفات القديمة بانتظام

2. **استخدم Debug Mode بحذر:**
   - فعّله فقط عند الحاجة
   - قد يحتوي على معلومات حساسة (tokens, etc.)

3. **راجع Logs بانتظام:**
   - تحقق من الأخطاء
   - راقب العمليات الناجحة

---

## استكشاف الأخطاء

### إذا لم تظهر Logs:

1. **تحقق من WooCommerce:**
   - تأكد من تفعيل WooCommerce
   - تحقق من الصلاحيات

2. **تحقق من الصلاحيات:**
   ```bash
   chmod 755 wp-content/uploads/wc-logs/
   ```

3. **تحقق من الإعدادات:**
   - Order API → Settings → Debug Mode

---

## الملفات المرتبطة

- `includes/class-oapi-logger.php` - Logger class
- `includes/class-oapi-client.php` - API client (uses logger)
- `includes/class-oapi-orders.php` - Orders operations (uses logger)
- `includes/class-oapi-hooks.php` - Hooks (uses logger)

---

## الدعم

للمزيد من المعلومات:
- راجع WooCommerce Logger Documentation
- راجع TESTING_GUIDE.md
- راجع ERROR_LOG_GUIDE.md

