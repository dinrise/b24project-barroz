<?php
ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/config.php';

$domain = $_REQUEST['DOMAIN'] ?? null;
$auth = $_REQUEST['AUTH_ID'] ?? ($_REQUEST['AUTH']['access_token'] ?? null);
$ALLOW_CREATE_UF = true; // Разрешение на создание пользовательских полей через REST

if (!$auth || !$domain) {
    echo "Ошибка авторизации.";
    exit;
}

// Проверка повторной установки (идемпотентность)
try {
	$opt = bx_call('app.option.get', ['name' => 'OT_APP_INSTALLED'], $auth, $domain);
	$installedFlag = null;
	if (is_array($opt) && array_key_exists('result', $opt)) {
		if (is_array($opt['result']) && array_key_exists('value', $opt['result'])) {
			$installedFlag = $opt['result']['value'];
		} else {
			$installedFlag = $opt['result'];
		}
	}
	if (is_string($installedFlag) && strtoupper(trim($installedFlag)) === 'Y') {
		$redirectUrl = APP_BASE_URL . "/index.php?DOMAIN=" . urlencode($domain);
		header("Location: $redirectUrl");
		exit;
	}
} catch (Throwable $e) {
}

function log_install_step($msg, $data = [], $level = 'INFO') {
    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        if (!mkdir($logDir, 0755, true) && !is_dir($logDir)) return;
    }
    if (rand(1, 20) === 1) {
        $files = glob($logDir . '/*.log');
        $now = time();
        foreach ($files as $file) {
            if (is_file($file) && ($now - filemtime($file) >= 3 * 86400)) @unlink($file);
        }
    }
    $date = date('Y-m-d H:i:s');
    $msgText = is_string($msg) ? $msg : json_encode($msg, JSON_UNESCAPED_UNICODE);
    $dataText = !empty($data) ? ' | ' . json_encode($data, JSON_UNESCAPED_UNICODE) : '';
    $line = "[{$date}] [{$level}] INSTALL: {$msgText}{$dataText}\n";
    @file_put_contents($logDir . '/' . date('Y-m-d') . '.log', $line, FILE_APPEND);
}

log_install_step("Installation started for domain: " . $domain);


function make_iblock_code(string $name): string {
    $src = $name;
    if (function_exists('transliterator_transliterate')) {
        $t = transliterator_transliterate('Any-Latin; Latin-ASCII', $name);
        if (is_string($t) && $t !== '') {
            $src = $t;
        }
    }
    $base = strtolower(preg_replace('~[^a-z0-9]+~i', '_', $src));
	$base = trim($base, '_');
	if ($base === '') {
		$base = 'app_list';
	}
	return $base;
}

function bx_call($method, $params = [], $auth, $domain) {
    $url = "https://{$domain}/rest/{$method}.json";
    $params['auth'] = $auth;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE)
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
	$decoded = json_decode((string)$res, true);
	if (!is_array($decoded)) {
        log_install_step("bx_call decode error: {$method}", ['response' => $res], 'ERROR');
		return null;
	}
    if (isset($decoded['error']) || isset($decoded['error_description'])) {
        log_install_step("bx_call API ERROR: {$method}", ['response' => $decoded, 'params' => $params], 'ERROR');
    }
	return $decoded;
}

function bx_call_form($method, $params = [], $auth, $domain) {
    $url = "https://{$domain}/rest/{$method}.json";
    $params['auth'] = $auth;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($params)
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $decoded = json_decode((string)$res, true);
    return $decoded;
}

function list_has_elements($iblockId, $iblockType, $auth, $domain) {
    $res = bx_call('lists.element.get', [
        'IBLOCK_TYPE_ID' => $iblockType,
        'IBLOCK_ID' => $iblockId
    ], $auth, $domain);

	$count = !empty($res['result']) ? count($res['result']) : 0;
	return $count > 0;
}

function find_list($name, $code, $auth, $domain) {
    foreach (['lists', 'bitrix_processes'] as $type) {
        $res = bx_call('lists.get', ['IBLOCK_TYPE_ID' => $type], $auth, $domain);
        if (!empty($res['result'])) {
            foreach ($res['result'] as $list) {
                $listName = $list['NAME'] ?? '';
                $listCode = $list['CODE'] ?? ($list['IBLOCK_CODE'] ?? '');
                if ($code && $listCode && strcasecmp($listCode, $code) === 0) {
                    return ['id' => (int)$list['ID'], 'type' => $type];
                }
                if ($listName === $name) {
                    return ['id' => (int)$list['ID'], 'type' => $type];
                }
            }
        }
    }
    return null;
}

function create_list($name, $iblockCode, $auth, $domain, $type = 'lists') {
    $code = $iblockCode ?: make_iblock_code($name);
    $res = bx_call('lists.add', [
        'IBLOCK_TYPE_ID' => $type,
        'IBLOCK_CODE' => $code,
        'FIELDS' => [
            'NAME' => $name,
            'SORT' => 500,
            'CODE' => $code
        ]
    ], $auth, $domain);
	if (!empty($res['result']) && isset($res['result'])) {
		// Обработка различий в формате ответа API (ID или объект с ID)
		$id = is_array($res['result']) && isset($res['result']['ID']) ? (int)$res['result']['ID'] : (int)$res['result'];
		return ['id' => $id, 'type' => $type];
	}
    // Обработка дубликатов: поиск по коду или попытка создания с суффиксом
    if (isset($res['error']) && $res['error'] === 'ERROR_IBLOCK_ALREADY_EXISTS') {
        $existing = find_list($name, $code, $auth, $domain);
        if ($existing) {
            return $existing;
        }
        for ($i = 1; $i <= 3; $i++) {
            $newCode = $code . '_' . $i;
            $retry = bx_call('lists.add', [
                'IBLOCK_TYPE_ID' => $type,
                'IBLOCK_CODE' => $newCode,
                'FIELDS' => [
                    'NAME' => $name,
                    'SORT' => 500,
                    'CODE' => $newCode
                ]
            ], $auth, $domain);
            if (!empty($retry['result'])) {
                $newId = is_array($retry['result']) && isset($retry['result']['ID']) ? (int)$retry['result']['ID'] : (int)$retry['result'];
                return ['id' => $newId, 'type' => $type];
            }
        }
    }
    return null;
}

