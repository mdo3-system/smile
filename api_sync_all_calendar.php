<?php
// api_sync_all_calendar.php
require_once 'auth.php';
require_once 'functions.php';
require_once 'src/Services/GoogleCalendarService.php';

// 管理者のみ
check_auth(['admin']);

header("Location: index.php?msg=" . urlencode("Googleカレンダー同期機能は停止済みです（Muse連携へ移行しました）。"));
exit;
