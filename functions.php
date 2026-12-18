<?php
// functions.php
define('SYSTEM_VERSION', 'v1.6.90');






// ==========================================
// 1. 各種マスターデータ定義（プルダウンの選択肢等）
// ==========================================
$status_options = [
    'quote_req' => '見積依頼', 
    'quote_sent' => '見積送付済 / 依頼検討中', 
    'doc_submitted' => '図書提出済 / 確認中', 
    'primary_prep' => '一次回答準備中', 
    'contracted' => '受注済', 
    'structural_dwg' => '申請図書作成中', 
    'submission' => '審査・待機', 
    'submitting' => '審査・待機',
    'correction' => '補正対応中', 
    'completed' => '完了'
];

$wood_opts = ['ヒノキKD', 'ﾍﾞｲﾂｶﾞKD', 'スギKD', 'ﾍﾞｲﾏﾂKD', 'ｽﾌﾟﾙｰｽKD', 'WWKD', 'E65-F255', 'E95-F315', 'E105-F300', 'E95-F285', 'その他'];
$sz_main = ['□105', '□120', 'その他']; 
$sz_obiki_opts = ['□90', '□105', '□120', 'その他']; 
$sz_sub = ['□90', '□105', '□120', 'その他']; 
$sz_taruki_opts = ['45×45', '45×60', 'その他'];
$menzai_opts = ['構造用合板', '構造用MDF', '構造用パーティクルボード', 'その他']; 
$suichi_opts = ['30×90', '45×90', '90×90', '使用不可']; 
$hardware_opts = ['Z金物', 'その他'];

// 図書カテゴリの目的別細分化定義
$money_categories = [
    'est_initial' => '初期 御見積書', 'est_post' => '本見積 御見積書', 'est_add' => '追加 御見積書', 'inv_primary' => '一次回答 請求書', 'inv_final' => '最終 御請求書'
];
$file_categories_left_pdf = [
    'pdf_plan' => '見積用PDF (平面図)', 'pdf_elevation' => '見積用PDF (立面図)', 'pdf_layout' => '見積用PDF (配置図)', 'pdf_section' => '見積用PDF (矩計図 ※必要時)', 'pdf_cross_section' => '見積用PDF (断面図 ※必要時)'
];
$file_categories_left_cad = [
    'cad_layout' => '配置図',
    'cad_plan_1f' => '1F平面図',
    'cad_plan_2f' => '2F平面図',
    'cad_plan_3f' => '3F平面図',
    'cad_plan_ph' => 'PH平面図',
    'cad_plan_rf' => 'RF平面図',
    'cad_elevation' => '立面図',
    'cad_section' => '矩計図',
    'cad_cross_section' => '断面図',
    'app_doc' => '確認申請書（2〜5面）',
    'soil_report' => '地盤調査報告書',
    'soil_impr' => '地盤改良設計書',
    'pdf_precut' => 'プレカット図等',
    'spec_wall_doc' => '大臣認定耐力壁の資料',
    'spec_hw_doc' => '金物資料',
    'road_data' => '道路の資料（天空率用）',
    'true_north' => '真北の資料（天空率用）',
    'spec_doc' => '仕様書（外皮用）',
    'insulation_data' => '断熱材資料',
    'sash_data' => 'サッシ・玄関ドア仕様',
    'ventilation_data' => '24時間換気計算図書',
    'equip_data' => '設備機器カタログ'
];
$file_categories_center = [
    'standard_dwg' => '構造標準図', 'safety_cert' => '安全証明書', 'calc_doc' => '構造計算書', 'structural_dwg' => '構造図一式', 'qa_doc' => '疑義照会・回答書', 'correction_doc' => '補正・指示図書', 'other' => 'その他参考資料'
];


// ==========================================
// 2. スケジュール（営業日・月）計算ロジック
// ==========================================
function addBusinessDays($dateStr, $days) {
    if (!$dateStr) return '';
    $date = new DateTime($dateStr);
    $added = 0;
    while ($added < $days) {
        $date->modify('+1 day');
        $dayOfWeek = (int)$date->format('N'); // 1:月 ～ 7:日
        if ($dayOfWeek !== 3 && $dayOfWeek !== 7) { $added++; } // 水曜(3)と日曜(7)をスキップ
    }
    return $date->format('Y-m-d');
}

function addMonths($dateStr, $months) {
    if (!$dateStr) return '';
    $date = new DateTime($dateStr);
    $date->modify("+$months month");
    return $date->format('Y-m-d');
}

// ==========================================
// 3. スケジュール共通定義（管理者・依頼主で共用）
// ==========================================

/**
 * 依頼種別に応じた一次回答までの営業日数を返す
 */
function getScheduleBaseDays(array $project_info): int {
    $req_permit      = (int)($project_info['req_permit']      ?? 0);
    $req_wall        = (int)($project_info['req_wall']        ?? 0);
    $req_skin        = (int)($project_info['req_skin']        ?? 0);
    $req_sky         = (int)($project_info['req_sky']         ?? 0);
    $req_opt_kisohari = (int)($project_info['req_opt_kisohari'] ?? 0);

    if ($req_permit || $req_opt_kisohari) return 12;
    if ($req_wall)                         return 7;
    if ($req_skin || $req_sky)             return 10;
    return 12; // デフォルト
}

