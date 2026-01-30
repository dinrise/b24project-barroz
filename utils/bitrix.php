<?php
function log_to_file($message, $data = [], $level = 'INFO') {
    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        if (!mkdir($logDir, 0755, true) && !is_dir($logDir)) {
            return; 
        }
    }

    // Очистка старых логов (старше 3 дней, выполняется с вероятностью 5%)
    if (rand(1, 20) === 1) {
        $files = glob($logDir . '/*.log');
        $now = time();
        foreach ($files as $file) {
            if (is_file($file)) {
                if ($now - filemtime($file) >= 3 * 86400) { 
                    @unlink($file);
                }
            }
        }
    }

    // Формирование и запись сообщения
    $date = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $msgText = is_string($message) ? $message : json_encode($message, JSON_UNESCAPED_UNICODE);
    $dataText = !empty($data) ? ' | DATA: ' . json_encode($data, JSON_UNESCAPED_UNICODE) : '';
    
    $line = "[{$date}] [{$level}] [{$ip}] {$msgText}{$dataText}\n";
    $logFile = $logDir . '/' . date('Y-m-d') . '.log';
    @file_put_contents($logFile, $line, FILE_APPEND);
}

function bx_call($method, $params, $auth, $domain, $logErrors = true)
{
    $url = "https://{$domain}/rest/{$method}.json?auth={$auth}";

    // Проверка наличия CURLFile
    $hasFile = false;
    $check = function ($arr) use (&$check, &$hasFile) {
        foreach ($arr as $v) {
            if ($v instanceof CURLFile) {
                $hasFile = true;
                return;
            } elseif (is_array($v)) {
                $check($v);
            }
        }
    };
    $check($params);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);

    if ($hasFile) {
        // Отправка файлов через multipart/form-data
        curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
    } else {
        // Отправка JSON
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params, JSON_UNESCAPED_UNICODE));
    }

    $result = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        if (function_exists('log_to_file')) {
            log_to_file("bx_call CURL ERROR: {$method}", ['error' => $err], 'ERROR');
        }
        return false;
    }

    $decoded = json_decode($result, true);
    // Логирование ошибок API
    if ($logErrors && is_array($decoded) && (isset($decoded['error']) || isset($decoded['error_description']))) {
         if (function_exists('log_to_file')) {
             log_to_file("bx_call API ERROR: {$method}", ['response' => $decoded, 'params_keys' => array_keys($params)], 'ERROR');
         }
    }
    
    return $decoded;
}

function bx_upload_file($auth, $domain, $path, $fio, $mode = null, $overrideDateName = null)
{
    if (!file_exists($path)) {
        if (function_exists('log_to_file')) log_to_file("bx_upload_file: File not found", ['path' => $path], 'ERROR');
        return false;
    }

    // Поиск общего диска компании
    $storages = bx_call('disk.storage.getlist', [], $auth, $domain);

    $commonStorage = null;
    if (!empty($storages['result'])) {
        foreach ($storages['result'] as $st) {
            if ($st['ENTITY_TYPE'] === 'common') {
                $commonStorage = $st;
                break;
            }
        }
    }

    if (!$commonStorage) {
        if (function_exists('log_to_file')) log_to_file("bx_upload_file: Common storage not found", [], 'ERROR');
        return false;
    }

    $rootId = $commonStorage['ROOT_OBJECT_ID'];

    // Определение целевой папки "на подпись"
    $folderIdSign = bx_resolve_ot_folder($auth, $domain, $rootId, $fio, 'на подпись', $mode, $overrideDateName);
    if (!$folderIdSign) {
        if (function_exists('log_to_file')) log_to_file("bx_upload_file: Could not resolve target folder", ['fio' => $fio], 'ERROR');
        return false;
    }

    // Получение uploadUrl
    $init = bx_call('disk.folder.uploadfile', ['id' => $folderIdSign], $auth, $domain);

    $uploadUrl = $init['result']['uploadUrl'] ?? null;
    $field = $init['result']['field'] ?? 'file';

    if (!$uploadUrl) {
        if (function_exists('log_to_file')) log_to_file("bx_upload_file: No uploadUrl received", [], 'ERROR');
        return false;
    }

    // Отправка файла
    $delimiter = '-------------' . uniqid('', true);
    $name = basename($path);
    $mime = mime_content_type($path);
    $content = file_get_contents($path);

    $body = "--{$delimiter}\r\n";
    $body .= "Content-Disposition: form-data; name=\"{$field}\"; filename=\"{$name}\"\r\n";
    $body .= "Content-Type: {$mime}\r\n\r\n";
    $body .= $content . "\r\n";
    $body .= "--{$delimiter}--\r\n";

    $ch = curl_init($uploadUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => [
            "Content-Type: multipart/form-data; boundary={$delimiter}",
            "Content-Length: " . strlen($body),
        ],
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        if (function_exists('log_to_file')) log_to_file("bx_upload_file: Upload CURL error", ['error' => $err], 'ERROR');
        return false;
    }

    $decoded = json_decode($res, true);
    if (!empty($decoded['result'])) {
        return $decoded['result'];
    }

    if (function_exists('log_to_file')) log_to_file("bx_upload_file: Upload failed result", ['response' => $res], 'ERROR');
    return false;
}

