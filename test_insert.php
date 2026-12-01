<?php
require_once 'config.php';
try {
    $stmt = $pdo->prepare("INSERT INTO users (member_id, first_name, last_name, middle_name, nickname, sex, civil_status, contact, cellphone, date_of_birth, gmail, address, residence_purok, residence_barangay, residence_mun_city, residence_province, birth_place_purok, birth_place_barangay, birth_place_mun_city, birth_place_province, payor_name, religion, collection_address, occupation, valid_id_no, plan_holder_contact, beneficiary_contact, membership_date, contestability_end, insurance_avail_date, beneficiary, membership_type, preferred_payment_method, entry_amount, status, username, password, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'regular', ?, ?, 'pending', ?, ?, 'member')");
    $stmt->execute(['M-12345', 'John', 'Doe', 'M', 'Johnny', 'Male', 'Single', '09171234567', '09171234567', '1990-01-01', '', 'Address', 'P1', 'B1', 'C1', 'P1', 'P1', 'B1', 'C1', 'P1', 'Payor', 'Rel', 'Coll', 'Occ', '123', '09171234567', '09171234567', '2024-01-01', '2025-01-01', '2024-01-01', 'Ben', 'cash', 200, 'testuser', 'pass', 'member']);
    file_put_contents('test_log.txt', "Success");
} catch (Exception $e) {
    file_put_contents('test_log.txt', "Error: " . $e->getMessage());
}
?>
