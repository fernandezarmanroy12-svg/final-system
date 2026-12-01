<?php
require_once '../config.php';
$stmt = $pdo->query("SELECT id, title, description, image_path, lat, lng FROM map_images ORDER BY uploaded_at DESC");
$images = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($images as &$img) {
    $img['imageDataUrl'] = $img['image_path']; // frontend expects full URL
}
echo json_encode($images);
?>