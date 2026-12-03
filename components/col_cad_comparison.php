<?php
// components/col_cad_comparison.php
// 建築図書（CAD/JWW/PDF）整合性確認照合票コンポーネント（手入力・確定値・ステータス管理対応）
// 管理者ダッシュボード 第2カラム（一次回答後アップロード図書の下）に配置

$saved_cad_comparison = $project_info['cad_comparison_json'] ?? null;

// スロットから最新図書ファイルのメタデータを検出（プレビュー確認用）
$slot_files = [
    'app' => null,          // 確認申請書
    'kanabakari' => null,   // 矩計図
    'section' => null,      // 断面図
    'area' => null,         // 面積表 / 求積図
    'elevation' => null     // 立面図
];

if (!function_exists('getFirstValidFile')) {
    function getFirstValidFile($files_by_cat, $cats) {
        foreach ($cats as $cat) {
            if (!empty($files_by_cat[$cat])) {
                foreach ($files_by_cat[$cat] as $f) {
                    if (!empty($f['drive_file_id']) && $f['file_name'] !== '【他ファイルに記載】') {
                        return $f;
                    }
                }
            }
        }
        return null;
    }
}

if (!function_exists('getCustomSlotFileByKeyword')) {
    function getCustomSlotFileByKeyword($files_by_cat, $keywords) {
        if (empty($files_by_cat) || !is_array($files_by_cat)) return null;
        foreach ($files_by_cat as $cat => $files) {
            if (strpos($cat, 'custom_') === 0) {
                foreach ($keywords as $kw) {
                    if (mb_strpos($cat, $kw) !== false) {
                        foreach ($files as $f) {
                            if (!empty($f['drive_file_id']) && $f['file_name'] !== '【他ファイルに記載】') {
                                return $f;
                            }
                        }
                    }
                }
            }
        }
        return null;
    }
}

$slot_files['app'] = getFirstValidFile($files_by_cat, ['app_doc'])
    ?: getCustomSlotFileByKeyword($files_by_cat, ['確認申請', '申請書']);
$slot_files['kanabakari'] = getFirstValidFile($files_by_cat, ['cad_section', 'pdf_section'])
    ?: getCustomSlotFileByKeyword($files_by_cat, ['矩計', 'かなばかり'])
    ?: getFirstValidFile($files_by_cat, ['cad_design_all', 'all_in_one_zip']);
$slot_files['section'] = getFirstValidFile($files_by_cat, ['cad_cross_section', 'pdf_cross_section'])
    ?: getCustomSlotFileByKeyword($files_by_cat, ['断面'])
    ?: getFirstValidFile($files_by_cat, ['cad_design_all', 'all_in_one_zip']);
$slot_files['area'] = getFirstValidFile($files_by_cat, ['pdf_area_calc', 'cad_plan_1f', 'pdf_plan'])
    ?: getCustomSlotFileByKeyword($files_by_cat, ['面積', '求積'])
    ?: getFirstValidFile($files_by_cat, ['cad_design_all', 'all_in_one_zip']);
$slot_files['elevation'] = getFirstValidFile($files_by_cat, ['cad_elevation', 'pdf_elevation'])
    ?: getCustomSlotFileByKeyword($files_by_cat, ['立面'])
    ?: getFirstValidFile($files_by_cat, ['cad_design_all', 'all_in_one_zip']);

$status_options = ['未確認', '質問中', '解決済', '修正図面待ち'];

$height_rows = [
    'h_max'   => '最高の高さ',
    'h_eaves' => '最高の軒の高さ',
    'h_1fl'   => '1階床高 (1FL)',
    'h_2fl'   => '2階床高 (2FL)',
    'h_story' => '階高 (1階/2階)',
];

$area_rows = [
    'a_build' => '建築面積',
    'a_f1'    => '1階床面積',
    'a_f2'    => '2階床面積',
    'a_total' => '延べ面積',
];

$info_rows = [
    'info_proj'   => '工事名称',
    'info_client' => '建築主',
    'info_arch'   => '設計者',
    'info_loc'    => '所在地 / 地名地番',
];