/**
 * スケジュールステップ定義を返す（FIXED_LOGIC.md §5 準拠）
 * @param int $base_days 一次回答までの営業日数
 * @param bool $is_koyou_or_kisohari 許容応力度設計または基礎・横架材計算であるか
 */
function getScheduleSteps(int $base_days, bool $is_koyou_or_kisohari = false): array {
    $dwg_days = $is_koyou_or_kisohari ? 7 : 4;
    return [
        ['name' => '設計図書の受領',                 'actor' => 'client',   'desc' => '開始時',                    'days' => 0,         'type' => 'base'],
        ['name' => '着手基準日 (一次回答)',           'actor' => 'designer', 'desc' => "{$base_days}営業日程度",    'days' => $base_days,'type' => 'biz'],
        ['name' => '一次回答（構造計算・図面初回提示）', 'actor' => 'designer', 'desc' => '着手から7〜10営業日',       'days' => 10,        'type' => 'biz'],
        ['name' => '一次回答CB',                     'actor' => 'client',   'desc' => '初回提示から4営業日',        'days' => 4,         'type' => 'biz'],
        ['name' => '中間金（50％）のご入金',           'actor' => 'client',   'desc' => '一次回答CB確定後',            'days' => 0,         'type' => 'biz'],
        ['name' => '構造図UP',                       'actor' => 'designer', 'desc' => "中間金確認後から{$dwg_days}営業日", 'days' => $dwg_days, 'type' => 'biz'],
        ['name' => '構造図CB',                       'actor' => 'client',   'desc' => "構造図UPから{$dwg_days}営業日",    'days' => $dwg_days, 'type' => 'biz'],
        ['name' => '修正図面UP',                      'actor' => 'designer', 'desc' => 'CB確認から3営業日',          'days' => 3,         'type' => 'biz'],
        ['name' => '申請図書一式UP',                  'actor' => 'designer', 'desc' => '修正UPから3営業日',          'days' => 3,         'type' => 'biz'],
        ['name' => '質疑・審査待機',                  'actor' => 'wait',     'desc' => '確認機関の審査',             'days' => 30,        'type' => 'cal'],
        ['name' => '補正対応',                        'actor' => 'designer', 'desc' => '質疑受領から7営業日',        'days' => 7,         'type' => 'biz'],
        ['name' => '残金のご精算',                    'actor' => 'client',   'desc' => '完了後7日以内',              'days' => 7,         'type' => 'cal'],
    ];
}

function getScheduleStepsWall(int $base_days): array {
    return [
        ['name' => '設計図書の受領',         'actor' => 'client',   'desc' => '開始時',                    'days' => 0,         'type' => 'base'],
        ['name' => '着手基準日 (一次回答)',   'actor' => 'designer', 'desc' => "{$base_days}営業日程度",    'days' => $base_days,'type' => 'biz'],
        ['name' => '壁量計算・図面 初回提示', 'actor' => 'designer', 'desc' => '着手から7〜10営業日',       'days' => 10,        'type' => 'biz'],
        ['name' => '壁量計算図CB (内容確認)', 'actor' => 'client',   'desc' => '初回提示から4営業日',        'days' => 4,         'type' => 'biz'],
        ['name' => '中間金（50％）のご入金',   'actor' => 'client',   'desc' => '壁量図CB確定後',             'days' => 0,         'type' => 'biz'],
        ['name' => '申請図書一式UP',          'actor' => 'designer', 'desc' => '中間金確認後から3営業日',    'days' => 3,         'type' => 'biz'],
        ['name' => '質疑・審査待機',          'actor' => 'wait',     'desc' => '確認機関の審査',             'days' => 30,        'type' => 'cal'],
        ['name' => '補正対応',                'actor' => 'designer', 'desc' => '質疑受領から7営業日',        'days' => 7,         'type' => 'biz'],
        ['name' => '残金のご精算',            'actor' => 'client',   'desc' => '完了後7日以内',              'days' => 7,         'type' => 'cal'],
    ];
}

function getScheduleStepsSkin(int $base_days): array {
    return [
        ['name' => '設計図書の受領',         'actor' => 'client',   'desc' => '開始時',                    'days' => 0,         'type' => 'base'],
        ['name' => '着手基準日 (一次回答)',   'actor' => 'designer', 'desc' => "{$base_days}営業日程度",    'days' => $base_days,'type' => 'biz'],
        ['name' => '外皮計算初回提示',        'actor' => 'designer', 'desc' => '着手から7〜10営業日',       'days' => 10,        'type' => 'biz'],
        ['name' => '外皮計算図CB (内容確認)', 'actor' => 'client',   'desc' => '初回提示から4営業日',        'days' => 4,         'type' => 'biz'],
        ['name' => '中間金（50％）のご入金',   'actor' => 'client',   'desc' => '外皮図CB確定後',             'days' => 0,         'type' => 'biz'],
        ['name' => '申請図書一式UP',          'actor' => 'designer', 'desc' => '中間金確認後から3営業日',    'days' => 3,         'type' => 'biz'],
        ['name' => '質疑・審査待機',          'actor' => 'wait',     'desc' => '確認機関の審査',             'days' => 30,        'type' => 'cal'],
        ['name' => '補正対応',                'actor' => 'designer', 'desc' => '質疑受領から7営業日',        'days' => 7,         'type' => 'biz'],
        ['name' => '残金のご精算',            'actor' => 'client',   'desc' => '完了後7日以内',              'days' => 7,         'type' => 'cal'],
    ];
}

