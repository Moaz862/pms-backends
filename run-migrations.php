<?php
/**
 * Migration Runner Script
 * 
 * SECURITY WARNING: Delete this file after running migrations!
 * This script allows running migrations through a web browser.
 * 
 * Usage: Upload to your FastPanel server and access via browser
 * Example: https://yourdomain.com/run-migrations.php?key=YOUR_SECRET_KEY
 */

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Configuration
define('SECRET_KEY', 'my-ezzo-shwshwh-key-ins323-dan118'); // CHANGE THIS!
define('LARAVEL_START', microtime(true));

// Security check - require secret key
if (!isset($_GET['key']) || $_GET['key'] !== SECRET_KEY) {
    die('
        <html>
        <head>
            <title>Unauthorized</title>
            <style>
                body { font-family: Arial, sans-serif; background: #f5f5f5; padding: 40px; }
                .error { background: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); max-width: 600px; margin: 0 auto; border-left: 4px solid #dc3545; }
                h1 { color: #dc3545; margin-top: 0; }
            </style>
        </head>
        <body>
            <div class="error">
                <h1>❌ Unauthorized Access</h1>
                <p>You must provide the correct secret key to run migrations.</p>
                <p><strong>Usage:</strong> <code>run-migrations.php?key=YOUR_SECRET_KEY</code></p>
            </div>
        </body>
        </html>
    ');
}

// Check if running from web
if (php_sapi_name() !== 'cli' && php_sapi_name() !== 'cli-server') {
    // Running from web browser
    header('Content-Type: text/html; charset=utf-8');
    echo '
    <!DOCTYPE html>
    <html>
    <head>
        <title>Migration Runner</title>
        <style>
            body { 
                font-family: "Courier New", monospace; 
                background: #1e1e1e; 
                color: #d4d4d4; 
                padding: 20px; 
                margin: 0;
            }
            .container {
                max-width: 1200px;
                margin: 0 auto;
                background: #252526;
                padding: 30px;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.5);
            }
            h1 { 
                color: #4ec9b0; 
                border-bottom: 2px solid #4ec9b0; 
                padding-bottom: 10px;
                margin-top: 0;
            }
            h2 { 
                color: #569cd6; 
                margin-top: 30px;
            }
            .info { 
                background: #1e3a5f; 
                padding: 15px; 
                border-radius: 4px; 
                margin: 20px 0;
                border-left: 4px solid #569cd6;
            }
            .success { 
                background: #1e5f3a; 
                padding: 15px; 
                border-radius: 4px; 
                margin: 20px 0;
                border-left: 4px solid #4ec9b0;
            }
            .warning { 
                background: #5f4a1e; 
                padding: 15px; 
                border-radius: 4px; 
                margin: 20px 0;
                border-left: 4px solid #dcdcaa;
            }
            .error { 
                background: #5f1e1e; 
                padding: 15px; 
                border-radius: 4px; 
                margin: 20px 0;
                border-left: 4px solid #f48771;
            }
            .output { 
                background: #1e1e1e; 
                padding: 20px; 
                border-radius: 4px; 
                white-space: pre-wrap; 
                overflow-x: auto;
                border: 1px solid #3e3e42;
                margin: 20px 0;
            }
            .btn {
                display: inline-block;
                padding: 10px 20px;
                background: #007acc;
                color: white;
                text-decoration: none;
                border-radius: 4px;
                margin: 10px 5px 10px 0;
                border: none;
                cursor: pointer;
                font-size: 14px;
            }
            .btn:hover {
                background: #005a9e;
            }
            .btn-danger {
                background: #dc3545;
            }
            .btn-danger:hover {
                background: #c82333;
            }
            code { 
                background: #1e1e1e; 
                padding: 2px 6px; 
                border-radius: 3px;
                color: #ce9178;
            }
            .timestamp {
                color: #858585;
                font-size: 0.9em;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🚀 Laravel Migration Runner</h1>
            <p class="timestamp">Started: ' . date('Y-m-d H:i:s') . '</p>
    ';
}

try {
    // Bootstrap Laravel
    echo '<div class="info">Loading Laravel...</div>';
    flush();
    
    // Determine the base path (Laravel root directory)
    // If running from public folder, go up one level
    $basePath = __DIR__;
    if (basename(__DIR__) === 'public') {
        $basePath = dirname(__DIR__);
    }
    
    echo '<div class="info">Base Path: ' . htmlspecialchars($basePath) . '</div>';
    flush();
    
    if (!file_exists($basePath.'/vendor/autoload.php')) {
        throw new Exception('vendor/autoload.php not found at: ' . $basePath . '/vendor/autoload.php. Please run composer install.');
    }
    
    require $basePath.'/vendor/autoload.php';
    echo '<div class="info">✓ Autoloader loaded</div>';
    flush();
    
    if (!file_exists($basePath.'/bootstrap/app.php')) {
        throw new Exception('bootstrap/app.php not found at: ' . $basePath . '/bootstrap/app.php');
    }
    
    $app = require_once $basePath.'/bootstrap/app.php';
    echo '<div class="info">✓ Application loaded</div>';
    flush();
    
    // Boot the application
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    
    echo '<div class="success">✅ Laravel application bootstrapped successfully</div>';
    
    // Get action from query parameter
    $action = $_GET['action'] ?? 'migrate';
    
    if ($action === 'status') {
        echo '<h2>📊 Migration Status</h2>';
        echo '<div class="info">Checking which migrations have been run...</div>';
        echo '<div class="output">';
        
        // Capture output
        ob_start();
        $statusCode = Artisan::call('migrate:status');
        $output = Artisan::output();
        ob_end_clean();
        
        echo htmlspecialchars($output);
        echo '</div>';
        
        if ($statusCode === 0) {
            echo '<div class="success">✅ Migration status retrieved successfully</div>';
        }
        
    } elseif ($action === 'migrate') {
        echo '<h2>⚙️ Running Migrations</h2>';
        echo '<div class="info">Executing pending migrations...</div>';
        echo '<div class="output">';
        
        // Run migrations
        ob_start();
        $exitCode = Artisan::call('migrate', [
            '--force' => true, // Required for production
        ]);
        $output = Artisan::output();
        ob_end_clean();
        
        echo htmlspecialchars($output);
        echo '</div>';
        
        if ($exitCode === 0) {
            echo '<div class="success">✅ Migrations completed successfully!</div>';
        } else {
            echo '<div class="error">❌ Migration failed with exit code: ' . $exitCode . '</div>';
        }
        
    } elseif ($action === 'rollback') {
        echo '<h2>⏮️ Rolling Back Last Migration Batch</h2>';
        echo '<div class="warning">⚠️ This will undo the last batch of migrations</div>';
        echo '<div class="output">';
        
        ob_start();
        $exitCode = Artisan::call('migrate:rollback', [
            '--force' => true,
        ]);
        $output = Artisan::output();
        ob_end_clean();
        
        echo htmlspecialchars($output);
        echo '</div>';
        
        if ($exitCode === 0) {
            echo '<div class="success">✅ Rollback completed successfully</div>';
        } else {
            echo '<div class="error">❌ Rollback failed with exit code: ' . $exitCode . '</div>';
        }
        
    } elseif ($action === 'fresh') {
        echo '<h2>🔄 Fresh Migration (DANGEROUS!)</h2>';
        echo '<div class="error">⚠️ WARNING: This will DROP ALL TABLES and re-run all migrations!</div>';
        
        if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
            echo '<div class="warning">
                <p>Are you sure you want to drop all tables and start fresh?</p>
                <p>This action cannot be undone!</p>
                <a href="?key=' . SECRET_KEY . '&action=fresh&confirm=yes" class="btn btn-danger">Yes, Drop All Tables</a>
                <a href="?key=' . SECRET_KEY . '" class="btn">Cancel</a>
            </div>';
        } else {
            echo '<div class="output">';
            
            ob_start();
            $exitCode = Artisan::call('migrate:fresh', [
                '--force' => true,
            ]);
            $output = Artisan::output();
            ob_end_clean();
            
            echo htmlspecialchars($output);
            echo '</div>';
            
            if ($exitCode === 0) {
                echo '<div class="success">✅ Fresh migration completed successfully</div>';
            } else {
                echo '<div class="error">❌ Fresh migration failed with exit code: ' . $exitCode . '</div>';
            }
        }
    }
    
    echo '<p class="timestamp">Completed: ' . date('Y-m-d H:i:s') . '</p>';
    
    // Action buttons
    echo '<h2>🎯 Actions</h2>';
    echo '<div>';
    echo '<a href="?key=' . SECRET_KEY . '&action=status" class="btn">📊 Check Status</a>';
    echo '<a href="?key=' . SECRET_KEY . '&action=migrate" class="btn">⚙️ Run Migrations</a>';
    echo '<a href="?key=' . SECRET_KEY . '&action=rollback" class="btn">⏮️ Rollback</a>';
    echo '<a href="?key=' . SECRET_KEY . '&action=fresh" class="btn btn-danger">🔄 Fresh (Dangerous!)</a>';
    echo '</div>';
    
    // Security warning
    echo '<div class="error" style="margin-top: 40px;">
        <h3>⚠️ IMPORTANT SECURITY WARNING</h3>
        <p><strong>DELETE THIS FILE AFTER RUNNING MIGRATIONS!</strong></p>
        <p>This script allows running database migrations from a web browser, which is a security risk if left accessible.</p>
        <p>File location: <code>' . __FILE__ . '</code></p>
    </div>';
    
} catch (Exception $e) {
    echo '<div class="error">';
    echo '<h3>❌ Error Occurred</h3>';
    echo '<p><strong>Message:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<p><strong>File:</strong> ' . htmlspecialchars($e->getFile()) . '</p>';
    echo '<p><strong>Line:</strong> ' . $e->getLine() . '</p>';
    echo '<h4>Stack Trace:</h4>';
    echo '<div class="output">' . htmlspecialchars($e->getTraceAsString()) . '</div>';
    echo '</div>';
} catch (Error $e) {
    echo '<div class="error">';
    echo '<h3>❌ Fatal Error Occurred</h3>';
    echo '<p><strong>Message:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<p><strong>File:</strong> ' . htmlspecialchars($e->getFile()) . '</p>';
    echo '<p><strong>Line:</strong> ' . $e->getLine() . '</p>';
    echo '<h4>Stack Trace:</h4>';
    echo '<div class="output">' . htmlspecialchars($e->getTraceAsString()) . '</div>';
    echo '</div>';
}

echo '
        </div>
    </body>
    </html>
';

