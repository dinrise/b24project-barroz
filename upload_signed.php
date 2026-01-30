<?php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

require_once __DIR__ . '/utils/bitrix.php';

// Обеспечение совместимости для функции логирования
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

function us_normalize_key($value) {
    $s = (string)$value;
    if ($s === '') return '';
    if (function_exists('mb_strtolower')) {
        $s = mb_strtolower($s, 'UTF-8');
    } else {
        $s = strtolower($s);
    }
    $s = str_replace('ё', 'е', $s);
    $s = preg_replace('~[^0-9a-zа-я_]+~u', ' ', $s);
    $s = preg_replace('~\s+~u', ' ', $s);
    return trim($s);
}

set_exception_handler(function ($e) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => ['message' => 'Server exception', 'details' => $e->getMessage()]], JSON_UNESCAPED_UNICODE);
    exit;
});

header('Content-Type: application/json; charset=utf-8');

$domain = $_POST['domain'] ?? '';
$auth   = $_POST['auth_id'] ?? '';
$fio    = trim($_POST['fio'] ?? '');
$mode   = $_POST['mode'] ?? null;
$entityTypeId = (int)($_POST['entityTypeId'] ?? 0);
$itemId = (int)($_POST['itemId'] ?? 0);
$templateBase = isset($_POST['templateBase']) && is_array($_POST['templateBase']) ? $_POST['templateBase'] : [];

if (!$domain || !$auth) {
    echo json_encode(['error' => ['message' => 'auth/domain missing']], JSON_UNESCAPED_UNICODE);
    exit;
}

log_to_file("upload_signed START", ['fio' => $fio, 'mode' => $mode]);


if ($fio === '') {
    // Попытка получения названия из заголовка элемента
    try {
        if ($entityTypeId && $itemId) {
            $it = bx_call('crm.item.get', ['entityTypeId' => $entityTypeId, 'id' => $itemId], $auth, $domain);
            $name = $it['result']['item']['title'] ?? '';
            $fio = $name ?: 'Сотрудник';
        } else {
            $fio = 'Сотрудник';
        }
    } catch (Throwable $e) {
        $fio = 'Сотрудник';
    }
}

$uploaded = [];
$filesForFields = []; 
$batchDateName = date('d-m-Y_H-i-s'); // Имя папки для группировки

foreach ($_FILES as $name => $file) {
    if (!is_array($file) || !isset($file['tmp_name'])) continue;
    if ((int)($file['error'] ?? 0) !== 0) {
        continue;
    }
    $tmp = $file['tmp_name'];
    $orig = $file['name'] ?? 'document';

    // Переименование файла на основе шаблона
    $overrideName = $orig;
    $baseForField = null;
    if (isset($templateBase[$name]) && is_string($templateBase[$name]) && $templateBase[$name] !== '') {
        $baseForField = $templateBase[$name];
        $ext = pathinfo($orig, PATHINFO_EXTENSION);
        $overrideName = $baseForField . ($ext !== '' ? ('.' . $ext) : '');
    }
    if (!is_uploaded_file($tmp)) {
        continue;
    }
    // Загрузка файла
    $res = bx_upload_file_signed($auth, $domain, $tmp, $fio, $overrideName, $mode, $batchDateName);
    if (!empty($res['ID'])) {
        $uploaded[] = [
            'name' => $res['NAME'] ?? $orig,
            'id'   => $res['ID'],
            'download' => $res['DOWNLOAD_URL'] ?? null
        ];
        // Сохранение информации для привязки к полям
        if ($baseForField) {
            $filesForFields[] = [
                'base' => $baseForField,
                'tmp' => $tmp,
                'filename' => $overrideName,
            ];
        }
    }
}

// Привязка загруженных файлов к UF-полям элемента
if ($entityTypeId > 0 && $itemId > 0 && !empty($filesForFields)) {
    try {
        $fieldsRes = bx_call('crm.item.fields', ['entityTypeId' => $entityTypeId], $auth, $domain);
        $dict = [];
        if (isset($fieldsRes['result']['fields']) && is_array($fieldsRes['result']['fields'])) {
            $dict = $fieldsRes['result']['fields'];
        } elseif (isset($fieldsRes['fields']) && is_array($fieldsRes['fields'])) {
            $dict = $fieldsRes['fields'];
        }
        $mapByKey = []; // ключ -> имя поля (ufCrm...)
        foreach ($dict as $fname => $meta) {
            $type = strtolower((string)($meta['type'] ?? $meta['dataType'] ?? $meta['fieldType'] ?? ''));
            if ($type !== 'file') continue;
            $titles = [];
            if (!empty($meta['title']) && is_string($meta['title'])) {
                $titles[] = $meta['title'];
            }
            if (!empty($meta['formLabel']) && is_array($meta['formLabel'])) {
                foreach ($meta['formLabel'] as $t) {
                    $t = trim((string)$t);
                    if ($t !== '') $titles[] = $t;
                }
            }
            if (!empty($meta['listLabel']) && is_array($meta['listLabel'])) {
                foreach ($meta['listLabel'] as $t) {
                    $t = trim((string)$t);
                    if ($t !== '') $titles[] = $t;
                }
            }
            $titles[] = $fname;
            foreach ($titles as $t) {
                $k = us_normalize_key($t);
                if ($k === '') continue;
                if (!isset($mapByKey[$k])) {
                    $mapByKey[$k] = $fname;
                }
            }
        }

        $updateFields = [];
        foreach ($filesForFields as $info) {
            $base = $info['base'] ?? '';
            $tmpPath = $info['tmp'] ?? '';
            $fileName = $info['filename'] ?? 'document';
            $key = us_normalize_key($base);
            if ($key === '' || empty($mapByKey[$key])) {
                continue;
            }
            $fieldName = $mapByKey[$key];
            if (!is_readable($tmpPath)) {
                continue;
            }
            $content = @file_get_contents($tmpPath);
            if ($content === false) {
                continue;
            }
            $encoded = base64_encode($content);
            // Для UF типа file значение: [ "filename.ext", "base64_content" ]
            $updateFields[$fieldName] = [$fileName, $encoded];
        }

        if (!empty($updateFields)) {
            $upd = bx_call('crm.item.update', [
                'entityTypeId' => $entityTypeId,
                'id' => $itemId,
                'fields' => $updateFields,
            ], $auth, $domain);
            if (!empty($upd['error'])) {
            } else {
                try {
                    $get = bx_call('crm.item.get', [
                        'entityTypeId' => $entityTypeId,
                        'id' => $itemId,
                    ], $auth, $domain);
                    $item = $get['result']['item'] ?? ($get['item'] ?? null);
                    if (is_array($item)) {
                        $logSlice = [];
                        foreach (array_keys($updateFields) as $fname) {
                            if (array_key_exists($fname, $item)) {
                                $logSlice[$fname] = $item[$fname];
                            }
                        }
                    } else {
                    }
                } catch (Throwable $e2) {
                }
            }
        }
    } catch (Throwable $e) {
    }
}
echo json_encode(['status' => 'ok', 'uploaded' => $uploaded], JSON_UNESCAPED_UNICODE);
