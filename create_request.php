<?php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/utils/bitrix.php';

// Обеспечение совместимости при кэшировании старой версии утилит
if (!function_exists('log_to_file')) {
    function log_to_file($message, $data = [], $level = 'INFO') {
        $logDir = __DIR__ . '/logs';
        if (!is_dir($logDir)) {
            if (!mkdir($logDir, 0755, true) && !is_dir($logDir)) return;
        }
        $date = date('Y-m-d H:i:s');
        $msgText = is_string($message) ? $message : json_encode($message, JSON_UNESCAPED_UNICODE);
        $dataText = !empty($data) ? ' | DATA: ' . json_encode($data, JSON_UNESCAPED_UNICODE) : '';
        $line = "[{$date}] [{$level}] [FALLBACK] {$msgText}{$dataText}\n";
        @file_put_contents($logDir . '/' . date('Y-m-d') . '.log', $line, FILE_APPEND);
    }
}

header('Content-Type: application/json; charset=utf-8');

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    return false;
});
set_exception_handler(function ($e) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Server exception', 'details' => $e->getMessage()]);
    exit;
});

// Чтение входных данных
$inputRaw = file_get_contents('php://input');

$input = json_decode($inputRaw, true);
if (!$input) {
    echo json_encode(['error' => 'Нет входных данных']);
    exit;
}

$domain = $input['domain'] ?? null;
$auth   = $input['auth_id'] ?? null;
$data   = $input['data'] ?? [];

if (!$domain || !$auth || empty($data)) {
    echo json_encode(['error' => 'Некорректные параметры (нет domain, auth или data)']);
    exit;
}

// Логирование начала запроса
log_to_file("create_request START", ['domain' => $domain, 'spaId' => $data['spa']['itemId'] ?? 0]);


// Определение стадии СПА для логики генерации
$spaEntityTypeId = (int)($data['spa']['entityTypeId'] ?? 0);
$spaItemId = (int)($data['spa']['itemId'] ?? 0);
$spaTypeId = null; // ID типа СПА (crm.type.id) для UF-полей
$stageInfo = null;
if ($spaEntityTypeId > 0 && $spaItemId > 0) {
	try {
		$itemRes = bx_call('crm.item.get', ['entityTypeId' => $spaEntityTypeId, 'id' => $spaItemId], $auth, $domain);
		$item = $itemRes['result']['item'] ?? null;
		if ($item) {
			$currentStageId = $item['stageId'] ?? null;
			$categoryId = (int)($item['categoryId'] ?? 0);
			if ($currentStageId && $categoryId > 0) {
				$stageInfo = bx_get_stage_info($auth, $domain, $spaEntityTypeId, $categoryId, $currentStageId);
			}

            // Определение spaTypeId из полей элемента
            if (isset($item['fields']) && is_array($item['fields'])) {
                foreach (array_keys($item['fields']) as $fname) {
                    if (preg_match('/^ufCrm(\d+)_/i', (string)$fname, $m)) {
                        $spaTypeId = (int)$m[1];
                        break;
                    }
                }
            }
            // Fallback для legacy структуры полей
            if (!$spaTypeId) {
                foreach (array_keys($item) as $fname) {
                    if (preg_match('/^ufCrm(\d+)_/i', (string)$fname, $m)) {
                        $spaTypeId = (int)$m[1];
                        break;
                    }
                }
            }
		}
	} catch (Throwable $e) {
		// Игнорируем ошибки получения стадии
	}
}

// Определение ID типа через crm.type.list, если не удалось через поля
if (!$spaTypeId && $spaEntityTypeId > 0) {
    try {
        $typesList = bx_call('crm.type.list', [], $auth, $domain);
        if (!empty($typesList['result']['types'])) {
            foreach ($typesList['result']['types'] as $t) {
                if (isset($t['entityTypeId']) && (int)$t['entityTypeId'] === $spaEntityTypeId) {
                    $spaTypeId = (int)$t['id'];
                    break;
                }
            }
        }
    } catch (Throwable $e) {
    }
}

// Генерация документов

// Использование локального пути для оптимизации (без HTTP/SSL)
$generatePath = __DIR__ . '/generate.php';
if (!file_exists($generatePath)) {
    echo json_encode(['error' => 'Файл generate.php не найден']);
    exit;
}

// Запуск генерации через include
ob_start();
// Режим шаблонов: 0 — первичные, 1 — повторные
$templateMode = null;

// Принудительный режим
if (isset($data['requestType']) && $data['requestType'] === 'exist') {
    $templateMode = 'repeat';
}