function ensure_list(string $name, string $code, array $defaultItems, $auth, $domain) {
    $found = find_list($name, $code, $auth, $domain);
    if (!$found) {
        // Попытка создания в стандартных списках
        $found = create_list($name, $code, $auth, $domain, 'lists');
        if (!$found) {
            $found = find_list($name, $code, $auth, $domain);
        }
    }
    if (!$found) {
        // Fallback: создание в процессах
        $found = create_list($name, $code, $auth, $domain, 'bitrix_processes');
        if (!$found) {
            $found = find_list($name, $code, $auth, $domain);
        }
    }
    if (!$found) {
        return null;
    }
	if (!list_has_elements($found['id'], $found['type'], $auth, $domain)) {
		foreach ($defaultItems as $val) {
        bx_call('lists.element.add', [
				'IBLOCK_TYPE_ID' => $found['type'],
				'IBLOCK_ID' => $found['id'],
            'ELEMENT_CODE' => uniqid(),
            'FIELDS' => [
					'NAME' => $val,
                'PROPERTY_VALUES' => new stdClass()
            ]
        ], $auth, $domain);
    }
}
	return $found;
}

$cacheFile = __DIR__ . '/lists_cache.json';

$desiredLists = [
	['name' => 'Должности', 'code' => 'positions', 'items' => ['Инженер', 'Электрик', 'Бухгалтер', 'Менеджер', 'Техник']],
	['name' => 'Наименования компаний', 'code' => 'company_names', 'items' => ['ООО "Барроз"', 'ООО "ТестКомпания"', 'ООО "ОхранаТруд"']],
	['name' => 'Структурное подразделение', 'code' => 'departments', 'items' => ['Юристы', 'Бухгалтерия', 'Логисты']],
	['name' => 'Локальные акты', 'code' => 'local_acts', 'items' => ['ПИ-1', 'ПИ-2', 'ПИ-3']]
];

$resolved = [];
foreach ($desiredLists as $cfg) {
	$info = ensure_list($cfg['name'], $cfg['code'] ?? '', $cfg['items'], $auth, $domain);
	if ($info) {
		$resolved[$cfg['name']] = $info;
	}
}

// Кэширование в файл отключено для совместимости с Marketplace (multi-tenant)

// Автоматизированное решение (Digital Workplace)
function ensure_automated_solution($title, array $columns, $auth, $domain) {
    // Поиск существующего автоматизированного решения по названию
    $list = bx_call('crm.automatedSolution.list', [], $auth, $domain);
    if (!empty($list['result']['automatedSolutions'])) {
        foreach ($list['result']['automatedSolutions'] as $as) {
            if (isset($as['title']) && strcasecmp($as['title'], $title) === 0) {
                return ['automatedSolution' => $as];
            }
        }
    }
    // Создание нового решения, если не найдено
    $res = bx_call('crm.automatedSolution.add', ['fields' => ['title' => $title]], $auth, $domain);
    if (is_array($res) && !empty($res['result'])) {
        return $res['result'];
    }
    // Альтернативная отправка form-encoded
    $res2 = bx_call_form('crm.automatedSolution.add', ['fields' => ['TITLE' => $title]], $auth, $domain);
    if (is_array($res2) && !empty($res2['result'])) {
        return $res2['result'];
    }
    return null;
}

// Создание Automated Solution и привязка СПА
$auto = ensure_automated_solution(
    'Охрана труда ЦРМ',
    ['Первый рабочий день', 'Полугодовой инструктаж', 'Отложено'],
    $auth,
    $domain
);

function ensure_dynamic_type(string $title, string $code, $auth, $domain): ?array {
	$list = bx_call('crm.type.list', ['filter' => ['code' => $code]], $auth, $domain);
	if (!empty($list['result']['types'])) {
		return $list['result']['types'][0];
	}
	$fields = [
			'title' => $title,
			'code' => $code,
		// Привязки к элементам
		'linkedUserFields' => [
			'CALENDAR_EVENT|UF_CRM_CAL_EVENT' => 'true',
			'TASKS_TASK|UF_CRM_TASK' => 'true',
		],
		// Настройки типа
		'isAutomationEnabled' => 'Y',
		'isBizProcEnabled' => 'Y',
		'isCategoriesEnabled' => 'Y',
		'isStagesEnabled' => 'Y',
		'isUseInUserfieldEnabled' => 'Y',
		'isClientEnabled' => 'Y',
		'isSourceEnabled' => 'Y',
		'isObserversEnabled' => 'Y',
		'isMycompanyEnabled' => 'Y',
		'isBeginCloseDatesEnabled' => 'Y',
		'isCalendarEnabled' => 'Y',
		'isTasksEnabled' => 'Y',
	];
	$res = bx_call('crm.type.add', ['fields' => $fields], $auth, $domain);
		if (!empty($res['result']['type'])) {
			return $res['result']['type'];
	}
	return null;
}

