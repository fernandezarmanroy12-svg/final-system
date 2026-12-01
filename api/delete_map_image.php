<?php
require_once '../config.php';
if (!isAdmin()) { http_response_code(403); exit; }
$data = json_decode(file_get_contents('php://input'), true);
$id = $data['id'] ?? 0;
// also delete file from disk
$stmt = $pdo->prepare("SELECT image_path FROM map_images WHERE id = ?");
$stmt->execute([$id]);
$img = $stmt->fetch();
if ($img && file_exists('../' . $img['image_path'])) {
    unlink('../' . $img['image_path']);
}
$pdo->prepare("DELETE FROM map_images WHERE id = ?")->execute([$id]);
echo json_encode(['success' => true]);
?>