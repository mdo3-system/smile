<?php
// google_drive_client.php

require_once __DIR__ . '/vendor/autoload.php';

// 簡易.envロード関数
if (!function_exists('load_env')) {
    function load_env($file_path) {
        if (!file_exists($file_path)) {
            return;
        }
        $lines = file($file_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '#') === 0) {
                continue;
            }
            if (strpos($line, '=') !== false) {
                list($name, $value) = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value);
                // クォーテーションの除去
                $value = trim($value, '"\'');
                if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                    putenv("{$name}={$value}");
                    $_ENV[$name] = $value;
                    $_SERVER[$name] = $value;
                }
            }
        }
    }
}

// 環境変数のロード
load_env(__DIR__ . '/.env');

/**
 * Google Drive サービスインスタンスを取得する
 * @return Google\Service\Drive
 */
function get_google_drive_service() {
    static $service = null;
    if ($service !== null) {
        return $service;
    }

    $credentials_path = getenv('GOOGLE_APPLICATION_CREDENTIALS') ?: 'credentials.json';
    // 絶対パスに変換
    if (!file_exists($credentials_path) && file_exists(__DIR__ . '/' . $credentials_path)) {
        $credentials_path = __DIR__ . '/' . $credentials_path;
    }

    if (!file_exists($credentials_path)) {
        throw new Exception("GCP認証キーファイルが見つかりません: " . $credentials_path);
    }

    $client = new Google\Client();
    $client->setHttpClient(new \GuzzleHttp\Client([
        'timeout' => 15.0,
        'connect_timeout' => 3.0,
    ]));
    $client->setAuthConfig($credentials_path);
    $client->addScope(Google\Service\Drive::DRIVE);

    // credentials.jsonの中身をチェックしてサービスアカウントかどうか判定
    $is_service_account = false;
    $credentials_data = json_decode(file_get_contents($credentials_path), true);
    if (is_array($credentials_data) && isset($credentials_data['type']) && $credentials_data['type'] === 'service_account') {
        $is_service_account = true;
    }

    if (!$is_service_account) {
        $client->setAccessType('offline');

        // トークン保存先
        $token_path = __DIR__ . '/token.json';
        if (file_exists($token_path)) {
            $accessToken = json_decode(file_get_contents($token_path), true);
            if (is_array($accessToken) && isset($accessToken['access_token'])) {
                $client->setAccessToken($accessToken);
            }
        }

        // トークンが期限切れの場合の自動リフレッシュ
        if ($client->isAccessTokenExpired()) {
            $refreshToken = $client->getRefreshToken();
            if ($refreshToken) {
                try {
                    $new_token = $client->fetchAccessTokenWithRefreshToken($refreshToken);
                    if (!isset($new_token['refresh_token'])) {
                        $new_token['refresh_token'] = $refreshToken;
                    }
                    file_put_contents($token_path, json_encode($new_token));
                    $client->setAccessToken($new_token);
                } catch (Exception $e) {
                    throw new Exception("Google認証トークンの更新に失敗しました。再連携してください: " . $e->getMessage());
                }
            } else {
                throw new Exception("Googleドライブが連携されていません。管理者画面からログイン連携を行ってください。");
            }
        }
    }
    
    $service = new Google\Service\Drive($client);
    return $service;
}

/**
 * ファイルをGoogle Driveにアップロードし、全員への閲覧権限を付与する
 * @param string $local_file_path ローカルファイルの絶対パス
 * @param string $file_name アップロード後のファイル名
 * @param string $mime_type MIMEタイプ
 * @return string Google DriveのファイルID
 */
/**
 * Google Drive上にフォルダを作成し、リンクを知っている全員に閲覧権限を付与する
 * @param string $folder_name フォルダ名
 * @param string|null $parent_folder_id 親フォルダのID
 * @return string 作成されたフォルダのID
 */
function create_google_drive_folder($folder_name, $parent_folder_id = null) {
    $service = get_google_drive_service();
    
    $file_metadata = new Google\Service\Drive\DriveFile();
    $file_metadata->setName($folder_name);
    $file_metadata->setMimeType('application/vnd.google-apps.folder');
    
    if ($parent_folder_id) {
        $file_metadata->setParents([$parent_folder_id]);
    }
    
    $folder = $service->files->create($file_metadata, [
        'fields' => 'id',
        'supportsAllDrives' => true
    ]);
    
    $folder_id = $folder->id;
    
    // フォルダの閲覧権限を設定 (anyone / reader)
    try {
        $permission = new Google\Service\Drive\Permission();
        $permission->setRole('reader');
        $permission->setType('anyone');
        $service->permissions->create($folder_id, $permission, [
            'supportsAllDrives' => true
        ]);
    } catch (Exception $e) {
        error_log("Google DriveフォルダID: {$folder_id} への権限付与に失敗しました: " . $e->getMessage());
    }
    
    return $folder_id;
}

