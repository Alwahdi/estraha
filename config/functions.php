<?php
define('BASE_DIR',dirname(__DIR__).'\\');


function normalizePath($path, $encode = true) {
    // 1. توحيد الفواصل بين المجلدات
    $path = str_replace('\\', '/', $path);
    
    // 2. إزالة الفواصل الزائدة في النهاية
    $path = rtrim($path, '/');
    
    // 3. تصحيح محركات الأقراص (C: → D: إذا لزم الأمر)
    if (preg_match('/^[A-Za-z]:/', $path)) {
        // $path = str_replace('C:/', 'D:/', $path);
    }
    
    // 4. ترميز الأجزاء غير الآمنة في URL
    if ($encode) {
        $parts = explode('/', $path);
        foreach ($parts as &$part) {
            if (!preg_match('/^[A-Za-z]:$/', $part)) { // لا نرمّز محرك الأقراص (مثل D:)
                $part = rawurlencode($part);
            }
        }
        $path = implode('/', $parts);
    }
    
    return $path;
}

function fixPath($path) {
    // تحويل المسار إلى نظام يونكس أولاً
    $path = str_replace('\\', '/', $path);
    
    // إزالة أي slash زائدة في النهاية
    $path = rtrim($path, '/');
    
    // تحليل المسار إلى أجزاء
    $parts = explode('/', $path);
    
    // تصحيح كل جزء من المسار
    foreach ($parts as &$part) {
        // إزالة المسافات الزائدة
        $part = trim($part);
        
        // معالجة الأجزاء التي تحتوي على أقواس
        if (strpos($part, '(') !== false || strpos($part, ')') !== false) {
            $part = str_replace(['(', ')'], ['(', ')'], $part);
        }
    }
    
    // إعادة تجميع المسار
    $fixedPath = implode('/', $parts);
    
    // استبدال أي مسارات خاصة بـ Windows مثل C:/ إلى D:/
    if (preg_match('/^[A-Za-z]:/', $fixedPath)) {
        // $fixedPath = str_replace('C:/', 'D:/', $fixedPath);
    }
    
    return $fixedPath;
}


function getFullPath($relativePath) {
    foreach (MEDIA_LIBRARIES as $path => $name) {
        if (strpos($relativePath, $name['path']) === 0) {
            return $relativePath;
        }
    }
    
    // إذا لم يكن المسار ضمن المكتبات، نعيد أول مكتبة كمسار افتراضي
    $path=MEDIA_LIBRARIES[0];
    return $path['path'];
}

// function replaceRealpath($path,$folders){
//     foreach ($folders as $folder){
//         $BASE_URL= 'http://' . $_SERVER['HTTP_HOST'] . str_replace($_SERVER['DOCUMENT_ROOT'],  '', str_replace('\\', '/', BASE_DIR));
//         $real_path=$folder['real_path'];
//         $$vir_path=$folder['virtual_parent'];
//         $patern='/${real_path}/i';
//         $fileGet=preg_replace('/$patern/',$BASE_URL.'/'.$vir_path,$path);

//     }
// }


// function replaceRealpath($path, $folders) {
//     foreach ($folders as $folder) {

//         $real_path = $folder['real_path'];
//         $vir_path = $folder['virtual_parent'];  // Fixed variable assignment (removed extra $)
//         $BASE_URL = 'http://' . $_SERVER['HTTP_HOST'] .'/shortcuts/'.$vir_path;
        
//         // Create proper regex pattern
//         $pattern = '#' . preg_quote($real_path, '#') . '#i';
        
//         // Perform the replacement
//         $path = preg_replace($pattern, $BASE_URL, $path);
//     }
//     return $path;  // Return the modified path
// }


