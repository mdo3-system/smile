<?php
// cron_chat_notify.php
// チャット入力後10分間（最後の入力から10分後）にメール通知を送信するバッチスクリプト

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

ensureChatEmailQueueTable($pdo);

$stmt = $pdo->query("SELECT * FROM chat_email_queue WHERE send_after <= NOW() ORDER BY send_after ASC LIMIT 50");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sentCount = 0;
foreach ($rows as $row) {
    // 処理直前に新しい入力で上書きされていないか updated_at 一致でロック的に削除
    $stmtDel = $pdo->prepare("DELETE FROM chat_email_queue WHERE id = :id AND updated_at = :upd");
    $stmtDel->execute([
        'id' => $row['id'],
        'upd' => $row['updated_at'],
    ]);
    if ($stmtDel->rowCount() === 0) {
        continue;
    }

    sendChatEmailNotificationNow(
        (int)$row['project_id'],
        (int)$row['sender_id'],
        $row['sender_role_group'],
        $row['thread_type'],
        (string)($row['message_text'] ?? ''),
        $pdo
    );
    $ts = date('Y-m-d H:i:s');
    echo "[{$ts}] Dispatched project_id={$row['project_id']} thread={$row['thread_type']} sender_role={$row['sender_role_group']} sender_id={$row['sender_id']}\n";
    $sentCount++;
}

if (php_sapi_name() === 'cli' && $sentCount > 0) {
    $ts = date('Y-m-d H:i:s');
    echo "[{$ts}] cron_chat_notify completed. Sent {$sentCount} queued notifications.\n";
}