function ensure_dynamic_type_settings(int $typeId, string $finalTitle, $auth, $domain): void {
    // Применение настроек типа на верхнем уровне
    $fieldsTop = [
            'title' => $finalTitle,
            'isCategoriesEnabled' => 'Y',
            'isStagesEnabled' => 'Y',
            'isAutomationEnabled' => 'Y',
            'isBizProcEnabled' => 'Y',
            'isSetOpenPermissions' => 'Y',
            'isClientEnabled' => 'Y',
            'isSourceEnabled' => 'Y',
            'isObserversEnabled' => 'Y',
            'isBeginCloseDatesEnabled' => 'Y',
        'isMycompanyEnabled' => 'Y',
        'isUseInUserfieldEnabled' => 'Y',
        'linkedUserFields'          => [
        "CALENDAR_EVENT|UF_CRM_CAL_EVENT" => "true",
        "TASKS_TASK|UF_CRM_TASK"          => "true",
        ],
    ];
    $update = bx_call('crm.type.update', [
            'id' => $typeId,
        'fields' => $fieldsTop
        ], $auth, $domain);
    // Верификация применения настроек
    try {
        $after = bx_call('crm.type.get', ['id' => $typeId], $auth, $domain);
    } catch (Throwable $e) {
    }
}

// Упрощенная логика без диагностики

function normalize_spa_userfield_code(string $rawCode, int $entityTypeId): string {
	// Приведение кода к формату UF_CRM_{entityTypeId}_SUFFIX
	if (preg_match('/^UF_CRM_\\d+_(.+)$/', $rawCode, $m)) {
		return 'UF_CRM_' . $entityTypeId . '_' . $m[1];
	}
	if (preg_match('/^UF_CRM_(.+)$/', $rawCode, $m)) {
		return 'UF_CRM_' . $entityTypeId . '_' . $m[1];
	}
	return 'UF_CRM_' . $entityTypeId . '_' . $rawCode;
}