/**
 * 指定した親フォルダ配下に同名のフォルダが存在するか検索する
 * @param string $folder_name 検索するフォルダ名
 * @param string|null $parent_folder_id 親フォルダのID
 * @return string|null フォルダID（見つからない場合はnull）
 */
function find_google_drive_folder($folder_name, $parent_folder_id = null) {
    $service = get_google_drive_service();
    
    // クエリ作成（シングルクォートのエスケープ）
    $escaped_name = str_replace("'", "\\'", $folder_name);
    $query = "mimeType = 'application/vnd.google-apps.folder' and name = '{$escaped_name}' and trashed = false";
    if ($parent_folder_id) {
        $query .= " and '{$parent_folder_id}' in parents";
    }
    
    $response = $service->files->listFiles([
        'q' => $query,
        'spaces' => 'drive',
        'fields' => 'files(id, name)',
        'supportsAllDrives' => true,
        'includeItemsFromAllDrives' => true
    ]);
    
    if (count($response->files) > 0) {
        return $response->files[0]->id;
    }
    
    return null;
}

/**
 * 案件に関連する Google Drive フォルダIDを取得、無ければ自動作成してDBにキャッシュ保存する
 * @param PDO $pdo データベース接続インスタンス
 * @param int $project_id 案件ID
 * @return string 案件フォルダのGoogle Drive ID
 */
