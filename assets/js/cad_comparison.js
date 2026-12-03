/**
 * assets/js/cad_comparison.js
 * 建築図書 整合性確認照合票（手入力・確定値・ステータス管理対応）
 * ・過去に自動抽出された元の値 (data.results) は上書きせず「抽出: ...」として保持
 * ・各行の手入力値・確定値・対応メモ・ステータスを DB (projects.cad_comparison_json) に保存
 */

let cadComparisonState = {};
let cadAutoSaveTimer = null;

const STATUS_STYLE_MAP = {
    "未確認": { bg: "#f8fafc", color: "#475569", border: "#cbd5e1" },
    "質問中": { bg: "#fef3c7", color: "#b45309", border: "#f59e0b" },
    "解決済": { bg: "#dcfce7", color: "#15803d", border: "#22c55e" },
    "修正図面待ち": { bg: "#fee2e2", color: "#b91c1c", border: "#ef4444" }
};

document.addEventListener("DOMContentLoaded", function () {
    if (window.INITIAL_CAD_COMPARISON_DATA) {
        try {
            const parsed = (typeof window.INITIAL_CAD_COMPARISON_DATA === "string")
                ? JSON.parse(window.INITIAL_CAD_COMPARISON_DATA)
                : window.INITIAL_CAD_COMPARISON_DATA;
            if (parsed && typeof parsed === "object") {
                cadComparisonState = parsed;
            }
        } catch (e) {
            console.error("保存済み照合票データのパースエラー:", e);
        }
    }

    renderCadComparison(cadComparisonState);
    bindComparisonInputListeners();
});

function setSaveBadge(state, text) {
    const badge = document.getElementById("cad_save_status_badge");
    if (!badge) return;
    badge.textContent = text;
    if (state === "saving") {
        badge.style.background = "#dbeafe";
        badge.style.color = "#1d4ed8";
    } else if (state === "dirty") {
        badge.style.background = "#fef3c7";
        badge.style.color = "#b45309";
    } else if (state === "error") {
        badge.style.background = "#fee2e2";
        badge.style.color = "#b91c1c";
    } else {
        badge.style.background = "#dcfce7";
        badge.style.color = "#15803d";
    }
}

function applyStatusSelectStyle(sel) {
    if (!sel) return;
    const st = STATUS_STYLE_MAP[sel.value] || STATUS_STYLE_MAP["未確認"];
    sel.style.background = st.bg;
    sel.style.color = st.color;
    sel.style.borderColor = st.border;
}

function bindComparisonInputListeners() {
    const box = document.getElementById("cad_comparison_report");
    if (!box) return;

    const scheduleAutoSave = () => {
        setSaveBadge("dirty", "✏️ 編集中（自動保存待機）");
        if (cadAutoSaveTimer) clearTimeout(cadAutoSaveTimer);
        cadAutoSaveTimer = setTimeout(() => {
            saveManualComparisonNow(false);
        }, 800);
    };

    box.querySelectorAll(".cad-manual-input, .cad-confirmed-note").forEach((el) => {
        el.addEventListener("input", scheduleAutoSave);
        el.addEventListener("change", scheduleAutoSave);
    });

    box.querySelectorAll(".cad-row-status").forEach((sel) => {
        applyStatusSelectStyle(sel);
        sel.addEventListener("change", () => {
            applyStatusSelectStyle(sel);
            scheduleAutoSave();
        });
    });
}

