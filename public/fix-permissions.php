<?php
// fix-permissions.php - الحل النهائي
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>🔧 Fixing Storage Permissions</h1><pre>";

// 1. تحديد المسارات
$base = __DIR__ . '/../storage/';
$folders = [
    $base,
    $base . 'framework/',
    $base . 'framework/sessions/',
    $base . 'framework/cache/',
    $base . 'framework/views/',
    $base . 'logs/',
    __DIR__ . '/../bootstrap/cache/',
];

// 2. إنشاء المجلدات وتغيير الصلاحيات
foreach ($folders as $folder) {
    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
        echo "✅ Created: " . str_replace(__DIR__ . '/../', '', $folder) . "\n";
    }
    
    // تغيير الصلاحيات إلى 777
    chmod($folder, 0777);
    echo "✅ Set permissions 777: " . str_replace(__DIR__ . '/../', '', $folder) . "\n";
}

// 3. تغيير صلاحيات جميع الملفات في مجلد sessions
$sessionsDir = $base . 'framework/sessions/';
if (is_dir($sessionsDir)) {
    $files = scandir($sessionsDir);
    foreach ($files as $file) {
        if ($file !== '.' && $file !== '..') {
            $filePath = $sessionsDir . $file;
            chmod($filePath, 0666);
            echo "  ✅ Changed file: $file (666)\n";
        }
    }
}

// 4. اختبار الكتابة
$testFile = $sessionsDir . 'test_write.txt';
if (file_put_contents($testFile, 'Test write at ' . date('Y-m-d H:i:s'))) {
    echo "\n✅ WRITE TEST SUCCESSFUL!\n";
    unlink($testFile);
    echo "✅ Cleanup successful!\n";
} else {
    echo "\n❌ WRITE TEST FAILED!\n";
}

// 5. عرض معلومات الخادم
echo "\n📌 Server Info:\n";
echo "  PHP User: " . exec('whoami') . "\n";
echo "  PHP Group: " . exec('id -gn') . "\n";

// 6. عرض الصلاحيات الحالية
echo "\n📂 Current Permissions:\n";
foreach ($folders as $folder) {
    if (file_exists($folder)) {
        $perms = substr(sprintf('%o', fileperms($folder)), -4);
        $owner = function_exists('posix_getpwuid') ? posix_getpwuid(fileowner($folder))['name'] : 'N/A';
        echo "  " . str_replace(__DIR__ . '/../', '', $folder) . " → $perms (Owner: $owner)\n";
    }
}

echo "\n</pre>";
echo "<h2>✅ Done! Now test your API again.</h2>";