/**
 * Определение ID целевой папки
 * Охрана труда / {ФИО} / [{режим}] / {дата} / {subfolderName}
 */
function bx_resolve_ot_folder($auth, $domain, $rootId, $fio, $subfolderName, $mode = null, $overrideDateName = null)
{
    $fio = trim((string)$fio);
    if ($fio === '') {
        return null;
    }

    // Папка "Охрана труда"
    $folderIdOT = null;
    $children = bx_call('disk.folder.getchildren', ['id' => $rootId], $auth, $domain);
    if (!empty($children['result'])) {
        foreach ($children['result'] as $child) {
            if (($child['NAME'] ?? '') === 'Охрана труда') {
                $folderIdOT = $child['ID'] ?? null;
                break;
            }
        }
    }
    if (!$folderIdOT) {
        $createOT = bx_call('disk.folder.addsubfolder', [
            'id' => (int)$rootId,
            'data' => ['NAME' => 'Охрана труда']
        ], $auth, $domain);
        $folderIdOT = $createOT['result']['ID'] ?? null;
    }
    if (!$folderIdOT) {
        return null;
    }

    // Папка ФИО
    $folderIdFIO = null;
    $fioChildren = bx_call('disk.folder.getchildren', ['id' => $folderIdOT], $auth, $domain);
    if (!empty($fioChildren['result'])) {
        foreach ($fioChildren['result'] as $child) {
            if (($child['NAME'] ?? '') === $fio) {
                $folderIdFIO = $child['ID'] ?? null;
                break;
            }
        }
    }
    if (!$folderIdFIO) {
        $createFIO = bx_call('disk.folder.addsubfolder', [
            'id' => (int)$folderIdOT,
            'data' => ['NAME' => $fio]
        ], $auth, $domain);
        $folderIdFIO = $createFIO['result']['ID'] ?? null;
    }
    if (!$folderIdFIO) {
        return null;
    }

    // Ветка по режиму: "первый день" или "повторные"
    $branchParentId = $folderIdFIO;
    if ($mode === 'primary' || $mode === 'repeat') {
        $branchName = ($mode === 'primary') ? 'первый день' : 'повторные';
        $branchId = null;
        $branchChildren = bx_call('disk.folder.getchildren', ['id' => $folderIdFIO], $auth, $domain);
        if (!empty($branchChildren['result'])) {
            foreach ($branchChildren['result'] as $child) {
                if (($child['NAME'] ?? '') === $branchName) {
                    $branchId = $child['ID'] ?? null;
                    break;
                }
            }
        }
        if (!$branchId) {
            $createBranch = bx_call('disk.folder.addsubfolder', [
                'id' => (int)$folderIdFIO,
                'data' => ['NAME' => $branchName]
            ], $auth, $domain);
            $branchId = $createBranch['result']['ID'] ?? null;
        }
        if (!$branchId) {
            return null;
        }
        $branchParentId = $branchId;
    }

    // Папка даты
    $dateName = $overrideDateName ?: date('d-m-Y_H-i-s');
    $folderIdDate = null;
    $dateChildren = bx_call('disk.folder.getchildren', ['id' => $branchParentId], $auth, $domain);
    if (!empty($dateChildren['result'])) {
        foreach ($dateChildren['result'] as $child) {
            if (($child['NAME'] ?? '') === $dateName) {
                $folderIdDate = $child['ID'] ?? null;
                break;
            }
        }
    }
    if (!$folderIdDate) {
        $createDate = bx_call('disk.folder.addsubfolder', [
            'id' => (int)$branchParentId,
            'data' => ['NAME' => $dateName]
        ], $auth, $domain);
        $folderIdDate = $createDate['result']['ID'] ?? null;
    }
    if (!$folderIdDate) {
        return null;
    }

    // Папка подтипа
    $folderIdSub = null;
    $signChildren = bx_call('disk.folder.getchildren', ['id' => $folderIdDate], $auth, $domain);
    if (!empty($signChildren['result'])) {
        foreach ($signChildren['result'] as $child) {
            if (($child['NAME'] ?? '') === $subfolderName) {
                $folderIdSub = $child['ID'] ?? null;
                break;
            }
        }
    }
    if (!$folderIdSub) {
        $createSub = bx_call('disk.folder.addsubfolder', [
            'id' => (int)$folderIdDate,
            'data' => ['NAME' => $subfolderName]
        ], $auth, $domain);
        $folderIdSub = $createSub['result']['ID'] ?? null;
    }
    if (!$folderIdSub) {
        return null;
    }

    return $folderIdSub;
}

