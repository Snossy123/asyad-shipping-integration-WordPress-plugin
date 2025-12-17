# استكشاف أخطاء SKU - دليل حل المشاكل

## المشكلة الحالية

```
Error: Owner/Item is not valid 220022/001
```

**المعنى:**
- SKU `001` غير موجود في ASYAD Master SKU List
- أو SKU غير مفعّل على حسابك (Merchant Code: 220022)

---

## الحلول

### الحل 1: الحصول على Master SKU List (موصى به)

1. **اتصل بـ ASYAD Express:**
   - اطلب Master SKU List
   - تأكد من تفعيل SKUs على حسابك

2. **أضف SKUs الصحيحة للمنتجات:**
   - اذهب إلى Products → All Products
   - افتح كل منتج
   - أضف SKU من Master List
   - احفظ المنتج

### الحل 2: استخدام HS Code كـ SKU

إذا لم يكن لديك Master SKU List:

1. **أضف HS Code للمنتج:**
   - افتح المنتج
   - في Product Data → General
   - أضف HS Code من التعرفة الجمركية
   - البلجين سيستخدمه تلقائياً كـ SKU

2. **مثال:**
   - HS Code: `0409.00.00` (للعسل)
   - البلجين يستخدمه كـ SKU

### الحل 3: التحقق من SKU قبل الإرسال

قبل إرسال الطلب:

1. **تحقق من SKU في كل منتج:**
   - افتح المنتج
   - تحقق من وجود SKU صالح
   - أو أضف HS Code

2. **راجع Order API Integration:**
   - في صفحة الطلب
   - قسم "Order API Integration"
   - تحقق من Product HS Codes

---

## رسائل الخطأ الشائعة

### خطأ 1: SKU غير موجود
```
Owner/Item is not valid 220022/001
```
**الحل:** أضف SKU صالح من Master List

### خطأ 2: SKU غير مفعّل
```
Owner/Item is not valid 220022/HONEY-001
```
**الحل:** اتصل بـ ASYAD لتفعيل SKU على حسابك

### خطأ 3: Merchant Code غير صحيح
```
Owner/Item is not valid 220022/...
```
**الحل:** تحقق من Merchant Code في الإعدادات

---

## خطوات التحقق

### 1. تحقق من SKU في المنتج:
```
Products → All Products → [Product] → Inventory → SKU
```

### 2. تحقق من HS Code:
```
Products → All Products → [Product] → General → HS Code
```

### 3. تحقق من Logs:
```
WooCommerce → Status → Logs → order-api-integration
```

### 4. راجع Order Notes:
```
Orders → [Order] → Order Notes
```

---

## أمثلة على SKUs صالحة

### من Master SKU List:
- `HONEY-001`
- `HONEY-250G`
- `SIDR-500G`

### من HS Codes (كبديل):
- `0409.00.00` (عسل)
- `1701.14.00` (سكر)

**ملاحظة:** HS Codes قد لا تعمل كـ SKU - يجب التحقق من ASYAD

---

## نصائح مهمة

1. **لا تستخدم SKUs عشوائية:**
   - كل SKU يجب أن يكون من Master List
   - SKUs مثل `001`, `002` لن تعمل

2. **اتصل بـ ASYAD Express:**
   - للحصول على Master SKU List
   - لتفعيل SKUs على حسابك
   - للتحقق من Merchant Code

3. **استخدم HS Code كحل مؤقت:**
   - حتى تحصل على Master SKU List
   - لكن تأكد من ASYAD أن HS Codes مقبولة

---

## الدعم

إذا استمرت المشكلة:
1. راجع Logs في WooCommerce → Status → Logs
2. تحقق من Order Notes للتفاصيل
3. اتصل بـ ASYAD Express Support
4. راجع SKU_REQUIREMENTS.md


