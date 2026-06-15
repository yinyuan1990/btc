<?php

// 简单的图片上传端点
// 必须在任何输出之前设置CORS头
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Max-Age: 86400'); // 缓存预检请求24小时
header('Content-Type: application/json; charset=utf-8');

// 处理OPTIONS预检请求
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['code' => 1, 'message' => 'Method not allowed']);
    exit;
}

if (!isset($_FILES['image'])) {
    http_response_code(400);
    echo json_encode(['code' => 1, 'message' => '请选择图片文件']);
    exit;
}

$file = $_FILES['image'];

// 验证文件大小（最大5MB）
if ($file['size'] > 5 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode(['code' => 1, 'message' => '图片大小不能超过5MB']);
    exit;
}

// 验证文件类型
$allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!in_array($mimeType, $allowedTypes)) {
    http_response_code(400);
    echo json_encode(['code' => 1, 'message' => '只支持 jpg, jpeg, png, gif, webp 格式的图片']);
    exit;
}

// 获取文件扩展名
$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
    $extension = 'jpg';
}

// 生成文件名
$filename = date('YmdHis') . '_' . uniqid() . '.' . $extension;

// 创建上传目录
$uploadDir = __DIR__ . '/../storage/app/public/chat/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// 移动文件
$targetPath = $uploadDir . $filename;
if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    http_response_code(500);
    echo json_encode(['code' => 1, 'message' => '文件上传失败']);
    exit;
}

// 生成访问URL
$url = 'http://localhost:8000/storage/chat/' . $filename;

// 记录日志
$logFile = __DIR__ . '/../storage/logs/upload.log';
$logDir = dirname($logFile);
if (!is_dir($logDir)) {
    mkdir($logDir, 0755, true);
}
file_put_contents($logFile, date('Y-m-d H:i:s') . " - Upload success: $url\n", FILE_APPEND);

echo json_encode([
    'code' => 0,
    'message' => '上传成功',
    'data' => [
        'url' => $url,
        'path' => 'chat/' . $filename,
    ],
]);
