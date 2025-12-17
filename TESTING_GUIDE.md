# Order API Integration - Testing Guide

## Prerequisites

1. **WordPress Installation** (5.8+)
2. **WooCommerce** (5.0+) installed and activated
3. **API Credentials** from ASYADExpress:
   - API Base URL (staging: `https://apix.stag.asyadexpress.com` or production: `https://apix.asyadexpress.com`)
   - Username/Password for login
   - Or API Token (if you have it directly)

## Installation & Setup

### 1. Install the Plugin

```bash
# Copy the plugin folder to WordPress plugins directory
cp -r order-api-integration /wp-content/plugins/
```

Or upload via WordPress admin:
1. Go to **Plugins → Add New**
2. Click **Upload Plugin**
3. Select the `order-api-integration.zip` file
4. Click **Install Now** then **Activate**

### 2. Verify Installation

- Check for any error messages in WordPress admin
- Verify WooCommerce is active (plugin requires it)
- Check that "Order API" menu appears in WordPress admin sidebar

## Configuration Testing

### Test 1: Access Settings Page

1. Navigate to **Order API** in WordPress admin menu
2. Verify settings page loads without errors
3. Check that all form fields are visible:
   - Enable Integration checkbox
   - API Base URL field
   - API Token field
   - Auto Sync Orders checkbox
   - Debug Mode checkbox
   - Login form (Username/Password)

### Test 2: Save Settings

1. Enter API Base URL: `https://apix.stag.asyadexpress.com`
2. Click **Save Settings**
3. Verify success notice appears
4. Refresh page and verify settings are saved

### Test 3: Login via API

1. Enter your API username and password
2. Click **Login** button
3. **Expected**: Success notice "Login successful! API token has been saved"
4. Verify API Token field is now populated
5. Check **Account Information** section appears (if authenticated)

**Troubleshooting**:
- If login fails, check error message
- Verify credentials are correct
- Check API Base URL is correct
- Enable Debug Mode to see detailed logs

## API Integration Testing

### Test 4: Test API Connection

1. Enable **Debug Mode** in settings
2. Save settings
3. Check PHP error log for API requests
4. Look for entries starting with `OAPI Request:` and `OAPI Response:`

**Where to find logs**:
- WordPress debug log: `wp-content/debug.log` (if `WP_DEBUG_LOG` is enabled)
- Server error log: Check your hosting control panel
- PHP error log: Usually in hosting control panel

### Test 5: Manual Order Push

1. Create a test WooCommerce order:
   - Go to **WooCommerce → Orders → Add New**
   - Add a product
   - Set customer details (shipping address required)
   - Set payment method (COD or other)
   - Save order

2. Open the order edit page
3. Look for **Order API Integration** meta box on the right
4. Click **Push to API** button
5. **Expected**: 
   - Success message
   - Order note added: "Order successfully pushed to external API"
   - External Order ID displayed in meta box

**Verify in API**:
- Check API response in debug logs
- Verify order appears in ASYADExpress system
- Note the external order ID returned

### Test 6: Automatic Order Push on Checkout

1. Enable **Auto Sync Orders** in settings
2. Go to your WooCommerce store frontend
3. Add product to cart
4. Complete checkout process
5. **Expected**:
   - Order is automatically pushed to API
   - Order note added: "Order successfully pushed to external API"
   - External Order ID stored in order meta

**Verify**:
- Check order in WooCommerce admin
- Look for `_oapi_synced` meta = `1`
- Look for `_oapi_external_order_id` or `_remote_order_id` meta

## Order Operations Testing

### Test 7: Track Order

1. Ensure order has been pushed to API (has external order ID)
2. Go to order edit page
3. Click **Track Order** button in meta box
   OR
   Use **Order Actions** dropdown → **Track Order (API)**
4. **Expected**:
   - Success message
   - Tracking data stored in order meta
   - Tracking status/number displayed in meta box

**Verify**:
- Check order meta: `_oapi_tracking_data`
- Check order meta: `_oapi_tracking_status`
- Check order meta: `_oapi_tracking_number`

### Test 8: Get POD (Proof of Delivery)

1. Ensure order has been delivered (or has POD available)
2. Go to order edit page
3. Click **Get POD** button
   OR
   Use **Order Actions** dropdown → **Fetch POD (API)**
4. **Expected**:
   - POD data retrieved
   - POD information stored in order meta

**Verify**:
- Check order meta: `_oapi_pod_data`
- Check order meta: `_oapi_pod_awb`
- Check order meta: `_oapi_pod_sign`
- Check order meta: `_oapi_pod_image` or `_oapi_pod_url`
- Check order meta: `_oapi_pod_name`

### Test 9: Cancel Order

1. Ensure order has been pushed to API
2. Go to order edit page
3. Click **Cancel in API** button
   OR
   Use **Order Actions** dropdown → **Cancel Order (API)**
4. **Expected**:
   - Confirmation dialog
   - Order cancelled in API
   - Order note added

**Note**: This will cancel the order in ASYADExpress system, not in WooCommerce.

## Status Synchronization Testing

### Test 10: Manual Status Sync

1. Create and push an order to API
2. Wait for order status to change in ASYADExpress system
3. Manually trigger status sync:
   - Go to order edit page
   - Click **Track Order** (this also syncs status)
4. **Expected**:
   - Order status updated in WooCommerce based on API status
   - Status mapping:
     - `CREATED` → `processing`
     - `IN_TRANSIT` → `on-hold`
     - `DELIVERED` → `completed`
     - `CANCELLED` → `cancelled`

