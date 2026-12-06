<?php
declare(strict_types=1);

require_once __DIR__ . '/../_kernel.php';
require_once __DIR__ . '/../../../app/Services/DeliveryInput.php';
require_once __DIR__ . '/../../../app/Services/GeminiSupportService.php';
require_once __DIR__ . '/../../../app/Services/AssistantOrderLookup.php';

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
        DeliveryInput::only($input, ['message']);

        $message = DeliveryInput::text($input['message'] ?? null, 'message', 1500);
        $language = 'vi';

        $q = $db->prepare('SELECT app_language FROM users WHERE user_id = ?');
        $q->execute([$customerId]);
        if ($q->fetchColumn() === 'en') {
            $language = 'en';
        }

        $answer = AssistantOrderLookup::reply($db, $customerId, $message, $language);
        if ($answer === null) $answer = (new GeminiSupportService())->reply($message, $language);
        return [200, ['answer' => $answer]];
    }
);