function ensure_dynamic_type_userfields(int $entityTypeId, int $typeId, $auth, $domain, array $listsCache = []): void {

    // Запрос типов пользовательских полей по необходимости

	// Кэш списков передается через аргумент
	
	$getIblockId = function(string $name) use ($listsCache): ?int {
		if (!empty($listsCache[$name]['id'])) { return (int)$listsCache[$name]['id']; }
		return null;
	};

	// Получение названий документов из шаблонов (аналогично toolbar.php)
	$templatesDir = __DIR__ . '/templates/';
	$templateDocTitles = [];
	if (is_dir($templatesDir)) {
		// Используем первичные документы из папки first/
		$globMask = rtrim($templatesDir, '/\\') . '/first/*.docx';
		$files = glob($globMask) ?: [];
		foreach ($files as $path) {
			$fileName = basename($path);
			$baseName = preg_replace('~\.docx$~i', '', $fileName);
			if ($baseName === '') { continue; }
			$templateDocTitles[] = $baseName;
		}
		// Удаление дубликатов
		$templateDocTitles = array_values(array_unique($templateDocTitles));
	}

	$specs = [
		['code' => '1726642594', 'title' => 'Дата выхода сотрудника', 'type' => 'date'],
		['code' => '1740660798490', 'title' => 'Дата подписания Повторного Листа инструктажа по пожарной безопасности', 'type' => 'date'],
		['code' => '1741700228076', 'title' => 'Дата последнего подписания Листа инструктажа по охране труда на рабочем месте', 'type' => 'date'],
		['code' => '1741356441111', 'title' => 'Дата последнего подписания журнала учета инструктажа по действиям в ЧС', 'type' => 'date'],
		['code' => '1740956459527', 'title' => 'Дата последнего подписания журнала учета присвоения группы I по электробезопасности неэлектротехническому персоналу', 'type' => 'date'],
		['code' => '1723116113920', 'title' => 'Дата приема', 'type' => 'date'],
		['code' => '1740566526598', 'title' => 'Число, месяц, год рождения работника', 'type' => 'date'],
		['code' => '1723397502', 'title' => 'Должность (сотрудника)', 'type' => 'iblock_element', 'ib_name' => 'Должности'],
		['code' => '1723406462', 'title' => 'Наименование Компании', 'type' => 'iblock_element', 'ib_name' => 'Наименования компаний'],
		['code' => '1726484277', 'title' => 'Наименование вакансии', 'type' => 'iblock_element', 'ib_name' => 'Должности'],
		['code' => '1723382412', 'title' => 'Наименование локального акта', 'type' => 'iblock_element', 'ib_name' => 'Локальные акты'],
		['code' => '1723406642', 'title' => 'Структурное Подразделение', 'type' => 'iblock_element', 'ib_name' => 'Структурное подразделение'],

		['code' => '1740481600990', 'title' => 'ЖУРНАЛ (ЛИСТ) УЧЕТА ПРОТИВОПОЖАРНЫХ ИНСТРУКТАЖЕЙ', 'type' => 'file'],
		['code' => '1740481668190', 'title' => 'ЖУРНАЛ (ЛИСТ) учета вводного инструктажа по гражданской обороне', 'type' => 'file'],
		['code' => '1740481642469', 'title' => 'ЖУРНАЛ (ЛИСТ) учета инструктажа по действиям в чрезвычайных ситуациях', 'type' => 'file'],
		['code' => '1740487284198', 'title' => 'ЖУРНАЛ (лист) учета присвоения группы I по электробезопасности неэлектротехническому персоналу', 'type' => 'file'],
		['code' => '1740481717941', 'title' => 'Журнал учета вводного инструктажа по охране труда (лист)', 'type' => 'file'],
		['code' => '1741700257709', 'title' => 'Лист инструктажа по охране труда на рабочем месте', 'type' => 'file'],

		['code' => '1723033533', 'title' => 'Непосредственный руководитель', 'type' => 'employee'],
		['code' => '1747923511', 'title' => 'Ответственный за заявку по охране труда (загрузить/выгрузить документы)', 'type' => 'employee'],
		['code' => '1739874092', 'title' => 'Ответственный сотрудник по Охране труда', 'type' => 'employee'],
		['code' => '1724777627', 'title' => 'Проверяющий от СБ', 'type' => 'employee'],
		['code' => '1723129405', 'title' => 'ФИО (Если человек есть в ЦРМ)', 'type' => 'employee'],

		['code' => '1726480269', 'title' => 'Прикрепите функциональные обязанности или должностную инструкцию', 'type' => 'file'],
		['code' => '1741517836276', 'title' => 'Ссылка на папку (БП)', 'type' => 'string'],
		['code' => '1741518701425', 'title' => 'Ссылка на папку (Юзер)', 'type' => 'url'],
		['code' => '1723403928', 'title' => 'ФИО (Если человека еще нет в Базе ЦРМ)', 'type' => 'string'],
	];

	// Синхронизация названий файловых полей с шаблонами
	if (!empty($templateDocTitles)) {
		$docTitleIdx = 0;
		foreach ($specs as &$s) {
			if (($s['type'] ?? '') === 'file') {
				// Список идентификаторов основных журналов
				if (in_array($s['code'], [
					'1740481600990',
					'1740481668190',
					'1740481642469',
					'1740487284198',
					'1740481717941',
					'1741700257709',
				], true)) {
					if (isset($templateDocTitles[$docTitleIdx])) {
						$old = $s['title'];
						$new = $templateDocTitles[$docTitleIdx];
						$s['title'] = $new;
						$docTitleIdx++;
					}
				}
			}
		}
		unset($s);
	}

    $entityIdPreferred = 'CRM_' . $typeId; 
    $entityIdAlt = 'CRM_' . $entityTypeId;
    $existing = bx_call('userfieldconfig.list', ['moduleId' => 'crm', 'entityId' => $entityIdPreferred], $auth, $domain);
	$byCode = [];
    if (empty($existing['error']) && !empty($existing['result']['fields'])) {
        foreach ($existing['result']['fields'] as $row) {
            $fname = $row['fieldName'] ?? '';
            if ($fname !== '') { $byCode[$fname] = $row; }
        }
    } else if (!empty($existing['error']) || empty($existing['result']['fields'])) {
        $existingAlt = bx_call('userfieldconfig.list', ['moduleId' => 'crm', 'entityId' => $entityIdAlt], $auth, $domain);
        if (empty($existingAlt['error']) && !empty($existingAlt['result']['fields'])) {
            foreach ($existingAlt['result']['fields'] as $row) {
                $fname = $row['fieldName'] ?? '';
                if ($fname !== '') { $byCode[$fname] = $row; }
            }
        }
	}

    $present = [];
    $missing = [];
    foreach ($specs as $s) {
        $code = normalize_spa_userfield_code($s['code'], $typeId);
        if (isset($byCode[$code])) { $present[] = $code; } else { $missing[] = $code; }
    }

    // Создание отсутствующих полей
    if ($GLOBALS['ALLOW_CREATE_UF']) {
        $typesRes = bx_call('crm.userfield.types', [], $auth, $domain);
        $availableTypes = [];
        if (!empty($typesRes['result'])) {
            $availableTypes = array_map(fn($t) => $t['id'] ?? '', $typesRes['result']);
        }
        
        $created = 0;
        $failed = 0;
        
        foreach ($specs as $s) {
            $code = normalize_spa_userfield_code($s['code'], $typeId);
            if (in_array($code, $missing, true)) {
                $title = $s['title'];
                $type = $s['type'];
                if (!empty($availableTypes) && !in_array($type, $availableTypes, true)) {
                    if ($type === 'url') { $type = 'string'; }
                }
                $settings = [];
                if ($type === 'iblock_element') {
                    $ibId = !empty($s['ib_name']) ? $getIblockId($s['ib_name']) : null;
                    if ($ibId) { $settings['IBLOCK_ID'] = (int)$ibId; }
                }
                $result = bx_call('userfieldconfig.add', [
                    'moduleId' => 'crm',
                    'field' => [
                        'entityId' => $entityIdPreferred,
                        'fieldName' => $code,
                        'userTypeId' => $type,
                        'sort' => 100,                    
                        'multiple' => 'N',                
                        'mandatory' => 'N',               
                        'isSearchable' => 'Y',            
                        'showInList' => 'Y',              
                        'editInList' => 'Y',              
                        'showFilter' => 'Y',              
                        'isReadOnly' => 'N',              
                        'editFormLabel'  => ['ru' => $title],
                        'listColumnLabel'=> ['ru' => $title],
                        'listFilterLabel'=> ['ru' => $title],
                        'filterLabel'    => ['ru' => $title],
                        'settings' => array_merge($settings, [
                            'SHOW_IN_CARD' => 'Y',
                            'DEFAULT_VALUE' => ''
                        ])
                    ]
                ], $auth, $domain);
                
                if (!empty($result['result'])) {
                    $created++;
                } else {
                    $failed++;
                }
            }
        }
    }
}

