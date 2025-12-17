# حل مشكلة SKU غير صالح

## المشكلة الحالية

```
Error: Owner/Item is not valid 220022/HB-250-001
```

**المعنى:**
- SKU `HB-250-001` غير موجود في ASYAD Master SKU List
- API يرفض أي SKU غير موجود في Master List
- **SKUs المخصصة (Custom SKUs) لن تعمل**

---

## لماذا لا يعمل SKU المخصص؟

ASYAD Express API يتطلب:
- ✅ SKU من **Master SKU List** فقط
- ❌ SKUs مخصصة مثل `HB-250-001` لن تعمل
- ❌ SKUs عشوائية لن تعمل

**السبب:** ASYAD يتحقق من كل SKU ضد Master List قبل قبول الطلب.

---

## الحلول المتاحة

### الحل 1: استخدام HS Code (حل فوري - موصى به)

**الخطوات:**
1. افتح المنتج (Product ID: 29022)
2. في **Product Data → General**
3. أضف:
   - **HS Code**: `0409.00.00`
   - **Customs Description**: `عسل بري طبيعي - Natural wild honey`
   - **Country of Origin**: `Oman`
4. **احذف SKU المخصص** (`HB-250-001`) من Inventory
5. احفظ المنتج

**النتيجة:** البلجين سيستخدم HS Code تلقائياً كـ SKU.

---

### الحل 2: الحصول على SKU صالح من ASYAD (حل دائم)

**الخطوات:**
1. **اتصل بـ ASYAD Express Support:**
   - Email: mohammad.burhan@asyadexpress.com
   - أو اتصل بالدعم الفني

2. **اطلب:**
   - Master SKU List الكامل
   - أو إضافة SKU جديد: `HB-250-001` (أو أي SKU تريده)

3. **بعد الحصول على SKU صالح:**
   - افتح المنتج
   - في **Product Data → Inventory**
   - أضف SKU من Master List
   - احفظ المنتج

---

### الحل 3: استخدام SKU موجود في Master List

**الخطوات:**
1. **اطلب Master SKU List من ASYAD**
2. **اختر SKU موجود** من القائمة
3. **أضفه للمنتج:**
   - Product Data → Inventory → SKU
   - أضف SKU من القائمة
   - احفظ

---

## مقارنة الحلول

| الحل | السرعة | الاستقرار | التوصية |
|------|--------|-----------|---------|
| HS Code | ⚡ فوري | ⚠️ مؤقت | ✅ موصى به الآن |
| SKU من Master List | ⏳ يحتاج وقت | ✅ دائم | ✅ موصى به لاحقاً |
| SKU مخصص | ❌ لا يعمل | ❌ لا يعمل | ❌ لا تستخدم |

---

## خطوات فورية (الآن)

### الخطوة 1: إزالة SKU المخصص
1. Products → All Products → [Product ID: 29022]
2. Product Data → Inventory
3. **احذف SKU**: `HB-250-001`
4. اتركه فارغاً

### الخطوة 2: إضافة HS Code
1. في نفس المنتج
2. Product Data → General
3. أضف:
   - **HS Code**: `0409.00.00`
   - **Customs Description**: `عسل بري طبيعي - Natural wild honey`
   - **Country of Origin**: `Oman`
4. احفظ

### الخطوة 3: جرّب إرسال الطلب
1. اذهب إلى Order #29317
2. اضغط "Push to API"
3. يجب أن يعمل الآن باستخدام HS Code

---

## رسائل الخطأ المحسّنة

الآن البلجين يعرض رسائل أوضح:

### في Order Notes:
```
API Error: Invalid SKU detected. The following SKU(s) are not valid in ASYAD Master SKU List: HB-250-001

IMPORTANT:
• Custom SKUs (like HB-250-001) will NOT work. API only accepts SKUs from ASYAD Master SKU List.
• You must contact ASYAD Express to add these SKUs to your Master SKU List.
• OR use HS Code as temporary SKU (add HS Code in Product Data → General).
• OR use a valid SKU from your existing Master SKU List.
```

### في Logs:
```
Error: Invalid SKU: The SKU "HB-250-001" is not valid in ASYAD Master SKU List. 
Please contact ASYAD Express to add this SKU to your Master List, or use a valid SKU from your existing Master List.
Note: Custom SKUs (like HB-250-001) will not work. You must use SKUs from ASYAD Master SKU List only.
```

---

## نصائح مهمة

1. **لا تستخدم SKUs مخصصة:**
   - `HB-250-001` ❌
   - `HONEY-001` ❌
   - `AZIZ-001` ❌
   - أي SKU غير موجود في Master List ❌

2. **استخدم HS Code كحل مؤقت:**
   - `0409.00.00` ✅ (للعسل)
   - يعمل تلقائياً
   - حل فوري

3. **احصل على Master SKU List:**
   - اتصل بـ ASYAD Express
   - اطلب القائمة الكاملة
   - استخدم SKUs من القائمة فقط

---

## الدعم

إذا استمرت المشكلة:
1. راجع Logs: WooCommerce → Status → Logs → order-api-integration
2. راجع Order Notes في Order #29317
3. اتصل بـ ASYAD Express Support
4. راجع SKU_REQUIREMENTS.md
5. راجع SKU_RECOMMENDATIONS.md

---

## الخلاصة

**المشكلة:** SKU `HB-250-001` غير صالح

**الحل الفوري:**
1. احذف SKU المخصص
2. أضف HS Code: `0409.00.00`
3. جرّب إرسال الطلب

**الحل الدائم:**
1. اتصل بـ ASYAD Express
2. احصل على Master SKU List
3. استخدم SKU صالح من القائمة


