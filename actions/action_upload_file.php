<?php
// actions/action_upload_file.php

require_once __DIR__ . '/../src/Services/UploadService.php';
use App\Services\UploadService;

$uploadService = new UploadService($pdo);

// 成果物アップロード処理 (管理者専用)
if ($action === 'upload_artifact' && $is_admin) {
    $file_category = trim($_POST['file_category'] ?? '');
    if (!empty($file_category)) {
        try {
            if (isset($_FILES['artifact_files']) && is_array($_FILES['artifact_files']['name'])) {
                $count = count($_FILES['artifact_files']['name']);
                for ($i = 0; $i < $count; $i++) {
                    if ($_FILES['artifact_files']['error'][$i] === UPLOAD_ERR_OK) {
                        $fInfo = [
                            'name' => $_FILES['artifact_files']['name'][$i],
                            'type' => $_FILES['artifact_files']['type'][$i],
                            'tmp_name' => $_FILES['artifact_files']['tmp_name'][$i],
                            'error' => $_FILES['artifact_files']['error'][$i],
                            'size' => $_FILES['artifact_files']['size'][$i],
                        ];
                        $uploadService->uploadArtifact($project_id, $file_category, $fInfo, $_SESSION['user_id'], $_POST['tab'] ?? '');
                    }
                }
            } elseif (isset($_FILES['artifact_file']) && $_FILES['artifact_file']['error'] === UPLOAD_ERR_OK) {
                $uploadService->uploadArtifact($project_id, $file_category, $_FILES['artifact_file'], $_SESSION['user_id'], $_POST['tab'] ?? '');
            }
        } catch (Exception $e) {
            die("アップロードに失敗しました: " . $e->getMessage());
        }
    }
    $tab = $_POST['tab'] ?? '';
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

if ($action === 'toggle_cad_publish' && $is_admin) {
    $file_id = intval($_POST['file_id'] ?? 0);
    if ($file_id > 0) {
        $stmt = $pdo->prepare("UPDATE project_files SET is_published_to_sub = NOT is_published_to_sub WHERE id = :id");
        $stmt->execute(['id' => $file_id]);
    }
    $tab = $_POST['tab'] ?? '';
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ファイルアップロード処理（管理者・依頼主）
$has_multi_files = isset($_FILES['upload_files']) && is_array($_FILES['upload_files']['name']);
$has_single_file = isset($_FILES['upload_file']) && $_FILES['upload_file']['error'] === UPLOAD_ERR_OK;
$is_included = isset($_POST['included_in_other']) && $_POST['included_in_other'] == '1';

if (($_POST['action_type'] ?? '') === 'single_upload' && ($has_multi_files || $has_single_file || $is_included)) {
    $file_category = $_POST['file_category'] ?? '';
    if ($file_category !== '') {
        try {
            if ($is_included) {
                $uploadService->singleUpload(
                    $project_id,
                    $file_category,
                    null,
                    true,
                    $_POST['update_reason'] ?? null,
                    $_SESSION['user_id'] ?? 1,
                    $_SESSION['role'] ?? 'client',
                    $_POST['tab'] ?? ''
                );
            } elseif ($has_multi_files) {
                $count = count($_FILES['upload_files']['name']);
                for ($i = 0; $i < $count; $i++) {
                    if ($_FILES['upload_files']['error'][$i] === UPLOAD_ERR_OK) {
                        $fInfo = [
                            'name' => $_FILES['upload_files']['name'][$i],
                            'type' => $_FILES['upload_files']['type'][$i],
                            'tmp_name' => $_FILES['upload_files']['tmp_name'][$i],
                            'error' => $_FILES['upload_files']['error'][$i],
                            'size' => $_FILES['upload_files']['size'][$i],
                        ];
                        $uploadService->singleUpload(
                            $project_id,
                            $file_category,
                            $fInfo,
                            false,
                            $_POST['update_reason'] ?? null,
                            $_SESSION['user_id'] ?? 1,
                            $_SESSION['role'] ?? 'client',
                            $_POST['tab'] ?? ''
                        );
                    }
                }
            } elseif ($has_single_file) {
                $uploadService->singleUpload(
                    $project_id,
                    $file_category,
                    $_FILES['upload_file'],
                    false,
                    $_POST['update_reason'] ?? null,
                    $_SESSION['user_id'] ?? 1,
                    $_SESSION['role'] ?? 'client',
                    $_POST['tab'] ?? ''
                );
            }
        } catch (Exception $e) {
            die("ファイルのアップロードまたはデータベース登録に失敗しました: " . $e->getMessage());
        }
        $tab = $_POST['tab'] ?? '';
        header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
    }
}

// ==============================
// 一括アップロード処理（依頼主向け）
// ==============================
if (($_POST['action_type'] ?? '') === 'bulk_upload' && !$is_admin) {
    $bulk_files = $_FILES['bulk_files'] ?? [];
    $bulk_included = $_POST['bulk_included_in_other'] ?? [];
    $bulk_reason = trim($_POST['bulk_update_reason'] ?? '');

    if (!empty($bulk_files['name'])) {
        try {
            $uploadService->bulkUpload(
                $project_id,
                $bulk_files,
                $bulk_included,
                $bulk_reason,
                $_SESSION['user_id'] ?? 1,
                $_SESSION['role'] ?? 'client',
                $_POST['tab'] ?? ''
            );
        } catch (Exception $e) {
            die("一括アップロードに失敗しました: " . $e->getMessage());
        }
    }
    $tab = $_POST['tab'] ?? '';
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ==============================
// カスタム図書スロット追加（依頼主向け）
// ==============================
if ($action === 'add_custom_slot' && !$is_admin) {
    $custom_label = trim($_POST['custom_slot_label'] ?? '');
    $tab = $_POST['tab'] ?? '';
    $section_type = $_POST['section_type'] ?? '';
    
    if ($custom_label !== '') {
        try {
            $uploadService->addCustomSlot(
                $project_id,
                $custom_label,
                $section_type,
                $tab,
                $_SESSION['user_id'] ?? 1
            );
        } catch (Exception $e) {
            die("カスタムスロットの追加に失敗しました: " . $e->getMessage());
        }
    }
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ==============================
// カスタム成果物スロット追加（管理者向け）
// ==============================
if ($action === 'add_custom_deliverable' && $is_admin) {
    $custom_label = trim($_POST['custom_label'] ?? '');
    $tab = $_POST['tab'] ?? '';
    
    if ($custom_label !== '') {
        try {
            $uploadService->addCustomDeliverable(
                $project_id,
                $custom_label,
                $tab,
                $_SESSION['user_id'] ?? 1
            );
        } catch (Exception $e) {
            die("カスタム成果物スロットの追加に失敗しました: " . $e->getMessage());
        }
    }
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ==============================
// カスタム成果物スロット名称変更（管理者向け）
// ==============================
if ($action === 'rename_custom_deliverable' && $is_admin) {
    $old_category = trim($_POST['old_category'] ?? '');
    $new_label = trim($_POST['new_label'] ?? '');
    $tab = $_POST['tab'] ?? '';
    
    if ($old_category !== '' && $new_label !== '') {
        try {
            $uploadService->renameCustomDeliverable(
                $project_id,
                $old_category,
                $new_label,
                $tab,
                $_SESSION['user_id'] ?? 1
            );
        } catch (Exception $e) {
            die("カスタム成果物スロットの名称変更に失敗しました: " . $e->getMessage());
        }
    }
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ==============================
// カスタム図書スロット名称変更（管理者向け）
// ==============================
if ($action === 'rename_custom_slot' && $is_admin) {
    $old_category = trim($_POST['old_category'] ?? '');
    $new_label = trim($_POST['new_label'] ?? '');
    $tab = $_POST['tab'] ?? '';
    
    if ($old_category !== '' && $new_label !== '') {
        try {
            $uploadService->renameCustomSlot(
                $project_id,
                $old_category,
                $new_label,
                $tab,
                $_SESSION['user_id'] ?? 1
            );
        } catch (Exception $e) {
            die("カスタム図書スロットの名称変更に失敗しました: " . $e->getMessage());
        }
    }
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ==============================
// カスタム図書スロット削除（管理者向け）
// ==============================
if ($action === 'delete_custom_slot' && $is_admin) {
    $target_category = trim($_POST['target_category'] ?? '');
    $tab = $_POST['tab'] ?? '';
    
    if ($target_category !== '') {
        try {
            $uploadService->deleteCustomSlot(
                $project_id,
                $target_category,
                $tab,
                $_SESSION['user_id'] ?? 1
            );
        } catch (Exception $e) {
            die("カスタム図書スロットの削除に失敗しました: " . $e->getMessage());
        }
    }
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ==============================
// カスタム成果物スロット削除（管理者向け）
// ==============================
if ($action === 'delete_custom_deliverable' && $is_admin) {
    $target_category = trim($_POST['target_category'] ?? '');
    $tab = $_POST['tab'] ?? '';
    
    if ($target_category !== '') {
        try {
            $uploadService->deleteCustomDeliverable(
                $project_id,
                $target_category,
                $tab,
                $_SESSION['user_id'] ?? 1
            );
        } catch (Exception $e) {
            die("カスタム成果物スロットの削除に失敗しました: " . $e->getMessage());
        }
    }
    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

// ==============================
// 依頼主・管理者間のチェックバック（修正指示）送信処理
// ==============================
if ($action === 'submit_client_checkback') {
    $checkback_text = trim($_POST['checkback_text'] ?? '');
    $tab = $_POST['tab'] ?? '';
    $thread_type = ($tab === 'permit' || $tab === '') ? 'client_admin_permit' : 'client_admin_' . $tab;
    $target_file_custom = trim($_POST['target_file_custom'] ?? '');
    $target_file = ($target_file_custom !== '') ? $target_file_custom : trim($_POST['target_file'] ?? '');

    $drive_file_id = null;
    $file_uploaded = false;
    $file_type = null;

    if (isset($_FILES['checkback_file']) && $_FILES['checkback_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['checkback_file']['error'] !== UPLOAD_ERR_OK) {
            die("添付ファイルのアップロードに失敗しました (エラーコード: " . intval($_FILES['checkback_file']['error']) . ")。ファイルサイズをご確認ください。");
        }
        require_once __DIR__ . '/../google_drive_client.php';
        $file_tmp  = $_FILES['checkback_file']['tmp_name'];
        $file_name = $_FILES['checkback_file']['name'];
        $mime_type = $_FILES['checkback_file']['type'];

        $drive_file_id = upload_to_google_drive($file_tmp, $file_name, $mime_type, $project_id, $pdo);
        $file_uploaded = true;

        if (preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $file_name)) {
            $file_type = 'image';
        } else {
            $file_type = 'file';
        }
    }

    if (!empty($checkback_text) || $file_uploaded) {
        $user_role = $_SESSION['role'] ?? 'admin';
        
        $msg = "【修正指示（チェックバック）】\n" . $checkback_text;
        if (!empty($target_file)) {
            $msg = "【修正指示（チェックバック）: {$target_file}】\n" . $checkback_text;
        }
        if ($file_uploaded) {
            $msg .= "\n\n📎 指示用ファイルが添付されました。";
        }

        $stmtMsg = $pdo->prepare("
            INSERT INTO messages (project_id, sender_id, thread_type, message_text, file_path, file_type) 
            VALUES (:pid, :sid, :thread, :msg, :fpath, :ftype)
        ");
        $stmtMsg->execute([
            'pid' => $project_id,
            'sid' => $_SESSION['user_id'] ?? 1,
            'thread' => $thread_type,
            'msg' => $msg,
            'fpath' => $drive_file_id,
            'ftype' => $file_type
        ]);

        require_once __DIR__ . '/../functions.php';
        sendChatEmailNotification($project_id, $_SESSION['user_id'] ?? 1, $user_role, $thread_type, $msg, $pdo);
    }

    header("Location: project_detail.php?id=" . $project_id . "&tab=" . urlencode($tab) . "&t=" . time()); exit;
}