// 保存済みデータを照合票フォームおよび「抽出元ラベル」へ反映
function renderCadComparison(data) {
    if (!data || typeof data !== "object") data = {};

    const results = data.results || {};
    const app = results.app || {};
    const kana = results.kanabakari || {};
    const sec = results.section || {};
    const area = results.area || {};
    const elev = results.elevation || {};

    const formatNum = (val, unit) => {
        if (val === null || val === undefined || val === "") return "";
        const s = String(val).trim();
        if (!s) return "";
        if (s.endsWith(unit) || (unit === "㎡" && (s.endsWith("m²") || s.endsWith("m2")))) {
            return s;
        }
        return `${s} ${unit}`;
    };
    const formatStr = (val) => (val !== null && val !== undefined && String(val).trim() !== "") ? String(val).trim() : "";

    // 抽出元の値を上書きせず参照ラベルに表示するマップ
    const extractedMap = {
        h_max:   { app: formatNum(app.max_height, "m"), elev: formatNum(elev.max_height, "m"), kana: formatNum(kana.max_height, "m"), sec: formatNum(sec.max_height, "m") },
        h_eaves: { app: formatNum(app.eaves_height, "m"), elev: formatNum(elev.eaves_height, "m"), kana: formatNum(kana.eaves_height, "m"), sec: formatNum(sec.eaves_height, "m") },
        h_1fl:   { app: formatNum(app.floor_1_height, "m"), elev: formatNum(elev.floor_1_height, "m"), kana: formatNum(kana.floor_1_height, "m"), sec: formatNum(sec.floor_1_height, "m") },
        h_2fl:   { app: formatNum(app.floor_2_height, "m"), elev: formatNum(elev.floor_2_height, "m"), kana: formatNum(kana.floor_2_height, "m"), sec: formatNum(sec.floor_2_height, "m") },
        h_story: { app: formatNum(app.story_height, "m"), elev: formatNum(elev.story_height, "m"), kana: formatNum(kana.story_height, "m"), sec: formatNum(sec.story_height, "m") },
        a_build: { app: formatNum(app.building_area, "㎡"), area: formatNum(area.building_area, "㎡") },
        a_f1:    { app: formatNum(app.floor_1_area, "㎡"), area: formatNum(area.floor_1_area, "㎡") },
        a_f2:    { app: formatNum(app.floor_2_area, "㎡"), area: formatNum(area.floor_2_area, "㎡") },
        a_total: { app: formatNum(app.total_area, "㎡"), area: formatNum(area.total_area, "㎡") },
        info_proj:   { app: formatStr(app.project_name), cad: formatStr(elev.project_name || kana.project_name || sec.project_name) },
        info_client: { app: formatStr(app.client_name), cad: formatStr(elev.client_name || kana.client_name || sec.client_name) },
        info_arch:   { app: formatStr(app.architect_name), cad: formatStr(elev.architect_name || kana.architect_name || sec.architect_name) },
        info_loc:    { app: formatStr(app.location), cad: formatStr(elev.location || kana.location || sec.location) }
    };

    Object.entries(extractedMap).forEach(([rowKey, cols]) => {
        Object.entries(cols).forEach(([colKey, origText]) => {
            const origEl = document.getElementById(`orig_${rowKey}_${colKey}`);
            if (origEl) {
                if (origText) {
                    origEl.textContent = `抽出: ${origText}`;
                    origEl.style.display = "block";
                } else {
                    origEl.textContent = "";
                    origEl.style.display = "none";
                }
            }
        });
    });

    const manualInputs = data.manual_inputs || {};
    document.querySelectorAll(".cad-manual-input").forEach((inp) => {
        const rk = inp.dataset.row;
        const ck = inp.dataset.col;
        const val = (manualInputs[rk] && manualInputs[rk][ck] !== undefined) ? manualInputs[rk][ck] : "";
        inp.value = val;
    });

    const rowReviews = data.row_reviews || {};
    document.querySelectorAll(".cad-confirmed-note").forEach((inp) => {
        const rk = inp.dataset.row;
        inp.value = (rowReviews[rk] && rowReviews[rk].confirmed_note !== undefined) ? rowReviews[rk].confirmed_note : "";
    });

    document.querySelectorAll(".cad-row-status").forEach((sel) => {
        const rk = sel.dataset.row;
        const st = (rowReviews[rk] && rowReviews[rk].status) ? rowReviews[rk].status : "未確認";
        sel.value = STATUS_STYLE_MAP[st] ? st : "未確認";
        applyStatusSelectStyle(sel);
    });

    const dateEl = document.getElementById("cad_report_date");
    if (dateEl) {
        dateEl.textContent = data.updated_at ? `更新日時: ${data.updated_at}` : "更新日時: 未保存";
    }
}

function collectComparisonPayload() {
    // 元の抽出結果 (results) はそのまま保持して上書きしない
    const payload = Object.assign({}, cadComparisonState);
    const manualInputs = {};
    const rowReviews = {};

    document.querySelectorAll(".cad-manual-input").forEach((inp) => {
        const rk = inp.dataset.row;
        const ck = inp.dataset.col;
        if (!manualInputs[rk]) manualInputs[rk] = {};
        manualInputs[rk][ck] = inp.value;
    });

    document.querySelectorAll(".cad-confirmed-note").forEach((inp) => {
        const rk = inp.dataset.row;
        if (!rowReviews[rk]) rowReviews[rk] = {};
        rowReviews[rk].confirmed_note = inp.value;
    });

    document.querySelectorAll(".cad-row-status").forEach((sel) => {
        const rk = sel.dataset.row;
        if (!rowReviews[rk]) rowReviews[rk] = {};
        rowReviews[rk].status = sel.value;
    });

    const now = new Date();
    const pad = (n) => String(n).padStart(2, "0");
    const ts = `${now.getFullYear()}/${pad(now.getMonth() + 1)}/${pad(now.getDate())} ${pad(now.getHours())}:${pad(now.getMinutes())}`;

    payload.manual_inputs = manualInputs;
    payload.row_reviews = rowReviews;
    payload.updated_at = ts;
    payload.mode = "manual";

    return payload;
}

