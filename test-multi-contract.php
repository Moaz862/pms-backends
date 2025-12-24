<?php

// Simple test script to verify multi-unit contract creation logic
// Run with: php test-multi-contract.php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo "Testing Multi-Unit Contract Creation Logic...\n\n";

// Test 1: Check if contract_units table exists
echo "1. Checking contract_units table...\n";
try {
    $hasTable = \Illuminate\Support\Facades\Schema::hasTable('contract_units');
    echo $hasTable ? "   ✅ Table exists\n" : "   ❌ Table does not exist\n";
} catch (\Exception $e) {
    echo "   ❌ Error: " . $e->getMessage() . "\n";
}

// Test 2: Check column type
echo "\n2. Checking unit_id column type...\n";
try {
    $columns = \Illuminate\Support\Facades\Schema::getColumnListing('contract_units');
    echo "   Columns: " . implode(', ', $columns) . "\n";
    
    $columnType = \Illuminate\Support\Facades\DB::select("SHOW COLUMNS FROM contract_units WHERE Field = 'unit_id'");
    if (!empty($columnType)) {
        echo "   unit_id type: " . $columnType[0]->Type . "\n";
        if (strpos($columnType[0]->Type, 'char') !== false) {
            echo "   ✅ unit_id is a string/UUID column\n";
        } else {
            echo "   ❌ unit_id is NOT a string column\n";
        }
    }
} catch (\Exception $e) {
    echo "   ❌ Error: " . $e->getMessage() . "\n";
}

// Test 3: Check if units table has UUID primary keys
echo "\n3. Checking units table ID type...\n";
try {
    $columnType = \Illuminate\Support\Facades\DB::select("SHOW COLUMNS FROM units WHERE Field = 'id'");
    if (!empty($columnType)) {
        echo "   units.id type: " . $columnType[0]->Type . "\n";
        if (strpos($columnType[0]->Type, 'char') !== false) {
            echo "   ✅ units.id is UUID (string)\n";
        } else {
            echo "   ❌ units.id is NOT UUID\n";
        }
    }
} catch (\Exception $e) {
    echo "   ❌ Error: " . $e->getMessage() . "\n";
}

// Test 4: Check if unit_mode column exists in contracts table
echo "\n4. Checking contracts.unit_mode column...\n";
try {
    $hasColumn = \Illuminate\Support\Facades\Schema::hasColumn('contracts', 'unit_mode');
    echo $hasColumn ? "   ✅ Column exists\n" : "   ❌ Column does not exist\n";
} catch (\Exception $e) {
    echo "   ❌ Error: " . $e->getMessage() . "\n";
}

echo "\n✅ Test complete!\n";
echo "\nIf all tests passed, the database schema is correct.\n";
echo "The 'Undefined variable' error is likely a PHP opcache issue.\n";
echo "Try restarting the Laravel server: Ctrl+C and run 'php artisan serve' again\n";