function ensure_dynamic_category_and_stages(int $entityTypeId, array $stageNames, $auth, $domain): ?int {
    // Получение или создание категории (воронки)
    $catList = bx_call('crm.category.list', ['entityTypeId' => $entityTypeId], $auth, $domain);
    if (isset($catList['error']) || empty($catList['result']['categories'])) {
        $catList = bx_call('crm.category.list', ['filter' => ['entityTypeId' => $entityTypeId]], $auth, $domain);
    }
    
    $catId = null;
    if (!empty($catList['result']['categories'])) {
        $catId = (int)$catList['result']['categories'][0]['id'];
    } else {
        $addCat = bx_call('crm.category.add', [
            'fields' => [
                'entityTypeId' => $entityTypeId,
                'name' => 'Основная воронка',
                'isDefault' => 'Y'
            ]
        ], $auth, $domain);
        $catId = !empty($addCat['result']['category']['id']) ? (int)$addCat['result']['category']['id'] : null;
    }

    if (!$catId) {
        return null;
    }

    // Настройка стадий воронки
    // Попытка использования различных ENTITY_ID для совместимости
    
    $tryEntities = [
        "DT{$entityTypeId}_{$catId}",
        "DYNAMIC_{$entityTypeId}_STAGE_{$catId}",
        "CRM_DYNAMIC_{$entityTypeId}_STAGE_{$catId}"
    ];
    
    $existingStages = [];
    $statusEntityId = '';
    
    foreach ($tryEntities as $eid) {
        $res = bx_call('crm.status.list', [
            'filter' => ['ENTITY_ID' => $eid],
            'order' => ['SORT' => 'ASC']
        ], $auth, $domain);
        
        if (!empty($res['result'])) {
            $existingStages = $res['result'];
            $statusEntityId = $eid;
            break;
        }
    }
    
    // Обновление имен стадий
    if (is_array($existingStages) && !empty($existingStages)) {
        
        $i = 0;
        foreach ($existingStages as $stage) {
            $statusId = $stage['STATUS_ID'] ?? 'unknown';
            $semantics = $stage['SEMANTICS'] ?? null;
            $name = $stage['NAME'] ?? 'unknown';
            
            // Пропуск финальных стадий
            if ($semantics === 'S' || $semantics === 'F') {
                continue; 
            }
            
            if (isset($stageNames[$i])) {
                $newName = $stageNames[$i];
                if ($name !== $newName) {
                    bx_call('crm.status.update', [
                        'id' => $stage['ID'],
                        'fields' => ['NAME' => $newName]
                    ], $auth, $domain);
                }
                $i++;
            }
        }
    }

    return $catId;
}

/**
 * Создание типового шаблона БП "Запросить загрузку подписанных документов"
 */
function ensure_request_info_bp_template(int $entityTypeId, $auth, $domain): ?int {
	try {
		$optNamePerType = 'OT_BP_REQUEST_INFO_TEMPLATE_ID_' . $entityTypeId;
		$opt = bx_call('app.option.get', ['name' => $optNamePerType], $auth, $domain);
		$val = is_array($opt) ? ($opt['result']['value'] ?? $opt['result'] ?? null) : null;
		if (is_numeric($val) && (int)$val > 0) { return (int)$val; }

		$docType = ['crm', 'Bitrix\\Crm\\Integration\\Bizproc\\Document\\Dynamic', 'DYNAMIC_' . $entityTypeId];
		$template = [
			[
				'Type' => 'RequestInformationActivity',
				'Name' => 'OT_RequestInfo',
				'Properties' => [
					'Users' => ['{=Document:ASSIGNED_BY_ID}'],
					'Name' => 'Загрузить документы на подпись',
					'Description' => 'Скачайте повторный комплект, подпишите и загрузите сканы в соответствующие поля.',
					'TaskButtonMessage' => 'Сохранить',
					'ShowComment' => 'N',
					'CommentRequired' => 'N',
					'SetStatusMessage' => 'Y',
					'StatusMessage' => 'Подготовка комплект документов по ОТ на нового работника',
					'RequestedInformation' => [
						[ 'Title' => 'Повторный журнал (Лист) учета противопожарных инструктажей', 'Name' => 'list_oznakomleniya', 'Type' => 'file', 'Required' => '0', 'Multiple' => '0' ],
						[ 'Title' => 'Повторный журнал (Лист) учета инструктажа по действиям в чрезвычайных ситуациях', 'Name' => 'list_po_deist_v_4c', 'Type' => 'file', 'Required' => '0', 'Multiple' => '0' ],
						[ 'Title' => 'Повторный журнал (лист) учета присвоения группы I по электробезопасности', 'Name' => 'list_gruppaI_po_electrobez', 'Type' => 'file', 'Required' => '0', 'Multiple' => '0' ],
						[ 'Title' => 'Повторный Лист инструктажа по охране труда на рабочем месте', 'Name' => 'list_instryktaza_na_rab_meste', 'Type' => 'file', 'Required' => '0', 'Multiple' => '0' ],
					],
				]
			]
		];
		$add = bx_call('bizproc.workflow.template.add', [
			'fields' => [
				'DOCUMENT_TYPE' => $docType,
				'AUTO_EXECUTE' => 0, // Запуск вручную
				'NAME' => 'OT: Загрузить документы на подпись',
				'TEMPLATE' => $template,
			]
		], $auth, $domain);
		$templateId = null;
		if (is_array($add) && !empty($add['result'])) {
			$templateId = (int)($add['result']['ID'] ?? $add['result'] ?? 0);
		}
		if ($templateId > 0) {
			bx_call('app.option.set', ['name' => $optNamePerType, 'value' => (string)$templateId], $auth, $domain);
			return $templateId;
		}
	} catch (Throwable $e) {
		// Некоторые порталы могут блокировать создание БП через REST
	}
	return null;
}

