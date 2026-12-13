<?php
$pdo = new PDO("mysql:host=localhost;dbname=pastil_db", "root", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$stmt = $pdo->query("SELECT id, username, email, email_verified FROM users WHERE username='testverify2'");
$row = $stmt->fetch();
if ($row) {
    echo "User: " . $row["username"] . ", Email: " . $row["email"] . ", Verified: " . ($row["email_verified"] ? "1" : "0") . PHP_EOL;
} else {
    echo "User not found\n";
}
?>