function replaceRealpath($path, $folders) {
    // Normalize path separators to forward slashes
    $path = str_replace('\\', '/', $path);
    
    foreach ($folders as $folder) {
        if (empty($folder['real_path']) || empty($folder['virtual_parent'])) {
            continue; // Skip invalid mappings
        }

        // Normalize the real path for comparison
        $real_path = rtrim(str_replace('\\', '/', $folder['real_path']), '/');
        $vir_path = trim($folder['virtual_parent'], '/');
        
        $BASE_URL = 'http://' . $_SERVER['HTTP_HOST'] . '/shortcuts/' . $vir_path;
        
        // Create regex pattern that matches at start of string or after a directory separator
        $pattern = '#^' . preg_quote($real_path, '#') . '(?=/|$)#i';
        
        // Perform the replacement
        $path = preg_replace($pattern, $BASE_URL, $path);
    }
    
    return $path;
}

function scanDirectory($path) {
    $result = ['folders' => [], 'files' => []];
    
    if (!is_dir($path)) return $result;
    
    // مسح الكاش لضمان الحصول على أحدث المعلومات
    clearstatcache(true, $path);
    
    $items = @scandir($path);
    if (!$items) return $result;
    
    $items = array_diff($items, ['.', '..']);
    
    foreach ($items as $item) {
        // استخدام DIRECTORY_SEPARATOR للتوافق مع Windows/Linux
        $fullPath = rtrim($path, '/\\') . DIRECTORY_SEPARATOR . $item;
        
        if (is_dir($fullPath)) {
            // عرض جميع المجلدات بدون شروط
            $subItems = @scandir($fullPath);
            $subItems = $subItems ? array_diff($subItems, ['.', '..']) : [];
            
            // تشفير المسار للاستخدام في الروابط
            $encryptedPath = function_exists('encryptPath') ? encryptPath($fullPath) : $fullPath;
            
            $result['folders'][] = [
                'id' => uniqid(),
                'name' => $item,
                'path' => $encryptedPath,
                'items_count' => count($subItems),
                'thumbnail' => function_exists('findFolderThumbnail') ? findFolderThumbnail($fullPath) : '',
                'dir' => function_exists('getTextDirection') ? getTextDirection($item) : 'auto'
            ];
        } else {
            $ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
            if (in_array($ext, ALLOWED_EXTENSIONS ?? [])) {
                // تشفير المسار للاستخدام في الروابط
                $encryptedPath = function_exists('encryptPath') ? encryptPath($fullPath) : $fullPath;
                
                $result['files'][] = [
                    'id' => uniqid(),
                    'name' => pathinfo($item, PATHINFO_FILENAME),
                    'full_name' => $item,
                    'full_path' => $encryptedPath,
                    'ext' => $ext,
                    'size' => function_exists('formatSize') && @filesize($fullPath) ? formatSize(filesize($fullPath)) : '0 B',
                    'date' => @filemtime($fullPath) ? date("Y-m-d", filemtime($fullPath)) : '',
                    'thumbnail' => function_exists('getFileThumbnail') ? getFileThumbnail($fullPath, $ext) : '',
                    'dir' => function_exists('getTextDirection') ? getTextDirection($item) : 'auto'
                ];
            }
        }
    }
    
    return $result;
}

// دالة جديدة للتحقق من وجود ملفات مسموح بها في المجلد
function hasAllowedFiles($folderPath) {
    if (!is_dir($folderPath)) return false;
    
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folderPath, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $ext = strtolower($file->getExtension());
            if (in_array($ext, ALLOWED_EXTENSIONS)) {
                return true;
            }
        }
    }
    
    return false;
}

function detectContentType($folderPath) {
    // البحث عن الملفات داخل المجلد
    $files = scandir($folderPath);
    
    if($files){
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            
            $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            // تحديد نوع المحتوى بناءً على الامتدادات
            if (in_array($extension, ['mp3', 'wav', 'ogg', 'flac'])) {
                return 'audio';
            } elseif (in_array($extension, ['mp4', 'avi', 'mov', 'mkv'])) {
                return 'video';
            } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'txt'])) {
                return 'document';
            }
        }
    }
    
    // إذا لم يتم العثور على أنواع محددة، نعتبره مجلد عادي
    return 'folder';
}

// function scanDirectory($path) {
//     $result = ['folders' => [], 'files' => []];
    
//     if (!is_dir($path)) return $result;
    