if ($templateMode === null && is_array($stageInfo) && isset($stageInfo['index'])) {
	if ((int)$stageInfo['index'] === 0) {
		$templateMode = 'primary';
	} elseif ((int)$stageInfo['index'] === 1) {
		$templateMode = 'repeat';
	}
}
// Эвристика по коду стадии, если индекс не определен
if ($templateMode === null) {
	$code = is_array($stageInfo) ? ($stageInfo['code'] ?? null) : null;
	if (is_string($code) && $code !== '') {
		if ($code === 'NEW') {
			$templateMode = 'primary';
		} elseif ($code === 'SUCCESS') {
			$templateMode = null;
		} else {
			$templateMode = 'repeat';
		}
	}
}
$input = [
	'human' => $data['human'],
	'stage' => array_filter([
		'id' => $stageInfo['id'] ?? null,
		'code' => $stageInfo['code'] ?? null,
		'index' => $stageInfo['index'] ?? null,
		'templateMode' => $templateMode,
	]),
];

include $generatePath;
$response = ob_get_clean();


$gen = json_decode($response, true);
if (empty($gen['success']) || empty($gen['files'])) {
    echo json_encode(['error' => 'Ошибка генерации документов', 'details' => $gen]);
    exit;
}

$files = $gen['files'];

// Загрузка документов в Битрикс
$uploadedFiles = [];
// Генерация имени папки для группировки файлов
$batchDateName = date('d-m-Y_H-i-s') . '_' . sprintf('%03d', rand(0, 999));

foreach ($files as $url) {
    $filename = basename($url);
    $path = __DIR__ . '/generated/' . basename(dirname($url)) . '/' . $filename;

    if (!file_exists($path)) {
        continue;
    }

    $fio = $data['human']['fio'] ?? 'Без ФИО';
    $humanName = $fio;
    // Загрузка файла с учетом режима (primary/repeat) и структуры папок
    $upload = bx_upload_file($auth, $domain, $path, $fio, $templateMode ?? null, $batchDateName);

    if ($upload) {
        $uploadedFiles[] = $upload;
    }
}

if (empty($uploadedFiles)) {
    echo json_encode(['error' => 'Не удалось загрузить документы в Bitrix']);
    exit;
}

// Получение ссылок на папки Диска
$folderLinks = bx_get_ot_folder_links($auth, $domain, $fio);
$linkToRoot = $folderLinks['root'] ?? '';
$linkToUser = $folderLinks['user'] ?? '';

// Формирование ссылок и уведомлений
$itemUrl = "";
if ($spaEntityTypeId > 0 && $spaItemId > 0) {
    $itemUrl = "https://{$domain}/crm/type/{$spaEntityTypeId}/details/{$spaItemId}/";
}

// Формирование ссылки на Диск (предполагаемая структура)
$pathOt = 'Охрана труда';
$pathFio = str_replace('/', '-', $fio);
$linkBase = "https://{$domain}/docs/path";
$linkOt = $linkBase . '/' . rawurlencode($pathOt);
$linkUser = $linkOt . '/' . rawurlencode($pathFio);

// Сбор получателей уведомлений
$recipients = [];
if (!empty($data['human']['manager']['id'])) $recipients[] = (int)$data['human']['manager']['id'];
if (!empty($data['human']['responsible_ot']['id'])) $recipients[] = (int)$data['human']['responsible_ot']['id'];
if (!empty($data['human']['responsible_request']['id'])) $recipients[] = (int)$data['human']['responsible_request']['id'];

// Исключение сотрудника из получателей
if (!empty($data['human']['employee']['id'])) {
    $empId = (int)$data['human']['employee']['id'];
    $recipients = array_diff($recipients, [$empId]);
}
$recipients = array_unique(array_filter($recipients));

// Текст уведомления
$notifyMsg = "Шаблоны документов по заявке «" . ($itemUrl ? "[URL={$itemUrl}]{$humanName}[/URL]" : $humanName) . "» готовы.\n" .
                "Зайдите в раздел «Загрузить документы», скачайте их, распечатайте, подпишите и подгрузите в соответствующий раздел.\n" .
                "Документы также подгружены на Битрикс Диск: [URL={$linkUser}]Папка сотрудника[/URL]";

foreach ($recipients as $uid) {
    bx_call('im.notify.system.add', ['USER_ID' => $uid, 'MESSAGE' => $notifyMsg], $auth, $domain);
}

// Создание задачи
$taskRespId = $data['human']['responsible_request']['id'] ?? ($recipients[0] ?? 1);
$taskDesc = $notifyMsg;

// Привязка к СПА
$bindUf = [];
if ($spaEntityTypeId > 0 && $spaItemId > 0) {
    $bindUf[] = "DYNAMIC_{$spaEntityTypeId}_{$spaItemId}";
}