function ensure_item_layout(int $entityTypeId, int $typeId, ?int $categoryId, $auth, $domain): void {
    $fieldsRes = bx_call('crm.item.fields', ['entityTypeId' => $entityTypeId], $auth, $domain);
    $available = [];
    if (!empty($fieldsRes['result']['fields'])) {
        foreach ($fieldsRes['result']['fields'] as $name => $info) {
            $available[$name] = true;
        }
    } else {
        return;
    }

    $toItemField = function (string $normalized) {
        return strtoupper($normalized);
    };
    $uf = fn(string $code) => $toItemField(normalize_spa_userfield_code($code, $typeId));

    // Определение структуры карточки
    $wantSections = [
        [
            'id' => 'section_employee',
            'title' => 'О сотруднике',
            'elements' => [
                ['type' => 'field', 'name' => $uf('1723129405')], // ФИО (из CRM)
                ['type' => 'field', 'name' => $uf('1723403928')], // ФИО (ручное)
                ['type' => 'field', 'name' => $uf('1740566526598')], // Дата рождения
                ['type' => 'field', 'name' => $uf('1723116113920')], // Дата приема
                ['type' => 'field', 'name' => $uf('1723397502')], // Должность
                ['type' => 'field', 'name' => $uf('1723406462')], // Компания
                ['type' => 'field', 'name' => $uf('1723382412')], // Локальный акт
                ['type' => 'field', 'name' => $uf('1723406642')], // Подразделение
                ['type' => 'field', 'name' => $uf('1723033533')], // Руководитель
                ['type' => 'field', 'name' => $uf('1739874092')], // Ответственный ОТ
                ['type' => 'field', 'name' => $uf('1747923511')], // Ответственный за заявку
                ['type' => 'field', 'name' => 'ASSIGNED_BY_ID'],  // Ответственный
            ],
        ],
        [
            'id' => 'section_docs',
            'title' => 'Последние подписанные и отсканированные документы по Охране труда',
            'elements' => [
                ['type' => 'field', 'name' => $uf('1740481600990')],
                ['type' => 'field', 'name' => $uf('1740481668190')],
                ['type' => 'field', 'name' => $uf('1740481642469')],
                ['type' => 'field', 'name' => $uf('1740487284198')],
                ['type' => 'field', 'name' => $uf('1740481717941')],
                ['type' => 'field', 'name' => $uf('1741700257709')],
            ],
        ],
        [
            'id' => 'section_repeat',
            'title' => 'Дата подписания повторных журналов',
            'elements' => [
                ['type' => 'field', 'name' => $uf('1741700228076')],
                ['type' => 'field', 'name' => $uf('1741356441111')],
                ['type' => 'field', 'name' => $uf('1740956459527')],
                ['type' => 'field', 'name' => $uf('1740660798490')],
            ],
        ],
        [
            'id' => 'section_extra',
            'title' => 'Дополнительно',
            'elements' => [
                ['type' => 'field', 'name' => $uf('1741517836276')],
                ['type' => 'field', 'name' => $uf('1741518701425')],
                ['type' => 'field', 'name' => $uf('1724777627')], // Проверяющий
                ['type' => 'field', 'name' => $uf('1726480269')], // Обязанности
            ],
        ],
    ];

    $preparedSections = [];
    foreach ($wantSections as $idx => $section) {
        $elements = [];
        foreach ($section['elements'] as $el) {
            if ($el['type'] !== 'field') {
                continue;
            }

            // Валидация наличия поля
            $nameToCheck = $el['name'];
            if (preg_match('/^UF_CRM_(\d+)_(.+)$/', $nameToCheck, $m)) {
                $nameToCheck = 'ufCrm' . $m[1] . '_' . strtolower($m[2]);
            }
            if ($nameToCheck === 'ASSIGNED_BY_ID') {
                $nameToCheck = 'assignedById';
            }

            if (!isset($available[$nameToCheck])) {
                continue;
            }

            $elements[] = [
                'name' => $el['name'],
                'type' => 'field'
            ];
        }
        if (!empty($elements)) {
            $sectionId = $section['id'] ?? ('section_' . $idx);
            $sectionTitle = $section['title'] ?? ('Раздел ' . ($idx + 1));
            
            $preparedSections[] = [
                'name' => $sectionId,
                'title' => $sectionTitle,
                'type' => 'section',
                'elements' => array_values($elements)
            ];
        }
    }

    if (empty($preparedSections)) {
        return;
    }

    $payload = [
        'entityTypeId' => $entityTypeId,
        'scope' => 'C', // Общие настройки
        'data' => $preparedSections
    ];
    
    if ($categoryId !== null) {
        $payload['extras'] = ['categoryId' => $categoryId];
    }
    
    // Установка конфигурации детальной карточки
    $resp = bx_call('crm.item.details.configuration.set', $payload, $auth, $domain);
    
    if (!empty($resp['error'])) {
        return;
    }
    
    // Принудительное применение конфигурации ко всем пользователям
    $forcePayload = ['entityTypeId' => $entityTypeId];
    if ($categoryId !== null) {
        $forcePayload['extras'] = ['categoryId' => $categoryId];
    }
    
    $forceResp = bx_call('crm.item.details.configuration.forceCommonScopeForAll', $forcePayload, $auth, $domain);
    
    // Сброс персональных настроек пользователей
    bx_call('crm.item.details.configuration.reset', [
        'entityTypeId' => $entityTypeId,
        'scope' => 'personal'
    ], $auth, $domain);
}

