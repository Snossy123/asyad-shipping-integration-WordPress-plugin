# API Documentation Compliance Fixes

## Issues Found and Fixed

Based on ASYADExpress MW v2.1c Technical API Documentation, the following discrepancies were identified and corrected:

### 1. ✅ Push Order Endpoint - FIXED
**Issue**: Using wrong endpoint `/v2/orders`  
**Correct**: Should be `/v2/orders/fulfillment`  
**Fixed in**: `class-oapi-orders.php` line 69

### 2. ✅ Request Body Structure - FIXED
**Issues Found**:
- Using `CODAmount` instead of `TotalAmount`
- Using `PackageDetails` array instead of `items` array
- Including `Shipper` and `Return` objects (not in API docs)
- Including unnecessary fields: `HandlingTypee`, `ShippingCost`, `OrderType`, `PickupType`, `PickupDate`
- Missing `comments` field
- PaymentType using "Prepaid" instead of "PREPAID"

**Fixed**:
- Changed to `TotalAmount` field
- Changed to `items` array with `quantity` and `sku` fields
- Removed `Shipper` and `Return` objects
- Removed unnecessary fields
- Added `comments` field
- Changed PaymentType to "PREPAID" (uppercase)

**Fixed in**: `class-oapi-orders.php` `prepare_order_data()` method

### 3. ✅ Login Response Parsing - FIXED
**Issue**: Not parsing response structure correctly  
**Correct Structure**: `{ "status": 302, "message": "...", "data": { "id": "...", "token": "...", "email": "...", "merchant_code": "..." } }`  
**Fixed**: Now correctly extracts token from `data.token`  
**Fixed in**: `class-oapi-auth.php` line 96-107

### 4. ✅ POD Response Parsing - FIXED
**Issue**: Not parsing POD response structure correctly  
**Correct Structure**: `{ "status": 200, "message": "...", "data": { "awb": "...", "pod_sign": "...", "pod_image": "...", "pod_name": "..." } }`  
**Fixed**: Now correctly extracts:
- `data.awb` → `_oapi_pod_awb`
- `data.pod_sign` → `_oapi_pod_sign`
- `data.pod_image` → `_oapi_pod_image` or `_oapi_pod_url`
- `data.pod_name` → `_oapi_pod_name`

**Fixed in**: `class-oapi-orders.php` `get_pod()` method

### 5. ✅ Track Order Response Parsing - FIXED
**Issue**: Not parsing track response structure correctly  
**Correct Structure**: `{ "status": 200, "message": "...", "data": [ { "status": "...", "statusTime": "...", "remarks": "...", "statusCode": "..." } ] }`  
**Fixed**: Now correctly extracts status from first item in `data` array  
**Fixed in**: `class-oapi-orders.php` `extract_order_status()` method

### 6. ✅ Payment Type Values - FIXED
**Issue**: Using "Prepaid" (mixed case)  
**Correct**: Should be "PREPAID" (uppercase) per API enum  
**Fixed in**: `class-oapi-orders.php` line 521

### 7. ✅ Items Array Structure - FIXED
**Issue**: Using `PackageDetails` with weight/dimensions  
**Correct**: Should use `items` array with `quantity` and `sku` only  
**Fixed**: Now correctly creates items array:
```php
'items' => [
    { 'quantity': 1, 'sku': 'SKU_CODE' }
]
```

## API Endpoints (Verified)

| Method | Endpoint | Status |
|--------|----------|--------|
| POST | `/login` | ✅ Correct |
| GET | `/me` | ✅ Correct |
| POST | `/v2/orders/fulfillment` | ✅ Fixed |
| GET | `/v2/orders/{id}/track` | ✅ Correct |
| GET | `/v2/orders/{id}/pod` | ✅ Correct |
| DELETE | `/v2/orders/{id}` | ✅ Correct (from Postman) |

## Request/Response Structures

All request and response structures now match the ASYADExpress MW v2.1c API documentation.

## Notes

- The API documentation shows staging URL: `https://apix.stag.asyadexpress.com`
- Production URL from Postman: `https://apix.asyadexpress.com`
- All field names and structures now match the official documentation
- Backward compatibility maintained where possible