/**
 * Загрузка файла в Общий диск в именованную подпапку
 */
function bx_upload_file_to_named_subfolder($auth, $domain, $path, $fio, $subfolderName, $overrideName = null, $mode = null, $overrideDateName = null)
{
    if (!file_exists($path)) {
        return false;
    }
    // 1) Общий диск
    $storages = bx_call('disk.storage.getlist', [], $auth, $domain);
    $common = null;
    if (!empty($storages['result'])) {
        foreach ($storages['result'] as $st) {
            if ($st['ENTITY_TYPE'] === 'common') { $common = $st; break; }
        }
    }
    if (!$common) {
        return false;
    }
    $rootId = $common['ROOT_OBJECT_ID'];
    
    // Построение структуры папок и получение целевой
    $targetId = bx_resolve_ot_folder($auth, $domain, $rootId, $fio, $subfolderName, $mode, $overrideDateName);
    if (!$targetId) {
        return false;
    }

    // Получение URL для загрузки
    $init = bx_call('disk.folder.uploadfile', ['id' => $targetId], $auth, $domain);
    $uploadUrl = $init['result']['uploadUrl'] ?? null;
    $field = $init['result']['field'] ?? 'file';
    if (!$uploadUrl) { return false; }

    // Отправка файла через multipart/form-data
    $delimiter = '-------------' . uniqid('', true);
    $name = $overrideName ?: basename($path);
    $mime = mime_content_type($path);
    $content = file_get_contents($path);

    $body = "--{$delimiter}\r\n";
    $body .= "Content-Disposition: form-data; name=\"{$field}\"; filename=\"{$name}\"\r\n";
    $body .= "Content-Type: {$mime}\r\n\r\n";
    $body .= $content . "\r\n";
    $body .= "--{$delimiter}--\r\n";

    $ch = curl_init($uploadUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => [
            "Content-Type: multipart/form-data; boundary={$delimiter}",
            "Content-Length: " . strlen($body),
        ],
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) { 
        if (function_exists('log_to_file')) log_to_file("bx_upload_file_to_named_subfolder CURL error", ['error' => $err], 'ERROR');
        return false; 
    }

    $decoded = json_decode($res, true);

    // Обработка дубликата файла (DISK_FOLDER_22002): повтор с новым именем
    if (isset($decoded['error']) && strpos($decoded['error'], 'DISK_FOLDER_22002') !== false) {
        if (function_exists('log_to_file')) log_to_file("bx_upload_file_to_named_subfolder duplicate detected. Retrying with suffix.", ['file' => $name], 'WARNING');
        
        // Генерация уникального имени с временным суффиксом
        $nameParts = pathinfo($name);
        $newName = $nameParts['filename'] . '_' . time() . '_' . rand(100,999) . '.' . $nameParts['extension'];
        
        $delimiter = '-------------' . uniqid('', true);
        $body = "--{$delimiter}\r\n";
        $body .= "Content-Disposition: form-data; name=\"{$field}\"; filename=\"{$newName}\"\r\n";
        $body .= "Content-Type: {$mime}\r\n\r\n";
        $body .= $content . "\r\n";
        $body .= "--{$delimiter}--\r\n";

        $ch = curl_init($uploadUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                "Content-Type: multipart/form-data; boundary={$delimiter}",
                "Content-Length: " . strlen($body),
            ],
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        $decoded = json_decode($res, true);
    }

    if (!empty($decoded['result'])) { return $decoded['result']; }
    
    if (function_exists('log_to_file')) log_to_file("bx_upload_file_to_named_subfolder failed", ['response' => $res, 'file' => $name], 'ERROR');
    return false;
}

