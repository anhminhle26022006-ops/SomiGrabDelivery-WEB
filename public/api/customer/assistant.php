<?php
declare(strict_types=1);

require_once __DIR__ . '/../_kernel.php';
require_once __DIR__ . '/../../../app/Services/CustomerAssistantService.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    if (
        ($origin !== null && !somi_origin_allowed($origin)) ||
        ($origin === null && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin')
    ) {
        somi_api_json(403, ['code' => 'ORIGIN_REQUIRED', 'error' => 'A same-origin request is required.']);
    }
}

somi_run_api(
    ['POST'],
    ['CUSTOMER'],
    'support.read_own',
    false,
    static function (PDO $db, int $customerId): array {
        $input = somi_json_body(false, 8192);
        $answer = (new CustomerAssistantService($db))->reply($customerId, $input);
        return [200, ['answer' => $answer]];
    }
);