async function saveManualComparisonNow(showAlert = false) {
    if (cadAutoSaveTimer) {
        clearTimeout(cadAutoSaveTimer);
        cadAutoSaveTimer = null;
    }
    const projectId = window.CAD_COMPARISON_PROJECT_ID;
    if (!projectId) return false;

    const payload = collectComparisonPayload();
    cadComparisonState = payload;

    setSaveBadge("saving", "⏳ 保存中...");
    const btn = document.getElementById("btn_save_cad_comparison");
    if (btn && showAlert) btn.disabled = true;

    try {
        const res = await fetch("api_save_cad_comparison.php", {
            method: "POST",
            credentials: "include",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                project_id: projectId,
                comparison_data: payload
            })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.error || `HTTP ${res.status}`);
        }
        const dateEl = document.getElementById("cad_report_date");
        if (dateEl) dateEl.textContent = `更新日時: ${payload.updated_at}`;
        setSaveBadge("saved", `✅ 保存済み (${payload.updated_at})`);
        if (showAlert) {
            alert("照合票を保存しました。");
        }
        return true;
    } catch (e) {
        console.error("照合票保存エラー:", e);
        setSaveBadge("error", "⚠️ 保存失敗");
        if (showAlert) {
            alert("照合票の保存に失敗しました: " + e.message);
        }
        return false;
    } finally {
        if (btn && showAlert) btn.disabled = false;
    }
}

// A4 帳票 PDF 出力（入力値をテキスト化して白紙化・欠落を防止）
async function exportCadComparisonPdf() {
    const reportEl = document.getElementById("cad_comparison_report");
    if (!reportEl) return;

    const btnExport = document.getElementById("btn_export_cad_pdf");
    const originalBtnText = btnExport ? btnExport.innerHTML : "";
    if (btnExport) {
        btnExport.disabled = true;
        btnExport.innerHTML = "<span>⏳ PDF生成中...</span>";
    }

    try {
        if (typeof html2pdf === "undefined") {
            await new Promise((resolve, reject) => {
                const script = document.createElement("script");
                script.src = "https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js";
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        }

        const clone = reportEl.cloneNode(true);
        // 元の input / select の現在値をテキスト要素へ変換
        const origInputs = reportEl.querySelectorAll("input, select");
        const cloneInputs = clone.querySelectorAll("input, select");
        origInputs.forEach((origEl, idx) => {
            const cEl = cloneInputs[idx];
            if (!cEl || !cEl.parentNode) return;
            const span = document.createElement("div");
            span.textContent = origEl.value || "-";
            span.style.fontSize = "10px";
            span.style.padding = "2px 3px";
            span.style.wordBreak = "break-all";
            if (origEl.classList.contains("cad-row-status")) {
                const st = STATUS_STYLE_MAP[origEl.value] || STATUS_STYLE_MAP["未確認"];
                span.style.fontWeight = "bold";
                span.style.color = st.color;
                span.style.background = st.bg;
                span.style.borderRadius = "3px";
                span.style.textAlign = "center";
            }
            cEl.parentNode.replaceChild(span, cEl);
        });

        clone.id = "cad_comparison_report_pdf_clone";
        clone.style.position = "fixed";
        clone.style.top = "0";
        clone.style.left = "0";
        clone.style.width = "750px";
        clone.style.maxWidth = "750px";
        clone.style.background = "#ffffff";
        clone.style.color = "#000000";
        clone.style.zIndex = "999999";
        clone.style.margin = "0";
        clone.style.boxShadow = "none";
        clone.style.border = "none";
        clone.style.padding = "20px";
        clone.style.fontFamily = "'Hiragino Kaku Gothic ProN', 'Meiryo', sans-serif";

        document.body.appendChild(clone);
        await new Promise(r => setTimeout(r, 100));

        const opt = {
            margin: 10,
            filename: `建築図書整合性照合票_案件ID${window.CAD_COMPARISON_PROJECT_ID || ''}.pdf`,
            image: { type: "jpeg", quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, logging: false },
            jsPDF: { unit: "mm", format: "a4", orientation: "portrait" }
        };

        await html2pdf().set(opt).from(clone).save();
        document.body.removeChild(clone);
    } catch (e) {
        console.error("PDF出力エラー:", e);
        alert("PDF出力中にエラーが発生しました: " + e.message);
        const stray = document.getElementById("cad_comparison_report_pdf_clone");
        if (stray) stray.remove();
    } finally {
        if (btnExport) {
            btnExport.disabled = false;
            btnExport.innerHTML = originalBtnText;
        }
    }
}