// Проверка и включение привязки задач в настройках типа
try {
    if ($spaEntityTypeId > 0) {
        $typesList = bx_call('crm.type.list', [], $auth, $domain);
        $typeRow = null;
        if (!empty($typesList['result']['types'])) {
            foreach ($typesList['result']['types'] as $t) {
                if ((int)($t['entityTypeId'] ?? 0) === $spaEntityTypeId) { $typeRow = $t; break; }
            }
        }
        if ($typeRow && !empty($typeRow['id'])) {
            $tId = (int)$typeRow['id'];
            $spaTypeId = $tId; 
            
            $needUpdate = true;
            if (!empty($typeRow['linkedUserFields'])
                && isset($typeRow['linkedUserFields']['TASKS_TASK|UF_CRM_TASK'])
                && in_array($typeRow['linkedUserFields']['TASKS_TASK|UF_CRM_TASK'], ['Y','true',true], true)) {
                $needUpdate = false;
            }
            if ($needUpdate) {
                $upd = bx_call('crm.type.update', [
                    'id' => $tId,
                    'fields' => [
                        'isTasksEnabled' => 'Y',
                        'linkedUserFields' => [
                            'TASKS_TASK|UF_CRM_TASK' => 'true'
                        ]
                    ]
                ], $auth, $domain);
            }
        }
    }
} catch (Throwable $e) {
}

// Создание задачи
$task = bx_call('tasks.task.add', [
    'fields' => [
        'TITLE' => "Подписать документы по охране труда ({$humanName})",
        'DESCRIPTION' => $taskDesc,
        'RESPONSIBLE_ID' => $taskRespId,
        'CREATED_BY' => $data['human']['manager']['id'] ?? ($data['human']['responsible_ot']['id'] ?? 1),
        'GROUP_ID' => 0,
        // Прикрепление файлов с Диска
        'UF_TASK_WEBDAV_FILES' => array_map(fn($f) => 'n' . $f['ID'], $uploadedFiles),
        // Привязка к CRM
        'UF_CRM_TASK' => $bindUf,
    ]
], $auth, $domain);

// Обновление привязок задачи и создание активности в таймлайне
try {
    $taskId = (int)($task['result']['task']['id'] ?? 0);
    if ($taskId > 0) {
        try {
            $taskInfo = bx_call('tasks.task.get', ['taskId' => $taskId, 'select' => ['ID','TITLE','UF_CRM_TASK']], $auth, $domain);
        } catch (Throwable $e) {
        }
	// Явное обновление поля для корректного отображения
        try {
            if (!empty($bindUf)) {
                $updTask = bx_call('tasks.task.update', [
                    'taskId' => $taskId,
                    'fields' => ['UF_CRM_TASK' => $bindUf]
                ], $auth, $domain);
            }
        } catch (Throwable $e) {
        }

        // Привязка активности типа "Задача" к таймлайну
        if ($spaEntityTypeId > 0 && $spaItemId > 0) {
            try {
                $checkTask = bx_call('tasks.task.get', ['taskId' => $taskId, 'select' => ['ID', 'UF_CRM_TASK']], $auth, $domain);

                // Пауза для индексации
                // sleep(3); 

                $activityFound = false;
                $activityId = 0;

                // Поиск активности задачи
                for ($attempt = 1; $attempt <= 2; $attempt++) {
                    sleep(2);

                    $actRes = bx_call('crm.activity.list', [
                        'filter' => [
                            'TYPE_ID' => 3, // Task
                            'ASSOCIATED_ENTITY_ID' => $taskId
                        ],
                        'select' => ['ID', 'SUBJECT']
                    ], $auth, $domain);
                    
                    if (!empty($actRes['result'][0]['ID'])) {
                        $activityId = (int)$actRes['result'][0]['ID'];
                        $activityFound = true;
                        break;
                    }
                }

                if ($activityFound && $activityId > 0) {
                    bx_call('crm.activity.binding.add', [
                        'activityId' => $activityId,
                        'entityTypeId' => $spaEntityTypeId,
                        'entityId' => $spaItemId
                    ], $auth, $domain);
                } else {
                    // Fallback: создание Todo если активность не найдена
                     bx_call('crm.activity.todo.add', [
                        'ownerTypeId' => $spaEntityTypeId,
                        'ownerId' => $spaItemId,
                        'title' => "Задача: Подписать документы по охране труда ({$humanName})",
                        'description' => "Задача ID: {$taskId}. " . $taskDesc,
                        'deadline' => date('c', strtotime('+3 days')),
                     ], $auth, $domain);
                }
            } catch (Throwable $e) {
            }
        }
    } else {
    }
} catch (Throwable $e) {
}

