<?php
$pdo = new PDO("mysql:host=localhost;dbname=pastil_db", "root", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$stmt = $pdo->query("SELECT id, username, email, email_verified FROM users");
$rows = $stmt->fetchAll();
foreach ($rows as $row) { echo $row['username'] . ' - ' . $row['email'] . ' - verified=' . ($row['email_verified'] ? '1' : '0') . PHP_EOL; }
?>