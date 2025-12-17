# SKU Requirements for ASYAD Express API

## المشكلة

API يتطلب **SKU صالح من Master SKU List** لكل منتج. إذا كان المنتج لا يحتوي على SKU صالح، سيظهر الخطأ:

```
Owner/Item is not valid 220022/WC_29022
```

---

## الحل

### 1. إضافة SKU للمنتجات

**الطريقة الموصى بها:**

1. اذهب إلى **Products → All Products**
2. افتح المنتج الذي تريد إضافة SKU له
3. في قسم **Product Data → Inventory**
4. أضف **SKU** من ASYAD Master SKU List
5. احفظ المنتج

### 2. التحقق من SKU

- SKU يجب أن يكون موجوداً في **ASYAD Master SKU List**
- SKU يجب أن يكون مرتبطاً بحسابك (Merchant Code: 220022)
- SKU لا يمكن أن يكون auto-generated (مثل `WC_29022`)

---

## رسائل الخطأ

### خطأ SKU غير صالح:
```
Invalid SKU: One or more products have invalid SKU. 
Please ensure all products have valid SKUs from ASYAD Master SKU List.
```

### تحذير SKU مفقود:
```
Warning: Some products are missing SKU. 
Please ensure all products have valid SKUs from ASYAD Master SKU List.
```

---

## كيفية الحصول على Master SKU List

اتصل بـ ASYAD Express للحصول على:
1. Master SKU List
2. Merchant Code الخاص بك
3. تفعيل SKUs على حسابك

---

## نصائح

1. **أضف SKU لكل منتج قبل إنشاء الطلبات**
2. **استخدم SKU من Master List فقط**
3. **لا تعتمد على auto-generated SKUs**
4. **راجع Logs للتحقق من SKUs المستخدمة**

---

## مثال

### ❌ خطأ:
```php
// Product بدون SKU → البلجين ينشئ: WC_29022
// API يرفض: Owner/Item is not valid 220022/WC_29022
```

### ✅ صحيح:
```php
// Product مع SKU صالح: HONEY-001
// API يقبل: Order created successfully
```

---

## التحقق من SKU في Logs

عند تفعيل Debug Mode، يمكنك رؤية SKUs المرسلة في Logs:

```
Debug API Request: POST v2/orders/fulfillment
Context: {
  "items": [
    {"quantity": 2, "sku": "HONEY-001"},
    {"quantity": 1, "sku": "HONEY-002"}
  ]
}
```

---

## استكشاف الأخطاء

### إذا استمر الخطأ بعد إضافة SKU:

1. **تحقق من SKU في Master List:**
   - تأكد أن SKU موجود في القائمة
   - تأكد أن SKU مفعّل على حسابك

2. **تحقق من Merchant Code:**
   - Merchant Code يجب أن يكون صحيحاً
   - SKU يجب أن يكون مرتبطاً بنفس Merchant Code

3. **راجع Logs:**
   - WooCommerce → Status → Logs
   - ابحث عن "order-api-integration"
   - راجع تفاصيل الخطأ

---

## الدعم

إذا استمرت المشكلة:
- راجع ASYAD Express API Documentation
- اتصل بدعم ASYAD Express
- راجع Logs للتفاصيل الكاملة


