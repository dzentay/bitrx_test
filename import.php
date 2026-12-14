<?
require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

$token = 'API_KEY_CHANGE_ME'; // Храните в настройках модуля или константах
$apiKey = $_SERVER['HTTP_X_API_SECRET'] ?? $_POST['api_key'] ?? '';

if ($apiKey !== $token) {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['RES' => 'err', 'MESS' => 'invalid api key']);
    die();
}

$json = file_get_contents('php://input');
$arInput = json_decode($json, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['RES' => 'error', 'MESS' => 'invalid json']);
    die();
}

if (!is_array($arInput) || empty($arInput)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['RES' => 'err', 'MESS' => 'array is empty']);
    die();
}

\Bitrix\Main\Diag\Debug::writeToFile(
    [
        'ACTION' => 'интеграция началась',
        'COUNT' => count($arInput),
        'DATE' => 'date("d.m.Y H:i:s")'],
    ['division_import'],
    'division_import.log'
);

$cntSucc = 0;
$cntErr = 0;
$errorsList = [];

foreach ($arInput as $login => $code) {

    $login = trim((string)$login);
    $code = trim((string)$code);

    if ($login === '' || $code === '') {
        $cntErr++;
        continue;
    }

    try {
        $userIterator = \Bitrix\Main\UserTable::getList([
            'select' => ['ID'],
            'filter' => ['=UF_LOGIN' => $login],
            'limit' => 1
        ]);

        if ($userData = $userIterator->fetch()) {
            $updateResult = \Bitrix\Main\UserTable::update($userData['ID'], [
                'UF_CODE' => $code
            ]);

            if ($updateResult->isSuccess()) {
                $cntSucc++;
            } else {
                $cntErr++;
                $errorsList[] = "User ID {$userData['ID']} (Login: {$login}): " . implode(', ', $updateResult->getErrorMessages());
            }
        } else {
            $cntErr++;
            $errorsList[] = "User with UF_LOGIN '{$login}' not found";
        }

    } catch (\Exception $e) {
        $cntErr++;
        $errorsList[] = "Exception for {$login}: " . $e->getMessage();

        \Bitrix\Main\Diag\Debug::writeToFile(
            ['ERROR' => $e->getMessage(), 'TRACE' => $e->getTraceAsString()],
                                             ['division_import_error'],
                                             'division_import_errors.log'
        );
    }
}

\Bitrix\Main\Diag\Debug::writeToFile(
    [
        'ACTION' => 'интеграция закончилась',
        'SUCCESS' => $cntSucc,
        'ERRORS' => $cntErr,
        'ERROR_DETAILS' => $errorsList, // Детальный вывод ошибок, в лог не выводим без необходимости
        'DATE' => 'date("d.m.Y H:i:s")']
    ],
    ['division_import'],
    'division_import.log'
);

http_response_code(200);
header('Content-Type: application/json; charset=UTF-8');

echo json_encode([
    'RESULT' => $cntErr === 0 ? 'success' : 'partial_success',
    'ALL' => count($arInput),
    'SUCCESS' => $cntSucc,
    'ERRORS' => $cntErr
]);

die();
