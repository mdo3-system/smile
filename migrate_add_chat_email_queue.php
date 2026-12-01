<?php
require_once __DIR__ . '/db_connect.php';

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS chat_email_queue (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            thread_type VARCHAR(64) NOT NULL,
            sender_role_group VARCHAR(32) NOT NULL,
            sender_id INT NOT NULL DEFAULT 0,
            message_text TEXT,
            send_after DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uniq_queue (project_id, thread_type, sender_role_group),
            KEY idx_send_after (send_after)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "[OK] chat_email_queue table is ready.\n";
} catch (Exception $e) {
    fwrite(STDERR, "Migration error: " . $e->getMessage() . "\n");
    exit(1);
}
