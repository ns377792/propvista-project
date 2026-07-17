<?php
// TEMPORARY FILE — password reset karne ke liye. Use karne ke baad turant DELETE kar dena.
require __DIR__ . '/db.php';

$newPassword = 'propvista2024'; // yahan apna naya password likh sakte ho

$hash = password_hash($newPassword, PASSWORD_DEFAULT);
pv_db()->prepare("UPDATE admin_creds SET password_hash = ? WHERE id = 1")->execute([$hash]);

echo "Password reset ho gaya! Naya password: " . htmlspecialchars($newPassword);
echo "<br><strong style='color:red'>Ab is file ko turant DELETE kar do, warna koi bhi ye URL khol ke password reset kar sakta hai.</strong>";