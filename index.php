<?php header('Content-Type: text/html; charset=utf-8'); ?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Охрана труда APP</title>
    <script src="https://api.bitrix24.com/api/v1/"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2fc6f6;
            --primary-hover: #2ab0db;
            --text-main: #333;
            --text-secondary: #666;
            --bg-color: #f5f7fa;
            --card-bg: #ffffff;
            --border-color: #e6e9ed;
            --error-color: #ff4d4f;
            --success-color: #52c41a;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg-color);
            margin: 0;
            padding: 40px 20px;
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            box-sizing: border-box;
        }

        .container {
            width: 100%;
            max-width: 600px;
            background: var(--card-bg);
            padding: 40px 50px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.04);
            transition: all 0.3s ease;
        }

        h1 {
            text-align: center;
            color: var(--text-main);
            margin-bottom: 30px;
            margin-top: 0;
            font-size: 24px;
            font-weight: 700;
        }

        label {
            display: block;
            margin-top: 20px;
            margin-bottom: 8px;
            font-weight: 500;
            font-size: 14px;
            color: var(--text-secondary);
        }

        select,
        input {
            width: 100%;
            padding: 12px 16px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            font-size: 15px;
            background-color: #fff;
            box-sizing: border-box;
            transition: border-color 0.2s, box-shadow 0.2s;
            font-family: inherit;
            appearance: none;
        }

        /* Кастомная стрелка для select */
        select {
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23666' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 16px;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(47, 198, 246, 0.1);
        }
        
        select:invalid, input::placeholder {
             color: #a0a0a0;
        }

        button {
            width: 100%;
            background: var(--primary-color);
            color: white;
            border: none;
            margin-top: 35px;
            padding: 16px;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            font-weight: 600;
            transition: background 0.2s, transform 0.1s;
            box-shadow: 0 4px 12px rgba(47, 198, 246, 0.2);
        }

        button:hover {
            background: var(--primary-hover);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(47, 198, 246, 0.3);
        }

        button:active {
            transform: translateY(1px);
        }

        button:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .loading {
            text-align: center;
            color: var(--text-secondary);
            margin-top: 20px;
            font-size: 14px;
        }

        .success-message {
            text-align: center;
            padding: 20px;
            display: none;
            animation: fadeIn 0.5s ease-out;
        }
        
        .success-icon {
            font-size: 60px;
            color: var(--success-color);
            margin-bottom: 20px;
            display: block;
        }

        .success-message h2 {
            font-size: 22px;
            margin-bottom: 10px;
            color: var(--text-main);
        }
        
        .success-message p {
            color: var(--text-secondary);
            line-height: 1.5;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 600px) {
            .container {
                padding: 25px;
            }
            body {
                padding: 10px;
            }
        }

        /* Макет с сайдбаром */
        .page-wrapper {
            display: flex;
            gap: 20px;
            align-items: flex-start;
            justify-content: center;
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
        }

        .container {
            flex: 1;
        }

        .info-sidebar {
            width: 300px;
            background: var(--card-bg);
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.04);
            position: sticky;
            top: 20px;
            box-sizing: border-box;
            flex-shrink: 0;
        }

        .sidebar-section {
            margin-bottom: 30px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 20px;
        }
        .sidebar-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .sidebar-title {
            font-size: 18px;
            font-weight: 700;
            margin-top: 0;
            margin-bottom: 15px;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-item {
            margin-bottom: 15px;
        }
        .info-item h4 {
            font-size: 15px;
            margin: 0 0 5px 0;
            font-weight: 600;
        }
        .info-item p {
            font-size: 13px;
            color: var(--text-secondary);
            margin: 0 0 5px 0;
            line-height: 1.4;
        }
        .video-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 13px;
            color: #ff0000;
            text-decoration: none;
            font-weight: 500;
            margin-top: 2px;
        }
        .video-link:hover {
            text-decoration: underline;
        }

        .help-btn-link {
            display: block;
            background: var(--success-color);
            color: white;
            text-align: center;
            padding: 14px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .help-btn-link:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(82, 196, 26, 0.3);
        }

        @media (max-width: 950px) {
            .page-wrapper {
                flex-direction: column;
                align-items: center;
            }
            .info-sidebar {
                width: 100%;
                max-width: 600px;
                position: static;
                order: 2;
            }
            .container {
                order: 1;
            }
        }
    </style>
</head>