function get_or_create_project_drive_folder($pdo, $project_id) {
    // 1. 案件情報と依頼主情報をDBから取得
    $stmt = $pdo->prepare("
        SELECT p.project_name, p.drive_folder_id as project_folder_id, 
               u.id as client_id, u.company_name, u.contact_name, u.drive_folder_id as client_folder_id
        FROM projects p
        JOIN users u ON p.client_id = u.id
        WHERE p.id = :pid
    ");
    $stmt->execute(['pid' => $project_id]);
    $data = $stmt->fetch();
    
    if (!$data) {
        throw new Exception("案件情報（ID: {$project_id}）が見つかりません。");
    }
    
    // すでに案件フォルダIDがDBに登録されていればそれを返す
    if (!empty($data['project_folder_id'])) {
        return $data['project_folder_id'];
    }
    
    $root_folder_id = getenv('GOOGLE_DRIVE_FOLDER_ID');
    if (empty($root_folder_id)) {
        throw new Exception("環境変数 GOOGLE_DRIVE_FOLDER_ID が設定されていません。");
    }
    
    // 2. 依頼主フォルダの取得・作成
    $client_folder_id = $data['client_folder_id'];
    $client_folder_name = !empty($data['company_name']) ? trim($data['company_name']) : trim($data['contact_name']);
    if (empty($client_folder_name)) {
        $client_folder_name = "依頼主_ID_" . $data['client_id'];
    }
    
    // 実際に Drive 上に存在するかチェックする
    $client_folder_exists = false;
    if (!empty($client_folder_id)) {
        try {
            $service = get_google_drive_service();
            $service->files->get($client_folder_id, ['supportsAllDrives' => true]);
            $client_folder_exists = true;
        } catch (Exception $e) {
            $client_folder_exists = false;
        }
    }

    if (empty($client_folder_id) || !$client_folder_exists) {
        // Google Drive上で同名フォルダを検索
        $client_folder_id = find_google_drive_folder($client_folder_name, $root_folder_id);
        if (!$client_folder_id) {
            // 無ければ新規作成
            $client_folder_id = create_google_drive_folder($client_folder_name, $root_folder_id);
        }
        // DBにキャッシュ保存
        $stmtUpdateClient = $pdo->prepare("UPDATE users SET drive_folder_id = :fid WHERE id = :uid");
        $stmtUpdateClient->execute(['fid' => $client_folder_id, 'uid' => $data['client_id']]);
    }
    
    // 3. 案件フォルダの取得・作成
    $project_folder_name = trim($data['project_name']);
    if (empty($project_folder_name)) {
        $project_folder_name = "案件_ID_" . $project_id;
    }
    
    // 実際に Drive 上に存在するかチェックする
    $project_folder_id = $data['project_folder_id'];
    $project_folder_exists = false;
    if (!empty($project_folder_id)) {
        try {
            $service = get_google_drive_service();
            $service->files->get($project_folder_id, ['supportsAllDrives' => true]);
            $project_folder_exists = true;
        } catch (Exception $e) {
            $project_folder_exists = false;
        }
    }

    if (empty($project_folder_id) || !$project_folder_exists) {
        $project_folder_id = find_google_drive_folder($project_folder_name, $client_folder_id);
        if (!$project_folder_id) {
            $project_folder_id = create_google_drive_folder($project_folder_name, $client_folder_id);
        }
        // 案件のDBにフォルダIDを保存
        $stmtUpdateProject = $pdo->prepare("UPDATE projects SET drive_folder_id = :fid WHERE id = :pid");
        $stmtUpdateProject->execute(['fid' => $project_folder_id, 'pid' => $project_id]);
    }
    
    return $project_folder_id;
}

/**
 * 指定したGoogle Driveフォルダ配下にファイルをアップロードする
 * @param string $local_file_path ローカルファイルの絶対パス
 * @param string $file_name アップロード後のファイル名
 * @param string $mime_type MIMEタイプ
 * @param string $parent_folder_id アップロード先のフォルダID
 * @return string Google DriveのファイルID
 */
function upload_to_google_drive_folder($local_file_path, $file_name, $mime_type, $parent_folder_id) {
    if (!file_exists($local_file_path)) {
        throw new Exception("アップロード対象のローカルファイルが存在しません: " . $local_file_path);
    }

    $service = get_google_drive_service();

    $file_metadata = new Google\Service\Drive\DriveFile();
    $file_metadata->setName($file_name);

    if (!empty($parent_folder_id)) {
        $file_metadata->setParents([$parent_folder_id]);
    }

    $content = file_get_contents($local_file_path);

    $file = $service->files->create($file_metadata, [
        'data' => $content,
        'mimeType' => $mime_type,
        'uploadType' => 'multipart',
        'fields' => 'id',
        'supportsAllDrives' => true
    ]);

    $file_id = $file->id;

    // リンクを知っている全員に閲覧権限 (anyone / reader) を付与
    try {
        $permission = new Google\Service\Drive\Permission();
        $permission->setRole('reader');
        $permission->setType('anyone');
        $service->permissions->create($file_id, $permission, [
            'supportsAllDrives' => true
        ]);
    } catch (Exception $e) {
        error_log("Google DriveファイルID: {$file_id} への権限付与に失敗しました: " . $e->getMessage());
    }

    return $file_id;
}

/**
 * ファイルをGoogle Driveにアップロードし、全員への閲覧権限を付与する（旧互換用）
 * @param string $local_file_path ローカルファイルの絶対パス
 * @param string $file_name アップロード後のファイル名
 * @param string $mime_type MIMEタイプ
 * @return string Google DriveのファイルID
 */
function upload_to_google_drive($local_file_path, $file_name, $mime_type, $project_id = null, $pdo = null, $subcontractor_id = null) {
    try {
        if ($subcontractor_id && $pdo) {
            try {
                $folder_id = get_or_create_subcontractor_drive_folder($pdo, $subcontractor_id);
                return upload_to_google_drive_folder($local_file_path, $file_name, $mime_type, $folder_id);
            } catch (Exception $e) {
                error_log("Failed to upload to subcontractor drive folder for ID {$subcontractor_id}: " . $e->getMessage());
            }
        }
        if ($project_id && $pdo) {
            try {
                $folder_id = get_or_create_project_drive_folder($pdo, $project_id);
                return upload_to_google_drive_folder($local_file_path, $file_name, $mime_type, $folder_id);
            } catch (Exception $e) {
                error_log("Failed to upload to project drive folder for project ID {$project_id}: " . $e->getMessage());
                // Fallback to root folder
            }
        }
        $folder_id = getenv('GOOGLE_DRIVE_FOLDER_ID');
        return upload_to_google_drive_folder($local_file_path, $file_name, $mime_type, $folder_id);
    } catch (Exception $e) {
        error_log("Google Drive upload completely failed: " . $e->getMessage() . ". Falling back to local storage.");
        
        $c_folder = '';
        $p_folder = '';
        $sub_dir = '';
        
        if ($subcontractor_id && $pdo) {
            try {
                $stmt = $pdo->prepare("SELECT contact_name, company_name FROM users WHERE id = :id");
                $stmt->execute(['id' => $subcontractor_id]);
                $sub = $stmt->fetch();
                if ($sub) {
                    $sub_folder_name = !empty($sub['company_name']) ? trim($sub['company_name']) : trim($sub['contact_name']);
                    if (empty($sub_folder_name)) {
                        $sub_folder_name = "協力業者_ID_" . $subcontractor_id;
                    }
                    $c_folder = sanitize_local_folder_name("協力業者");
                    $p_folder = sanitize_local_folder_name($sub_folder_name);
                    if ($c_folder !== '' && $p_folder !== '') {
                        $sub_dir = '/' . $c_folder . '/' . $p_folder;
                    }
                }
            } catch (Exception $db_ex) {
                error_log("Failed to fetch subcontractor info for local fallback: " . $db_ex->getMessage());
            }
        } elseif ($project_id && $pdo) {
            try {
                // 案件情報と依頼主情報をDBから取得
                $stmt = $pdo->prepare("
                    SELECT p.project_name, u.id as client_id, u.company_name, u.contact_name
                    FROM projects p
                    JOIN users u ON p.client_id = u.id
                    WHERE p.id = :pid
                ");
                $stmt->execute(['pid' => $project_id]);
                $data = $stmt->fetch();
                
                if ($data) {
                    $client_folder_name = !empty($data['company_name']) ? trim($data['company_name']) : trim($data['contact_name']);
                    if (empty($client_folder_name)) {
                        $client_folder_name = "依頼主_ID_" . $data['client_id'];
                    }
                    $project_folder_name = !empty($data['project_name']) ? trim($data['project_name']) : "案件_ID_" . $project_id;
                    
                    $c_folder = sanitize_local_folder_name($client_folder_name);
                    $p_folder = sanitize_local_folder_name($project_folder_name);
                    
                    if ($c_folder !== '' && $p_folder !== '') {
                        $sub_dir = '/' . $c_folder . '/' . $p_folder;
                    }
                }
            } catch (Exception $db_ex) {
                error_log("Failed to fetch project info for local fallback path: " . $db_ex->getMessage());
            }
        }
        
        // ローカル保存へのフォールバック
        $upload_dir = __DIR__ . '/uploads' . $sub_dir;
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // ファイル名の衝突を防止
        $unique_name = time() . '_' . uniqid() . '_' . $file_name;
        $dest_path = $upload_dir . '/' . $unique_name;
        
        // 相対パスの決定
        $relative_path = 'uploads' . $sub_dir . '/' . $unique_name;
        
        // move_uploaded_file か copy かで保存
        if (is_uploaded_file($local_file_path)) {
            if (move_uploaded_file($local_file_path, $dest_path)) {
                return $relative_path;
            }
        } else {
            if (copy($local_file_path, $dest_path)) {
                return $relative_path;
            }
        }
        
        throw new Exception("Google Driveアップロードに失敗し、ローカルフォールバック保存にも失敗しました: " . $e->getMessage());
    }
}

/**
 * Google Driveとの接続状態を実際にテストする
 * @return bool 接続成功ならtrue
 */
function check_google_drive_connection($force = false) {
    static $static_checked_at = null;
    static $static_status = null;

    if (!$force && $static_checked_at !== null && (time() - $static_checked_at < 300)) {
        return $static_status;
    }

    $cache_file = sys_get_temp_dir() . '/thanks_work_gdrive_status.json';
    if (!$force && file_exists($cache_file)) {
        $data = json_decode(@file_get_contents($cache_file), true);
        if (is_array($data) && isset($data['checked_at']) && (time() - $data['checked_at'] < 300)) {
            $static_checked_at = $data['checked_at'];
            $static_status = !empty($data['status']);
            return $static_status;
        }
    }

    try {
        $service = get_google_drive_service();
        $root_folder_id = getenv('GOOGLE_DRIVE_FOLDER_ID');
        if (!empty($root_folder_id)) {
            $service->files->get($root_folder_id, ['fields' => 'id', 'supportsAllDrives' => true]);
        }
        $static_checked_at = time();
        $static_status = true;
        @file_put_contents($cache_file, json_encode(['checked_at' => $static_checked_at, 'status' => true]));
        return true;
    } catch (Exception $e) {
        $static_checked_at = time();
        $static_status = false;
        @file_put_contents($cache_file, json_encode(['checked_at' => $static_checked_at, 'status' => false]));
        error_log("Google Drive connection test failed: " . $e->getMessage());
        return false;
    }
}

/**
 * 単一のローカル一時ファイル (uploads/...) を Google Drive へ転送し、成功時は物理ファイルを削除して Drive ID を返す
 */
function _sync_one_local_file_to_drive($pdo, $pid, $local_path, $upload_name) {
    $full_local_path = __DIR__ . '/' . $local_path;
    if (!file_exists($full_local_path)) {
        error_log("Local file to sync not found: " . $full_local_path);
        return null;
    }

    $folder_id = get_or_create_project_drive_folder($pdo, $pid);

    $mime_type = 'application/octet-stream';
    $ext = strtolower(pathinfo($upload_name, PATHINFO_EXTENSION));
    $mime_map = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'zip' => 'application/zip',
        'dxf' => 'application/dxf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xls' => 'application/vnd.ms-excel',
    ];
    if (isset($mime_map[$ext])) {
        $mime_type = $mime_map[$ext];
    }

    $drive_file_id = upload_to_google_drive_folder($full_local_path, $upload_name, $mime_type, $folder_id);
    if (empty($drive_file_id)) {
        return null;
    }

    if (file_exists($full_local_path)) {
        unlink($full_local_path);
    }

    // 空になったディレクトリのクリーンアップ
    $parent_dir = dirname($full_local_path);
    if ($parent_dir !== __DIR__ . '/uploads' && is_dir($parent_dir)) {
        $files = array_diff(scandir($parent_dir), ['.', '..']);
        if (empty($files)) {
            rmdir($parent_dir);
            $grandparent_dir = dirname($parent_dir);
            if ($grandparent_dir !== __DIR__ . '/uploads' && is_dir($grandparent_dir)) {
                $gp_files = array_diff(scandir($grandparent_dir), ['.', '..']);
                if (empty($gp_files)) {
                    rmdir($grandparent_dir);
                }
            }
        }
    }

    return $drive_file_id;
}

/**
 * uploads/ に保存されている未転送ファイル（図書スロット・チャット添付・見積書PDF）をGoogle Driveへ自動同期し、DBと物理ファイルをクリーンアップする
 * @param PDO $pdo
 * @param int|null $project_id 指定案件のみ同期。高度な自動同期のために利用
 */
function sync_local_files_to_google_drive($pdo, $project_id = null) {
    if (!check_google_drive_connection()) {
        return; // 連携切れなら何もしない
    }

    try {
        // 1. project_files (スロット図書・成果物)
        if ($project_id) {
            $stmt = $pdo->prepare("SELECT id, project_id, file_name, drive_file_id FROM project_files WHERE project_id = :pid AND drive_file_id LIKE 'uploads/%' LIMIT 20");
            $stmt->execute(['pid' => $project_id]);
        } else {
            $stmt = $pdo->query("SELECT id, project_id, file_name, drive_file_id FROM project_files WHERE drive_file_id LIKE 'uploads/%' LIMIT 20");
        }
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $file) {
            $did = _sync_one_local_file_to_drive($pdo, $file['project_id'], $file['drive_file_id'], $file['file_name']);
            if (!empty($did)) {
                $pdo->prepare("UPDATE project_files SET drive_file_id = :did WHERE id = :id")
                    ->execute(['did' => $did, 'id' => $file['id']]);
                error_log("Successfully synced project_files to Google Drive: {$file['file_name']} (Project ID: {$file['project_id']})");
            }
        }

        // 2. messages (チャット添付ファイル)
        if ($project_id) {
            $stmtM = $pdo->prepare("SELECT id, project_id, file_path FROM messages WHERE project_id = :pid AND file_path LIKE 'uploads/%' LIMIT 20");
            $stmtM->execute(['pid' => $project_id]);
        } else {
            $stmtM = $pdo->query("SELECT id, project_id, file_path FROM messages WHERE file_path LIKE 'uploads/%' LIMIT 20");
        }
        foreach ($stmtM->fetchAll(PDO::FETCH_ASSOC) as $msg) {
            $orig_name = preg_replace('/^\d+_[0-9a-f]+_/', '', basename($msg['file_path']));
            $did = _sync_one_local_file_to_drive($pdo, $msg['project_id'], $msg['file_path'], $orig_name);
            if (!empty($did)) {
                $pdo->prepare("UPDATE messages SET file_path = :did WHERE id = :id")
                    ->execute(['did' => $did, 'id' => $msg['id']]);
                error_log("Successfully synced message file to Google Drive: {$orig_name} (Project ID: {$msg['project_id']})");
            }
        }

        // 3. estimates (見積書PDF)
        if ($project_id) {
            $stmtE = $pdo->prepare("SELECT id, project_id, pdf_drive_file_id FROM estimates WHERE project_id = :pid AND pdf_drive_file_id LIKE 'uploads/%' LIMIT 10");
            $stmtE->execute(['pid' => $project_id]);
        } else {
            $stmtE = $pdo->query("SELECT id, project_id, pdf_drive_file_id FROM estimates WHERE pdf_drive_file_id LIKE 'uploads/%' LIMIT 10");
        }
        foreach ($stmtE->fetchAll(PDO::FETCH_ASSOC) as $est) {
            $orig_name = preg_replace('/^\d+_[0-9a-f]+_/', '', basename($est['pdf_drive_file_id']));
            $did = _sync_one_local_file_to_drive($pdo, $est['project_id'], $est['pdf_drive_file_id'], $orig_name);
            if (!empty($did)) {
                $pdo->prepare("UPDATE estimates SET pdf_drive_file_id = :did WHERE id = :id")
                    ->execute(['did' => $did, 'id' => $est['id']]);
                error_log("Successfully synced estimate PDF to Google Drive: {$orig_name} (Project ID: {$est['project_id']})");
            }
        }
    } catch (Exception $e) {
        error_log("Error during sync_local_files_to_google_drive: " . $e->getMessage());
    }
}