if (!function_exists('renderCadSourceCell')) {
    function renderCadSourceCell($row_key, $col_key, $placeholder = '') {
        $rk = htmlspecialchars($row_key, ENT_QUOTES);
        $ck = htmlspecialchars($col_key, ENT_QUOTES);
        $ph = htmlspecialchars($placeholder, ENT_QUOTES);
        return '<td style="padding:4px; border:1px solid #cbd5e1; vertical-align:top;">'
            . '<div class="cad-orig-val" id="orig_' . $rk . '_' . $ck . '" style="display:none; font-size:9px; color:#475569; background:#f1f5f9; padding:1px 4px; border-radius:2px; margin-bottom:3px; word-break:break-all;"></div>'
            . '<input type="text" class="cad-manual-input" data-row="' . $rk . '" data-col="' . $ck . '" placeholder="' . $ph . '" '
            . 'style="width:100%; box-sizing:border-box; font-size:11px; padding:3px 4px; border:1px solid #cbd5e1; border-radius:3px; background:#fff;">'
            . '</td>';
    }
}

if (!function_exists('renderCadReviewCells')) {
    function renderCadReviewCells($row_key, $status_options) {
        $rk = htmlspecialchars($row_key, ENT_QUOTES);
        $opts = '';
        foreach ($status_options as $opt) {
            $o = htmlspecialchars($opt, ENT_QUOTES);
            $opts .= '<option value="' . $o . '">' . $o . '</option>';
        }
        return '<td style="padding:4px; border:1px solid #cbd5e1; vertical-align:top;">'
            . '<input type="text" class="cad-confirmed-note" data-row="' . $rk . '" placeholder="確定値・対応メモ" '
            . 'style="width:100%; box-sizing:border-box; font-size:11px; padding:3px 5px; border:1px solid #93c5fd; border-radius:3px; background:#eff6ff;">'
            . '</td>'
            . '<td style="padding:4px; border:1px solid #cbd5e1; vertical-align:top; text-align:center;">'
            . '<select class="cad-row-status" data-row="' . $rk . '" '
            . 'style="width:100%; box-sizing:border-box; font-size:11px; font-weight:bold; padding:3px 2px; border:1px solid #cbd5e1; border-radius:3px; background:#f8fafc; color:#334155;">'
            . $opts
            . '</select>'
            . '</td>';
    }
}
?>