//     $items = scandir($path);
//     $items = array_diff($items, ['.', '..']);
    
//     foreach ($items as $item) {
//         $fullPath = $path . '/' . $item;
        
//         if (is_dir($fullPath)) {
//             $subItems = array_diff(scandir($fullPath), ['.', '..']);
//             $result['folders'][] = [
//                 'name' => $item,
//                 'path' => $fullPath,
//                 'items_count' => count($subItems),
//                 'thumbnail' => findFolderThumbnail($fullPath)
//             ];
//         } else {
//             $ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
//             if (in_array($ext, ALLOWED_EXTENSIONS)) {
//                 $result['files'][] = [
//                     'name' => pathinfo($item, PATHINFO_FILENAME),
//                     'full_path' => $fullPath,
//                     'ext' => $ext,
//                     'size' => formatSize(filesize($fullPath)),
//                     'date' => date("Y-m-d", filemtime($fullPath)),
//                     'thumbnail' => getFileThumbnail($fullPath, $ext)
//                 ];
//             }
//         }
//     }
    
//     return $result;
// }

function findFolderThumbnail($folderPath) {

    $content=detectContentType($folderPath);
    // البحث عن أي صورة في المجلد الرئيسي
    $thumbs = glob($folderPath . '/*.{'.implode(',', THUMBNAIL_EXTENSIONS).'}', GLOB_BRACE);
    
    // إذا لم نجد أي صورة، نبحث في المجلدات الفرعية (مستوى واحد فقط)
    if (empty($thumbs)) {
        $subDirs = array_filter(glob($folderPath . '/*', GLOB_ONLYDIR), 'is_dir');
        foreach ($subDirs as $subDir) {
            $thumbs = glob($subDir . '/*.{'.implode(',', THUMBNAIL_EXTENSIONS).'}', GLOB_BRACE);
            if (!empty($thumbs)) {
                return $thumbs[0]; // أول صورة يتم العثور عليها
            }
        }
    }

    
    return !empty($thumbs) ? $thumbs[0] : DEFAULT_THUMBNAILS[$content];
}
function getFileThumbnail($filePath, $ext) {
    $folder = dirname($filePath);
    
    // البحث عن أي صورة في نفس المجلد أولاً
    $thumbs = glob($folder . '/*.{'.implode(',', THUMBNAIL_EXTENSIONS).'}', GLOB_BRACE);
    
    // تجاهل الصور الكبيرة (أكبر من 5MB)
    $thumbs = array_filter($thumbs, function($thumb) {
        return filesize($thumb) < 5 * 1024 * 1024;
    });
    
    // إذا وجدت صورة في المجلد، استخدمها
    if (!empty($thumbs)) {
        return $thumbs[0];
    }
    
    // إذا لم توجد صورة في المجلد، استخدم الصورة الافتراضية المناسبة لنوع الملف
    $ext = strtolower($ext);
    if (in_array($ext, ['mp3', 'wav', 'flac', 'aac', 'ogg', 'wma'])) {
        return DEFAULT_THUMBNAILS['audio'];
    } elseif (in_array($ext, ['mp4', 'avi', 'mkv', 'mov', 'flv', 'wmv', 'webm', 'ts'])) {
        return DEFAULT_THUMBNAILS['video'];
    } elseif ($ext === 'pdf') {
        return DEFAULT_THUMBNAILS['pdf'] ?? DEFAULT_THUMBNAILS['folder'];
    } elseif ($ext === 'apk') {
        return DEFAULT_THUMBNAILS['apk'] ?? DEFAULT_THUMBNAILS['folder'];
    } elseif ($ext === 'exe') {
        return DEFAULT_THUMBNAILS['exe'] ?? DEFAULT_THUMBNAILS['folder'];
    } elseif ($ext === 'url') {
        return DEFAULT_THUMBNAILS['url'] ?? DEFAULT_THUMBNAILS['folder'];
    } else {
        return DEFAULT_THUMBNAILS['folder'];
    }
}

function formatSize($bytes) {
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 1) . ' ج.ب';
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1) . ' م.ب';
    if ($bytes >= 1024) return number_format($bytes / 1024, 1) . ' ك.ب';
    return $bytes . ' بايت';
}

