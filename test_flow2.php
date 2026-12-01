<?php
$data = [
    'firstName' => 'Fresh',
    'lastName' => 'User',
    'email' => 'freshuser_' . rand(1000, 9999),
    'password' => 'password123',
    'cellphone' => '09171234567',
    'dateOfBirth' => '1990-01-01',
    'termsAccepted' => true,
    'beneficiaries' => [
        [
            'firstName' => 'Ben',
            'lastName' => 'User',
            'dateOfBirth' => '1990-01-01'
        ]
    ]
];

$ch = curl_init('http://localhost/memorial_life/api/register.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$response = curl_exec($ch);
curl_close($ch);

echo "Register Response: " . $response . "\n";
?>
