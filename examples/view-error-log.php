<?php
/**
 * View WordPress Error Log
 * 
 * This file helps you view WordPress error logs directly from the browser.
 * 
 * ⚠️ SECURITY WARNING: This file should ONLY be used in development/staging.
 * DELETE or PROTECT this file in production!
 * 
 * Usage:
 * 1. Place this file in your WordPress root directory
 * 2. Access via browser: https://yoursite.com/view-error-log.php
 * 3. Delete after use!
 * 
 * @package Order_API_Integration
 */

// Load WordPress
require_once( dirname( __FILE__ ) . '/../wp-load.php' );

// Security check - only allow admins
if ( ! current_user_can( 'manage_options' ) ) {
	die( 'Access denied. Admin privileges required.' );
}

// Get error log file path
$error_log_path = ini_get( 'error_log' );

// If not set, try common WordPress locations
if ( empty( $error_log_path ) || ! file_exists( $error_log_path ) ) {
	$possible_paths = array(
		WP_CONTENT_DIR . '/debug.log', // WordPress debug.log
		ABSPATH . 'error_log',
		ABSPATH . 'php_error.log',
		ABSPATH . '../error_log',
		ABSPATH . '../php_error.log',
	);
	
	foreach ( $possible_paths as $path ) {
		if ( file_exists( $path ) ) {
			$error_log_path = $path;
			break;
		}
	}
}

// If still not found, check wp-config.php for WP_DEBUG_LOG
if ( empty( $error_log_path ) || ! file_exists( $error_log_path ) ) {
	if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
		$error_log_path = WP_CONTENT_DIR . '/debug.log';
	}
}

// Get log content
$log_content = '';
$log_size = 0;
$log_exists = false;

if ( ! empty( $error_log_path ) && file_exists( $error_log_path ) ) {
	$log_exists = true;
	$log_size = filesize( $error_log_path );
	
	// Read last 500 lines (to avoid loading huge files)
	$lines = file( $error_log_path );
	if ( $lines ) {
		$lines = array_slice( $lines, -500 ); // Last 500 lines
		$log_content = implode( '', $lines );
	}
} else {
	// Try to find any .log files in WordPress directory
	$log_files = glob( ABSPATH . '*.log' );
	if ( empty( $log_files ) ) {
		$log_files = glob( WP_CONTENT_DIR . '/*.log' );
	}
}

?>
<!DOCTYPE html>
<html>
<head>
	<title>WordPress Error Log Viewer</title>
	<meta charset="UTF-8">
	<style>
		body {
			font-family: 'Courier New', monospace;
			max-width: 1400px;
			margin: 20px auto;
			padding: 20px;
			background: #f5f5f5;
		}
		.header {
			background: #fff;
			padding: 20px;
			border-radius: 5px;
			margin-bottom: 20px;
			box-shadow: 0 2px 4px rgba(0,0,0,0.1);
		}
		.warning {
			background: #fff3cd;
			border: 1px solid #ffeeba;
			color: #856404;
			padding: 15px;
			border-radius: 5px;
			margin-bottom: 20px;
		}
		.info {
			background: #d1ecf1;
			border: 1px solid #bee5eb;
			color: #0c5460;
			padding: 15px;
			border-radius: 5px;
			margin-bottom: 20px;
		}
		.error-box {
			background: #fff;
			border: 1px solid #ddd;
			border-radius: 5px;
			padding: 20px;
			box-shadow: 0 2px 4px rgba(0,0,0,0.1);
		}
		.log-content {
			background: #1e1e1e;
			color: #d4d4d4;
			padding: 20px;
			border-radius: 5px;
			overflow-x: auto;
			font-size: 12px;
			line-height: 1.6;
			max-height: 800px;
			overflow-y: auto;
			font-family: 'Courier New', monospace;
		}
		.log-line {
			margin: 2px 0;
			padding: 2px 0;
		}
		.log-line.error {
			color: #f48771;
		}
		.log-line.warning {
			color: #dcdcaa;
		}
		.log-line.info {
			color: #4ec9b0;
		}
		.log-line.oapi {
			color: #569cd6;
			font-weight: bold;
		}
		.button {
			display: inline-block;
			padding: 10px 20px;
			background: #0073aa;
			color: white;
			text-decoration: none;
			border-radius: 5px;
			margin: 5px;
			border: none;
			cursor: pointer;
		}
		.button:hover {
			background: #005a87;
		}
		.button.danger {
			background: #dc3232;
		}
		.button.danger:hover {
			background: #a00;
		}
		.stats {
			display: flex;
			gap: 20px;
			margin: 20px 0;
		}
		.stat-box {
			background: #f9f9f9;
			padding: 15px;
			border-radius: 5px;
			border: 1px solid #ddd;
		}
		.stat-label {
			font-size: 12px;
			color: #666;
			margin-bottom: 5px;
		}
		.stat-value {
			font-size: 18px;
			font-weight: bold;
			color: #333;
		}
		.search-box {
			margin: 20px 0;
			padding: 15px;
			background: #fff;
			border-radius: 5px;
		}
		.search-box input {
			width: 100%;
			padding: 10px;
			font-size: 14px;
			border: 1px solid #ddd;
			border-radius: 5px;
		}
	</style>
