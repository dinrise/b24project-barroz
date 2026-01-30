<?php
/**
 * Робот: перевод стадии "Успех" -> 2-я стадия воронки.
 * Работает в связке с роботом-таймером.
 */

ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/utils/bitrix.php';

// Нормализация даты в YYYY-MM-DD
function rr_normalize_date_input($raw): string
{
    if (!$raw) { return ''; }
    $s = trim((string)$raw);

    // ISO (YYYY-MM-DD)
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }

    // RU (DD.MM.YYYY)
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $s, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }

    $ts = strtotime($s);
    if ($ts !== false) {
        return date('d-m-Y', $ts);
    }
    return '';
}

// Извлечение скалярного значения (value/ID) из поля
function rr_extract_scalar($value)
{
    if (is_array($value)) {
        if (array_key_exists('value', $value)) {
            return $value['value'];
        }
        if (array_key_exists('ID', $value)) {
            return $value['ID'];
        }
        if (isset($value[0])) {
            return rr_extract_scalar($value[0]);
        }
    }
    return $value;
}

// Данные пользователя по ID (ФИО, должность)
function rr_resolve_user($authToken, $domain, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }
    try {
        $res = bx_call('user.get', ['ID' => $userId], $authToken, $domain);
        if (!empty($res['result'][0])) {
            $u = $res['result'][0];
            $fioParts = [
                $u['LAST_NAME'] ?? '',
                $u['NAME'] ?? '',
                $u['SECOND_NAME'] ?? '',
            ];
            $fio = trim(implode(' ', array_filter($fioParts)));
            if ($fio === '' && !empty($u['NAME'])) {
                $fio = $u['NAME'];
            }
            return [
                'id'  => (string)$userId,
                'fio' => $fio,
                'position' => $u['WORK_POSITION'] ?? '',
            ];
        }
    } catch (\Throwable $e) {
    }
    return null;
}

// Загрузка справочника списка (iblock)
function rr_load_list_dictionary($authToken, $domain, string $title, string $code): array
{
    $types = ['lists', 'bitrix_processes'];
    $iblockId = null;
    $iblockType = null;

    foreach ($types as $type) {
        try {
            $res = bx_call('lists.get', ['IBLOCK_TYPE_ID' => $type], $authToken, $domain);
            $data = $res['result'] ?? $res;
            if (!is_array($data)) {
                continue;
            }
            foreach ($data as $list) {
                $lCode = $list['CODE'] ?? ($list['IBLOCK_CODE'] ?? '');
                if ($code && $lCode && $lCode === $code) {
                    $iblockId = $list['ID'] ?? null;
                    $iblockType = $type;
                    break 2;
                }
                if (($list['NAME'] ?? '') === $title) {
                    $iblockId = $list['ID'] ?? null;
                    $iblockType = $type;
                    break 2;
                }
            }
        } catch (\Throwable $e) {
        }
    }

    if (!$iblockId || !$iblockType) {
        return [];
    }

    try {
        $res = bx_call('lists.element.get', [
            'IBLOCK_TYPE_ID' => $iblockType,
            'IBLOCK_ID'      => $iblockId,
        ], $authToken, $domain);
        $data = $res['result'] ?? $res;
        if (!is_array($data)) {
            return [];
        }
        $dict = [];
        foreach ($data as $el) {
            $id = $el['ID'] ?? $el['id'] ?? null;
            $name = $el['NAME'] ?? $el['name'] ?? $el['ELEMENT_NAME'] ?? '';
            if ($id) {
                $idStr = (string)$id;
                $dict[$idStr] = [
                    'id'   => $idStr,
                    'name' => (string)$name,
                ];
            }
        }
        return $dict;
    } catch (\Throwable $e) {
    }
    return [];
}

