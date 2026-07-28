<?php
// fix-storage-link.php - الحل النهائي
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>🔧 إصلاح رابط التخزين - الحل النهائي</h1><pre>";

$baseDir = __DIR__ . '/..';
$sourceDir = $baseDir . '/storage/app/public';
$targetDir = $baseDir . '/public/storage';

echo "📂 المصدر: " . $sourceDir . "\n";
echo "📂 الهدف: " . $targetDir . "\n\n";

// 1. التحقق من مجلد المصدر
if (!is_dir($sourceDir)) {
    echo "❌ مجلد المصدر غير موجود!\n";
    exit;
}
echo "✅ مجلد المصدر موجود\n";

// 2. التحقق من وجود مجلد profile_images
$sourceProfile = $sourceDir . '/profile_images';
if (!is_dir($sourceProfile)) {
    echo "❌ مجلد profile_images غير موجود في المصدر!\n";
    exit;
}
echo "✅ مجلد profile_images موجود\n";

// 3. إنشاء مجلد الهدف
if (!is_dir($targetDir)) {
    echo "📁 إنشاء مجلد الهدف...\n";
    mkdir($targetDir, 0777, true);
    echo "✅ تم إنشاء مجلد الهدف\n";
}

// 4. إنشاء مجلد profile_images في الهدف
$targetProfile = $targetDir . '/profile_images';
if (!is_dir($targetProfile)) {
    echo "📁 إنشاء مجلد profile_images في الهدف...\n";
    mkdir($targetProfile, 0777, true);
    echo "✅ تم إنشاء مجلد profile_images\n";
}

// 5. نسخ الصور
echo "\n📷 نسخ الصور...\n";
$files = glob($sourceProfile . '/*.{jpg,jpeg,png,gif,webp}', GLOB_BRACE);
$copied = 0;

if (count($files) > 0) {
    foreach ($files as $file) {
        $filename = basename($file);
        $targetFile = $targetProfile . '/' . $filename;
        if (copy($file, $targetFile)) {
            echo "   ✅ نسخ: " . $filename . "\n";
            $copied++;
        } else {
            echo "   ❌ فشل نسخ: " . $filename . "\n";
        }
    }
    echo "\n✅ تم نسخ " . $copied . " صورة بنجاح!\n";
} else {
    echo "⚠️ لا توجد صور في مجلد المصدر\n";
}

// 6. عرض الصور في الهدف
echo "\n📷 الصور الموجودة في المجلد العام:\n";
$targetFiles = glob($targetProfile . '/*.{jpg,jpeg,png,gif,webp}', GLOB_BRACE);
if (count($targetFiles) > 0) {
    foreach ($targetFiles as $file) {
        $filename = basename($file);
        $url = "https://waei.online/backend/public/storage/profile_images/" . $filename;
        echo "   ✅ " . $filename . "\n";
        echo "   🔗 " . $url . "\n";
    }
} else {
    echo "   ❌ لا توجد صور في المجلد العام\n";
}

echo "\n✅ اكتمل!";
echo "</pre>";