</head>
<body>
	<div class="header">
		<h1>🔍 WordPress Error Log Viewer</h1>
		<p><strong>⚠️ SECURITY WARNING:</strong> Delete this file after use! It should not be accessible in production.</p>
	</div>

	<?php if ( $log_exists ) : ?>
		<div class="info">
			<strong>✅ Log File Found:</strong> <?php echo esc_html( $error_log_path ); ?><br>
			<strong>File Size:</strong> <?php echo esc_html( size_format( $log_size, 2 ) ); ?>
		</div>

		<div class="stats">
			<div class="stat-box">
				<div class="stat-label">Total Lines</div>
				<div class="stat-value"><?php echo esc_html( count( explode( "\n", $log_content ) ) ); ?></div>
			</div>
			<div class="stat-box">
				<div class="stat-label">File Size</div>
				<div class="stat-value"><?php echo esc_html( size_format( $log_size, 2 ) ); ?></div>
			</div>
			<div class="stat-box">
				<div class="stat-label">Last Modified</div>
				<div class="stat-value"><?php echo esc_html( date( 'Y-m-d H:i:s', filemtime( $error_log_path ) ) ); ?></div>
			</div>
		</div>

		<div class="search-box">
			<input type="text" id="searchInput" placeholder="Search in log (e.g., 'OAPI', 'Fatal', 'Warning')..." onkeyup="filterLog()">
		</div>

		<div class="error-box">
			<div style="margin-bottom: 10px;">
				<button class="button" onclick="location.reload()">🔄 Refresh</button>
				<button class="button" onclick="downloadLog()">💾 Download Log</button>
				<button class="button danger" onclick="clearLog()">🗑️ Clear Log</button>
				<button class="button" onclick="filterByOAPI()">🔍 Show OAPI Only</button>
			</div>
			
			<div class="log-content" id="logContent">
				<?php
				$lines = explode( "\n", $log_content );
				foreach ( $lines as $line ) {
					$line = esc_html( $line );
					$class = 'log-line';
					
					if ( stripos( $line, 'fatal' ) !== false || stripos( $line, 'error' ) !== false ) {
						$class .= ' error';
					} elseif ( stripos( $line, 'warning' ) !== false ) {
						$class .= ' warning';
					} elseif ( stripos( $line, 'notice' ) !== false || stripos( $line, 'info' ) !== false ) {
						$class .= ' info';
					}
					
					if ( stripos( $line, 'OAPI' ) !== false || stripos( $line, 'order-api' ) !== false ) {
						$class .= ' oapi';
					}
					
					if ( ! empty( trim( $line ) ) ) {
						echo '<div class="' . esc_attr( $class ) . '">' . $line . '</div>';
					}
				}
				?>
			</div>
		</div>

		<script>
			function filterLog() {
				var input = document.getElementById('searchInput');
				var filter = input.value.toLowerCase();
				var logContent = document.getElementById('logContent');
				var lines = logContent.getElementsByClassName('log-line');
				
				for (var i = 0; i < lines.length; i++) {
					var line = lines[i];
					if (line.textContent.toLowerCase().indexOf(filter) > -1) {
						line.style.display = '';
					} else {
						line.style.display = 'none';
					}
				}
			}
			
			function filterByOAPI() {
				document.getElementById('searchInput').value = 'OAPI';
				filterLog();
			}
			
			function downloadLog() {
				var logPath = '<?php echo esc_js( $error_log_path ); ?>';
				window.location.href = '?download=1&file=' + encodeURIComponent(logPath);
			}
			
			function clearLog() {
				if (confirm('Are you sure you want to clear the error log? This cannot be undone!')) {
					window.location.href = '?clear=1&file=' + encodeURIComponent('<?php echo esc_js( $error_log_path ); ?>');
				}
			}
		</script>

		<?php
		// Handle download
		if ( isset( $_GET['download'] ) && isset( $_GET['file'] ) ) {
			$file = sanitize_text_field( wp_unslash( $_GET['file'] ) );
			if ( file_exists( $file ) ) {
				header( 'Content-Type: text/plain' );
				header( 'Content-Disposition: attachment; filename="error-log-' . date( 'Y-m-d' ) . '.txt"' );
				readfile( $file );
				exit;
			}
		}
		
		// Handle clear
		if ( isset( $_GET['clear'] ) && isset( $_GET['file'] ) ) {
			$file = sanitize_text_field( wp_unslash( $_GET['file'] ) );
			if ( file_exists( $file ) && is_writable( $file ) ) {
				file_put_contents( $file, '' );
				echo '<div class="info">✅ Log file cleared successfully!</div>';
				echo '<script>setTimeout(function(){location.reload();}, 1000);</script>';
			}
		}
		?>

	<?php else : ?>
		<div class="warning">
			<strong>⚠️ Error Log Not Found</strong><br>
			<p>Could not find error log file. Here are some ways to enable error logging:</p>
			<ol>
				<li><strong>Enable WordPress Debug Log:</strong><br>
					Add these lines to your <code>wp-config.php</code>:
					<pre style="background: #f4f4f4; padding: 10px; border-radius: 5px; margin: 10px 0;">
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
@ini_set( 'display_errors', 0 );</pre>
				</li>
				<li><strong>Check PHP Error Log:</strong><br>
					Location: <code><?php echo esc_html( ini_get( 'error_log' ) ?: 'Not set in php.ini' ); ?></code>
				</li>
				<li><strong>Common Log Locations:</strong>
					<ul>
						<li><code><?php echo esc_html( WP_CONTENT_DIR ); ?>/debug.log</code></li>
						<li><code><?php echo esc_html( ABSPATH ); ?>error_log</code></li>
						<li><code><?php echo esc_html( ABSPATH ); ?>php_error.log</code></li>
					</ul>
				</li>
			</ol>
		</div>

		<?php if ( ! empty( $log_files ) ) : ?>
			<div class="info">
				<strong>Found these log files:</strong>
				<ul>
					<?php foreach ( $log_files as $log_file ) : ?>
						<li><a href="?file=<?php echo esc_attr( urlencode( $log_file ) ); ?>"><?php echo esc_html( $log_file ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<div class="info" style="margin-top: 30px;">
		<h3>📝 How to Enable Error Logging:</h3>
		<p><strong>Method 1: WordPress Debug Log (Recommended)</strong></p>
		<ol>
			<li>Open <code>wp-config.php</code> in your WordPress root directory</li>
			<li>Add these lines before <code>/* That's all, stop editing! */</code>:
				<pre style="background: #f4f4f4; padding: 10px; border-radius: 5px; margin: 10px 0;">
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
@ini_set( 'display_errors', 0 );</pre>
			</li>
			<li>Save the file</li>
			<li>Errors will be logged to: <code>wp-content/debug.log</code></li>
		</ol>

		<p><strong>Method 2: Check Server Error Log</strong></p>
		<ul>
			<li><strong>cPanel:</strong> Error Log section in cPanel</li>
			<li><strong>Plesk:</strong> Logs section</li>
			<li><strong>Command Line:</strong> <code>tail -f /path/to/error_log</code></li>
		</ul>
	</div>
</body>
</html>