<body>
    <div class="page-wrapper">
    <div class="container" id="mainContainer">
        <h1 id="formTitle">Форма инструктажа</h1>

        <form id="ohForm">
            <label>Вид заявки</label>
            <select id="requestType">
                <option value="new" selected>Сотрудник не оформлен (Новый)</option>
                <option value="exist">Сотрудник уже оформлен</option>
            </select>

            <label>ФИО (если человек есть в CRM)</label>
            <select id="employeeSelect">
                <option value="" selected>Ввести вручную</option>
            </select>

            <div id="manualFioBlock">
                <label>ФИО (если нет в базе)</label>
                <input type="text" id="fioManual" name="fio" placeholder="Введите ФИО">
            </div>

            <label>Дата рождения*</label>
            <input type="date" id="birthDate" name="birth">

            <label>Должность</label>
            <select id="positionSelect">
                <option value="" disabled selected>Выберите должность...</option>
            </select>

            <label>Наименование компании</label>
            <select id="companySelect">
                <option value="" disabled selected>Выберите компанию...</option>
            </select>
            
            <label>Наименование локального акта</label>
            <select id="actSelect">
                <option value="" disabled selected>Выберите акт...</option>
            </select>

            <label>Дата приёма (оформления документов)</label>
            <input type="date" id="hireDate" name="hire">

            <label>Непосредственный руководитель*</label>
            <select id="managerSelect">
                <option value="" disabled selected>Выберите руководителя...</option>
            </select>

            <label>Ответственный по охране труда*</label>
            <select id="otSelect">
                <option value="" disabled selected>Выберите ответственного...</option>
            </select>

            <label>Ответственный за заявку по охране труда (загрузить/выгрузить документы)*</label>
            <select id="requestSelect">
                <option value="" disabled selected>Выберите ответственного...</option>
            </select>

            <label>Структурное подразделение</label>
            <select id="departmentSelect">
                <option value="" disabled selected>Выберите подразделение...</option>
            </select>

            <button type="submit">Создать заявку</button>
        </form>
        
        <div id="successMessage" class="success-message">
            <span class="success-icon">🎉</span>
            <h2>Заявка принята!</h2>
            <p>Создается заявка и формируются документы, обычно это занимает несколько секунд.</p>
            <p id="successLinkWrapper" style="margin-top:8px; display:none;">
                <a id="successItemLink" href="#" target="_blank" rel="noreferrer noopener">
                    Открыть созданную заявку в Bitrix24
                </a>
            </p>
        </div>

        <div class="loading" id="loadingMsg">
            <svg width="24" height="24" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="var(--primary-color)"><style>.spinner_b2T7{animation:spinner_xe7Q .8s linear infinite}.spinner_YRVV{animation-delay:-.65s}.spinner_c9oY{animation-delay:-.5s}@keyframes spinner_xe7Q{93.75%,100%{r:3px}46.875%{r:.2px}}</style><circle class="spinner_b2T7" cx="4" cy="12" r="3"/><circle class="spinner_b2T7 spinner_YRVV" cx="12" cy="12" r="3"/><circle class="spinner_b2T7 spinner_c9oY" cx="20" cy="12" r="3"/></svg>
            <br>Загрузка данных из Битрикс...
        </div>
    </div> <!-- End .container -->

    <div class="info-sidebar">
        <div class="sidebar-section">
            <h3 class="sidebar-title">📚 Инструкции</h3>
            
            <div class="info-item">
                <h4>1. Работа с разделом</h4>
                <p>Краткое описание того, как заполнять форму, какие поля обязательны и что происходит после нажатия кнопки.</p>
                <a href="#" target="_blank" class="video-link">▶ Видео-инструкция</a>
            </div>

            <div class="info-item">
                <h4>2. Общая настройка</h4>
                <p>Информация о том, как работает приложение в целом, как настраиваются шаблоны и процессы.</p>
                <a href="#" target="_blank" class="video-link">▶ Видео-инструкция</a>
            </div>
        </div>

        <div class="sidebar-section">
            <h3 class="sidebar-title">🆘 Нужна помощь?</h3>
            <p style="margin-bottom: 15px; font-size: 13px; color: var(--text-secondary);">
                Если что-то работает не так или вам нужна помощь с настройкой CRM, наши специалисты готовы помочь.
            </p>
            <a href="https://bitrix24.ru/" target="_blank" class="help-btn-link">
                Оставить заявку
            </a>
        </div>
    </div>

    </div> <!-- End .page-wrapper -->

    <script>
        BX24.init(async function () {
            console.log("Bitrix24 SDK инициализирован");
            // Завершение установки при первом запуске
            try {
                const params = new URLSearchParams(location.search);
                if (params.get('installed') === '1' && typeof BX24.installFinish === 'function') {
                    BX24.installFinish();
                }
            } catch (e) {
                console.warn('installFinish call failed:', e);
            }
            const loading = document.getElementById('loadingMsg');

            BX24.callMethod("user.get", { FILTER: { ACTIVE: "Y" } }, res => {
                if (res.error()) {
                    console.error("Ошибка user.get:", res.error());
                    loading.textContent = "Ошибка загрузки пользователей.";
                    return;
                }

                const users = res.data();
                const selects = ['employeeSelect', 'managerSelect', 'otSelect', 'requestSelect'];
                selects.forEach(id => {
                    const sel = document.getElementById(id);
                    if (id === 'employeeSelect') {
                        sel.innerHTML = '<option value="">Ввести вручную</option>';
                    } else {
                        sel.innerHTML = '<option value="">Выберите...</option>';
                    }
                    users.forEach(u => {
                        const opt = document.createElement('option');
                        opt.value = u.ID;
                        const fio = [u.LAST_NAME || '', u.NAME || '', u.SECOND_NAME || '']
                            .map(s => String(s).trim())
                            .filter(Boolean)
                            .join(' ');
                        opt.textContent = fio || (u.NAME || '');
                        opt.dataset.position = u.WORK_POSITION || '';
                        sel.appendChild(opt);
                    });
                });

                loadLists();

                // Автозаполнение
                const employeeSelect = document.getElementById('employeeSelect');
                const manualFioBlock = document.getElementById('manualFioBlock');
                const manualFioInput = document.getElementById('fioManual');

                employeeSelect.addEventListener('change', () => {
                    const userId = employeeSelect.value;
                    if (userId) {
                        manualFioBlock.style.display = 'none';
                        manualFioInput.value = '';
                        prefillFromUser(userId);
                    } else {
                        manualFioBlock.style.display = 'block';
                        setInputValue(document.getElementById('birthDate'), '');
                        setInputValue(document.getElementById('hireDate'), '');
                        setSelectValue(document.getElementById('positionSelect'), '');
                    }
                });
            });
        });

        async function getListByNameOrCode(name, code) {
            const types = ["lists", "bitrix_processes"];
            for (const type of types) {
                const res = await new Promise(resolve => {
                    BX24.callMethod("lists.get", { IBLOCK_TYPE_ID: type }, r => resolve(r));
                });
                if (res.error && res.error()) {
                    console.error("Ошибка lists.get:", res.error());
                    continue;
                }
                const data = res.data ? res.data() : [];
                const foundByCode = (data || []).find(l => (l.CODE && l.CODE === code) || (l.IBLOCK_CODE && l.IBLOCK_CODE === code));
                if (foundByCode) return { id: foundByCode.ID, type };
                const foundByName = (data || []).find(l => l.NAME === name);
                if (foundByName) return { id: foundByName.ID, type };
            }
            return null;
        }

        async function loadLists() {
            const pos = await getListByNameOrCode("Должности", "positions");
            const comp = await getListByNameOrCode("Наименования компаний", "company_names");
            const dep = await getListByNameOrCode("Структурное подразделение", "departments");
            const acts = await getListByNameOrCode("Локальные акты", "local_acts");

            if (!pos || !comp || !dep) {
                console.warn("Не найдены основные справочники.");
            }

            const loadSelect = (id, iblockId, iblockType) => {
                if (!iblockId) return;
                BX24.callMethod("lists.element.get", {
                    IBLOCK_TYPE_ID: iblockType,
                    IBLOCK_ID: iblockId
                }, res => {
                    if (res.error()) {
                        console.error("Ошибка lists.element.get:", res.error());
                    } else {
                        const sel = document.getElementById(id);
                        sel.innerHTML = '<option value="">Выберите...</option>';
                        res.data().forEach(el => {
                            const opt = document.createElement('option');
                            opt.value = el.ID;
                            opt.textContent = el.NAME;
                            opt.dataset.name = el.NAME;
                            sel.appendChild(opt);
                        });
                        applyPendingSelection(sel);
                    }
                });
            };

            if(pos) loadSelect("positionSelect", pos.id, pos.type);
            if(comp) loadSelect("companySelect", comp.id, comp.type);
            if(dep) loadSelect("departmentSelect", dep.id, dep.type);
            if(acts) loadSelect("actSelect", acts.id, acts.type);

            document.getElementById("loadingMsg").style.display = "none";
        }

        function generatePlaceholderValue(label) {
            const key = normalizeKey(label);
            return key ? `__prefill__${key}` : '__prefill__';
        }

        function getOrCreatePendingOption(selectEl, label) {
            if (!selectEl) return null;
            const existing = Array.from(selectEl.options || []).find(o => o.dataset && o.dataset.prefill === '1');
            if (existing) {
                existing.textContent = label;
                existing.dataset.name = label;
                existing.value = generatePlaceholderValue(label);
                return existing;
            }
            const opt = document.createElement('option');
            opt.value = generatePlaceholderValue(label);
            opt.textContent = label;
            opt.dataset.prefill = '1';
            opt.dataset.name = label;
            selectEl.appendChild(opt);
            return opt;
        }

        function removePendingOption(selectEl) {
            if (!selectEl) return;
            const pending = Array.from(selectEl.options || []).find(o => o.dataset && o.dataset.prefill === '1');
            if (pending) {
                pending.remove();
            }
        }

        function extractSelectData(selectEl) {
            const options = Array.from(selectEl ? selectEl.options || [] : []);
            const selected = selectEl ? selectEl.selectedOptions[0] : null;
            if (!selected) {
                return { id: '', name: '', placeholder: false };
            }
            const label = (selected.dataset && selected.dataset.name) || selected.textContent || '';
            const isPlaceholder = !!(selected.dataset && selected.dataset.prefill === '1');
            if (isPlaceholder) {
                const key = normalizeKey(label);
                const match = options.find(o => !(o.dataset && o.dataset.prefill === '1') && normalizeKey((o.dataset && o.dataset.name) || o.textContent || '') === key);
                if (match) {
                    selectEl.value = match.value;
                    return {
                        id: match.value,
                        name: (match.dataset && match.dataset.name) || match.textContent || '',
                        placeholder: false
                    };
                }
                return { id: '', name: label, placeholder: true };
            }
            return {
                id: selected.value,
                name: label,
                placeholder: false
            };
        }

        function normalizeDateInput(raw) {
            if (!raw) return '';
            const s = String(raw).trim();
            // ISO-формат
            if (/^\d{4}-\d{2}-\d{2}/.test(s)) return s.slice(0, 10);
            // Российский формат: 29.10.2024
            const m = s.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
            if (m) return `${m[3]}-${m[2]}-${m[1]}`;
            
            const d = new Date(s);
            if (!isNaN(d.getTime())) {
                const y = d.getFullYear();
                const mo = String(d.getMonth() + 1).padStart(2, '0');
                const da = String(d.getDate()).padStart(2, '0');
                return `${y}-${mo}-${da}`;
            }
            return '';
        }

        function applyPendingSelection(selectEl) {
            if (!selectEl) return;
            const pending = selectEl.dataset.prefillSearch;
            if (!pending) return;
            const options = Array.from(selectEl.options || []);
            const found = options.find(o => normalizeKey(o.textContent || o.dataset.name || '') === pending);
            if (found) {
                selectEl.value = found.value;
                removePendingOption(selectEl);
                delete selectEl.dataset.prefillSearch;
                delete selectEl.dataset.prefillOriginal;
            }
        }

        function ensureOptionInSelect(selectEl, value) {
            if (!selectEl || !value) return false;
            const key = normalizeKey(value);
            if (!key) return false;
            const options = Array.from(selectEl.options || []);
            const found = options.find(o => normalizeKey(o.textContent || o.dataset.name || '') === key);
            if (found) {
                selectEl.value = found.value;
                delete selectEl.dataset.prefillSearch;
                delete selectEl.dataset.prefillOriginal;
                return true;
            }
            const placeholder = getOrCreatePendingOption(selectEl, value);
            if (placeholder) {
                selectEl.value = placeholder.value;
            }
            selectEl.dataset.prefillSearch = key;
            selectEl.dataset.prefillOriginal = value;
            return false;
        }

        function setInputValue(inputEl, value) {
            if (!inputEl) return;
            inputEl.value = value || '';
        }

        function setSelectValue(selectEl, value) {
             if (!selectEl) return;
             if (!value) {
                 selectEl.value = '';
                 removePendingOption(selectEl);
                 return;
             }
             ensureOptionInSelect(selectEl, value);
        }

        // Добавление комментария в таймлайн элемента СПА
        async function addTimelineCommentForSpa(entityTypeId, itemId, message, authorId) {
            try {
                const eid = Number(itemId || 0);
                const etid = Number(entityTypeId || 0);
                if (!eid || !etid || !message) return;
                const fields = {
                    ENTITY_ID: eid,
                    ENTITY_TYPE: 'dynamic_' + etid,
                    COMMENT: message
                };
                const uid = Number(authorId || 0);
                if (uid > 0) {
                    fields.ACTOR_ID = uid;
                    fields.AUTHOR_ID = uid;
                }
                await new Promise(resolve => {
                    BX24.callMethod('crm.timeline.comment.add', { fields }, () => resolve());
                });
            } catch (e) {
                console.warn('Не удалось добавить комментарий в таймлайн:', e);
            }
        }

        async function prefillFromUser(userId) {
            // Получаем профиль пользователя и переносим поля
            const userRes = await new Promise(resolve => {
                BX24.callMethod('user.get', { FILTER: { ID: userId } }, r => resolve(r));
            });
            if (userRes.error && userRes.error()) {
                console.error('Ошибка user.get по ID:', userRes.error());
                return;
            }
            const users = userRes.data ? userRes.data() : [];
            const u = users && users[0] ? users[0] : null;
            
            if (!u) {
                setInputValue(document.getElementById('birthDate'), '');
                setInputValue(document.getElementById('hireDate'), '');
                setSelectValue(document.getElementById('positionSelect'), '');
                return;
            }

            const birthRaw = u.PERSONAL_BIRTHDAY || u.PERSONAL_BIRTHDAY_DATE || '';
            const hireRaw = u.UF_EMPLOYMENT_DATE || '';
            const position = u.WORK_POSITION || '';

            const birth = normalizeDateInput(birthRaw);
            const hire = normalizeDateInput(hireRaw);

            setInputValue(document.getElementById('birthDate'), birth);
            setInputValue(document.getElementById('hireDate'), hire);
            setSelectValue(document.getElementById('positionSelect'), position);
        }

        document.getElementById("ohForm").addEventListener("submit", async function (e) {
            e.preventDefault();

            const btn = e.target.querySelector("button");
            const originalBtnText = btn.textContent;
            btn.disabled = true;
            btn.textContent = "Создание заявки...";
            btn.style.opacity = "0.7";

            const employeeSelect = document.getElementById("employeeSelect");
            const employeeOption = employeeSelect.selectedOptions[0];
            const managerSelect = document.getElementById("managerSelect");
            const managerOption = managerSelect.selectedOptions[0];
            const otSelect = document.getElementById("otSelect");
            const otOption = otSelect.selectedOptions[0];
            const requestSelect = document.getElementById("requestSelect");
            const requestOption = requestSelect.selectedOptions[0];
            const positionData = extractSelectData(document.getElementById("positionSelect"));
            const companyData = extractSelectData(document.getElementById("companySelect"));
            const departmentData = extractSelectData(document.getElementById("departmentSelect"));
            const actData = extractSelectData(document.getElementById("actSelect"));

            const fioManual = document.getElementById("fioManual").value.trim();
            const birthDate = document.getElementById("birthDate").value;
            const hireDate = document.getElementById("hireDate").value;

            const human = {
                employee: {
                    id: employeeOption ? employeeOption.value : '',
                    fio: employeeOption ? employeeOption.textContent : ''
                },
                fio_manual: fioManual,
                fio: fioManual || (employeeOption ? employeeOption.textContent : ''),
                birth_date: birthDate,
                hire_date: hireDate,
                position_id: positionData.id,
                position_name: positionData.name,
                company_id: companyData.id,
                company_name: companyData.name,
                department_id: departmentData.id,
                department_name: departmentData.name,
                local_act_id: actData.id,
                local_act_name: actData.name,
                manager: {
                    id: managerOption ? managerOption.value : '',
                    fio: managerOption ? managerOption.textContent : '',
                    position: managerOption ? managerOption.dataset.position : ''
                },
                responsible_ot: {
                    id: otOption ? otOption.value : '',
                    fio: otOption ? otOption.textContent : '',
                    position: otOption ? otOption.dataset.position : ''
                },
                responsible_request: {
                    id: requestOption ? requestOption.value : '',
                    fio: requestOption ? requestOption.textContent : '',
                    position: requestOption ? requestOption.dataset.position : ''
                }
            };

            // 1) Создание элемента СПА
            let createdSpa = null;
            try {
                createdSpa = await createSpaItemFromForm(human);
            } catch (e2) {
                console.warn('Не удалось создать элемент СПА:', e2);
            }

            btn.disabled = false;
            btn.textContent = originalBtnText;
            btn.style.opacity = "1";

            if (createdSpa && createdSpa.itemId && createdSpa.entityTypeId) {
                const createdSpaItemId = createdSpa.itemId;
                const createdSpaEntityTypeId = createdSpa.entityTypeId;
                console.log(`Элемент смарт-процесса создан (ID ${createdSpaItemId}, entityTypeId ${createdSpaEntityTypeId}).`);

                // Подготовка ссылки на созданный элемент
                const portal = BX24.getDomain ? BX24.getDomain() : '';
                const itemUrl = portal
                    ? `https://${portal}/crm/type/${createdSpaEntityTypeId}/details/${createdSpaItemId}/`
                    : '';

                try {
                    if (itemUrl) {
                        const linkEl = document.getElementById('successItemLink');
                        const wrapEl = document.getElementById('successLinkWrapper');
                        if (linkEl) {
                            linkEl.href = itemUrl;
                        }
                        if (wrapEl) {
                            wrapEl.style.display = 'block';
                        }
                    }
                } catch (eLink) {
                    console.warn('Не удалось обновить ссылку на созданный элемент:', eLink);
                }

                // Комментарий в таймлайн
                try {
                    const authorId =
                        Number(human?.responsible_request?.id || 0) ||
                        Number(human?.responsible_ot?.id || 0) ||
                        Number(human?.manager?.id || 0) ||
                        0;
                    await addTimelineCommentForSpa(
                        createdSpaEntityTypeId,
                        createdSpaItemId,
                        'Идёт подготовка документов.',
                        authorId
                    );
                } catch (eCom) {
                    console.warn('Не удалось добавить комментарий о подготовке документов:', eCom);
                }

                // Скрытие формы и отображение сообщения об успехе
                document.getElementById("ohForm").style.display = "none";
                document.getElementById("formTitle").style.display = "none";
                document.getElementById("successMessage").style.display = "block";

                // Запуск генерации документов
                const requestType = document.getElementById('requestType').value;
                try {
                    await createRequestForSpa(human, createdSpaItemId, createdSpaEntityTypeId, requestType);
                } catch (e4) {
                    console.warn('Не удалось автоматически сформировать документы:', e4);
                }
                
                // Уведомления ответственным
                try {
                    const recipients = []
                        .concat(Number(human?.responsible_ot?.id || 0) || [])
                        .concat(Number(human?.responsible_request?.id || 0) || [])
                        .filter(v => Number.isFinite(v) && v > 0);
                    const uniq = Array.from(new Set(recipients));
                    const text = itemUrl
                        ? `Новая заявка по охране труда: ${human?.fio || ''}.\n${itemUrl}`
                        : `Новая заявка по охране труда: ${human?.fio || ''} (ID ${createdSpaItemId}).`;
                    for (const uid of uniq) {
                        await new Promise(resolve => {
                            BX24.callMethod('im.notify.system.add', { USER_ID: uid, MESSAGE: text }, () => resolve());
                        });
                    }
                } catch (e3) {
                    console.warn('Не удалось отправить уведомления:', e3);
                }

                
            } else {
                console.warn("Не удалось создать элемент смарт-процесса.");
                alert("Не удалось создать заявку. Проверьте обязательные поля и попробуйте снова.");
            }
        });

        // --------- Создание элемента СПА ---------
        async function findSpaType() {
            return await new Promise(resolve => {
                BX24.callMethod('crm.type.list', {}, r => {
                    if (r.error && r.error()) {
                        console.error('crm.type.list error:', r.error());
                        resolve(null);
                        return;
                    }
                    const rd = (r.data && r.data()) ? r.data() : {};
                    let items = [];
                    if (Array.isArray(rd)) items = rd;
                    else if (Array.isArray(rd.types)) items = rd.types;
                    else if (Array.isArray(rd.items)) items = rd.items;
                    // Поиск по коду или названию
                    const byCode = Array.isArray(items) ? items.find(t => (t.code === 'OT_INSTRU_SPA' || t.code === 'OT_WORKPLACE')) : null;
                    if (byCode) { resolve(byCode); return; }
                    const byTitle = Array.isArray(items) ? items.find(t => (t.title === 'Охрана труда')) : null;
                    resolve(byTitle || null);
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

        function convertUfFieldNameToItemCode(name) {
            if (!name) return '';
            const m = String(name).match(/^UF_CRM_(\d+)_(.+)$/i);
            if (m) {
                return `ufCrm${m[1]}_${m[2]}`;
            }
            return name;
        }

        async function getUfMapByLabels(typeId) {
            const res = await new Promise(resolve => {
                BX24.callMethod('userfieldconfig.list', { moduleId: 'crm', entityId: 'CRM_' + String(typeId) }, r => resolve(r));
            });
            if (res.error && res.error()) {
                console.warn('userfieldconfig.list error:', res.error());
                return {};
            }
            const fields = res.data ? (res.data().fields || res.data()) : [];
            const map = {};
            (fields || []).forEach(f => {
                const fieldName = f.fieldName || f.FIELD_NAME;
                if (!fieldName) return;
                const entry = {
                     name: convertUfFieldNameToItemCode(fieldName),
                    type: normalizeKey(f.userTypeId || f.USER_TYPE_ID),
                    multiple: String(f.multiple || f.MULTIPLE || '').toUpperCase() === 'Y',
                    source: 'userfield',
                    meta: f
                };
                const collect = [];
                const lf = f.editFormLabel || (f.LABELS && f.LABELS.EDIT_FORM_LABEL) || {};
                const lc = f.listColumnLabel || (f.LABELS && f.LABELS.LIST_COLUMN_LABEL) || {};
                const lfl = f.listFilterLabel || (f.LABELS && f.LABELS.LIST_FILTER_LABEL) || {};
                [lf, lc, lfl].forEach(obj => {
                    if (obj && typeof obj === 'object') {
                        Object.values(obj).forEach(v => {
                            const s = String(v || '').trim();
                            if (s) collect.push(s);
                        });
                    }
                });
                collect.push(fieldName);
                collect.forEach(lbl => {
                    const key = normalizeKey(lbl);
                    if (!key) return;
                    if (!map[key]) map[key] = entry;
                });
            });
            return map;
        }

        async function getItemFieldsLabelMap(entityTypeId) {
            const res = await new Promise(resolve => {
                BX24.callMethod('crm.item.fields', { entityTypeId }, r => resolve(r));
            });
            if (res.error && res.error()) {
                console.warn('crm.item.fields error:', res.error());
                return {};
            }
            const rd = res.data ? res.data() : {};
            const dict = (rd && rd.fields && typeof rd.fields === 'object') ? rd.fields : (typeof rd === 'object' ? rd : {});
            const map = {};
            Object.keys(dict || {}).forEach(name => {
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

        function pickFirstDefined(...vals) {
            for (const v of vals) {
                if (v !== undefined && v !== null && String(v).trim() !== '') return v;
            }
            return undefined;
        }

        function prepareValueByType(rawValue, meta) {
            if (rawValue === undefined || rawValue === null) return undefined;
            if (typeof rawValue === 'string' && rawValue.trim() === '') return undefined;
            if (Array.isArray(rawValue) && rawValue.length === 0) return undefined;

            const type = meta && meta.type ? meta.type.toLowerCase() : '';
            const isMultiple = meta && typeof meta.multiple !== 'undefined' ? !!meta.multiple : false;
            const toNumberArray = (value) => {
                const arr = Array.isArray(value) ? value : [value];
                const nums = arr
                    .map(v => Number(v))
                    .filter(v => Number.isFinite(v) && v > 0);
                return nums.length ? nums : undefined;
            };

            switch (type) {
                case 'employee':
                case 'crm_employee':
                case 'crm_user':
                case 'user':
                case 'employeefield': {
                    const ids = toNumberArray(rawValue);
                    if (!ids) return undefined;
                    return isMultiple ? ids : ids[0];
                }
                case 'iblock_element':
                case 'iblockelement':
                case 'crm_iblock_element':
                case 'crm_iblockelement': {
                    const ids = toNumberArray(rawValue);
                    if (ids && ids.length) {
                        return isMultiple ? ids : ids[0];
                    }
                    const texts = Array.isArray(rawValue) ? rawValue.filter(v => typeof v === 'string' && v.trim() !== '') : [];
                    if (typeof rawValue === 'string' && rawValue.trim() !== '') {
                        texts.unshift(rawValue.trim());
                    }
                    if (texts.length) {
                        return isMultiple ? texts : texts[0];
                    }
                    return undefined;
                }
                case 'date':
                case 'datetime':
                    return normalizeDateInput(rawValue) || String(rawValue).trim();
                default:
                    return rawValue;
            }
        }

        function isIblockLikeType(meta) {
            if (!meta || !meta.type) return false;
            const t = meta.type;
            return t === 'iblock_element' || t === 'iblockelement' || t === 'crm_iblock_element' || t === 'crm_iblockelement';
        }

        async function getSecondStageId(entityTypeId) {
            // 1. Получение категории по умолчанию
            let catId = 0;
            const catRes = await new Promise(resolve => {
                BX24.callMethod('crm.category.list', { entityTypeId }, r => resolve(r));
            });
            
            if (catRes.data() && catRes.data().categories && catRes.data().categories.length > 0) {
                const cats = catRes.data().categories;
                const def = cats.find(c => c.isDefault === 'Y');
                catId = def ? def.id : cats[0].id;
            }

            // 2. Получение списка стадий
            let stages = [];
            
            const stageRes = await new Promise(resolve => {
                BX24.callMethod('crm.stage.list', {
                    order: { SORT: 'ASC' },
                    filter: { ENTITY_TYPE_ID: entityTypeId, CATEGORY_ID: catId }
                }, r => resolve(r));
            });
            
            if (stageRes.data()) {
                stages = stageRes.data();
            }

            // Fallback: использование crm.status.list
            if (!stages || stages.length === 0) {
                const tryEntities = [
                    `DT${entityTypeId}_${catId}`,
                    `DYNAMIC_${entityTypeId}_STAGE_${catId}`,
                    `CRM_DYNAMIC_${entityTypeId}_STAGE_${catId}`
                ];

                for (const eid of tryEntities) {
                    const statusRes = await new Promise(resolve => {
                        BX24.callMethod('crm.status.list', {
                            order: { SORT: 'ASC' },
                            filter: { ENTITY_ID: eid }
                        }, r => resolve(r));
                    });

                    if (statusRes.data() && statusRes.data().length > 0) {
                        stages = statusRes.data();
                        console.log(`Нашли стадии через ENTITY_ID='${eid}'`);
                        break;
                    }
                }
            }

            // 3. Возврат ID второй стадии (индекс 1)
            const workingStages = stages.filter(s => {
                const sem = s.SEMANTICS || s.semantics;
                return sem !== 'S' && sem !== 'F';
            });

            if (workingStages.length >= 2) {
                return workingStages[1].STATUS_ID || workingStages[1].statusId || workingStages[1].ID;
            }
            
            return null;
        }

        async function createSpaItemFromForm(h) {
            const type = await findSpaType();
            if (!type) {
                console.warn('Тип СПА не найден');
                return null;
            }
            const entityTypeId = type.entityTypeId;
            const typeId = type.id;

            // Сопоставление полей
            const itemFieldsMap = await getItemFieldsLabelMap(entityTypeId);
            const ufMap = await getUfMapByLabels(typeId);
            const labelToMeta = (label) => {
                const key = normalizeKey(label);
                return itemFieldsMap[key] || ufMap[key] || null;
            };

            const fields = {
                title: pickFirstDefined(h.fio_manual, h.employee && h.employee.fio, 'Заявка по охране труда'),
            };

            // Выбор стадии для существующих сотрудников
            const requestType = document.getElementById('requestType').value;
            if (requestType === 'exist') {
                try {
                    const secondStageId = await getSecondStageId(entityTypeId);
                    if (secondStageId) {
                        fields.stageId = secondStageId;
                        console.log('Выбрана вторая стадия для создания:', secondStageId);
                    } else {
                        console.warn('Не удалось определить вторую стадию, будет создано в первой.');
                    }
                } catch (e) {
                    console.warn('Ошибка при получении стадии:', e);
                }
            }

            // Заполнение пользовательских полей по меткам
            const expectations = [
                {
                    labels: ['ФИО (Если человек есть в ЦРМ)'],
                    getValue: () => h.employee && h.employee.id ? Number(h.employee.id) : undefined
                },
                {
                    labels: ['ФИО (Если человека еще нет в Базе ЦРМ)', 'ФИО (если нет в базе)'],
                    getValue: () => h.fio_manual
                },
                {
                    labels: ['Число, месяц, год рождения работника', 'Дата рождения'],
                    getValue: () => h.birth_date
                },
                {
                    labels: ['Дата приема', 'Дата приёма (оформления документов)', 'Дата приема (оформления документов)'],
                    getValue: () => h.hire_date
                },
                {
                    labels: ['Должность (сотрудника)', 'Должность'],
                    getValue: meta => {
                        if (isIblockLikeType(meta)) {
                            if (h.position_id) {
                                const numeric = Number(h.position_id);
                                if (Number.isFinite(numeric) && numeric > 0) return numeric;
                            }
                            return h.position_name;
                        }
                        return h.position_name;
                    }
                },
                {
                    labels: ['Наименование Компании', 'Наименование компании'],
                    getValue: meta => {
                        if (isIblockLikeType(meta)) {
                            if (h.company_id) {
                                const numeric = Number(h.company_id);
                                if (Number.isFinite(numeric) && numeric > 0) return numeric;
                            }
                            return h.company_name;
                        }
                        return h.company_name;
                    }
                },
                {
                    labels: ['Наименование вакансии'],
                    getValue: meta => {
                        if (isIblockLikeType(meta)) {
                            if (h.position_id) {
                                const numeric = Number(h.position_id);
                                if (Number.isFinite(numeric) && numeric > 0) return numeric;
                            }
                            return h.position_name || h.fio_manual;
                        }
                        return h.position_name || h.fio_manual;
                    }
                },
                {
                    labels: ['Структурное Подразделение', 'Структурное подразделение'],
                    getValue: meta => {
                        if (isIblockLikeType(meta)) {
                            if (h.department_id) {
                                const numeric = Number(h.department_id);
                                if (Number.isFinite(numeric) && numeric > 0) return numeric;
                            }
                            return h.department_name;
                        }
                        return h.department_name;
                    }
                },
                {
                    labels: ['Наименование локального акта', 'Локальный акт'],
                    getValue: meta => {
                        if (isIblockLikeType(meta)) {
                            if (h.local_act_id) {
                                const numeric = Number(h.local_act_id);
                                if (Number.isFinite(numeric) && numeric > 0) return numeric;
                            }
                            return h.local_act_name;
                        }
                        return h.local_act_name;
                    }
                },
                {
                    labels: ['Непосредственный руководитель'],
                    getValue: () => h.manager && h.manager.id ? Number(h.manager.id) : undefined
                },
                {
                    labels: ['Ответственный сотрудник по Охране труда', 'Ответственный по охране труда'],
                    getValue: () => h.responsible_ot && h.responsible_ot.id ? Number(h.responsible_ot.id) : undefined
                },
                {
                    labels: ['Ответственный за заявку по охране труда (загрузить/выгрузить документы)', 'Ответственный за заявку'],
                    getValue: () => h.responsible_request && h.responsible_request.id ? Number(h.responsible_request.id) : undefined
                },
            ];

            const missingMappings = [];
            expectations.forEach(e => {
                if (!Array.isArray(e.labels)) return;
                const meta = e.labels.map(labelToMeta).find(Boolean);
                if (!meta || !meta.name) {
                    missingMappings.push(e.labels.join(' / '));
                    return;
                }
                const rawValue = typeof e.getValue === 'function' ? e.getValue(meta) : e.value;
                const prepared = prepareValueByType(rawValue, meta);
                if (prepared === undefined) return;
                fields[meta.name] = prepared;
            });
            if (missingMappings.length) {
                console.warn('Не найдены поля для меток:', missingMappings);
            }

            // Назначение ответственного
            const assignedId = h.responsible_request && h.responsible_request.id ? Number(h.responsible_request.id) : undefined;
            if (assignedId && Number.isFinite(assignedId) && assignedId > 0) {
                fields.assignedById = assignedId;
            }

            const addRes = await new Promise(resolve => {
                BX24.callMethod('crm.item.add', { entityTypeId, fields }, r => resolve(r));
            });
            if (addRes.error && addRes.error()) {
                console.error('crm.item.add error:', addRes.error());
                return null;
            }
            const addData = addRes.data ? addRes.data() : null;
            const itemId = addData && addData.item ? addData.item.id : (addData && addData.id ? addData.id : null);
            if (!itemId) {
                return null;
            }
            return { itemId, entityTypeId };
        }

        // --------- Автоматическая генерация документов ---------
        function formatDateForDocs(raw) {
            if (!raw) return '';
            const s = String(raw).trim();
            // ISO-like: YYYY-MM-DD
            if (/^\d{4}-\d{2}-\d{2}/.test(s)) {
                const y = s.slice(0, 4);
                const mo = s.slice(5, 7);
                const da = s.slice(8, 10);
                return `${da}-${mo}-${y}`;
            }
            const m = s.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
            if (m) return `${m[1]}-${m[2]}-${m[3]}`;
            const d = new Date(s);
            if (!isNaN(d.getTime())) {
                const y = d.getFullYear();
                const mo = String(d.getMonth() + 1).padStart(2, '0');
                const da = String(d.getDate()).padStart(2, '0');
                return `${da}-${mo}-${y}`;
            }
            return '';
        }

        async function createRequestForSpa(human, spaItemId, spaEntityTypeId, requestType) {
            if (!human || !spaItemId || !spaItemId) return;
            const humanForDocs = {
                ...human,
                birth_date: formatDateForDocs(human.birth_date),
                hire_date: formatDateForDocs(human.hire_date)
            };
            const url = window.location.origin + window.location.pathname.replace('index.php', 'create_request.php');
            const resp = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    domain: BX24.getDomain(),
                    auth_id: BX24.getAuth().access_token,
                    data: {
                        human: humanForDocs,
                        spa: { itemId: spaItemId, entityTypeId: spaEntityTypeId },
                        requestType: requestType
                    }
                })
            });
            const text = await resp.text();
            let result;
            try {
                result = JSON.parse(text);
            } catch (e) {
                throw new Error('create_request.php вернул не-JSON ответ: ' + text.slice(0, 200));
            }
            if (result && result.error) {
                throw new Error(result.error.details || result.error);
            }
            console.log('Автоматическая генерация документов выполнена успешно:', result);
        }
    </script>
</body>

</html>