### Test 11: Automatic Status Sync (Cron)

1. Ensure plugin is enabled and auto-sync is on
2. Create multiple orders and push them to API
3. Wait 10+ minutes for cron job to run
4. **Expected**:
   - Statuses automatically synced
   - Order notes added: "Status synced from API: ..."

**Verify Cron is Running**:
```php
// Add to wp-config.php temporarily
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

Check logs for: `OAPI Cron: Starting status sync for all orders`

**Manual Cron Trigger** (for testing):
```php
// Run in WordPress admin or via WP-CLI
do_action('oapi_sync_order_statuses');
```

Or use WP-CLI:
```bash
wp cron event run oapi_sync_order_statuses
```

## Error Handling Testing

### Test 12: Invalid API Credentials

1. Enter incorrect API Base URL
2. Try to push an order
3. **Expected**: Error message displayed, order note added with error

### Test 13: Network Timeout

1. Temporarily block API URL in firewall (or use invalid URL)
2. Try to push an order
3. **Expected**: 
   - Retry logic attempts 3 times
   - Error logged after retries exhausted
   - Error message to user

### Test 14: Invalid Order Data

1. Create order with missing required fields (no shipping address)
2. Try to push order
3. **Expected**: Error from API, logged and displayed

## Debugging Tips

### Enable Debug Mode

1. Go to **Order API → Settings**
2. Enable **Debug Mode**
3. Save settings
4. All API requests/responses will be logged

### View Debug Logs

**Option 1: WordPress Debug Log**
```php
// Add to wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```
Logs will be in: `wp-content/debug.log`

**Option 2: PHP Error Log**
Check your hosting control panel for PHP error log location

**Option 3: Check Logs via Code**
```php
// Add to functions.php temporarily
add_action('admin_footer', function() {
    if (current_user_can('manage_options')) {
        $log_file = WP_CONTENT_DIR . '/debug.log';
        if (file_exists($log_file)) {
            $logs = file_get_contents($log_file);
            $oapi_logs = array_filter(explode("\n", $logs), function($line) {
                return strpos($line, 'OAPI') !== false;
            });
            echo '<pre>' . esc_html(implode("\n", array_slice($oapi_logs, -50))) . '</pre>';
        }
    }
});
```

### Check Order Meta Data

```php
// In WordPress admin or via WP-CLI
$order = wc_get_order(123); // Replace with order ID
$meta = get_post_meta($order->get_id());
print_r($meta);
```

Or use WP-CLI:
```bash
wp post meta list 123 --keys=oapi
```

### Verify API Response

1. Enable Debug Mode
2. Perform an action (push order, track, etc.)
3. Check logs for:
   - `OAPI Request:` - Shows what was sent
   - `OAPI Response:` - Shows what was received
   - `OAPI Error:` - Shows any errors

## Common Issues & Solutions

### Issue: "API Base URL is not configured"
**Solution**: Go to Order API settings and enter the API Base URL

### Issue: "API token is not configured"
**Solution**: Either enter API token manually or use Login form to get token automatically

### Issue: "Login failed"
**Solution**: 
- Verify username/password are correct
- Check API Base URL is correct
- Enable Debug Mode to see detailed error
- Check if API endpoint is accessible

### Issue: "Order not syncing automatically"
**Solution**:
- Verify "Auto Sync Orders" is enabled
- Check order status (only syncs processing/pending/on-hold orders)
- Verify order has been paid (for payment_complete hook)
- Check cron is running: `wp cron event list`

### Issue: "Status not updating"
**Solution**:
- Verify order has external order ID
- Check cron job is scheduled: `wp cron event list | grep oapi`
- Manually trigger sync via Track Order button
- Check debug logs for errors

### Issue: "Cron job not running"
**Solution**:
- WordPress cron requires site visits to trigger
- Use real cron: Add to server crontab:
  ```bash
  */10 * * * * curl -s https://yoursite.com/wp-cron.php?doing_wp_cron > /dev/null
  ```
- Or use WP-CLI cron: `wp cron event run --due-now`

## Testing Checklist

- [ ] Plugin installs without errors
- [ ] Settings page accessible
- [ ] Settings save correctly
- [ ] Login form works and retrieves token
- [ ] Account information displays after login
- [ ] Manual order push works
- [ ] Automatic order push on checkout works
- [ ] Track order retrieves data
- [ ] Get POD retrieves data
- [ ] Cancel order works
- [ ] Status sync works manually
- [ ] Status sync works via cron
- [ ] Error handling works (invalid credentials, timeouts)
- [ ] Debug mode logs requests/responses
- [ ] Order meta data stored correctly
- [ ] All AJAX actions work (buttons in meta box)
- [ ] Order actions dropdown works

## Production Testing

Before going live:

1. **Test with staging API** first
2. **Verify all order statuses** map correctly
3. **Test with real orders** (small volume first)
4. **Monitor error logs** for first 24-48 hours
5. **Verify cron jobs** are running
6. **Test edge cases**:
   - Orders with no shipping address
   - Orders with international addresses
   - Orders with special characters
   - Large orders (many items)

## Support

If you encounter issues:
1. Enable Debug Mode
2. Check error logs
3. Verify API credentials
4. Test API endpoints directly (Postman/curl)
5. Check WordPress and WooCommerce versions compatibility