// function generateBreadcrumbs($currentPath) {
//     $breadcrumbs = '';
//     $paths = explode('/', trim($currentPath, '/'));
//     $accumulatedPath = '';
    
//     foreach (MEDIA_LIBRARIES as $path => $name) {
//         if (strpos($currentPath, $path) === 0) {
//             $breadcrumbs .= '<span class="breadcrumb-item">
//                 <a href="index.php?path=' . urlencode($path) . '" class="hover:text-primary transition">'
//                 . htmlspecialchars($name) . '</a></span>';
//             $accumulatedPath = $path;
//             break;
//         }
//     }
    
//     $remainingPaths = array_slice(explode('/', str_replace($accumulatedPath, '', $currentPath)), 1);
    
//     foreach ($remainingPaths as $dir) {
//         if (empty($dir)) continue;
        
//         $accumulatedPath .= '/' . $dir;
//         $breadcrumbs .= '<span class="breadcrumb-item">
//             <a href="index.php?path=' . urlencode($accumulatedPath) . '" class="hover:text-primary transition">'
//             . htmlspecialchars($dir) . '</a></span>';
//     }
    
//     return $breadcrumbs;
// }

function getMimeType($extension) {
    $mimeTypes = [
        'mp4'  => 'video/mp4',
        'avi'  => 'video/x-msvideo',
        'mkv'  => 'video/x-matroska',
        'mov'  => 'video/quicktime',
        'mp3'  => 'audio/mpeg',
        'flac' => 'audio/flac',
        'wav'  => 'audio/wav',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
         'pdf'  => 'application/pdf' // ✅ دعم ملفات PDF
		
    ];
    
    return $mimeTypes[strtolower($extension)] ?? 'application/octet-stream';
}

function generateBreadcrumbs($currentPath) {
    $breadcrumbs = '';
    $paths = explode('/', trim($currentPath, '/'));
    $accumulatedPath = '';
    $isFirst = true;
    
    foreach (MEDIA_LIBRARIES as $path => $name) {
        if (strpos($currentPath, $path) === 0) {
            if (!$isFirst) {
                $breadcrumbs .= '<span class="breadcrumb-item">/</span>';
            }
            $breadcrumbs .= '<span class="breadcrumb-item">
                <a href="index.php?path=' . urlencode($path) . '" class="hover:text-primary transition">'
                . htmlspecialchars($name['name']) . '</a></span>';
            $accumulatedPath = $path;
            $isFirst = false;
            break;
        }
    }
    
    $remainingPaths = array_slice(explode('/', str_replace($accumulatedPath, '', $currentPath)), 1);
    
    foreach ($remainingPaths as $dir) {
        if (empty($dir)) continue;
        
        $accumulatedPath .= '/' . $dir;
        $breadcrumbs .= '<span class="breadcrumb-item">/</span>';
        $breadcrumbs .= '<span class="breadcrumb-item">
            <a href="index.php?path=' . urlencode($accumulatedPath) . '" class="hover:text-primary transition">'
            . htmlspecialchars($dir) . '</a></span>';
    }
    
    return $breadcrumbs;
}
function getFileType($filePath) {
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    if (in_array($ext, ['mp4', 'mkv', 'avi', 'mov'])) return 'video';
    if (in_array($ext, ['mp3', 'wav', 'ogg', 'flac'])) return 'audio';
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) return 'image';
    if ($ext === 'pdf') return 'document';
    return 'other';
}

function debugDirectory($path) {
    echo "Scanning: " . $path . "\n";
    
    if (!is_dir($path)) {
        echo "ERROR: Not a directory\n";
        return;
    }
    
    $items = scandir($path);
    $items = array_diff($items, ['.', '..']);
    
    echo "Found " . count($items) . " items:\n";
    foreach ($items as $item) {
        $fullPath = $path . '/' . $item;
        echo "- " . $item . " (" . (is_dir($fullPath) ? 'Folder' : 'File') . ")\n";
    }
}