function bx_upload_file_signed($auth, $domain, $path, $fio, $overrideName = null, $mode = null, $overrideDateName = null)
{
    return bx_upload_file_to_named_subfolder($auth, $domain, $path, $fio, 'подписано', $overrideName, $mode, $overrideDateName);
}

/**
 * Получение ссылок на папки "Охрана труда" и "ФИО"
 * Возвращает ['root' => link, 'user' => link]
 */
function bx_get_ot_folder_links($auth, $domain, $fio)
{
    $result = ['root' => '', 'user' => ''];
    $fio = trim((string)$fio);
    
    // Поиск общего диска компании
    $storages = bx_call('disk.storage.getlist', [], $auth, $domain);
    $common = null;
    if (!empty($storages['result'])) {
        foreach ($storages['result'] as $st) {
            if (($st['ENTITY_TYPE'] ?? '') === 'common') { $common = $st; break; }
        }
    }
    if (!$common) return $result;
    $rootId = $common['ROOT_OBJECT_ID'] ?? null;
    if (!$rootId) return $result;

    // Поиск папки "Охрана труда"
    $folderIdOT = null;
    $children = bx_call('disk.folder.getchildren', ['id' => $rootId], $auth, $domain);
    if (!empty($children['result'])) {
        foreach ($children['result'] as $child) {
            if (($child['NAME'] ?? '') === 'Охрана труда') {
                $folderIdOT = $child['ID'] ?? null;
                $result['root'] = $child['DETAIL_URL'] ?? '';
                break;
            }
        }
    }
    if (!$folderIdOT) return $result;

    // Поиск папки по ФИО
    if ($fio !== '') {
        $fioChildren = bx_call('disk.folder.getchildren', ['id' => $folderIdOT], $auth, $domain);
        if (!empty($fioChildren['result'])) {
            foreach ($fioChildren['result'] as $child) {
                if (($child['NAME'] ?? '') === $fio) {
                    $result['user'] = $child['DETAIL_URL'] ?? '';
                    break;
                }
            }
        }
    }
    
    return $result;
}

/**
 * Возвращает список файлов из структуры
 * Общий диск / "Охрана труда" / {ФИО} / {последняя дата} / {subfolderName}
 */