// Поиск значения в справочнике
function rr_resolve_list_value($value, array $dict): array
{
    if ($value === null || $value === '') {
        return ['id' => '', 'name' => ''];
    }
    $scalar = rr_extract_scalar($value);
    $str = trim((string)$scalar);
    if ($str !== '' && preg_match('/^\d+$/', $str) && isset($dict[$str])) {
        return ['id' => $str, 'name' => $dict[$str]['name'] ?? $str];
    }
    return ['id' => '', 'name' => $str];
}

// Агрегация данных сотрудника из полей CRM
function rr_build_human_from_fields($authToken, $domain, array $fields): array
{
    $human = [
        'employee'           => null,
        'fio_manual'         => '',
        'fio'                => '',
        'birth_date'         => '',
        'hire_date'          => '',
        'position_name'      => '',
        'company_name'       => '',
        'department_name'    => '',
        'manager'            => null,
        'responsible_ot'     => null,
        'responsible_request'=> null,
    ];

    // Определение entityTypeId
    $spaTypeId = null;
    foreach (array_keys($fields) as $fname) {
        if (preg_match('/^ufCrm(\d+)_/i', (string)$fname, $m)) {
            $spaTypeId = (int)$m[1];
            break;
        }
    }
    if (!$spaTypeId) {
        return $human;
    }
    $pref = 'ufCrm' . $spaTypeId . '_';

    // Данные пользователя CRM
    $employeeField = $pref . '1723129405';
    if (array_key_exists($employeeField, $fields)) {
        $employeeId = (int)rr_extract_scalar($fields[$employeeField]);
        $human['employee'] = rr_resolve_user($authToken, $domain, $employeeId);
    }

    // ФИО (ручной ввод)
    $fioManualField = $pref . '1723403928';
    if (array_key_exists($fioManualField, $fields)) {
        $human['fio_manual'] = (string)rr_extract_scalar($fields[$fioManualField] ?? '');
    }

    $human['fio'] = $human['fio_manual'] ?: ($human['employee']['fio'] ?? '');

    // Даты
    $birthField = $pref . '1740566526598';
    if (array_key_exists($birthField, $fields)) {
        $human['birth_date'] = rr_normalize_date_input(rr_extract_scalar($fields[$birthField] ?? ''));
    }

    $hireField = $pref . '1723116113920';
    if (array_key_exists($hireField, $fields)) {
        $human['hire_date'] = rr_normalize_date_input(rr_extract_scalar($fields[$hireField] ?? ''));
    }

    // Справочники
    $positions = rr_load_list_dictionary($authToken, $domain, 'Должности', 'positions');
    $companies = rr_load_list_dictionary($authToken, $domain, 'Наименования компаний', 'company_names');
    $departments = rr_load_list_dictionary($authToken, $domain, 'Структурное подразделение', 'departments');

    $positionField = $pref . '1723397502';
    if (array_key_exists($positionField, $fields)) {
        $resolved = rr_resolve_list_value($fields[$positionField], $positions);
        $human['position_name'] = $resolved['name'] ?: (string)rr_extract_scalar($fields[$positionField] ?? '');
    }

    $companyField = $pref . '1723406462';
    if (array_key_exists($companyField, $fields)) {
        $resolved = rr_resolve_list_value($fields[$companyField], $companies);
        $human['company_name'] = $resolved['name'] ?: (string)rr_extract_scalar($fields[$companyField] ?? '');
    }

    $deptField = $pref . '1723406642';
    if (array_key_exists($deptField, $fields)) {
        $resolved = rr_resolve_list_value($fields[$deptField], $departments);
        $human['department_name'] = $resolved['name'] ?: (string)rr_extract_scalar($fields[$deptField] ?? '');
    }

    // Ответственные
    $managerField = $pref . '1723033533';
    if (array_key_exists($managerField, $fields)) {
        $managerId = (int)rr_extract_scalar($fields[$managerField]);
        $human['manager'] = rr_resolve_user($authToken, $domain, $managerId);
    }

    $otField = $pref . '1739874092';
    if (array_key_exists($otField, $fields)) {
        $otId = (int)rr_extract_scalar($fields[$otField]);
        $human['responsible_ot'] = rr_resolve_user($authToken, $domain, $otId);
    }

    $requestField = $pref . '1747923511';
    if (array_key_exists($requestField, $fields)) {
        $reqId = (int)rr_extract_scalar($fields[$requestField]);
        $human['responsible_request'] = rr_resolve_user($authToken, $domain, $reqId);
    }

    return $human;
}