function getScheduleStepsSky(int $base_days): array {
    return [
        ['name' => '設計図書の受領',         'actor' => 'client',   'desc' => '開始時',                    'days' => 0,         'type' => 'base'],
        ['name' => '着手基準日 (一次回答)',   'actor' => 'designer', 'desc' => "{$base_days}営業日程度",    'days' => $base_days,'type' => 'biz'],
        ['name' => '天空率初回提示',          'actor' => 'designer', 'desc' => '着手から7〜10営業日',       'days' => 10,        'type' => 'biz'],
        ['name' => '中間金（50％）のご入金',   'actor' => 'client',   'desc' => '初回提示確定後',             'days' => 0,         'type' => 'biz'],
        ['name' => '申請図書一式UP',          'actor' => 'designer', 'desc' => '中間金確認後から3営業日',    'days' => 3,         'type' => 'biz'],
        ['name' => '質疑・審査待機',          'actor' => 'wait',     'desc' => '確認機関の審査',             'days' => 30,        'type' => 'cal'],
        ['name' => '補正対応',                'actor' => 'designer', 'desc' => '質疑受領から7営業日',        'days' => 7,         'type' => 'biz'],
        ['name' => '残金のご精算',            'actor' => 'client',   'desc' => '完了後7日以内',              'days' => 7,         'type' => 'cal'],
    ];
}

/**
 * 見積時受領図面のカテゴリ定義
 */
function getEstimatePdfCategories(): array {
    return [
        'pdf_plan'      => '平面図',
        'pdf_elevation' => '立面図',
        'pdf_layout'    => '配置図',
        'pdf_section'   => '矩計図',
        'pdf_area_calc' => '求積図',
    ];
}


// ==========================================
// 3. Email送信ロジック
// ==========================================
function sendSystemEmail($to, $subject, $body) {
    if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // 宛先アドレスの通知が有効か確認
    global $pdo;
    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT email_notification_enabled FROM users WHERE email = :email LIMIT 1");
            $stmt->execute(['email' => $to]);
            $row = $stmt->fetch();
            if ($row && intval($row['email_notification_enabled']) === 0) {
                return true; // 通知無効のため送信スキップ (成功扱い)
            }
        } catch (Exception $e) {
            // エラー時はフォールバックで通常送信を許可
        }
    }

    // UTF-8メールを正しく送信するため mb_language("uni") を使用（"Japanese" だと ISO-2022-JP 変換され UTF-8 ヘッダと矛盾する）
    mb_language("uni");
    mb_internal_encoding("UTF-8");
    
    $fromAddress = "system@thanks.work";
    $fromName = "木造住宅設計サポート";
    $encodedFromName = mb_encode_mimeheader($fromName, "UTF-8", "B");

    $headers = "From: {$encodedFromName} <{$fromAddress}>\r\n";
    $headers .= "Reply-To: info@thanks.work\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $headers .= "Content-Transfer-Encoding: 8bit\r\n";
    $headers .= "X-Mailer: SystemMail/1.0";
    
    // -f パラメータで Envelope From (Return-Path) を明示し、SPF/DMARC 認証を PASS させて迷惑メール隔離を防止
    $additionalParams = "-f " . $fromAddress;
    $ok = mb_send_mail($to, $subject, $body, $headers, $additionalParams);
    if (!$ok) {
        error_log("sendSystemEmail failed: to={$to}, subject={$subject}");
    }
    return $ok;
}


/**
 * 指定されたユーザーIDの会社（親および紐づく全子ユーザー）のメールアドレスのうち、
 * メール通知がONのものを配列で取得する
 */
