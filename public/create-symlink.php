<?php
// create-symlink.php - إنشاء الرابط الرمزي
echo "<h1>🔗 إنشاء رابط التخزين</h1><pre>";

$base = __DIR__ . '/..';
$target = $base . '/storage/app/public';
$link = $base . '/public/storage';

echo "📂 المجلد المستهدف: " . $target . "\n";
echo "📂 مكان الرابط: " . $link . "\n\n";

// 1. تأكد من وجود المجلد المستهدف
if (!is_dir($target)) {
    echo "❌ المجلد المستهدف غير موجود!\n";
    exit;
}
echo "✅ المجلد المستهدف موجود\n";

// 2. حذف الرابط القديم إذا كان موجوداً
if (file_exists($link) || is_link($link)) {
    echo "🗑️ حذف الرابط القديم...\n";
    if (is_link($link)) {
        unlink($link);
    } elseif (is_dir($link)) {
        // حذف المجلد إذا كان موجوداً
        system("rm -rf " . escapeshellarg($link));
    }
    echo "✅ تم حذف الرابط القديم\n";
}

// 3. إنشاء الرابط الجديد
echo "\n🔗 إنشاء الرابط الجديد...\n";
$result = symlink($target, $link);

if ($result) {
    echo "✅ تم إنشاء الرابط بنجاح!\n";
} else {
    echo "❌ فشل إنشاء الرابط باستخدام symlink\n";
    echo "🔄 محاولة الحل البديل...\n";
    
    // بديل: نسخ المجلد
    $publicStorage = $base . '/public/storage';
    if (!is_dir($publicStorage)) {
        mkdir($publicStorage, 0777, true);
    }
    
    // نسخ محتويات المجلد
    $source = $target;
    $dest = $publicStorage;
    exec("cp -r " . escapeshellarg($source) . "/* " . escapeshellarg($dest) . "/ 2>&1");
    echo "✅ تم نسخ الملفات إلى public/storage/\n";
}

// 4. اختبار الرابط
echo "\n🔗 اختبار الرابط:\n";
$testFile = '1784659267_9.jpg';
$testUrl = "https://waei.online/backend/public/storage/profile_images/$testFile";
echo "   " . $testUrl . "\n";

// 5. عرض الصور الموجودة
echo "\n📷 الصور الموجودة:\n";
$images = glob($target . '/profile_images/*.{jpg,jpeg,png,gif,webp}', GLOB_BRACE);
if (count($images) > 0) {
    foreach ($images as $img) {
        $filename = basename($img);
        echo "   ✅ " . $filename . "\n";
    }
} else {
    echo "   ⚠️ لا توجد صور\n";
}

echo "\n</pre>";