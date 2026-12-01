<?php
$ch = curl_init('http://localhost/memorial_life/api/get_members.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
// Need to mock admin session
// Wait, get_members.php checks isAdmin() which checks $_SESSION['role'] === 'admin'
?>
