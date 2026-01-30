<?php
header('Content-Type: text/html; charset=utf-8');

// Параметры placement
$placementOptions = [];
if (isset($_REQUEST['PLACEMENT_OPTIONS'])) {
	$tmp = json_decode($_REQUEST['PLACEMENT_OPTIONS'], true);
	if (is_array($tmp)) { $placementOptions = $tmp; }
}
$placementCode = isset($_REQUEST['PLACEMENT']) ? (string)$_REQUEST['PLACEMENT'] : '';

// Поиск шаблонов документов
$templatesDir = __DIR__ . '/templates/';
$templatesConfig = [
    'primary' => [],
    'repeat'  => [],
];

$modeToSubdir = [
    'primary' => 'first',
    'repeat'  => 'repeat',
];

foreach ($modeToSubdir as $mode => $subdir) {
    $globMask = $templatesDir . $subdir . '/*.docx';
    $files = glob($globMask) ?: [];
    foreach ($files as $path) {
        $fileName = basename($path);
        $baseName = preg_replace('~\.docx$~i', '', $fileName);
        $templatesConfig[$mode][] = [
            'baseName' => $baseName,
            'fileName' => $fileName,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Загрузка подписанных документов</title>
    <script src="https://api.bitrix24.com/api/v1/"></script>
    <style>
        body {
            font-family: "Open Sans", Arial, sans-serif;
            background: #f6f7f9;
            margin: 0;
            padding: 20px;
            color: #333;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            padding: 24px 28px;
            max-width: 720px;
            margin: 0 auto;
        }
        h1 {
            margin: 0 0 16px;
            font-size: 22px;
            color: #1d6ed7;
        }
        .status { margin-bottom: 16px; font-size: 15px; color: #555; }
        .hidden { display: none; }
        .templates-wrapper {
            margin-top: 12px;
        }
        .template-row {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            padding: 8px 0;
            border-bottom: 1px solid #f3f5f7;
            border-radius: 8px;
            transition: background 0.2s, border-color 0.2s;
        }
        .template-row.dragover {
            background: #f0f6ff;
            border-color: #1d6ed7;
        }
        .template-title {
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 6px;
            color: #333;
        }
        .template-input {
            display: inline-block;
        }
        .template-file-hint {
            margin-top: 4px;
        }
        .dropzone {
            border: 2px dashed #9bb7e6;
            background: #f0f6ff;
            border-radius: 12px;
            padding: 24px;
            text-align: center;
            color: #3366cc;
            transition: background 0.2s, border-color 0.2s;
        }
        .dropzone.dragover {
            background: #e5f0ff;
            border-color: #1d6ed7;
        }
        .file-input {
            margin-top: 12px;
        }
        .file-list {
            margin-top: 16px;
            border-top: 1px solid #eceff4;
            padding-top: 10px;
        }
        .file-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #f3f5f7;
        }
        .file-row span {
            color: #333;
        }
        .file-row button {
            padding: 6px 10px;
            border: none;
            border-radius: 6px;
            background: #e74c3c;
            color: #fff;
            cursor: pointer;
        }
        .actions {
            margin-top: 18px;
            display: flex;
            gap: 12px;
            align-items: center;
        }
        .btn-primary {
            padding: 12px 18px;
            border: none;
            border-radius: 8px;
            background: #0a8f3c;
            color: #fff;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-primary:disabled { opacity: 0.6; cursor: default; }
        .hint { color: #78889a; font-size: 13px; }
        .docs-block {
            margin-top: 12px;
            margin-bottom: 16px;
            padding: 10px 12px;
            border-radius: 10px;
            background: #f0f4ff;
        }
        .docs-title {
            font-weight: 600;
            margin-bottom: 6px;
            color: #1d3557;
            font-size: 14px;
        }
        .doc-row {
            display: flex;
            align-items: center;
            margin: 4px 0;
            gap: 6px;
        }
        .doc-link {
            color: #1d6ed7;
            text-decoration: none;
            font-size: 14px;
        }
        .doc-link:hover {
            text-decoration: underline;
        }
        .doc-icon-word {
            width: 18px;
            height: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .doc-icon-word svg {
            width: 100%;
            height: 100%;
            display: block;
        }
    </style>
</head>
<body>
    <div class="card">
		<h1 id="title">Загрузка подписанных документов</h1>
        <div id="status" class="status">Инициализация...</div>
        <div id="fioHint" class="hint hidden"></div>
        <div id="docsBlock" class="docs-block hidden">
            <div class="docs-title">Документы на общем диске</div>
            <div id="docsList"></div>
        </div>
        <div class="templates-wrapper">
            <div class="hint">Для каждого документа выберите соответствующий файл (скан, PDF и т.п.).</div>
            <div class="hint" style="margin-top:4px;">Ограничения: один файл до 20 МБ, суммарно до 50 МБ.</div>
            <div id="templatesContainer"></div>
        </div>
        <div class="actions">
            <button id="uploadBtn" class="btn-primary" style="background:#0a8f3c;" disabled>Сохранить</button>
            <span id="uploadStatus" class="status"></span>
        </div>
    </div>
    <!-- Иконка Word -->
    <template id="wordIconTemplate">
        <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
            <rect x="3" y="2" width="18" height="20" rx="2" ry="2" fill="#2a5699"/>
            <rect x="6" y="5" width="12" height="1.4" fill="#ffffff"/>
            <rect x="6" y="8" width="12" height="1.4" fill="#ffffff"/>
            <rect x="6" y="11" width="12" height="1.4" fill="#ffffff"/>
            <rect x="6" y="14" width="12" height="1.4" fill="#ffffff"/>
            <path d="M6 18l1.2-6h1.4l1 4.1L10.6 12h1.4l1.1 4.1L14 12h1.4L14 18h-1.6l-1-3.7L10.4 18H8.8L7.8 14.3 7 18Z" fill="#ffffff"/>
        </svg>
    </template>

    <script>
        const SERVER_OPTIONS = <?php echo json_encode($placementOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const SERVER_PLACEMENT = <?php echo json_encode($placementCode, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const TEMPLATES_BY_MODE = <?php echo json_encode($templatesConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

        const state = {
            entityTypeId: null,
            itemId: null,
            item: null,
            fio: '',
			usersCache: {},
			templateMode: null,
            templateFiles: {}, 
            templateMeta: {},  
        };

        function callMethod(method, params) {
            return new Promise((resolve, reject) => {
                BX24.callMethod(method, params, response => {
                    if (response.error()) {
                        reject(new Error(response.error_description()));
                    } else {
                        resolve(response.data());
                    }
                });
            });
        }

        function normalizeKey(value) {
            return String(value || '')
                .toLowerCase()
                .replace(/ё/g, 'е')
                .replace(/[^0-9a-zа-я_]+/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        }

        function tryParseJson(str) {
            try { return JSON.parse(str); } catch { return null; }
        }

        function decodePlacementOptions(raw) {
            if (!raw) return null;
            try {
                const decoded = decodeURIComponent(raw);
                const j = tryParseJson(decoded);
                if (j) return j;
            } catch {}
            try {
                const txt = atob(raw);
                const j2 = tryParseJson(txt) || tryParseJson(decodeURIComponent(txt));
                if (j2) return j2;
            } catch {}
            return null;
        }

        function getOptionsFromUrl() {
            try {
                const search = new URLSearchParams(location.search);
                const hash = new URLSearchParams(location.hash ? location.hash.slice(1) : '');
                const raw = search.get('PLACEMENT_OPTIONS') || hash.get('PLACEMENT_OPTIONS') || '';
                const obj = decodePlacementOptions(raw);
                if (obj && (obj.ENTITY_TYPE_ID || obj.ENTITY_ID || obj.ID || obj.entityTypeId || obj.entityId)) {
                    console.log('🔵 [upload] options from URL:', obj);
                    return obj;
                }
            } catch (e) {
                console.warn('⚠️ [upload] URL options parse failed:', e);
            }
            return null;
        }

        function extractIds(...sources) {
            let entityTypeId = 0;
            let itemId = 0;
            for (const src of sources) {
                if (!src || typeof src !== 'object') continue;
                const e = Number(
                    src.ENTITY_TYPE_ID ?? src.entityTypeId ?? src.entity_type_id ?? src.ownerTypeId ?? src.typeId
                );
                const i = Number(
                    src.ID ?? src.ENTITY_ID ?? src.entityId ?? src.element_id ?? src.ITEM_ID ?? src.itemId ?? src.ownerId
                );
                if (!entityTypeId && Number.isFinite(e) && e > 0) entityTypeId = e;
                if (!itemId && Number.isFinite(i) && i > 0) itemId = i;
                if (entityTypeId && itemId) break;
            }
            return { entityTypeId, itemId };
        }

        function parseEntityTypeIdFromPlacement(p) {
            const s = String(p || '');
            const m = s.match(/CRM_DYNAMIC_(\d+)_/i);
            return m ? Number(m[1]) : 0;
        }

        function getPlacementFromUrl() {
            try {
                const search = new URLSearchParams(location.search);
                const hash = new URLSearchParams(location.hash ? location.hash.slice(1) : '');
                return search.get('PLACEMENT') || hash.get('PLACEMENT') || '';
            } catch { return ''; }
        }

        async function getUserInfo(id) {
            if (!id) return null;
            const num = Number(id);
            if (!Number.isFinite(num) || num <= 0) return null;
            if (state.usersCache[num]) return state.usersCache[num];
            const res = await callMethod('user.get', { ID: num });
            const user = Array.isArray(res) ? res[0] : null;
            if (!user) return null;
            const fio = [user.LAST_NAME || '', user.NAME || '', user.SECOND_NAME || '']
                .map(s => String(s).trim())
                .filter(Boolean)
                .join(' ');
            const result = { id: String(num), fio: fio || (user.NAME || '') };
            state.usersCache[num] = result;
            return result;
        }

        async function getItemFieldsLabelMap(entityTypeId) {
            const res = await callMethod('crm.item.fields', { entityTypeId });
            const dict = (res && res.fields && typeof res.fields === 'object') ? res.fields : {};
            const map = {};
            Object.keys(dict).forEach(name => {
                const meta = dict[name] || {};
                const entry = {
                    name,
                    type: normalizeKey(meta.type || meta.dataType || meta.fieldType),
                    multiple: Boolean(meta.isMultiple || meta.multiple),
                    source: 'item',
                    meta
                };
                const titles = [];
                if (typeof meta.title === 'string') titles.push(meta.title);
                if (meta.formLabel && typeof meta.formLabel === 'object') {
                    Object.values(meta.formLabel).forEach(v => { const s = String(v || '').trim(); if (s) titles.push(s); });
                }
                if (meta.listLabel && typeof meta.listLabel === 'object') {
                    Object.values(meta.listLabel).forEach(v => { const s = String(v || '').trim(); if (s) titles.push(s); });
                }
                titles.push(name);
                titles.forEach(t => {
                    const key = normalizeKey(t);
                    if (!key) return;
                    if (!map[key]) map[key] = entry;
                });
            });
            return map;
        }

        function resolveFieldValue(raw, meta) {
            if (raw === undefined || raw === null) return undefined;
            let value = raw;
            if (typeof raw === 'object') {
                if ('value' in raw && Object.keys(raw).length === 1) {
                    value = raw.value;
                } else if ('ID' in raw && Object.keys(raw).length === 1) {
                    value = raw.ID;
                }
            }
            if (meta && meta.multiple && Array.isArray(value)) {
                return value;
            }
            return value;
        }

        async function init() {
            const statusEl = document.getElementById('status');
			const titleEl = document.getElementById('title');
            const fioHint = document.getElementById('fioHint');
            const templatesContainer = document.getElementById('templatesContainer');
            const uploadBtn = document.getElementById('uploadBtn');
            const uploadStatus = document.getElementById('uploadStatus');
            const docsBlock = document.getElementById('docsBlock');
            const docsList = document.getElementById('docsList');
            const wordIconTemplate = document.getElementById('wordIconTemplate');

            try {
                console.log('🔵 [upload] init start');
                const urlOpts = getOptionsFromUrl();
                let placementInfo = null;
                let options = null;
                let placementStr = '';
                if (SERVER_OPTIONS && typeof SERVER_OPTIONS === 'object' && Object.keys(SERVER_OPTIONS).length) {
                    options = SERVER_OPTIONS;
                    placementStr = SERVER_PLACEMENT || '';
                }
                if (!options && urlOpts) {
                    options = urlOpts;
                    placementStr = 'URL_FALLBACK';
                }
                if (!options) {
                    if (!BX24.placement || typeof BX24.placement.info !== 'function') {
                        throw new Error('BX24.placement API недоступен в этом контексте');
                    }
                    placementInfo = await new Promise((resolve) => {
                        BX24.placement.info(info => resolve(info || {}));
                    });
                    options = placementInfo?.options || {};
                    placementStr = (placementInfo.placement || placementInfo.placementId || '').toString();
                }
                if (!placementStr) {
                    const pFromUrl = getPlacementFromUrl();
                    if (pFromUrl) {
                        placementStr = pFromUrl;
                    }
                }
                const ids = extractIds(
                    options,
                    urlOpts || {},
                    (placementInfo && placementInfo.options) || {},
                    { entityTypeId: parseEntityTypeIdFromPlacement(placementStr) }
                );
                state.entityTypeId = ids.entityTypeId;
                state.itemId = ids.itemId;

                if (!state.entityTypeId || !state.itemId) {
                    throw new Error('Не удалось определить параметры placement (entityTypeId или itemId).');
                }

                statusEl.textContent = 'Получаем элемент и определяем ФИО...';
                const itemData = await callMethod('crm.item.get', { entityTypeId: state.entityTypeId, id: state.itemId });
                const item = itemData?.item || itemData?.result?.item || itemData || {};
                state.item = item.fields ? item : { fields: item };
                const fields = state.item.fields || {};

				// Определение режима документов по текущей стадии
				try {
					const currentStageId = String(fields.stageId || fields.STAGE_ID || '');
					const categoryId = Number(fields.categoryId || fields.CATEGORY_ID || 0);

					if (currentStageId && categoryId && state.entityTypeId) {
						let stagesResp = null;
						try {
							stagesResp = await callMethod('crm.status.list', {
								order: { SORT: 'ASC' },
								filter: { ENTITY_ID: `DT${state.entityTypeId}_${categoryId}` },
								select: ['STATUS_ID', 'SORT', 'NAME', 'ID']
							});
						} catch (e) {
							stagesResp = null;
						}
						let stages = Array.isArray(stagesResp?.stages) ? stagesResp.stages
							: (Array.isArray(stagesResp?.result?.stages) ? stagesResp.result.stages
							: (Array.isArray(stagesResp?.result) ? stagesResp.result : (Array.isArray(stagesResp) ? stagesResp : [])));
						stages = stages || [];
						stages = stages.map(s => {
							const statusId = s.STATUS_ID || s.ID || s.statusId || s.StatusId || '';
							return { ...s, STATUS_ID: statusId, SORT: Number(s.SORT || 0) };
						});
						stages.sort((a, b) => (Number(a?.SORT || 0) - Number(b?.SORT || 0)));
						let idx = null;
						for (let i = 0; i < stages.length; i++) {
							if (String(stages[i]?.STATUS_ID || '') === currentStageId) { idx = i; break; }
						}
						if (idx === 0) {
							state.templateMode = 'primary';
						} else if (idx === 1) {
							state.templateMode = 'repeat';
						} else if (idx === null) {
							// Эвристика по коду стадии
							const parts = currentStageId.split(':');
							const code = parts.length > 1 ? parts[1] : '';
							if (code === 'NEW') state.templateMode = 'primary';
							else if (code === 'SUCCESS') state.templateMode = null;
							else state.templateMode = 'repeat';
						} else {
							state.templateMode = null;
						}
					}
				} catch (e) {
					console.warn('[upload] compute template mode failed', e);
				}
				// Обновление заголовка
				if (state.templateMode === 'primary') {
					titleEl.textContent = 'Загрузка подписанных документов — первичные документы';
				} else if (state.templateMode === 'repeat') {
					titleEl.textContent = 'Загрузка подписанных документов — повторные документы';
				}

                // Определение ФИО: приоритет — поле CRM, затем ручное, затем название элемента
                let fio = '';
                try {
                    const fieldsMeta = await getItemFieldsLabelMap(state.entityTypeId);
                    const employeeMeta = fieldsMeta[normalizeKey('ФИО (Если человек есть в ЦРМ)')];
                    const fioManualMeta = fieldsMeta[normalizeKey('ФИО (Если человека еще нет в Базе ЦРМ)')] || fieldsMeta[normalizeKey('ФИО (если нет в базе)')];
                    let empId = employeeMeta ? resolveFieldValue(fields[employeeMeta.name], employeeMeta) : null;
                    if (Array.isArray(empId)) empId = empId[0];
                    if (!fio && empId) {
                        const user = await getUserInfo(empId);
                        if (user && user.fio) fio = user.fio;
                    }
                    if (!fio && fioManualMeta) {
                        fio = String(resolveFieldValue(fields[fioManualMeta.name], fioManualMeta) || '').trim();
                    }
                } catch (e) {
                    console.warn('⚠️ [upload] FIO resolve failed via labels:', e);
                }
                if (!fio) {
                    fio = String(fields.TITLE || fields.title || '').trim();
                }
                state.fio = fio || '';
                if (state.fio) {
                    fioHint.classList.remove('hidden');
                    fioHint.textContent = 'Определено ФИО: ' + state.fio;
                }
                async function loadDiskDocs() {
                    if (!state.fio) return;
                    try {
                        const fd = new FormData();
                        fd.append('domain', BX24.getDomain());
                        fd.append('auth_id', BX24.getAuth().access_token);
                        fd.append('fio', state.fio);
                        if (state.templateMode === 'primary' || state.templateMode === 'repeat') {
                            fd.append('mode', state.templateMode);
                        }
                        const url = window.location.origin + window.location.pathname.replace('toolbar.php', 'list_ot_docs.php');
                        const resp = await fetch(url, { method: 'POST', body: fd });
                        const text = await resp.text();
                        let data;
                        try { data = JSON.parse(text); } catch { return; }
                        if (data.error || !data.status) return;
                        // Отображение документов из папки "на подпись"
                        const items = Array.isArray(data.toSign) ? data.toSign : [];
                        if (!items.length) {
                            docsBlock.classList.add('hidden');
                            docsList.innerHTML = '';
                            return;
                        }
                        const frag = document.createDocumentFragment();
                        items.forEach((file) => {
                            const row = document.createElement('div');
                            row.className = 'doc-row';
                            const iconWrap = document.createElement('span');
                            iconWrap.className = 'doc-icon-word';
                            if (wordIconTemplate && wordIconTemplate.content) {
                                iconWrap.appendChild(wordIconTemplate.content.firstElementChild.cloneNode(true));
                            }
                            const link = document.createElement('a');
                            link.href = file.download || '#';
                            link.target = '_blank';
                            link.rel = 'noreferrer noopener';
                            link.textContent = file.name || 'документ';
                            link.className = 'doc-link';
                            // Открытие в новой вкладке
                            if (!file.download) {
                                link.addEventListener('click', (e) => e.preventDefault());
                            }
                            row.appendChild(iconWrap);
                            row.appendChild(link);
                            frag.appendChild(row);
                        });
                        docsList.innerHTML = '';
                        docsList.appendChild(frag);
                        docsBlock.classList.remove('hidden');
                    } catch (e) {
                    }
                }

                loadDiskDocs();
                statusEl.textContent = 'Готово. Добавьте файлы и выполните загрузку.';

                // Построение полей загрузки
                function renderTemplateInputs() {
                    if (!templatesContainer) return;
                    state.templateFiles = {};
                    state.templateMeta = {};

                    let mode = state.templateMode;
                    const modesToShow = mode === 'primary' || mode === 'repeat'
                        ? [mode]
                        : ['primary', 'repeat'];

                    const blocks = [];
                    modesToShow.forEach(m => {
                        const list = Array.isArray(TEMPLATES_BY_MODE[m]) ? TEMPLATES_BY_MODE[m] : [];
                        if (!list.length) return;
                        if (modesToShow.length > 1) {
                            blocks.push(
                                `<div class="hint" style="margin-top:12px;margin-bottom:4px;">${
                                    m === 'primary'
                                        ? 'Первичные документы'
                                        : 'Повторные документы'
                                }</div>`
                            );
                        }
                        list.forEach((tpl, idx) => {
                            const inputName = `file_${m}_${idx}`;
                            const base = tpl.baseName || tpl.fileName || inputName;
                            state.templateMeta[inputName] = { base, mode: m, index: idx };
                            blocks.push(
                                `<div class="template-row">
                                    <div class="template-title">${escapeHtml(base)}</div>
                                    <input 
                                        type="file" 
                                        class="template-input template-file-input" 
                                        name="${escapeHtml(inputName)}" 
                                        data-mode="${escapeHtml(m)}" 
                                        data-index="${idx}" 
                                        data-base="${escapeHtml(base)}"
                                        accept=".doc,.docx,.pdf,.jpg,.jpeg,.png"
                                    />
                                    <div class="hint template-file-hint" data-field="${escapeHtml(inputName)}">Файл не выбран (можно перетащить сюда)</div>
                                </div>`
                            );
                        });
                    });

                    templatesContainer.innerHTML = blocks.join('') || '<div class="hint">Для текущего режима нет доступных шаблонов.</div>';
                    const inputs = Array.from(templatesContainer.querySelectorAll('.template-file-input'));
                    uploadBtn.disabled = inputs.length === 0;

                    // Drag&Drop
                    function preventDefaults(e) {
                        e.preventDefault();
                        e.stopPropagation();
                    }

                    inputs.forEach(input => {
                        const fieldName = input.name;
                        const row = input.closest('.template-row');
                        const hintEl = row ? row.querySelector('.template-file-hint') : null;

                        function updateHint(file) {
                            if (!hintEl) return;
                            if (file) {
                                hintEl.textContent = `Выбран файл: ${file.name}`;
                            } else {
                                hintEl.textContent = 'Файл не выбран (можно перетащить сюда)';
                            }
                        }

                        input.addEventListener('change', () => {
                            const file = input.files && input.files[0];
                            if (file) {
                                state.templateFiles[fieldName] = file;
                                updateHint(file);
                            } else {
                                delete state.templateFiles[fieldName];
                                updateHint(null);
                            }
                        });

                        if (!row) return;

                        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(ev => {
                            row.addEventListener(ev, preventDefaults, false);
                        });
                        row.addEventListener('dragover', () => row.classList.add('dragover'));
                        row.addEventListener('dragleave', () => row.classList.remove('dragover'));
                        row.addEventListener('drop', (e) => {
                            row.classList.remove('dragover');
                            const dt = e.dataTransfer;
                            const files = dt && dt.files ? dt.files : [];
                            if (!files.length) return;
                            const file = files[0];
                            state.templateFiles[fieldName] = file;
                            updateHint(file);
                        });
                    });
                }

                renderTemplateInputs();

                uploadBtn.addEventListener('click', async () => {
                    uploadStatus.textContent = '';
                    const MAX_TOTAL_MB = 50;
                    const MAX_FILE_MB = 20;

                    const entries = Object.entries(state.templateFiles || {});
                    let totalBytes = 0;

                    for (const [, file] of entries) {
                        if (!file) continue;
                        if (file.size > MAX_FILE_MB * 1024 * 1024) {
                            uploadStatus.textContent = `Файл «${file.name}» превышает ${MAX_FILE_MB} МБ.`;
                            return;
                        }
                        totalBytes += file.size;
                    }

                    if (!entries.length) {
                        uploadStatus.textContent = 'Не выбраны файлы для загрузки.';
                        return;
                    }

                    if (totalBytes > MAX_TOTAL_MB * 1024 * 1024) {
                        uploadStatus.textContent = `Суммарный размер файлов превышает ${MAX_TOTAL_MB} МБ.`;
                        return;
                    }
                    uploadBtn.disabled = true;
                    uploadStatus.textContent = 'Сохраняем: загружаем файлы...';
                    try {
                        // 1) Загрузка файлов
                        const fd = new FormData();
                        fd.append('domain', BX24.getDomain());
                        fd.append('auth_id', BX24.getAuth().access_token);
                        fd.append('fio', state.fio || '');
                        if (state.templateMode === 'primary' || state.templateMode === 'repeat') {
                            fd.append('mode', state.templateMode);
                        }
                        fd.append('entityTypeId', String(state.entityTypeId || ''));
                        fd.append('itemId', String(state.itemId || ''));

                        entries.forEach(([fieldName, file]) => {
                            if (!file) return;
                            const meta = state.templateMeta[fieldName] || {};
                            const base = meta.base || '';
                            fd.append(fieldName, file, file.name);
                            if (base) {
                                fd.append(`templateBase[${fieldName}]`, base);
                            }
                        });
                        const url = window.location.origin + window.location.pathname.replace('toolbar.php', 'upload_signed.php');
                        const resp = await fetch(url, { method: 'POST', body: fd });
                        if (resp.status === 413) {
                            uploadStatus.textContent = 'Файлы слишком большие. Увеличьте лимиты сервера.';
                            return;
                        }
                        const text = await resp.text();
                        let result;
                        try { result = JSON.parse(text); } catch { throw new Error('Сервер вернул не-JSON ответ: ' + text.slice(0, 200)); }
                        if (result.error) throw new Error(result.error.details || result.error);

                        // 2) Перевод стадии в «Успех»
                        uploadStatus.textContent = 'Сохраняем: переводим стадию в «Успех»...';
                        let itemFields = (state.item && state.item.fields) ? state.item.fields : null;
                        if (!itemFields) {
                            const itemData = await callMethod('crm.item.get', { entityTypeId: state.entityTypeId, id: state.itemId });
                            const item = itemData?.item || itemData?.result?.item || itemData || {};
                            state.item = item.fields ? item : { fields: item };
                            itemFields = state.item.fields || {};
                        }
                        const categoryId = Number(itemFields.categoryId || itemFields.CATEGORY_ID || 0);
                        if (!categoryId) {
                            throw new Error('Не удалось определить категорию элемента.');
                        }
                        const successStageId = `DT${state.entityTypeId}_${categoryId}:SUCCESS`;
                        const currentStageId = itemFields.stageId || itemFields.STAGE_ID;
                        if (!currentStageId || String(currentStageId) !== String(successStageId)) {
                            await callMethod('crm.item.update', {
                                entityTypeId: state.entityTypeId,
                                id: state.itemId,
                                fields: { stageId: String(successStageId) }
                            });
                        }

                        // 3) Уведомление
                        uploadStatus.textContent = 'Сохраняем: отправляем уведомление...';
                        try {
                            const updated = await callMethod('crm.item.get', { entityTypeId: state.entityTypeId, id: state.itemId });
                            const updItem = updated?.item || updated?.result?.item || updated || {};
                            const updFields = updItem.fields || updItem || {};
                            const responsibleId = Number(updFields.assignedById || updFields.ASSIGNED_BY_ID || 0);
                            if (responsibleId > 0) {
                                const domain = BX24.getDomain();
                                const itemUrl = `https://${domain}/crm/type/${state.entityTypeId}/details/${state.itemId}/`;
                                const fio = state.fio || (updFields.TITLE || updFields.title || '');
                                const message = `Загружены подписанные документы по заявке по охране труда для [URL=${itemUrl}]${fio || 'сотрудника'}[/URL]. Стадия переведена в «Успех».`;
                                await callMethod('im.notify.system.add', {
                                    USER_ID: responsibleId,
                                    MESSAGE: message
                                });
                            }
                        } catch (e) {
                            console.warn('notify failed', e);
                        }

                        // 4) Финиш
                        uploadStatus.textContent = 'Сохранено: файлы загружены, стадия «Успех», уведомление отправлено.';
                        state.templateFiles = {};
                        const inputs = document.querySelectorAll('.template-file-input');
                        inputs.forEach(input => { input.value = ''; });
                        const hints = document.querySelectorAll('.template-file-hint');
                        hints.forEach(h => { h.textContent = 'Файл не выбран (можно перетащить сюда)'; });
                    } catch (err) {
                        uploadStatus.textContent = err.message || 'Ошибка сохранения.';
                    } finally {
                        uploadBtn.disabled = false;
                    }
                });
            } catch (error) {
                console.error(error);
                const el = document.getElementById('status');
                if (el) el.textContent = error.message || 'Ошибка инициализации.';
            }
        }

        function escapeHtml(s) {
            return String(s || '').replace(/[&<>"']/g, c => (
                { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
            ));
        }

        if (typeof BX24 === 'undefined' || !BX24) {
            console.error('❌ [upload] BX24 not available');
            const el = document.getElementById('status');
            if (el) el.textContent = 'Ошибка: страница должна открываться через Bitrix24 placement.';
        } else {
            BX24.init(() => {
                init();
            });
        }
    </script>
</body>
</html>
