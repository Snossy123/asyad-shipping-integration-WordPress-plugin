# توصيات SKU للمنتج: العسل البري (Product ID: 29022)

## بناءً على:
- ASYAD Express API Documentation MW3.1b_2024
- Oman & GCC HS Code File
- متطلبات ASYAD Master SKU List

---

## التوصيات

### الخيار 1: استخدام HS Code (موصى به كحل مؤقت)

**HS Code للعسل:**
```
0409.00.00
```

**التفاصيل:**
- **HS Code**: `0409.00.00` - Natural honey (عسل طبيعي)
- **Customs Description**: `عسل بري طبيعي من النحل البري - Natural wild honey from wild bees`
- **Country of Origin**: `Oman`

**كيفية الإضافة:**
1. افتح المنتج (Product ID: 29022)
2. في **Product Data → General**
3. أضف:
   - **HS Code**: `0409.00.00`
   - **Customs Description**: `عسل بري طبيعي من النحل البري - Natural wild honey from wild bees`
   - **Country of Origin**: `Oman`
4. احفظ المنتج

**ملاحظة:** HS Code سيستخدم تلقائياً كـ SKU إذا لم يكن هناك SKU من Master List.

---

### الخيار 2: SKU من ASYAD Master List (موصى به للحل النهائي)

**تنسيقات SKU مقترحة:**

#### التنسيق 1: حسب النوع والوزن
```
HONEY-WILD-250G
HONEY-WILD-500G
HONEY-WILD-1KG
```

#### التنسيق 2: حسب العلامة التجارية
```
AZIZ-HONEY-WILD-001
AZIZ-HONEY-WILD-002
```

#### التنسيق 3: حسب HS Code + رقم
```
04090000-001
04090000-002
```

**خطوات الحصول على SKU صالح:**
1. اتصل بـ ASYAD Express Support
2. اطلب Master SKU List
3. أو اطلب إضافة SKU جديد للمنتج
4. استخدم SKU المحدد من ASYAD

---

### الخيار 3: استخدام ItemRef في ShipmentPerformaInvoice

بناءً على API Documentation MW3.1b_2024، يمكن استخدام `ItemRef` في `ShipmentPerformaInvoice`:

```json
"ShipmentPerformaInvoice": [
  {
    "HSCode": "0409.00.00",
    "ProductDescription": "عسل بري طبيعي - Natural wild honey",
    "ItemQuantity": 1,
    "ProductDeclaredValue": 40.00,
    "itemRef": "HONEY-WILD-250G",
    "ShipmentTypeCode": "Parcel",
    "PackageTypeCode": "BOX",
    "CountryOfOrigin": "Oman",
    "NetWeight": 0.25
  }
]
```

**ملاحظة:** `itemRef` اختياري (O) ويمكن استخدامه كـ SKU بديل.

---

## التوصية النهائية

### للحل الفوري:
1. **أضف HS Code**: `0409.00.00`
2. **أضف Customs Description**: `عسل بري طبيعي من النحل البري - Natural wild honey from wild bees`
3. **أضف Country of Origin**: `Oman`
4. البلجين سيستخدم HS Code تلقائياً كـ SKU

### للحل الدائم:
1. **اتصل بـ ASYAD Express:**
   - اطلب Master SKU List
   - أو اطلب إضافة SKU جديد: `HONEY-WILD-250G` أو `AZIZ-HONEY-001`
2. **أضف SKU الصالح** في Product → Inventory → SKU
3. **احتفظ بـ HS Code** للتصريحات الجمركية

---

## معلومات إضافية

### HS Code للعسل (من التعرفة الجمركية):
- **0409.00.00**: Natural honey (عسل طبيعي)
- ينطبق على جميع أنواع العسل الطبيعي

### ShipmentPerformaInvoice Fields (من API MW3.1b_2024):
- **HSCode**: مطلوب (M) - `0409.00.00`
- **ProductDescription**: اختياري (O) - وصف المنتج
- **ItemQuantity**: مطلوب (M) - الكمية
- **ProductDeclaredValue**: مطلوب (M) - القيمة المعلنة
- **itemRef**: اختياري (O) - يمكن استخدامه كـ SKU
- **ShipmentTypeCode**: مطلوب (M) - `Parcel` أو `Document`
- **PackageTypeCode**: مطلوب (M) - `POUCH`, `BOX`, `BAG`, `SUITCASE`, `PALLET`
- **CountryOfOrigin**: اختياري (O) - `Oman`
- **NetWeight**: اختياري (O) - الوزن الصافي بالكيلو

---

## خطوات التنفيذ

### الخطوة 1: إضافة HS Code
1. Products → All Products → [Product ID: 29022]
2. Product Data → General
3. أضف HS Code: `0409.00.00`
4. احفظ

### الخطوة 2: الحصول على SKU صالح
1. اتصل بـ ASYAD Express
2. اطلب Master SKU List
3. أو اطلب إضافة SKU جديد

### الخطوة 3: إضافة SKU
1. Products → All Products → [Product ID: 29022]
2. Product Data → Inventory
3. أضف SKU من Master List
4. احفظ

---

## ملاحظات مهمة

1. **HS Code كحل مؤقت:**
   - يمكن استخدام HS Code كـ SKU مؤقتاً
   - لكن SKU من Master List أفضل وأكثر استقراراً

2. **ShipmentPerformaInvoice:**
   - مطلوب للشحنات الدولية (من عمان إلى خارج عمان)
   - اختياري للشحنات المحلية (داخل عمان)

3. **ItemRef:**
   - يمكن استخدامه كـ SKU بديل
   - لكن API قد يتطلب SKU من Master List في بعض الحالات

---

## الدعم

للمزيد من المعلومات:
- راجع ASYAD Express API Documentation MW3.1b_2024
- راجع SKU_REQUIREMENTS.md
- راجع HS_CODE_GUIDE.md
- اتصل بـ ASYAD Express Support


