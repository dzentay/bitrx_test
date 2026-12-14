<?php

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo json_encode(['RESULT' => 'error', 'MESSAGE' => 'method not allowed']);
    die();
}

require_once($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Main\Application;
use Bitrix\Main\Diag\Debug;

$logFilePath = $_SERVER['DOCUMENT_ROOT'] . '/local/logs/import_notifications-'. date('Y-m-d') . '.log';

$token = 'API_KEY_CHANGE_ME'; // Храните в настройках модуля или константах
$apiKey = $_SERVER['HTTP_X_API_SECRET'] ?? $_POST['api_key'] ?? '';

if (empty($apiKey) || $apiKey !== $token) {
    Debug::writeToFile([
        'level'   => 'SECURITY',
        'message' => 'unauthorized access attempt',
    ], 'AuthFail', $logFilePath);

    echo json_encode(['RESULT' => 'error', 'MESSAGE' => 'unauthorized']);
    die();
}

$json = file_get_contents('php://input');
if (empty($json)) {
    echo json_encode(['RESULT' => 'error', 'MESSAGE' => 'empty request body']);
    die();
}

$arInput = json_decode($json, true);
if (!is_array($arInput)) {
    Debug::writeToFile([
        'level'   => 'ERROR',
        'message' => 'invalid json format received',
    ], 'ParseError', $logFilePath);

    http_response_code(400);
    echo json_encode(['RESULT' => 'error', 'MESSAGE' => 'Invalid json format']);
    die();
}

Debug::writeToFile([
    'level'   => 'INFO',
    'message' => 'интеграция началась',
    'items_count' => count($arInput),
], 'Start', $logFilePath);

$cntAll = 0;
$errorsCount = 0;

if (!class_exists('\WebIT\Helpers\DivisionUpdaterHelper')) {
    Debug::writeToFile([
        'level'   => 'CRITICAL',
        'message' => 'Helper class \WebIT\Helpers\DivisionUpdaterHelper not found',
    ], 'DependencyError', $logFilePath);

    http_response_code(500);
    echo json_encode(['RESULT' => 'error', 'MESSAGE' => 'внутренняя ошибка сервера:отсутствует зависимость']);
    die();
}

$DivisionUpdaterHelper = new \WebIT\Helpers\DivisionUpdaterHelper();

$connection = Application::getConnection();
$connection->startTransaction();

try {
    foreach ($arInput as $login => $code) {

        $login = trim((string)$login);
        $code = trim((string)$code);

        if ($login === '' || $code === '') {
            $errorsCount++;
            continue;
        }

        if (mb_strlen($login) > 255 || mb_strlen($code) > 255) {
            $errorsCount++;
            Debug::writeToFile([
                'level'   => 'WARNING',
                'message' => 'data too long, skipped',
                'login_preview' => mb_substr($login, 0, 20) . '...',
            ], 'Validation', $logFilePath);
            continue;
        }

        $fields = [
            'UF_LOGIN' => $login,
            'UF_CODE'  => $code,
        ];

        $DivisionUpdaterHelper->addCodesBy1C($fields);
        $cntAll++;
    }

    $connection->commitTransaction();
    $resultStatus = ($errorsCount === 0) ? 'success' : 'partial_success';

} catch (\Throwable $e) {
    $connection->rollbackTransaction();

    echo json_encode(['RESULT' => 'error', 'MESSAGE' => 'Внутренняя ошибка сервера']);
    die();
}

Debug::writeToFile([
    'level'        => 'INFO',
    'message'      => 'интеграция закончилась',
    'processed'    => $cntAll,
    'errors_count' => $errorsCount
], 'Finish', $logFilePath);

http_response_code(200);
echo json_encode([
    'ALL'          => $cntAll,
    'RESULT'       => $resultStatus,
    'ERRORS_COUNT' => $errorsCount
]);
die();