function bx_list_ot_files($auth, $domain, $fio, $subfolderName, $mode = null)
{
    $result = [];
    $fio = trim((string)$fio);
    if ($fio === '') {
        return $result;
    }

    // 1) Общий диск
    $storages = bx_call('disk.storage.getlist', [], $auth, $domain);
    $common = null;
    if (!empty($storages['result'])) {
        foreach ($storages['result'] as $st) {
            if (($st['ENTITY_TYPE'] ?? '') === 'common') {
                $common = $st;
                break;
            }
        }
    }
    if (!$common) {
        return $result;
    }
    $rootId = $common['ROOT_OBJECT_ID'] ?? null;
    if (!$rootId) {
        return $result;
    }

    // Поиск ветки: Охрана труда / ФИО / [режим]
    $folderIdOT = null;
    $children = bx_call('disk.folder.getchildren', ['id' => $rootId], $auth, $domain);
        if (!empty($children['result'])) {
        foreach ($children['result'] as $ch) {
            if (($ch['NAME'] ?? '') === 'Охрана труда') {
                $folderIdOT = $ch['ID'] ?? null;
                break;
            }
        }
    }
    if (!$folderIdOT) {
        return $result;
    }

    $folderIdFIO = null;
    $fioChildren = bx_call('disk.folder.getchildren', ['id' => $folderIdOT], $auth, $domain);
    if (!empty($fioChildren['result'])) {
        foreach ($fioChildren['result'] as $ch) {
            if (($ch['NAME'] ?? '') === $fio) {
                $folderIdFIO = $ch['ID'] ?? null;
                break;
            }
            }
        }
    if (!$folderIdFIO) {
        return $result;
    }

    $parentForDates = $folderIdFIO;
    if ($mode === 'primary' || $mode === 'repeat') {
        $branchName = ($mode === 'primary') ? 'первый день' : 'повторные';
        $branchId = null;
        $branchChildren = bx_call('disk.folder.getchildren', ['id' => $folderIdFIO], $auth, $domain);
        if (!empty($branchChildren['result'])) {
            foreach ($branchChildren['result'] as $ch) {
                if (($ch['NAME'] ?? '') === $branchName) {
                    $branchId = $ch['ID'] ?? null;
                    break;
                }
            }
        }
        // Fallback: использование папки ФИО при отсутствии ветки режима
        if ($branchId) {
            $parentForDates = $branchId;
        }
    }

    // Поиск самой свежей папки с датой
    $dateChildren = bx_call('disk.folder.getchildren', ['id' => $parentForDates], $auth, $domain);
    $dateFolders = [];
    if (!empty($dateChildren['result'])) {
        foreach ($dateChildren['result'] as $ch) {
            $name = (string)($ch['NAME'] ?? '');
            $id   = $ch['ID'] ?? null;
            if ($name === '' || !$id) {
                continue;
            }
            // Формирование ключа сортировки из формата d-m-Y_H-i-s
            $sortKey = 0;
            if (preg_match('/^(\d{2})-(\d{2})-(\d{4})_(\d{2})-(\d{2})-(\d{2})/', $name, $m)) {
                // Преобразование в YmdHis для сортировки
                $sortKey = (float)($m[3] . $m[2] . $m[1] . $m[4] . $m[5] . $m[6]);
            } else {
                // Fallback: извлечение только цифр
                $digits = preg_replace('~\D+~', '', $name);
                if ($digits !== '') {
                    $sortKey = (float)$digits;
                }
            }
            if ($sortKey <= 0) {
                continue;
            }
            $dateFolders[] = [
                'id' => $id,
                'name' => $name,
                'key' => $sortKey,
            ];
        }
    }
    if (empty($dateFolders)) {
        return $result;
    }
    usort($dateFolders, function ($a, $b) {
        return ($b['key'] <=> $a['key']);
    });
    
    // Поиск целевой подпапки в датах от новых к старым
    $targetId = null;
    foreach ($dateFolders as $df) {
        $subChildren = bx_call('disk.folder.getchildren', ['id' => $df['id']], $auth, $domain);
        if (!empty($subChildren['result'])) {
            foreach ($subChildren['result'] as $ch) {
                if (($ch['NAME'] ?? '') === $subfolderName) {
                    $targetId = $ch['ID'] ?? null;
                    break 2; 
                }
            }
        }
    }

    if (!$targetId) {
        return $result;
    }

    // Получение списка файлов из целевой папки
    $files = bx_call('disk.folder.getchildren', ['id' => $targetId], $auth, $domain);
    if (empty($files['result'])) {
        return $result;
    }
    foreach ($files['result'] as $item) {
        // Пропуск подпапок
        if (($item['TYPE'] ?? '') === 'folder') {
            continue;
        }
        $fileId = $item['ID'] ?? null;
        $name   = $item['NAME'] ?? '';
        if (!$fileId || $name === '') {
            continue;
        }
        $downloadUrl = $item['DOWNLOAD_URL'] ?? null;
        if (!$downloadUrl) {
            $info = bx_call('disk.file.get', ['id' => $fileId], $auth, $domain);
            if (!empty($info['result']['DOWNLOAD_URL'])) {
                $downloadUrl = $info['result']['DOWNLOAD_URL'];
            }
        }
        $result[] = [
            'id' => $fileId,
            'name' => $name,
            'download' => $downloadUrl,
        ];
    }

    return $result;
}