<div class="box" id="cad_comparison_box" style="margin-top:15px; background:#f0fdf4; border:2px solid #22c55e; border-radius:6px; padding:12px;">
    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #86efac; padding-bottom:8px; margin-bottom:10px; flex-wrap:wrap; gap:6px;">
        <div style="display:flex; align-items:center; gap:6px;">
            <span style="font-size:16px;">📐</span>
            <h3 style="margin:0; font-size:14px; font-weight:bold; color:#14532d;">建築図書 整合性確認照合票（手入力・管理用）</h3>
        </div>
        <div id="cad_save_status_badge" style="font-size:11px; padding:3px 8px; border-radius:12px; background:#dcfce7; color:#15803d; font-weight:bold;">
            💾 入力内容は保存されます
        </div>
    </div>

    <div style="font-size:11px; color:#4b5563; margin-bottom:10px; line-height:1.5;">
        提出図書を確認しながら各数値を手入力し、確定値・対応メモとステータスを管理します。（過去に自動抽出された元の値は「抽出」ラベルとして上書きせず保持されます）
    </div>

    <!-- 図書プレビュー確認エリア -->
    <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; padding:10px; margin-bottom:12px;">
        <div style="font-weight:bold; font-size:11px; color:#1e293b; margin-bottom:8px;">
            📋 参照図書スロット（プレビュー確認用）
        </div>

        <?php
        $comp_slot_ui = [
            'app'        => ['num' => '①', 'title' => '確認申請書'],
            'kanabakari' => ['num' => '②', 'title' => '矩計図 (かなばかり)'],
            'section'    => ['num' => '③', 'title' => '断面図'],
            'area'       => ['num' => '④', 'title' => '面積表 / 求積図'],
            'elevation'  => ['num' => '⑤', 'title' => '立面図'],
        ];
        ?>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap:8px; font-size:11px; margin-bottom:10px;">
            <?php foreach ($comp_slot_ui as $s_key => $s_meta):
                $sf = $slot_files[$s_key] ?? null;
                $sf_prev_id = $sf['preview_drive_file_id'] ?? '';
                $sf_png_id  = $sf['preview_png_drive_file_id'] ?? '';
                $sf_ext     = $sf ? strtolower(pathinfo($sf['file_name'], PATHINFO_EXTENSION)) : '';
            ?>
                <div style="background:#f8fafc; border:1px solid <?= $sf ? '#86efac' : '#e2e8f0' ?>; border-radius:4px; padding:6px 8px;">
                    <div style="font-weight:bold; color:#334155; margin-bottom:3px;">
                        <?= $s_meta['num'] ?> <?= htmlspecialchars($s_meta['title']) ?>
                    </div>
                    <?php if ($sf): ?>
                        <div style="font-size:10px; color:#059669; margin-bottom:4px; word-break:break-all;">
                            ✅ <?= htmlspecialchars($sf['file_name']) ?> (V<?= $sf['version'] ?>)
                        </div>
                        <?php if (!empty($sf_prev_id)): ?>
                            <button type="button"
                                onclick="if(typeof openCadPreviewModal==='function') openCadPreviewModal('<?= htmlspecialchars($sf_prev_id, ENT_QUOTES) ?>', '<?= htmlspecialchars($sf_png_id, ENT_QUOTES) ?>', '<?= htmlspecialchars($sf['file_name'], ENT_QUOTES) ?>');"
                                style="background:#0d9488; color:white; border:none; border-radius:3px; font-size:9px; font-weight:bold; padding:2px 6px; cursor:pointer;">
                                👁️ 変換済PDFプレビュー
                            </button>
                        <?php elseif ($sf_ext === 'pdf'): ?>
                            <button type="button"
                                onclick="if(typeof openCadPreviewModal==='function') openCadPreviewModal('<?= htmlspecialchars($sf['drive_file_id'], ENT_QUOTES) ?>', '', '<?= htmlspecialchars($sf['file_name'], ENT_QUOTES) ?>');"
                                style="background:#3b82f6; color:white; border:none; border-radius:3px; font-size:9px; font-weight:bold; padding:2px 6px; cursor:pointer;">
                                👁️ PDFプレビュー
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        <div style="font-size:10px; color:#94a3b8;">未提出</div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; border-top:1px solid #f1f5f9; padding-top:8px; flex-wrap:wrap;">
            <button type="button" id="btn_save_cad_comparison" onclick="saveManualComparisonNow(true)" style="background:#16a34a; color:white; border:none; border-radius:4px; padding:7px 16px; font-size:12px; font-weight:bold; cursor:pointer; display:flex; align-items:center; gap:6px; box-shadow:0 1px 3px rgba(0,0,0,0.12);">
                <span>💾 照合票を保存</span>
            </button>
            <button type="button" id="btn_export_cad_pdf" onclick="exportCadComparisonPdf()" style="background:#2563eb; color:white; border:none; border-radius:4px; padding:7px 14px; font-size:11px; font-weight:bold; cursor:pointer; display:flex; align-items:center; gap:4px;">
                <span>📄 A4照合票を出力 (PDF)</span>
            </button>
        </div>
    </div>

    <!-- 照合結果 印刷用 A4 帳票コンテナ -->
    <div id="cad_comparison_report" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:4px; padding:12px; font-size:11px;">
        <div style="border-bottom:2px solid #334155; padding-bottom:4px; margin-bottom:10px; display:flex; justify-content:space-between; align-items:flex-end;">
            <div>
                <h4 style="margin:0; font-size:13px; font-weight:bold; color:#0f172a;">建築図書 整合性確認照合票</h4>
                <div style="font-size:10px; color:#64748b;">案件: <?= htmlspecialchars($project_info['project_name'] ?? '案件詳細') ?> (ID: <?= $project_id ?>)</div>
            </div>
            <div style="text-align:right;">
                <div style="font-size:10px; color:#15803d; font-weight:bold; background:#dcfce7; padding:2px 6px; border-radius:3px; display:inline-block; margin-bottom:2px;">
                    バージョン: <?= defined('SYSTEM_VERSION') ? SYSTEM_VERSION : 'v1.6.84' ?>
                </div>
                <div id="cad_report_date" style="font-size:10px; color:#64748b;">
                    更新日時: -
                </div>
            </div>
        </div>

        <!-- 1. 高さ情報 照合表 -->
        <div style="margin-bottom:12px;">
            <div style="font-weight:bold; font-size:11px; background:#e2e8f0; color:#1e293b; padding:3px 6px; border-radius:2px; margin-bottom:4px;">
                1. 高さ情報 照合表（申請書・立面図・矩計図・断面図 整合確認）
            </div>
            <table style="width:100%; border-collapse:collapse; font-size:11px; border:1px solid #cbd5e1;">
                <thead>
                    <tr style="background:#f8fafc; color:#475569; border-bottom:1px solid #cbd5e1;">
                        <th style="padding:4px; text-align:left; border:1px solid #cbd5e1; width:15%;">照合項目</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:11%;">確認申請書</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:11%;">立面図</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:11%;">矩計図</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:11%;">断面図</th>
                        <th style="padding:4px; text-align:left; border:1px solid #cbd5e1; width:26%;">確定値・対応メモ</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:15%;">ステータス</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($height_rows as $rk => $rlabel): ?>
                    <tr>
                        <td style="padding:5px; text-align:left; font-weight:600; border:1px solid #cbd5e1;"><?= htmlspecialchars($rlabel) ?></td>
                        <?= renderCadSourceCell($rk, 'app', 'm') ?>
                        <?= renderCadSourceCell($rk, 'elev', 'm') ?>
                        <?= renderCadSourceCell($rk, 'kana', 'm') ?>
                        <?= renderCadSourceCell($rk, 'sec', 'm') ?>
                        <?= renderCadReviewCells($rk, $status_options) ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- 2. 面積情報 照合表 -->
        <div style="margin-bottom:12px;">
            <div style="font-weight:bold; font-size:11px; background:#e2e8f0; color:#1e293b; padding:3px 6px; border-radius:2px; margin-bottom:4px;">
                2. 面積情報 照合表
            </div>
            <table style="width:100%; border-collapse:collapse; font-size:11px; border:1px solid #cbd5e1;">
                <thead>
                    <tr style="background:#f8fafc; color:#475569; border-bottom:1px solid #cbd5e1;">
                        <th style="padding:4px; text-align:left; border:1px solid #cbd5e1; width:15%;">照合項目</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:22%;">確認申請書</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:22%;">面積表 / 求積図</th>
                        <th style="padding:4px; text-align:left; border:1px solid #cbd5e1; width:26%;">確定値・対応メモ</th>
                        <th style="padding:4px; text-align:center; border:1px solid #cbd5e1; width:15%;">ステータス</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($area_rows as $rk => $rlabel): ?>
                    <tr>
                        <td style="padding:5px; text-align:left; font-weight:600; border:1px solid #cbd5e1;"><?= htmlspecialchars($rlabel) ?></td>
                        <?= renderCadSourceCell($rk, 'app', '㎡') ?>
                        <?= renderCadSourceCell($rk, 'area', '㎡') ?>
                        <?= renderCadReviewCells($rk, $status_options) ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- 3. 物件情報・図枠 照合表 -->
        <div>
            <div style="font-weight:bold; font-size:11px; background:#e2e8f0; color:#1e293b; padding:3px 6px; border-radius:2px; margin-bottom:4px;">
                3. 物件・図枠情報 照合表
            </div>
            <table style="width:100%; border-collapse:collapse; text-align:left; font-size:11px; border:1px solid #cbd5e1;">
                <thead>
                    <tr style="background:#f8fafc; color:#475569; border-bottom:1px solid #cbd5e1;">
                        <th style="padding:4px; width:15%; border:1px solid #cbd5e1;">項目</th>
                        <th style="padding:4px; width:22%; border:1px solid #cbd5e1;">確認申請書</th>
                        <th style="padding:4px; width:22%; border:1px solid #cbd5e1;">図面図枠 (立面等)</th>
                        <th style="padding:4px; width:26%; border:1px solid #cbd5e1;">確定値・対応メモ</th>
                        <th style="padding:4px; width:15%; text-align:center; border:1px solid #cbd5e1;">ステータス</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($info_rows as $rk => $rlabel): ?>
                    <tr>
                        <td style="padding:5px; font-weight:600; border:1px solid #cbd5e1;"><?= htmlspecialchars($rlabel) ?></td>
                        <?= renderCadSourceCell($rk, 'app', '') ?>
                        <?= renderCadSourceCell($rk, 'cad', '') ?>
                        <?= renderCadReviewCells($rk, $status_options) ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 初期保存データ及びスロットファイル情報の受け渡し用スクリプト -->
<script>
window.CAD_COMPARISON_PROJECT_ID = <?= json_encode($project_id) ?>;
window.INITIAL_CAD_COMPARISON_DATA = <?= json_encode($saved_cad_comparison, JSON_UNESCAPED_UNICODE) ?>;
window.SLOT_DOC_FILES = <?= json_encode($slot_files, JSON_UNESCAPED_UNICODE) ?>;
</script>