// Отправка уведомлений участникам (дублирование логики выше с небольшими отличиями в списке)
try {
    $recipients = [];
    if (!empty($data['human']['responsible_ot']['id'])) $recipients[] = (int)$data['human']['responsible_ot']['id'];
    if (!empty($data['human']['responsible_request']['id'])) $recipients[] = (int)$data['human']['responsible_request']['id'];
    if (!empty($data['human']['manager']['id'])) $recipients[] = (int)$data['human']['manager']['id'];
    $recipients = array_unique($recipients);

    $empId = (int)($data['human']['employee']['id'] ?? 0);
    if ($empId > 0) {
        $recipients = array_diff($recipients, [$empId]);
    }

    $itemUrl = "https://{$domain}/crm/type/{$spaEntityTypeId}/details/{$spaItemId}/";
    $notifyMsg = "Шаблоны документов по заявке «[URL={$itemUrl}]{$humanName}[/URL]» готовы.\n" .
                 "Зайдите в раздел «Загрузить документы», скачайте их, распечатайте, подпишите и подгрузите в соответствующий раздел.\n";
    
    if ($linkToUser) {
        $notifyMsg .= "Документы также подгружены на Битрикс Диск: [URL={$linkToUser}]Папка сотрудника[/URL]";
    }

    foreach ($recipients as $uid) {
        if ($uid > 0) {
            bx_call('im.notify.system.add', ['USER_ID' => $uid, 'MESSAGE' => $notifyMsg], $auth, $domain);
        }
    }
} catch (Throwable $e) {
}

// Добавление файлов в таймлайн СПА
try {
    $ownerTypeId = isset($data['spa']['entityTypeId']) ? (int)$data['spa']['entityTypeId'] : 0;
    $ownerId = isset($data['spa']['itemId']) ? (int)$data['spa']['itemId'] : 0;
    
    if ($ownerTypeId > 0 && $ownerId > 0) {
        $probe = bx_call('crm.item.get', ['entityTypeId' => $ownerTypeId, 'id' => $ownerId], $auth, $domain);
    }
    if ($ownerTypeId > 0 && $ownerId > 0) {
        $authorId = (int)($data['human']['responsible_request']['id'] ?? 0);
        $entityTypeCode = 'dynamic_' . $ownerTypeId;
        
        // Добавление комментариев со ссылками на файлы
        foreach ($uploadedFiles as $upFile) {
            $fName = $upFile['NAME'] ?? 'Документ';
            $fLink = $upFile['DETAIL_URL'] ?? ($upFile['DOWNLOAD_URL'] ?? '');
            
            $commentText = "Файл: {$fName}";
            if ($fLink) {
                $commentText = "Файл: [URL={$fLink}]{$fName}[/URL]";
            }

            $fields = [
                'ENTITY_ID'   => $ownerId,
                'ENTITY_TYPE' => $entityTypeCode,
                'COMMENT'     => $commentText,
            ];
            if ($authorId > 0) { $fields['AUTHOR_ID'] = $authorId; }
            
            $res = bx_call('crm.timeline.comment.add', ['fields' => $fields], $auth, $domain);
        }

        // Инструкция в комментарии
        $instructionFields = [
            'ENTITY_ID'   => $ownerId,
            'ENTITY_TYPE' => $entityTypeCode,
            'COMMENT'     => 'Вам необходимо скачать шаблоны документов в разделе "Загрузить документы", распечатать их и подгрузить в соответствующий раздел "Загрузки документов".',
        ];
        if ($authorId > 0) { $instructionFields['AUTHOR_ID'] = $authorId; }
        $instrRes = bx_call('crm.timeline.comment.add', ['fields' => $instructionFields], $auth, $domain);
    } else {
    }
} catch (Throwable $e) {
}

// Обновление дат подписания в карточке СПА
try {
    if ($spaEntityTypeId > 0 && $spaItemId > 0 && $spaTypeId) {
        $updateFields = [];
        $today = date('Y-m-d');

        // Суффиксы полей дат
        $dateSuffixes = [
            '1740660798490', // Лист инструктажа по ПБ
            '1741700228076', // Лист инструктажа по ОТ
            '1741356441111', // Журнал ЧС
            '1740956459527', // Журнал электробезопасности
        ];

        foreach ($dateSuffixes as $suffix) {
            $updateFields['ufCrm' . $spaTypeId . '_' . $suffix] = $today;
        }

        // Ссылки на папки Диска
        $updateFields['ufCrm' . $spaTypeId . '_1741517836276'] = $linkOt ?? '';
        $updateFields['ufCrm' . $spaTypeId . '_1741518701425'] = $linkUser ?? '';

        if (!empty($updateFields)) {
            bx_call('crm.item.update', [
                'entityTypeId' => $spaEntityTypeId,
                'id' => $spaItemId,
                'fields' => $updateFields,
            ], $auth, $domain);
        }
    }
} catch (Throwable $e) {
}

// Ответ клиенту
echo json_encode([
    'status' => 'ok',
    'task' => $task ?? null,
    'files' => $files
], JSON_UNESCAPED_UNICODE);