try {
    $raw = file_get_contents('php://input');
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        $data = $_REQUEST;
    }

    // Auth
    $authToken = null;
    $domain = null;

    if (isset($data['auth']) && is_array($data['auth'])) {
        $authToken = $data['auth']['access_token'] ?? null;
        $endpoint = $data['auth']['client_endpoint'] ?? '';
        if ($endpoint) {
            $host = parse_url($endpoint, PHP_URL_HOST);
            if ($host) {
                $domain = $host;
            }
        }
    }

    if (!$authToken && isset($_REQUEST['auth']) && is_array($_REQUEST['auth'])) {
        $authToken = $_REQUEST['auth']['access_token'] ?? null;
        $endpoint = $_REQUEST['auth']['client_endpoint'] ?? '';
        if ($endpoint) {
            $host = parse_url($endpoint, PHP_URL_HOST);
            if ($host) {
                $domain = $host;
            }
        }
    }

    if (!$domain && !empty($data['DOMAIN'])) {
        $domain = $data['DOMAIN'];
    } elseif (!$domain && !empty($_REQUEST['DOMAIN'])) {
        $domain = $_REQUEST['DOMAIN'];
    }

    if (!$authToken || !$domain) {
        echo json_encode(['result' => false, 'error' => 'NO_AUTH_OR_DOMAIN']);
        exit;
    }

    log_to_file("robot-repeat START", ['domain' => $domain, 'auth' => '***', 'data_keys' => array_keys($data)]);

    $docId = $data['document_id'] ?? $data['DOCUMENT_ID'] ?? null;
    $docIdStr = null;
    if (is_array($docId)) {
        $docIdStr = $docId[2] ?? null;
    } elseif (is_string($docId)) {
        $docIdStr = $docId;
    }

    if (!$docIdStr) {
        echo json_encode(['result' => false, 'error' => 'NO_DOCUMENT_ID']);
        exit;
    }

    $entityTypeId = null;
    $itemId = null;
    if (preg_match('~^DYNAMIC_(\d+)_(\d+)$~i', $docIdStr, $m)) {
        $entityTypeId = (int)$m[1];
        $itemId = (int)$m[2];
    }

    if (!$entityTypeId || !$itemId) {
        echo json_encode(['result' => false, 'error' => 'BAD_DOCUMENT_ID']);
        exit;
    }

    // Данные элемента
    $itemRes = bx_call('crm.item.get', [
        'entityTypeId' => $entityTypeId,
        'id' => $itemId,
    ], $authToken, $domain);

    $item = $itemRes['result']['item'] ?? null;
    if (!$item) {
        echo json_encode(['result' => false, 'error' => 'ITEM_NOT_FOUND']);
        exit;
    }

    $fields = $item['fields'] ?? $item;
    $categoryId = (int)($fields['categoryId'] ?? $fields['CATEGORY_ID'] ?? 0);
    $stageId = (string)($fields['stageId'] ?? $fields['STAGE_ID'] ?? '');

    if (!$categoryId || !$stageId) {
        echo json_encode(['result' => true]);
        exit;
    }

    // Фильтр: только стадия SUCCESS
    $successStageId = 'DT' . $entityTypeId . '_' . $categoryId . ':SUCCESS';
    if ($stageId !== $successStageId) {
        echo json_encode(['result' => true]);
        exit;
    }

    // Список стадий
    $entityStatusId = 'DYNAMIC_' . $entityTypeId . '_STAGE_' . $categoryId;
    $statusList = bx_call('crm.status.list', [
        'order' => ['SORT' => 'ASC'],
        'filter' => ['ENTITY_ID' => $entityStatusId],
        'select' => ['STATUS_ID', 'SORT', 'NAME', 'ID'],
    ], $authToken, $domain);

    $stages = [];
    if (is_array($statusList)) {
        if (!empty($statusList['result']['stages']) && is_array($statusList['result']['stages'])) {
            $stages = $statusList['result']['stages'];
        } elseif (!empty($statusList['result']) && is_array($statusList['result'])) {
            $stages = $statusList['result'];
        }
    }

    $normalizedStages = [];
    foreach ($stages as $st) {
        $sid = $st['STATUS_ID'] ?? $st['ID'] ?? null;
        if (!$sid) { continue; }
        $normalizedStages[] = [
            'STATUS_ID' => $sid,
            'SORT' => (int)($st['SORT'] ?? 0),
            'NAME' => $st['NAME'] ?? '',
        ];
    }
    usort($normalizedStages, function ($a, $b) {
        return ($a['SORT'] ?? 0) <=> ($b['SORT'] ?? 0);
    });

    if (count($normalizedStages) < 2) {
        echo json_encode(['result' => false, 'error' => 'NO_SECOND_STAGE']);
        exit;
    }

    // Целевая стадия (вторая по порядку)
    $secondStageId = $normalizedStages[1]['STATUS_ID'];

    if ($secondStageId === $stageId) {
        echo json_encode(['result' => true]);
        exit;
    }

    // Смена стадии
    $upd = bx_call('crm.item.update', [
        'entityTypeId' => $entityTypeId,
        'id' => $itemId,
        'fields' => [
            'stageId' => $secondStageId,
        ],
    ], $authToken, $domain);

    // Генерация документов
    try {
        $human = rr_build_human_from_fields($authToken, $domain, $fields);
        if (empty($human['fio'])) {
            // ФИО отсутствует, пропуск
        } else {
            // Лог в таймлайн
            try {
                $prepAuthorId = (int)($human['responsible_request']['id'] ?? 0);
                $prepFields = [
                    'ENTITY_ID'   => $itemId,
                    'ENTITY_TYPE' => 'dynamic_' . $entityTypeId,
                    'COMMENT'     => 'Идёт подготовка повторных документов.',
                ];
                if ($prepAuthorId > 0) {
                    $prepFields['AUTHOR_ID'] = $prepAuthorId;
                }
                $prepRes = bx_call('crm.timeline.comment.add', ['fields' => $prepFields], $authToken, $domain);
            } catch (\Throwable $e) {
            }

            // Генерация файлов
            $input = [
                'human' => $human,
                'stage' => ['templateMode' => 'repeat'],
            ];
            $generatePath = __DIR__ . '/generate.php';
            if (file_exists($generatePath)) {
                ob_start();
                include $generatePath;
                $response = ob_get_clean();
                $gen = json_decode($response, true);
                if (!empty($gen['success']) && !empty($gen['files']) && is_array($gen['files'])) {
                    $files = $gen['files'];
                    $uploadedFiles = [];
                    $timelineFiles = [];
                    $fio = $human['fio'] ?: 'Без ФИО';
                    $batchDateName = date('d-m-Y_H-i-s') . '_' . sprintf('%03d', rand(0, 999));
                    
                    foreach ($files as $url) {
                        $filename = basename((string)$url);
                        $dirName = basename(dirname((string)$url));
                        $path = __DIR__ . '/generated/' . $dirName . '/' . $filename;
                        if (!file_exists($path)) {
                            continue;
                        }
                        $upload = bx_upload_file($authToken, $domain, $path, $fio, 'repeat', $batchDateName);
                        if ($upload) {
                            $uploadedFiles[] = $upload;
                            $timelineFiles[] = ['path' => $path, 'name' => $filename];
                        }
                    }

                    // Ссылки в таймлайн
                    if (!empty($uploadedFiles)) {
                        $authorId = (int)($human['responsible_request']['id'] ?? 0);
                        $entityTypeCode = 'dynamic_' . $entityTypeId;
                        foreach ($uploadedFiles as $upFile) {
                            $tName = $upFile['NAME'] ?? 'Документ';
                            $tLink = $upFile['DETAIL_URL'] ?? ($upFile['DOWNLOAD_URL'] ?? '');
                            
                            $commentText = "Файл: {$tName}";
                            if ($tLink) {
                                $commentText = "Файл: [URL={$tLink}]{$tName}[/URL]";
                            }
                            
                            $fieldsTl = [
                                'ENTITY_ID'   => $itemId,
                                'ENTITY_TYPE' => $entityTypeCode,
                                'COMMENT'     => $commentText,
                            ];
                            if ($authorId > 0) {
                                $fieldsTl['AUTHOR_ID'] = $authorId;
                            }
                            $resTl = bx_call('crm.timeline.comment.add', ['fields' => $fieldsTl], $authToken, $domain);
                        }

                        // Комментарий-инструкция
                        try {
                            $instructionFields = [
                                'ENTITY_ID'   => $itemId,
                                'ENTITY_TYPE' => $entityTypeCode,
                                'COMMENT'     => 'Вам необходимо скачать шаблоны документов в разделе "Загрузить документы", распечатать их и подгрузить в соответствующий раздел "Загрузки документов".',
                            ];
                            if ($authorId > 0) {
                                $instructionFields['AUTHOR_ID'] = $authorId;
                            }
                            $instrRes = bx_call('crm.timeline.comment.add', ['fields' => $instructionFields], $authToken, $domain);
                        } catch (\Throwable $e) {
                        }
                    }

                    // Задача ответственному и уведомления
                    try {
                        $responsibleId = (int)($human['responsible_request']['id'] ?? 0);
                        if ($responsibleId > 0) {
                            $humanName = $fio;
                            $itemUrl = "https://{$domain}/crm/type/{$entityTypeId}/details/{$itemId}/";

                            $folderLinks = bx_get_ot_folder_links($authToken, $domain, $fio);
                            $linkToUser = $folderLinks['user'] ?? '';

                            $notifyMsg = "Повторные документы для сотрудника «[URL={$itemUrl}]{$humanName}[/URL]» сформированы (переход во 2-ю стадию).\n" .
                                         "Зайдите в раздел «Загрузить документы», скачайте их, распечатайте, подпишите и подгрузите в соответствующий раздел.\n";
                            
                            if ($linkToUser) {
                                $notifyMsg .= "Документы также подгружены на Битрикс Диск: [URL={$linkToUser}]Папка сотрудника[/URL]";
                            }

                            $bindUf = ["DYNAMIC_{$entityTypeId}_{$itemId}"];

                            $webdavFiles = [];
                            foreach ($uploadedFiles as $f) {
                                if (!empty($f['ID'])) {
                                    $webdavFiles[] = 'n' . $f['ID'];
                                }
                            }

                            $taskFields = [
                                'TITLE'          => "Подготовка вторичных документов по охране труда ({$humanName})",
                                'DESCRIPTION'    => $notifyMsg, 
                                'RESPONSIBLE_ID' => $responsibleId,
                                'CREATED_BY'     => $responsibleId,
                                'GROUP_ID'       => 0,
                            ];
                            if (!empty($webdavFiles)) {
                                $taskFields['UF_TASK_WEBDAV_FILES'] = $webdavFiles;
                            }
                            $taskFields['UF_CRM_TASK'] = $bindUf;

                            $taskRes = bx_call('tasks.task.add', ['fields' => $taskFields], $authToken, $domain);

                            // Привязка задачи к сущности
                            $taskId = (int)($taskRes['result']['task']['id'] ?? 0);
                            if ($taskId > 0) {
                                try {
                                    $activityFound = false;
                                    $activityId = 0;
                                    
                                    for ($attempt = 1; $attempt <= 2; $attempt++) {
                                        sleep(2);
                                        $actRes = bx_call('crm.activity.list', [
                                            'filter' => [
                                                'TYPE_ID' => 3, // Task
                                                'ASSOCIATED_ENTITY_ID' => $taskId
                                            ],
                                            'select' => ['ID']
                                        ], $authToken, $domain);
                                        
                                        if (!empty($actRes['result'][0]['ID'])) {
                                            $activityId = (int)$actRes['result'][0]['ID'];
                                            $activityFound = true;
                                            break;
                                        }
                                    }
                                    
                                    if ($activityFound && $activityId > 0) {
                                        bx_call('crm.activity.binding.add', [
                                            'activityId' => $activityId,
                                            'entityTypeId' => $entityTypeId,
                                            'entityId' => $itemId
                                        ], $authToken, $domain);
                                    } else {
                                        // Fallback: Todo вместо Activity
                                        bx_call('crm.activity.todo.add', [
                                            'ownerTypeId' => $entityTypeId,
                                            'ownerId' => $itemId,
                                            'title' => "Задача: Подготовка вторичных документов ({$humanName})",
                                            'description' => "Задача ID: {$taskId}. " . $notifyMsg,
                                            'deadline' => date('c', strtotime('+3 days')),
                                        ], $authToken, $domain);
                                    }
                                } catch (\Throwable $e) {
                                }
                            }

                            // Уведомление (чат)
                            $notifyRes = bx_call('im.notify.system.add', [
                                'USER_ID' => $responsibleId,
                                'MESSAGE' => $notifyMsg,
                            ], $authToken, $domain);
                        } else {
                        }
                    } catch (\Throwable $e) {
                    }
                } else {
                }
            } else {
            }

            // Фиксация даты генерации в полях
            try {
                $spaTypeId = null;
                foreach (array_keys($fields) as $fname) {
                    if (preg_match('/^ufCrm(\d+)_/i', (string)$fname, $m)) {
                        $spaTypeId = (int)$m[1];
                        break;
                    }
                }
                if ($spaTypeId) {
                    $dateSuffixes = [
                        '1740660798490',
                        '1741700228076',
                        '1741356441111',
                        '1740956459527',
                    ];
                    $ufCfg = bx_call('userfieldconfig.list', [
                        'moduleId' => 'crm',
                        'entityId' => 'CRM_' . $spaTypeId,
                    ], $authToken, $domain);
                    $updateFields = [];
                    if (empty($ufCfg['error']) && !empty($ufCfg['result']['fields'])) {
                        foreach ($ufCfg['result']['fields'] as $row) {
                            $fname = $row['fieldName'] ?? $row['FIELD_NAME'] ?? '';
                            if (!$fname) { continue; }
                            if (!preg_match('/^UF_CRM_(\d+)_([0-9]+)$/', $fname, $m)) {
                                continue;
                            }
                            $suffix = $m[2];
                            if (!in_array($suffix, $dateSuffixes, true)) {
                                continue;
                            }
                            $detectedTypeId = (int)$m[1];
                            $crmFieldName = 'ufCrm' . $detectedTypeId . '_' . $suffix;
                            $updateFields[$crmFieldName] = date('Y-m-d');
                        }
                    }
                    if (!empty($updateFields)) {
                        bx_call('crm.item.update', [
                            'entityTypeId' => $entityTypeId,
                            'id' => $itemId,
                            'fields' => $updateFields,
                        ], $authToken, $domain);
                    }
                }
            } catch (\Throwable $e) {
            }
        }
    } catch (\Throwable $e) {
    }

    echo json_encode(['result' => true]);
} catch (Throwable $e) {
    echo json_encode(['result' => false, 'error' => $e->getMessage()]);
}
