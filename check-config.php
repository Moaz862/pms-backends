<?php
/**
 * Config Checker - Check Laravel Configuration
 */

// Enable error display
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Security - simple password protection
$password = 'check123'; // Change this!
if (!isset($_GET['pass']) || $_GET['pass'] !== $password) {
    die('Access Denied - Provide password: ?pass=YOUR_PASSWORD');
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Laravel Config Checker</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #333; border-bottom: 3px solid #4CAF50; padding-bottom: 10px; }
        .config-item { background: #f9f9f9; padding: 15px; margin: 10px 0; border-left: 4px solid #4CAF50; border-radius: 4px; }
        .config-label { font-weight: bold; color: #555; }
        .config-value { color: #2196F3; font-family: monospace; font-size: 14px; word-break: break-all; }
        .warning { background: #fff3cd; border-left-color: #ffc107; }
        .error { background: #f8d7da; border-left-color: #dc3545; }
        .success { background: #d4edda; border-left-color: #28a745; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Laravel Configuration Checker</h1>
        
        <?php
        try {
            // Determine the base path (Laravel root directory)
            $basePath = __DIR__;
            if (basename(__DIR__) === 'public') {
                $basePath = dirname(__DIR__);
            }
            
            // Bootstrap Laravel
            require $basePath.'/vendor/autoload.php';
            $app = require_once $basePath.'/bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            
            echo '<div class="config-item success">';
            echo '<div class="config-label">✅ Laravel Status:</div>';
            echo '<div class="config-value">Successfully loaded</div>';
            echo '</div>';
            
            // Check APP_URL
            $appUrl = env('APP_URL');
            $configAppUrl = config('app.url');
            
            echo '<div class="config-item">';
            echo '<div class="config-label">🌐 APP_URL (from .env):</div>';
            echo '<div class="config-value">' . htmlspecialchars($appUrl) . '</div>';
            echo '</div>';
            
            echo '<div class="config-item">';
            echo '<div class="config-label">🌐 APP_URL (from config cache):</div>';
            echo '<div class="config-value">' . htmlspecialchars($configAppUrl) . '</div>';
            echo '</div>';
            
            if ($appUrl !== $configAppUrl) {
                echo '<div class="config-item error">';
                echo '<div class="config-label">⚠️ Configuration Mismatch!</div>';
                echo '<div class="config-value">The .env file and cached config don\'t match. Run: php artisan config:clear && php artisan config:cache</div>';
                echo '</div>';
            }
            
            // Check if localhost
            if (strpos($configAppUrl, 'localhost') !== false) {
                echo '<div class="config-item warning">';
                echo '<div class="config-label">⚠️ WARNING:</div>';
                echo '<div class="config-value">APP_URL is set to localhost! This will cause PDF URLs to use localhost.</div>';
                echo '</div>';
            } else {
                echo '<div class="config-item success">';
                echo '<div class="config-label">✅ Production URL:</div>';
                echo '<div class="config-value">APP_URL is correctly set to a production domain</div>';
                echo '</div>';
            }
            
            // Test ContractReceipt URL generation
            echo '<h2>📄 Receipt URL Test</h2>';
            
            // Create a test receipt object
            $testReceipt = new \App\Models\ContractReceipt();
            $testReceipt->pdf_url = 'contract-receipts/test-receipt.pdf';
            
            echo '<div class="config-item">';
            echo '<div class="config-label">Test Receipt PDF URL:</div>';
            echo '<div class="config-value">' . htmlspecialchars($testReceipt->full_pdf_url) . '</div>';
            echo '</div>';
            
            if (strpos($testReceipt->full_pdf_url, 'localhost') !== false) {
                echo '<div class="config-item error">';
                echo '<div class="config-label">❌ PROBLEM FOUND:</div>';
                echo '<div class="config-value">Receipt URLs are still using localhost! Clear config cache.</div>';
                echo '</div>';
            } else {
                echo '<div class="config-item success">';
                echo '<div class="config-label">✅ Receipt URLs:</div>';
                echo '<div class="config-value">Correctly using production URL</div>';
                echo '</div>';
            }
            
            // Other important configs
            echo '<h2>⚙️ Other Configuration</h2>';
            
            echo '<div class="config-item">';
            echo '<div class="config-label">APP_ENV:</div>';
            echo '<div class="config-value">' . htmlspecialchars(config('app.env')) . '</div>';
            echo '</div>';
            
            echo '<div class="config-item">';
            echo '<div class="config-label">APP_DEBUG:</div>';
            echo '<div class="config-value">' . (config('app.debug') ? 'true' : 'false') . '</div>';
            echo '</div>';
            
            echo '<div class="config-item">';
            echo '<div class="config-label">DB_DATABASE:</div>';
            echo '<div class="config-value">' . htmlspecialchars(config('database.connections.mysql.database')) . '</div>';
            echo '</div>';
            
        } catch (\Exception $e) {
            echo '<div class="config-item error">';
            echo '<div class="config-label">❌ Error:</div>';
            echo '<div class="config-value">' . htmlspecialchars($e->getMessage()) . '</div>';
            echo '</div>';
        }
        ?>
        
        <hr style="margin: 30px 0;">
        <p style="text-align: center; color: #666;">
            <strong>⚠️ DELETE THIS FILE after checking!</strong><br>
            File: <?php echo __FILE__; ?>
        </p>
    </div>
</body>
</html>