/**
 * ローカルフォルダ名として使えない禁止文字を安全な文字にサニタイズする
 * @param string $name フォルダ名
 * @return string サニタイズ後のフォルダ名
 */
function sanitize_local_folder_name($name) {
    $name = preg_replace('/[\\\\\\/:*?"<>|]/', '_', $name);
    return trim($name);
}

/**
 * 協力業者に関連する Google Drive フォルダIDを取得、無ければ自動作成してDBにキャッシュ保存する
 * @param PDO $pdo データベース接続インスタンス
 * @param int $subcontractor_id 協力業者ID
 * @return string 協力業者フォルダのGoogle Drive ID
 */
function get_or_create_subcontractor_drive_folder($pdo, $subcontractor_id) {
    $stmt = $pdo->prepare("SELECT contact_name, company_name, drive_folder_id FROM users WHERE id = :id");
    $stmt->execute(['id' => $subcontractor_id]);
    $sub = $stmt->fetch();
    if (!$sub) {
        throw new Exception("協力業者が見つかりません。");
    }

    if (!empty($sub['drive_folder_id'])) {
        try {
            $service = get_google_drive_service();
            $service->files->get($sub['drive_folder_id'], ['supportsAllDrives' => true]);
            return $sub['drive_folder_id'];
        } catch (Exception $e) {
            // 存在しない場合は再作成へ
        }
    }

    $root_folder_id = getenv('GOOGLE_DRIVE_FOLDER_ID');
    if (empty($root_folder_id)) {
        throw new Exception("環境変数 GOOGLE_DRIVE_FOLDER_ID が設定されていません。");
    }

    $sub_root_folder_id = find_google_drive_folder("協力業者", $root_folder_id);
    if (!$sub_root_folder_id) {
        $sub_root_folder_id = create_google_drive_folder("協力業者", $root_folder_id);
    }

    $folder_name = !empty($sub['company_name']) ? trim($sub['company_name']) : trim($sub['contact_name']);
    if (empty($folder_name)) {
        $folder_name = "協力業者_ID_" . $subcontractor_id;
    }
    $folder_id = find_google_drive_folder($folder_name, $sub_root_folder_id);
    if (!$folder_id) {
        $folder_id = create_google_drive_folder($folder_name, $sub_root_folder_id);
    }

    $stmtUpdate = $pdo->prepare("UPDATE users SET drive_folder_id = :fid WHERE id = :uid");
    $stmtUpdate->execute(['fid' => $folder_id, 'uid' => $subcontractor_id]);

    return $folder_id;
}

/**
 * Google Driveからファイルの内容をバイナリとしてダウンロードする
 * @param string $file_id Google DriveのファイルID
 * @return string ファイルのバイナリデータ
 */
function download_google_drive_file($file_id) {
    $service = get_google_drive_service();
    $response = $service->files->get($file_id, ['alt' => 'media']);
    return $response->getBody()->getContents();
}