/**
 * Получение информации о стадии (индекс, код)
 */
function bx_get_stage_info($auth, $domain, $entityTypeId, $categoryId, $currentStageId)
{
	$result = [
		'id' => $currentStageId,
		'index' => null,
		'code' => null,
	];

	if (is_string($currentStageId) && strpos($currentStageId, ':') !== false) {
		$parts = explode(':', $currentStageId, 2);
		$result['code'] = $parts[1];
	}

		try {
		// Попытка получения стадий через crm.stage.list
		$list = bx_call('crm.stage.list', [
			'filter' => [
				'ENTITY_TYPE_ID' => (int)$entityTypeId,
				'CATEGORY_ID' => (int)$categoryId,
			],
			'select' => ['STATUS_ID', 'SORT', 'NAME'],
			'order' => ['SORT' => 'ASC'],
		], $auth, $domain, false);
		$stages = [];
        
        if (empty($list['error'])) {
            if (isset($list['result']['stages']) && is_array($list['result']['stages'])) {
                $stages = $list['result']['stages'];
            } elseif (isset($list['result']) && is_array($list['result'])) {
                $stages = $list['result'];
            }
        }
        
		// Fallback: использование crm.status.list с различными вариантами ENTITY_ID
		if (empty($stages)) {
            $tryEntities = [
                "DYNAMIC_{$entityTypeId}_STAGE_{$categoryId}",
                "DT{$entityTypeId}_{$categoryId}",
                "CRM_DYNAMIC_{$entityTypeId}_STAGE_{$categoryId}",
            ];
            foreach ($tryEntities as $eid) {
                $list2 = bx_call('crm.status.list', [
                    'order' => ['SORT' => 'ASC'],
                    'filter' => ['ENTITY_ID' => $eid],
                    'select' => ['STATUS_ID', 'SORT', 'NAME', 'ID'],
                ], $auth, $domain);
                
                if (isset($list2['result']) && is_array($list2['result']) && count($list2['result']) > 0) {
                    $stages = $list2['result'];
                    break;
                }
            }
		}
		// Определение индекса текущей стадии
		if (!empty($stages)) {
			usort($stages, function ($a, $b) {
				$sa = (int)($a['SORT'] ?? 0);
				$sb = (int)($b['SORT'] ?? 0);
				return $sa <=> $sb;
			});
			foreach ($stages as $idx => $st) {
				$stId = $st['STATUS_ID'] ?? ($st['ID'] ?? null);
				if (!empty($stId) && $stId === $currentStageId) {
					$result['index'] = $idx;
					break;
				}
			}
		}
	} catch (Throwable $e) {
		if (function_exists('log_to_file')) log_to_file('bx_get_stage_info exception', ['error' => $e->getMessage()], 'ERROR');
	}

	return $result;
}
