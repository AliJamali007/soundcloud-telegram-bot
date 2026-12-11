<?php
// One-off import of user ids. Run from the command line: php scripts/import-users.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
include __DIR__ . '/../webhook/database.php';
try {
    
    
    $file = fopen(__DIR__ . '/../storage/ids.txt', 'r');
    if (!$file) {
        die("Could not open the file.");
    }

    $stmt = $pdo->prepare("INSERT IGNORE INTO users (userid) VALUES (:id)");

    while (($line = fgets($file)) !== false) {
        $telegram_id = trim($line);
        if (is_numeric($telegram_id)) {
            $stmt->execute(['id' => $telegram_id]);
        }
    }

    fclose($file);
    echo "Done importing.";

} catch (PDOException $e) {
    echo "Database error: " . $e->getMessage();
}