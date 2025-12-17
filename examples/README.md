# ASYAD Express API Integration - Examples & Testing

This directory contains example files to help you test and understand the ASYAD Express API integration with WooCommerce.

## Files

### 1. `create-test-order.php`
Creates a test WooCommerce order that you can use to test the API integration.

**Usage:**
1. Place this file in your WordPress root directory (same level as `wp-config.php`)
2. Access via browser: `https://yoursite.com/create-test-order.php`
3. Or run via WP-CLI: `wp eval-file create-test-order.php`

**What it does:**
- Creates a sample COD (Cash on Delivery) order
- Sets up customer billing and shipping information for Oman
- Adds products to the order
- Sets order status to "Pending"

**Next Steps:**
After creating the order, go to WooCommerce → Orders and:
- Find the created order
- Use "Push to API" button to send it to ASYAD Express
- Or use "Push to API" from Order Actions dropdown

---

### 2. `test-api-endpoints.php`
Tests all ASYAD Express API endpoints according to the API documentation v2.1c.

**Usage:**
1. Place this file in your WordPress root directory
2. Edit the file and update your API credentials:
   ```php
   $api_config = array(
       'base_url' => 'https://apix.stag.asyadexpress.com',
       'username' => 'YOUR_USERNAME', // Replace with your username
       'password' => 'YOUR_PASSWORD', // Replace with your password
   );
   ```
3. Access via browser: `https://yoursite.com/test-api-endpoints.php`

**What it tests:**
1. **Login API** - Authenticates and gets API token
2. **Get Account Info** - Retrieves account information
3. **Push Order** - Creates a new order in ASYAD Express
4. **Track Order** - Gets tracking information for an order
5. **Get POD** - Retrieves Proof of Delivery (manual test)
6. **Cancel Order** - Cancels an order (manual test)

---

## API Endpoints Reference

According to ASYAD Express API Documentation v2.1c:

### 1. Login
- **Method:** POST
- **URL:** `https://apix.stag.asyadexpress.com/login`
- **Headers:** `Content-Type: application/json`
- **Body:**
  ```json
  {
    "username": "USER_NAME",
    "password": "PASSWORD"
  }
  ```
- **Success Response (302):**
  ```json
  {
    "status": 302,
    "message": "Login Succeed, save your token",
    "data": {
      "id": "test_client",
      "token": "cGxLk73dMGNWHcHlXdX0FyPnzzDPAKY4",
      "email": "testclient@test.com",
      "merchant_code": "110011"
    }
  }
  ```

### 2. Get Account Info
- **Method:** GET
- **URL:** `https://apix.stag.asyadexpress.com/me`
- **Headers:** 
  - `Content-Type: application/json`
  - `Authorization: TOKEN` (not Bearer, just the token)

### 3. Push Order (Create Order)
- **Method:** POST
- **URL:** `https://apix.stag.asyadexpress.com/v2/orders/fulfillment`
- **Headers:**
  - `Content-Type: application/json`
  - `Authorization: Bearer TOKEN`
- **Body:** See API documentation section 3.1 for full structure

**Key Fields:**
- `ClientOrderRef` - Your order reference (max 20 chars)
- `PaymentType` - "COD" or "PREPAID"
- `TotalAmount` - COD amount (0 for PREPAID)
- `TotalShipmentValue` - Total value in USD (must be > 0)
- `ShipmentProduct` - "EXPRESS"
- `ShipmentService` - "ALL_DAY"
- `Consignee` - Customer details (Name, Address, Phone, Email, etc.)
- `items` - Array of items with `quantity` and `sku`

**Success Response (201):**
```json
{
  "status": 201,
  "success": true,
  "data": {
    "order_number": "Tedd4333Oddw1er",
    "order_awb_number": "F963044068"
  },
  "message": "Order created"
}
```

### 4. Track Order
- **Method:** GET
- **URL:** `https://apix.stag.asyadexpress.com/v2/orders/{TRACKING_ID}/track`
- **Headers:**
  - `Content-Type: application/json`
  - `Authorization: Bearer TOKEN`

**Success Response (200):**
```json
{
  "status": 200,
  "message": "Fetch order history",
  "data": [
    {
      "status": "Delivered",
      "statusTime": "Jul-28-2020 11:53 AM",
      "remarks": "at 5655",
      "statusCode": "S400"
    },
    ...
  ]
}
```

### 5. Get POD (Proof of Delivery)
- **Method:** GET
- **URL:** `https://apix.stag.asyadexpress.com/v2/orders/{TRACKING_ID}/pod`
- **Headers:**
  - `Content-Type: application/json`
  - `Authorization: Bearer TOKEN`

**Success Response (200):**
```json
{
  "status": 200,
  "message": "Fetch order POD",
  "data": {
    "awb": {
      "pod_sign": "Consignee signature",
      "pod_image": "POD IMAGE",
      "pod_name": "consignee name"
    }
  }
}
```

### 6. Cancel Order
- **Method:** DELETE
- **URL:** `https://apix.stag.asyadexpress.com/v2/orders/{TRACKING_ID}`
- **Headers:**
  - `Content-Type: application/json`
  - `Authorization: Bearer TOKEN`

**Success Response (200):**
```json
{
  "status": 200,
  "success": true,
  "data": {
    "successList": ["1234000000203"],
    "failureList": [],
    "successCount": 1,
    "failCount": 0
  },
  "message": "Order created"
}
```

---

## Order Status Codes

According to API documentation, status codes map to WooCommerce statuses:

| API Status | Status Code | WooCommerce Status |
|------------|-------------|-------------------|
| Order Received | S010 | Processing |
| In Transit | S420, S421 | On Hold |
| Delivered | S400 | Completed |
| Cancelled | S620 | Cancelled |
| Undelivered | S440, S441-S453 | On Hold |
| Return Created | S500 | Failed |

---

## Testing Workflow

1. **Create Test Order:**
   - Run `create-test-order.php` to create a sample order

2. **Test Login:**
   - Run `test-api-endpoints.php` to test authentication

3. **Push Order:**
   - In WooCommerce admin, go to the test order
   - Click "Push to API" button
   - Or use Order Actions → "Push to API"

4. **Track Order:**
   - After pushing, use "Track Order" button
   - Or use Order Actions → "Track Order (API)"

5. **Get POD:**
   - After delivery, use "Get POD" button
   - Or use Order Actions → "Fetch POD (API)"

6. **Cancel Order (if needed):**
   - Use "Cancel in API" button
   - Or use Order Actions → "Cancel Order (API)"

---

## Troubleshooting

### Order not pushing to API
- Check API credentials in Order API → Settings
- Ensure "Enable Integration" is checked
- Check Debug Mode and review error logs
- Verify API Base URL is correct: `https://apix.stag.asyadexpress.com`

### Authentication errors
- Verify username and password are correct
- Check if token has expired (re-login if needed)
- Ensure token is saved in settings

### Validation errors
- Check that all required fields are filled
- Verify phone number format (should start with country code)
- Ensure City is from Master City List
- For Oman: Area is required
- TotalShipmentValue must be > 0 and in USD

---

## Security Notes

⚠️ **Important:** These example files should only be used in development/staging environments. Remove or protect them in production:

1. Add authentication check (already included)
2. Restrict access via `.htaccess` or server config
3. Delete files after testing
4. Never commit credentials to version control

---

## Support

For API documentation issues, refer to:
- ASYAD Express API Documentation v2.1c
- Plugin documentation in main README
- WooCommerce order management documentation

