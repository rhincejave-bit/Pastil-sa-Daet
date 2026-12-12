<?php
// CLI migration runner. Usage (XAMPP shell): php tools/run_migration.php
// This is a convenience wrapper - the supported path is phpMyAdmin Import of
// db/migration_20261211_identity_fraud.sql. Both are UNTESTED: PHP/MySQL were
// not available in the development workspace.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line only.\n");
}

require __DIR__ . '/../db/pastil_db.php';

$sqlFile = __DIR__ . '/../db/migration_20261211_identity_fraud.sql';
if (!is_file($sqlFile)) {
    exit("ERROR: {$sqlFile} not found.\n");
}
$sql = file_get_contents($sqlFile);

// DDL in MySQL causes implicit commits, so a single transaction cannot make
// this atomic. Statements are split and run one at a time so the script
// reports exactly which statement failed and stops there.
// Split on ";\n" - none of the migration's string literals contain ";<newline>".
$statements = array_filter(array_map('trim', preg_split('/;\s*[\r\n]+/', $sql)));
$failed = 0;
foreach ($statements as $i => $stmt) {
    // Strip comment-only lines (starting with -- or #) from within each chunk.
    // Chunks carry the comment lines that precede their statement, so a chunk
    // must never be skipped just because it starts with a comment - only a
    // chunk that is entirely comments is empty.
    $sqlLines = preg_split('/\R/', $stmt);
    $sqlLines = array_filter($sqlLines, fn($line) => !preg_match('/^\s*(--|#)/', $line));
    $stmt = trim(implode("\n", $sqlLines));

    // Skip statements that were entirely comments
    if ($stmt === '') {
        continue;
    }
    try {
        $pdo->exec($stmt);
        echo "OK   [" . ($i + 1) . "] " . substr(preg_replace('/\s+/', ' ', $stmt), 0, 70) . "...\n";
    } catch (PDOException $e) {
        $failed++;
        echo "FAIL [" . ($i + 1) . "] " . substr(preg_replace('/\s+/', ' ', $stmt), 0, 70) . "...\n";
        echo "     " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo $failed === 0
    ? "SUCCESS: all statements executed. Run the verification queries from the migration file.\n"
    : "Finished with {$failed} failure(s).\n";