function ensure_timeline_activity_binding($auth, $domain): void {
    // Привязка кнопки к CRM_TIMELINE_ACTIVITY_DETAIL
    $handlerUrl = APP_BASE_URL . '/toolbar.php';
    $placements = bx_call('placement.list', [], $auth, $domain);
    $available = [];
    if (!empty($placements['result'])) {
        $list = $placements['result'];
        foreach ($list as $item) {
            if (is_string($item)) {
                $available[strtoupper(trim($item))] = true;
            } elseif (is_array($item)) {
                $code = $item['placement'] ?? $item['PLACEMENT'] ?? null;
                if ($code) {
                    $available[strtoupper(trim((string)$code))] = true;
                }
            }
        }
    }
    
    if (empty($available['CRM_TIMELINE_ACTIVITY_DETAIL'])) {
        return;
    }
    
    bx_call('placement.unbind', [
        'PLACEMENT' => 'CRM_TIMELINE_ACTIVITY_DETAIL',
        'HANDLER' => $handlerUrl
    ], $auth, $domain);
    $bindResult = bx_call('placement.bind', [
        'PLACEMENT' => 'CRM_TIMELINE_ACTIVITY_DETAIL',
        'HANDLER' => $handlerUrl,
		'TITLE' => 'Данные верны [CRM_TIMELINE_ACTIVITY_DETAIL]',
		'DESCRIPTION' => 'Сформировать документы на основании данных элемента (placement: CRM_TIMELINE_ACTIVITY_DETAIL, handler: ' . $handlerUrl . ')',
        'LANG' => [
            'ru' => [
				'TITLE' => 'Данные верны [CRM_TIMELINE_ACTIVITY_DETAIL]',
				'DESCRIPTION' => 'Сформировать документы на основании данных элемента (placement: CRM_TIMELINE_ACTIVITY_DETAIL, handler: ' . $handlerUrl . ')'
            ],
            'en' => [
				'TITLE' => 'Data is Correct [CRM_TIMELINE_ACTIVITY_DETAIL]',
				'DESCRIPTION' => 'Generate documents based on element data (placement: CRM_TIMELINE_ACTIVITY_DETAIL, handler: ' . $handlerUrl . ')'
            ]
        ]
    ], $auth, $domain);
}

function ensure_activity_widget_binding(int $entityTypeId, $auth, $domain): void {
    // Привязка виджета активностей (может быть недоступна на некоторых порталах)
    $handlerUrl = APP_BASE_URL . '/activity-widget.php';
    $placements = bx_call('placement.list', [], $auth, $domain);
    $available = [];
    if (!empty($placements['result'])) {
        $list = $placements['result'];
        foreach ($list as $item) {
            if (is_string($item)) {
                $available[strtoupper(trim($item))] = true;
            } elseif (is_array($item)) {
                $code = $item['placement'] ?? $item['PLACEMENT'] ?? null;
                if ($code) {
                    $available[strtoupper(trim((string)$code))] = true;
                }
            }
        }
    }
    
    $dynamicPlacement = 'CRM_DYNAMIC_' . $entityTypeId . '_DETAIL_ACTIVITY';
    
    if (empty($available[$dynamicPlacement])) {
        return;
    }

    // Удаление старой привязки
    bx_call('placement.unbind', [
        'PLACEMENT' => $dynamicPlacement,
        'HANDLER' => $handlerUrl
    ], $auth, $domain);
}

function ensure_toolbar_binding(int $entityTypeId, $auth, $domain): void {
    $handlerUrl = APP_BASE_URL . '/toolbar.php';
    $testTimelineUrl = APP_BASE_URL . '/test-timeline.php';
    
    $placements = bx_call('placement.list', [], $auth, $domain);
    $available = [];
    if (!empty($placements['result'])) {
        $list = $placements['result'];
        foreach ($list as $item) {
            if (is_string($item)) {
                $available[strtoupper(trim($item))] = true;
            } elseif (is_array($item)) {
                $code = $item['placement'] ?? $item['PLACEMENT'] ?? null;
                if ($code) {
                    $available[strtoupper(trim((string)$code))] = true;
                }
            }
        }
    }
    
    $dynamicPlacement = 'CRM_DYNAMIC_' . $entityTypeId . '_DETAIL_TOOLBAR';
    
    if (empty($available[$dynamicPlacement])) {
        return;
    }
    
    // Отвязка старых обработчиков
    bx_call('placement.unbind', [
        'PLACEMENT' => $dynamicPlacement,
        'HANDLER' => $handlerUrl
    ], $auth, $domain);
    
    bx_call('placement.unbind', [
        'PLACEMENT' => $dynamicPlacement,
        'HANDLER' => $testTimelineUrl
    ], $auth, $domain);
}

/**
 * Регистрация робота-приложения для перевода стадии
 */
function ensure_repeat_robot(int $entityTypeId, $auth, $domain): void {
    $authUserId = 1;
    try {
        $u = bx_call('user.current', [], $auth, $domain);
        if (!empty($u['result']['ID'])) {
            $authUserId = (int)$u['result']['ID'];
        }
    } catch (Throwable $e) {
    }

    $code = 'ot_repeat_stage_' . $entityTypeId;
    $handlerUrl = APP_BASE_URL . '/robot-repeat.php';

    $documentType = [
        'crm',
        'Bitrix\\Crm\\Integration\\BizProc\\Document\\Dynamic',
        'DYNAMIC_' . $entityTypeId,
    ];

    $payload = [
        'CODE' => $code,
        'HANDLER' => $handlerUrl,
        'AUTH_USER_ID' => $authUserId,
        'USE_SUBSCRIPTION' => 'N',
        'NAME' => [
            'ru' => 'ОТ: Робот',
            'en' => 'OT: Robot',
        ],
        'DESCRIPTION' => [
            'ru' => 'Переводит элемент смарт-процесса из стадии "Успех" во вторую стадию воронки. '
                . 'Используется совместно со стандартным роботом-таймером Битрикс24.',
            'en' => 'Moves a Smart Process item from the "Success" stage to the second stage. '
                . 'Designed to be called by a standard Bitrix24 timer robot.',
        ],
        'PROPERTIES' => [],
        'RETURN_PROPERTIES' => [],
        'DOCUMENT_TYPE' => $documentType,
        'FILTER' => [
            'INCLUDE' => [
                ['crm', 'Bitrix\\Crm\\Integration\\BizProc\\Document\\Dynamic', 'DYNAMIC_' . $entityTypeId],
            ],
        ],
        'USE_PLACEMENT' => 'N',
    ];

    $res = bx_call('bizproc.robot.add', $payload, $auth, $domain);
}