function getCompanyNotificationEmails($userId, $pdo) {
    if (!$pdo) return [];
    try {
        $stmtParent = $pdo->prepare("SELECT id, parent_id FROM users WHERE id = :uid");
        $stmtParent->execute(['uid' => $userId]);
        $row = $stmtParent->fetch();
        if (!$row) return [];
        
        $parentId = $row['parent_id'] ?: $row['id'];
        
        // 1. 同一会社内の登録ユーザーメール（通知ON）を取得
        $stmtEmails = $pdo->prepare("
            SELECT email FROM users 
            WHERE (id = :pid_1 OR parent_id = :pid_2)
            AND email_notification_enabled = 1
            AND email IS NOT NULL AND email != ''
        ");
        $stmtEmails->execute([
            'pid_1' => $parentId,
            'pid_2' => $parentId
        ]);
        $emails = $stmtEmails->fetchAll(PDO::FETCH_COLUMN) ?: [];
        
        // 2. 追加の通知先メールアドレス（通知ONのユーザーに紐づくもの）を取得
        $stmtAdd = $pdo->prepare("
            SELECT email FROM user_notification_emails 
            WHERE user_id IN (
                SELECT id FROM users 
                WHERE (id = :pid_1 OR parent_id = :pid_2)
                AND email_notification_enabled = 1
            )
            AND email IS NOT NULL AND email != ''
        ");
        $stmtAdd->execute([
            'pid_1' => $parentId,
            'pid_2' => $parentId
        ]);
        $add_emails = $stmtAdd->fetchAll(PDO::FETCH_COLUMN) ?: [];
        
        $result = array_unique(array_merge($emails, $add_emails));
        return array_values($result);
    } catch (Exception $e) {
        return [];
    }
}

/**
 * 全管理者（role = 'admin'）のメールアドレスのうち、通知がONのものを配列で取得する
 */
function getAdminNotificationEmails($pdo) {
    if (!$pdo) return [];
    try {
        // 1. 通知ONの管理者の登録メールを取得
        $stmt = $pdo->query("
            SELECT email FROM users 
            WHERE role = 'admin'
            AND email_notification_enabled = 1
            AND email IS NOT NULL AND email != ''
        ");
        $emails = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        
        // 2. 追加の通知先メールアドレスを取得
        $stmtAdd = $pdo->query("
            SELECT email FROM user_notification_emails 
            WHERE user_id IN (
                SELECT id FROM users 
                WHERE role = 'admin'
                AND email_notification_enabled = 1
            )
            AND email IS NOT NULL AND email != ''
        ");
        $add_emails = $stmtAdd->fetchAll(PDO::FETCH_COLUMN) ?: [];
        
        $result = array_unique(array_merge($emails, $add_emails));
        return array_values($result);
    } catch (Exception $e) {
        return [];
    }
}

function ensureChatEmailQueueTable($pdo) {
    static $checked = false;
    if ($checked || !$pdo) return;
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
        $checked = true;
    } catch (Exception $e) {
        // ignore
    }
}

/**
 * チャット新着メッセージのメール通知を予約する（最後の入力から10分後に送信）
 * $immediate = true の場合は即時送信を行う
 */
function sendChatEmailNotification($projectId, $senderId, $senderRole, $threadType, $messageText, $pdo = null, $immediate = false) {
    if (!$pdo) {
        global $pdo;
    }
    if (!$pdo) return;

    if ($immediate) {
        sendChatEmailNotificationNow($projectId, $senderId, $senderRole, $threadType, $messageText, $pdo);
        return;
    }

    try {
        if ($senderId) {
            $stmtSender = $pdo->prepare("SELECT role FROM users WHERE id = :uid LIMIT 1");
            $stmtSender->execute(['uid' => (int)$senderId]);
            $dbRole = $stmtSender->fetchColumn();
            if (!empty($dbRole)) {
                $senderRole = $dbRole;
            }
        }
        $roleGroup = in_array($senderRole, ['admin', 'accountant'], true) ? 'admin' : ($senderRole ?: 'client');
        $msg = trim((string)$messageText) !== '' ? (string)$messageText : '（ファイルが送信されました）';

        // トランザクション内でのDDL(CREATE TABLE)による暗黙COMMITを防ぐため、ここではDMLのみ実行
        $stmtQ = $pdo->prepare("
            INSERT INTO chat_email_queue (project_id, thread_type, sender_role_group, sender_id, message_text, send_after, updated_at)
            VALUES (:pid, :thread, :rgroup, :sid, :msg, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())
            ON DUPLICATE KEY UPDATE
                sender_id = VALUES(sender_id),
                message_text = VALUES(message_text),
                send_after = DATE_ADD(NOW(), INTERVAL 10 MINUTE),
                updated_at = NOW()
        ");
        $stmtQ->execute([
            'pid'    => (int)$projectId,
            'thread' => (string)$threadType,
            'rgroup' => $roleGroup,
            'sid'    => (int)$senderId,
            'msg'    => $msg,
        ]);
    } catch (Exception $e) {
        error_log("Queue chat email failed, falling back to immediate send: " . $e->getMessage());
        sendChatEmailNotificationNow($projectId, $senderId, $senderRole, $threadType, $messageText, $pdo);
    }
}

/**
 * チャット新着メッセージのメール通知を即時送信する（双方向・Cronおよび即時通知用）
 */
function sendChatEmailNotificationNow($projectId, $senderId, $senderRole, $threadType, $messageText, $pdo = null) {
    if (!$pdo) {
        global $pdo;
    }
    if (!$pdo) return;
    try {
        // 送信者IDから真のロール・送信者名をDBより安全に補正取得（セッション欠落・不一致対策）
        $senderName = "依頼主";
        if ($senderId) {
            $stmtSender = $pdo->prepare("SELECT role, company_name, contact_name FROM users WHERE id = :uid LIMIT 1");
            $stmtSender->execute(['uid' => (int)$senderId]);
            $senderUser = $stmtSender->fetch(PDO::FETCH_ASSOC);
            if ($senderUser) {
                if (!empty($senderUser['role'])) {
                    $senderRole = $senderUser['role'];
                }
                $senderName = trim(($senderUser['company_name'] ?? '') . ' ' . ($senderUser['contact_name'] ?? '')) ?: "依頼主";
            }
        }
        $isSenderAdminSide = in_array($senderRole, ['admin', 'accountant'], true);

        // プロジェクト名と依頼主会社IDを取得
        $stmtProj = $pdo->prepare("SELECT project_name, client_id FROM projects WHERE id = :pid");
        $stmtProj->execute(['pid' => (int)$projectId]);
        $project = $stmtProj->fetch(PDO::FETCH_ASSOC);
        if (!$project) return;
        
        $project_name = $project['project_name'];
        $client_company_id = $project['client_id'];

        // スレッドタイプが依頼主⇄管理者チャット（client_admin...）の場合
        if (strpos($threadType, 'client_admin') === 0 || $threadType === 'client_admin') {
            // 送信者が管理者・経理 ➔ 依頼主（全スタッフ）に通知
            if ($isSenderAdminSide) {
                $emails = getCompanyNotificationEmails($client_company_id, $pdo);
                if (!empty($emails)) {
                    $subject = "【設計サポート】案件「{$project_name}」に新着メッセージがあります";
                    $body  = "案件「{$project_name}」にて、担当者から新着メッセージが届きました。\n\n";
                    $body .= "送信メッセージ:\n{$messageText}\n\n";
                    $body .= "▼ダッシュボードでご確認ください\n";
                    $body .= "https://system.thanks.work/project_detail.php?id={$projectId}\n\n";
                    $body .= "------\n";
                    $body .= "※このメールに返信いただいてもお返事できません。担当: 菅原 070-8305-8480（SMS可）";
                    
                    foreach ($emails as $email) {
                        if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            sendSystemEmail($email, $subject, $body);
                        }
                    }
                }
            }
            // 送信者が依頼主 ➔ 管理者（全管理者）に通知
            elseif ($senderRole === 'client') {
                $admin_emails = getAdminNotificationEmails($pdo);
                if (!empty($admin_emails)) {
                    $subject = "【設計サポート】{$senderName}様から新着メッセージがあります（{$project_name}）";
                    $body  = "案件「{$project_name}」にて、{$senderName}様から新着メッセージが届きました。\n\n";
                    $body .= "送信メッセージ:\n{$messageText}\n\n";
                    $body .= "▼管理者用案件詳細で確認する:\n";
                    $body .= "https://system.thanks.work/project_detail.php?id={$projectId}\n\n";
                    $body .= "------\n";
                    $body .= "※このメールに返信いただいてもお返事できません。";
                    
                    foreach ($admin_emails as $admin_email) {
                        if ($admin_email && filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
                            sendSystemEmail($admin_email, $subject, $body);
                        }
                    }
                }
            }
        }
        // スレッドタイプが協力業者⇄管理者チャット（sub_admin）の場合
        elseif ($threadType === 'sub_admin') {
            // 送信者が管理者・経理 ➔ 協力業者（全スタッフ）に通知
            if ($isSenderAdminSide) {
                $stmtSubId = $pdo->prepare("SELECT subcontractor_id FROM subcontractor_orders WHERE project_id = :pid ORDER BY id DESC LIMIT 1");
                $stmtSubId->execute(['pid' => (int)$projectId]);
                $sub_id = $stmtSubId->fetchColumn();

                if ($sub_id) {
                    $sub_emails = getCompanyNotificationEmails($sub_id, $pdo);
                    if (!empty($sub_emails)) {
                        foreach ($sub_emails as $sub_email) {
                            if ($sub_email && filter_var($sub_email, FILTER_VALIDATE_EMAIL)) {
                                $subject = "【設計サポート】案件「{$project_name}」に新着メッセージがあります";
                                $body  = "案件「{$project_name}」にて、管理者から新着メッセージが届きました。\n\n";
                                $body .= "送信メッセージ:\n{$messageText}\n\n";
                                $body .= "▼協力業者用ポータルで確認する:\n";
                                $body .= "https://system.thanks.work/subcontractor_portal.php?id={$projectId}\n\n";
                                $body .= "------\n";
                                $body .= "※このメールに返信いただいてもお返事できません。";
                                sendSystemEmail($sub_email, $subject, $body);
                            }
                        }
                    }
                }
            }
            // 送信者が協力業者 ➔ 管理者（全管理者）に通知
            elseif ($senderRole === 'subcontractor') {
                $admin_emails = getAdminNotificationEmails($pdo);
                if (!empty($admin_emails)) {
                    $subject = "【設計サポート】{$senderName}様（協力業者）から新着メッセージがあります（{$project_name}）";
                    $body  = "案件「{$project_name}」にて、{$senderName}様（協力業者）からメッセージが届きました。\n\n";
                    $body .= "送信メッセージ:\n{$messageText}\n\n";
                    $body .= "▼管理者用案件詳細で確認する:\n";
                    $body .= "https://system.thanks.work/project_detail.php?id={$projectId}\n\n";
                    $body .= "------\n";
                    $body .= "※このメールに返信いただいてもお返事できません。";

                    foreach ($admin_emails as $admin_email) {
                        if ($admin_email && filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
                            sendSystemEmail($admin_email, $subject, $body);
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {
        error_log("Failed to send chat email notification: " . $e->getMessage());
    }
}


// ==========================================
// 4. UI（HTML要素）描画用パーツ関数
// ==========================================
function renderOptions($optionsArray, $currentValue) {
    $sel_empty = ($currentValue === '') ? 'selected' : ''; 
    echo "<option value=\"\" $sel_empty>--- 未選択 ---</option>";
    $is_other = !in_array($currentValue, $optionsArray) && $currentValue !== '';
    foreach ($optionsArray as $opt) { 
        $sel = ($currentValue === $opt || ($is_other && $opt === 'その他')) ? 'selected' : ''; 
        echo "<option value=\"$opt\" $sel>$opt</option>"; 
    }
}

function checkOther($optionsArray, $currentValue) { 
    return (!in_array($currentValue, $optionsArray) && $currentValue !== '') ? htmlspecialchars($currentValue, ENT_QUOTES) : ''; 
}

function renderFileSlot($c_key, $c_label, $latest_files, $project_id) {
    $latest = null; 
    foreach ($latest_files as $lf) { 
        if ($lf['file_category'] === $c_key) { $latest = $lf; break; } 
    }
    echo '<div class="file-slot"><div style="flex: 1;"><div class="file-slot-title">'.$c_label.'</div><div class="file-slot-info">';
    if ($latest) {
        $download_url = htmlspecialchars($latest['drive_file_id'], ENT_QUOTES);
        if (strpos($latest['drive_file_id'], 'uploads/') !== 0 && !empty($latest['drive_file_id'])) {
            $download_url = 'https://drive.google.com/file/d/' . htmlspecialchars($latest['drive_file_id'], ENT_QUOTES) . '/view?usp=drivesdk';
        }
        echo '<a href="'.$download_url.'" target="_blank" style="text-decoration:none; color:#0056b3; font-weight:bold;">📄 '.htmlspecialchars($latest['file_name'], ENT_QUOTES).' <span class="badge" style="background:#28a745; color:white; margin-left:5px;">V'.$latest['version'].'</span></a>';
    } else { 
        echo '<span style="color:#999; font-size:11px;">未登録</span>'; 
    }
    echo '</div></div><div>';
    echo '<form action="project_detail.php?id='.$project_id.'" method="POST" enctype="multipart/form-data" style="margin:0;">';
    echo '<input type="hidden" name="file_category" value="'.$c_key.'">';
    echo '<input type="file" name="upload_file" onchange="this.form.submit()" style="display:none;" id="btn_f_'.$c_key.'">';
    echo '<button type="button" onclick="document.getElementById(\'btn_f_'.$c_key.'\').click();" class="btn-upload-sm">UP/更新</button>';
    echo '</form></div></div>';
}

/**
 * 経理データ保存時：入金日（deposit_date_50, deposit_date_rem）をスケジュール実績に同期する
 */
function syncFinanceDatesToSchedule($projectId, $pdo) {
    if (!$pdo) return;
    try {
        $stmt = $pdo->prepare("
            SELECT req_permit, req_wall, req_skin, req_sky, req_opt_kisohari,
                   deposit_date_50, deposit_date_rem,
                   schedule_actuals, schedule_actuals_wall, schedule_actuals_skin, schedule_actuals_sky
            FROM projects WHERE id = :pid
        ");
        $stmt->execute(['pid' => $projectId]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$project) return;

        $cols_to_indices = [
            'schedule_actuals' => [
                'mid' => 4,
                'final' => 11
            ],
            'schedule_actuals_wall' => [
                'mid' => 4,
                'final' => 8
            ],
            'schedule_actuals_skin' => [
                'mid' => 4,
                'final' => 8
            ],
            'schedule_actuals_sky' => [
                'mid' => 3,
                'final' => 7
            ]
        ];

        foreach ($cols_to_indices as $col => $indices) {
            $actuals = json_decode($project[$col] ?? '{}', true) ?: [];
            
            if (!empty($project['deposit_date_50'])) {
                $actuals[$indices['mid']] = $project['deposit_date_50'];
            } else {
                unset($actuals[$indices['mid']]);
            }

            if (!empty($project['deposit_date_rem'])) {
                $actuals[$indices['final']] = $project['deposit_date_rem'];
            } else {
                unset($actuals[$indices['final']]);
            }

            $stmtUpdate = $pdo->prepare("UPDATE projects SET {$col} = :act WHERE id = :pid");
            $stmtUpdate->execute([
                'act' => json_encode($actuals, JSON_FORCE_OBJECT),
                'pid' => $projectId
            ]);
        }

        if (class_exists('App\Services\GoogleCalendarService')) {
            $calendarService = new \App\Services\GoogleCalendarService($pdo);
            $calendarService->syncProjectEvents($projectId);
        }
    } catch (Exception $e) {
    }
}

/**
 * 実績日保存時：スケジュール実績日を経理入金日（deposit_date_50, deposit_date_rem）に同期する
 */
function syncScheduleDatesToFinance($projectId, $pdo) {
    if (!$pdo) return;
    try {
        $stmt = $pdo->prepare("
            SELECT req_permit, req_wall, req_skin, req_sky, req_opt_kisohari,
                   schedule_actuals, schedule_actuals_wall, schedule_actuals_skin, schedule_actuals_sky
            FROM projects WHERE id = :pid
        ");
        $stmt->execute(['pid' => $projectId]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$project) return;

        $actuals_col = 'schedule_actuals';
        $mid_idx = 4;
        $final_idx = 11;

        if ($project['req_permit'] == 1 || $project['req_opt_kisohari'] == 1) {
            $actuals_col = 'schedule_actuals';
            $mid_idx = 4;
            $final_idx = 11;
        } elseif ($project['req_wall'] == 1) {
            $actuals_col = 'schedule_actuals_wall';
            $mid_idx = 4;
            $final_idx = 8;
        } elseif ($project['req_skin'] == 1) {
            $actuals_col = 'schedule_actuals_skin';
            $mid_idx = 4;
            $final_idx = 8;
        } elseif ($project['req_sky'] == 1) {
            $actuals_col = 'schedule_actuals_sky';
            $mid_idx = 3;
            $final_idx = 7;
        }

        $actuals = json_decode($project[$actuals_col] ?? '{}', true) ?: [];
        $mid_date = !empty($actuals[$mid_idx]) ? $actuals[$mid_idx] : null;
        $final_date = !empty($actuals[$final_idx]) ? $actuals[$final_idx] : null;

        $stmtUpdateFinance = $pdo->prepare("
            UPDATE projects 
            SET deposit_date_50 = :dep_50, deposit_date_rem = :dep_rem 
            WHERE id = :pid
        ");
        $stmtUpdateFinance->execute([
            'dep_50' => $mid_date,
            'dep_rem' => $final_date,
            'pid' => $projectId
        ]);
    } catch (Exception $e) {
    }
}


function getCurrentStepInfo(array $project, PDO $pdo): array {
    // オートローダーがある前提で ScheduleService を呼び出す
    $service = new \App\Services\ScheduleService($pdo);
    return $service->getCurrentStepInfo($project);
}

function getDynamicStatusLabel(array $project, PDO $pdo): string {
    $status = $project['status'] ?? '';
    if ($status === 'quote_req') {
        return '見積依頼';
    }
    if ($status === 'completed') {
        return '完了';
    }
    if ($status === 'submission' || $status === 'submitting') {
        $base_days = getScheduleBaseDays($project);
        $is_koyou_or_kisohari = (($project['req_permit'] ?? 0) == 1 || ($project['req_opt_kisohari'] ?? 0) == 1);
        $req_wall = (int)($project['req_wall'] ?? 0);
        $req_skin = (int)($project['req_skin'] ?? 0);
        $req_sky = (int)($project['req_sky'] ?? 0);
        
        if ($is_koyou_or_kisohari) {
            $steps = getScheduleSteps($base_days, $is_koyou_or_kisohari);
            $actuals_col = 'schedule_actuals';
        } elseif ($req_wall) {
            $steps = getScheduleStepsWall($base_days);
            $actuals_col = 'schedule_actuals_wall';
        } elseif ($req_skin) {
            $steps = getScheduleStepsSkin($base_days);
            $actuals_col = 'schedule_actuals_skin';
        } elseif ($req_sky) {
            $steps = getScheduleStepsSky($base_days);
            $actuals_col = 'schedule_actuals_sky';
        } else {
            $steps = getScheduleSteps($base_days, $is_koyou_or_kisohari);
            $actuals_col = 'schedule_actuals';
        }
        
        $actuals = json_decode($project[$actuals_col] ?? '{}', true) ?: [];
        $first_uncompleted_idx = null;
        foreach ($steps as $idx => $step) {
            if ($idx == 0) continue;
            if (empty($actuals[$idx])) {
                $first_uncompleted_idx = $idx;
                break;
            }
        }
        
        if ($first_uncompleted_idx !== null) {
            $target_idx = -1;
            foreach ($steps as $idx => $step) {
                if ($step['name'] === '質疑・審査待機') {
                    $target_idx = $idx;
                    break;
                }
            }
            if ($target_idx !== -1 && $first_uncompleted_idx < $target_idx) {
                return '設計進行中';
            }
        }
    }
    
    $status_labels = [
        'contracted'     => '受注済',
        'primary_prep'   => '一次回答準備中',
        'structural_dwg' => '申請図書作成中',
        'submission'     => '審査・待機',
        'submitting'     => '審査・待機',
        'correction'     => '補正対応中',
    ];
    return $status_labels[$status] ?? $status;
}

/**
 * 案件スケジュール実績日の入力状況と projects.status を同期（自己修復）する
 */
function syncProjectStatusWithSchedule(int $projectId, PDO $pdo) {
    // 案件の基本情報を取得
    $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = :pid");
    $stmt->execute(['pid' => $projectId]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$project || $project['status'] === 'quote_req' || $project['status'] === 'quote_sent' || $project['status'] === 'completed') {
        return; // 見積もり中・完了案件は同期対象外
    }

    $is_koyou_or_kisohari = (($project['req_permit'] ?? 0) == 1 || ($project['req_opt_kisohari'] ?? 0) == 1);
    $req_wall = (int)($project['req_wall'] ?? 0);
    $req_skin = (int)($project['req_skin'] ?? 0);
    $req_sky = (int)($project['req_sky'] ?? 0);

    // 代表となるスケジュール実績カラムとステップ配列を選択
    $base_days = getScheduleBaseDays($project);
    $steps = [];
    $actuals_col = 'schedule_actuals';

    if ($is_koyou_or_kisohari) {
        $steps = getScheduleSteps($base_days, $is_koyou_or_kisohari);
        $actuals_col = 'schedule_actuals';
    } elseif ($req_wall) {
        $steps = getScheduleStepsWall($base_days);
        $actuals_col = 'schedule_actuals_wall';
    } elseif ($req_skin) {
        $steps = getScheduleStepsSkin($base_days);
        $actuals_col = 'schedule_actuals_skin';
    } elseif ($req_sky) {
        $steps = getScheduleStepsSky($base_days);
        $actuals_col = 'schedule_actuals_sky';
    } else {
        $steps = getScheduleSteps($base_days, $is_koyou_or_kisohari);
        $actuals_col = 'schedule_actuals';
    }

    $actuals = json_decode($project[$actuals_col] ?? '{}', true) ?: [];

    // ステップインデックスの特定
    $submission_idx = -1; // 申請図書一式UP
    $correction_idx = -1; // 補正対応
    $completed_idx = count($steps) - 1; // 最終ステップ (残金のご精算 または 審査完了)

    foreach ($steps as $idx => $step) {
        if ($step['name'] === '申請図書一式UP') {
            $submission_idx = $idx;
        } elseif ($step['name'] === '補正対応') {
            $correction_idx = $idx;
        }
    }

    $new_status = $project['status'];

    // 1. 完了チェック
    if (!empty($actuals[$completed_idx])) {
        $new_status = 'completed';
    }
    // 2. 申請図書一式UP済 ＆ 最終完了未設定（審査・待機 / 補正対応フェーズ）
    elseif ($submission_idx !== -1 && !empty($actuals[$submission_idx])) {
        // 補正対応の前のステップ（質疑・審査待機）が完了しており、補正対応が未完了の場合
        if ($correction_idx !== -1 && !empty($actuals[$correction_idx - 1]) && empty($actuals[$correction_idx])) {
            $new_status = 'correction';
        } else {
            $new_status = 'submitting';
        }
    }
    // 3. 申請図書作成中 (structural_dwg)
    elseif (!empty($actuals[2]) && ($submission_idx !== -1 && empty($actuals[$submission_idx]))) {
        // 一次回答（初回提示）が終わっており、申請図書一式UPがまだの場合
        $new_status = 'structural_dwg';
    }
    // 5. 一次回答準備中 (primary_prep) / スケジュール確定 (contracted)
    elseif (empty($actuals[2])) {
        if (!empty($project['primary_due_date'])) {
            $new_status = 'contracted';
        } else {
            $new_status = 'primary_prep';
        }
    }

    if ($new_status !== $project['status']) {
        $stmtUpd = $pdo->prepare("UPDATE projects SET status = :status WHERE id = :pid");
        $stmtUpd->execute(['status' => $new_status, 'pid' => $projectId]);
    }
}

/**
 * 意匠図面スロットへのアップロードが許可されたCAD形式（またはCADを含むZIP）であるかを検証する
 * @param string $tmpPath アップロード一時ファイルのパス
 * @param string $fileName アップロードファイル名
 * @param string $category ファイルカテゴリ
 * @throws Exception 不正なファイルの場合に例外を投げる
 */
function validateCadDesignFileUpload($tmpPath, $fileName, $category) {
    // 意匠図面CADスロット（配置図、平面図、立面図、矩計図、断面図、共通CAD系カスタムスロット）
    $cadCategories = [
        'cad_layout', 'cad_plan_1f', 'cad_plan_2f', 'cad_plan_3f', 'cad_plan_ph', 'cad_plan_rf',
        'cad_elevation', 'cad_section', 'cad_cross_section', 'cad_design_all', 'all_in_one_zip'
    ];
    $isCadCategory = in_array($category, $cadCategories) || (strpos($category, 'custom_') === 0 && strpos($category, 'custom_permit_') !== 0 && strpos($category, 'custom_soil_') !== 0 && strpos($category, 'custom_precut_') !== 0);

    if (!$isCadCategory) {
        return; // CAD対象外のスロット（面積表、確認申請書、地盤等）はチェックをパス
    }

    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    // 1. PDF拡張子の直接禁止
    if ($ext === 'pdf') {
        throw new Exception("意匠図面（配置図・平面図・立面図・矩計図・断面図）にはPDFファイルはアップロードできません。アーキトレンド(FCBZ/ZIP)、JWW、DXF、DWG形式のCAD元データをご提出ください。");
    }

    // 2. 許可拡張子一覧
    $allowedExts = ['fcbz', 'jww', 'jws', 'jw_', 'dxf', 'dwg', 'zip'];
    if (!in_array($ext, $allowedExts)) {
        throw new Exception("意匠図面にはアーキトレンドデータ(FCBZ)、JWW、DXF、DWG、またはそれらを含むZIP形式のみアップロード可能です。（指定された形式: .{$ext}）");
    }

    // 3. ZIPファイルの場合、内部を走査してCADデータが含まれているか検証
    if ($ext === 'zip' && file_exists($tmpPath) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $res = $zip->open($tmpPath);
        if ($res === true) {
            $hasCadInside = false;
            $cadExtsInside = ['fcbz', 'jww', 'jws', 'jw_', 'dxf', 'dwg'];
            $fileCount = $zip->numFiles;
            for ($i = 0; $i < $fileCount; $i++) {
                $entryName = $zip->getNameIndex($i);
                // ディレクトリを除外
                if (substr($entryName, -1) === '/' || substr($entryName, -1) === '\\') {
                    continue;
                }
                $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                if (in_array($entryExt, $cadExtsInside)) {
                    $hasCadInside = true;
                    break;
                }
            }
            $zip->close();

            if (!$hasCadInside) {
                throw new Exception("アップロードされたZIPファイル内に有効なCADデータ（アーキトレンドFCBZ、JWW、DXF、DWG）が見つかりませんでした。PDF図面のみのZIPファイルは受付できません。");
            }
        }
    }
}