function ensure_tab_binding(int $entityTypeId, $auth, $domain): void {
    // Привязка вкладки (использует тот же handler, что и toolbar)
    $handlerUrl = APP_BASE_URL . '/toolbar.php';
    $placements = bx_call('placement.list', [], $auth, $domain);
    $available = [];
    if (!empty($placements['result'])) {
        $list = $placements['result'];
        foreach ($list as $item) {
            if (is_string($item)) {
                $available[strtoupper(trim($item))] = true;
            } elseif (is_array($item)) {
                $code = $item['placement'] ?? $item['PLACEMENT'] ?? null;
                if ($code) {
                    $available[strtoupper(trim((string)$code))] = true;
                }
            }
        }
    }
    
    $dynamicPlacement = 'CRM_DYNAMIC_' . $entityTypeId . '_DETAIL_TAB';
    
    if (empty($available[$dynamicPlacement])) {
        return;
    }
    
    bx_call('placement.unbind', [
        'PLACEMENT' => $dynamicPlacement,
        'HANDLER' => $handlerUrl
    ], $auth, $domain);
    $bindResult = bx_call('placement.bind', [
        'PLACEMENT' => $dynamicPlacement,
        'HANDLER' => $handlerUrl,
        'TITLE' => 'Загрузить документы',
        'DESCRIPTION' => 'Загрузка подписанных документов в «подписано». Handler: ' . $handlerUrl,
        'LANG' => [
            'ru' => [
                'TITLE' => 'Загрузить документы',
                'DESCRIPTION' => 'Загрузка подписанных документов в «подписано»'
            ],
            'en' => [
                'TITLE' => 'Upload documents',
                'DESCRIPTION' => 'Upload signed documents to Disk'
            ]
        ]
    ], $auth, $domain);
}

// Дополнительная активность "Загрузить документы"
function ensure_upload_tab_binding(int $entityTypeId, $auth, $domain): void {
    $dynamicPlacement = 'CRM_DYNAMIC_' . $entityTypeId . '_DETAIL_ACTIVITY';
    $handlerUrl = APP_BASE_URL . '/toolbar.php';
    bx_call('placement.unbind', [
        'PLACEMENT' => $dynamicPlacement,
        'HANDLER' => $handlerUrl
    ], $auth, $domain);
    $bind = bx_call('placement.bind', [
        'PLACEMENT' => $dynamicPlacement,
        'HANDLER' => $handlerUrl,
        'TITLE' => 'Загрузить документы',
        'DESCRIPTION' => 'Загрузка подписанных документов в «подписано». Handler: ' . $handlerUrl,
        'OPTIONS' => [
            'sort' => 0
        ],
        'LANG' => [
            'ru' => [
                'TITLE' => 'Загрузить документы',
                'DESCRIPTION' => 'Загрузка подписанных документов в «подписано»'
            ],
            'en' => [
                'TITLE' => 'Upload documents',
                'DESCRIPTION' => 'Upload signed documents to Disk'
            ]
        ]
    ], $auth, $domain);
}

function link_type_to_automated_solution(int $solutionId, int $typeId, $auth, $domain): void {
    $list = bx_call('crm.automatedSolution.list', [], $auth, $domain);
    $types = [];
    if (!empty($list['result']['automatedSolutions'])) {
        foreach ($list['result']['automatedSolutions'] as $as) {
            if ((int)$as['id'] === $solutionId) { $types = $as['typeIds'] ?? []; break; }
        }
    }
    if (!in_array($typeId, $types, true)) { $types[] = $typeId; }
    bx_call('crm.automatedSolution.update', ['id' => $solutionId, 'fields' => ['typeIds' => $types]], $auth, $domain);
}

if (!empty($auto['automatedSolution']['id'])) {
	$solutionId = (int)$auto['automatedSolution']['id'];
    $type = ensure_dynamic_type('Охрана труда ЦРМ', 'OT_WORKPLACE', $auth, $domain);
	if (!empty($type['entityTypeId'])) {
        $entityTypeId = (int)$type['entityTypeId'];
        ensure_dynamic_type_settings((int)$type['id'], 'Охрана труда ЦРМ', $auth, $domain);
        $categoryId = ensure_dynamic_category_and_stages($entityTypeId, ['Первый рабочий день', 'Полугодовой инструктаж', 'Отложено'], $auth, $domain);
        ensure_dynamic_type_userfields($entityTypeId, (int)$type['id'], $auth, $domain, $resolved);
        ensure_item_layout($entityTypeId, (int)$type['id'], $categoryId, $auth, $domain);
        link_type_to_automated_solution($solutionId, (int)$type['id'], $auth, $domain);
        ensure_activity_widget_binding($entityTypeId, $auth, $domain);
        ensure_toolbar_binding($entityTypeId, $auth, $domain);
        ensure_tab_binding($entityTypeId, $auth, $domain);
        ensure_upload_tab_binding($entityTypeId, $auth, $domain);
        ensure_repeat_robot($entityTypeId, $auth, $domain);
	}
}

ensure_timeline_activity_binding($auth, $domain);

// Фиксация установки и версии
try {
	$appVersion = '1.0.0';
	$metaRaw = @file_get_contents(__DIR__ . '/install.json');
	$meta = @json_decode((string)$metaRaw, true);
	if (is_array($meta) && !empty($meta['version'])) {
		$appVersion = (string)$meta['version'];
	}
	bx_call('app.option.set', ['name' => 'OT_APP_INSTALLED', 'value' => 'Y'], $auth, $domain);
	bx_call('app.option.set', ['name' => 'OT_APP_VERSION', 'value' => $appVersion], $auth, $domain);
} catch (Throwable $e) {
}


 $redirectUrl = APP_BASE_URL . "/index.php?installed=1&DOMAIN=" . urlencode($domain);
header("Location: $redirectUrl");
exit;
?>
