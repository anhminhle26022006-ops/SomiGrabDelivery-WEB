<?php
declare(strict_types=1);
require_once __DIR__ . '/DeliveryInput.php';
require_once __DIR__ . '/AssistantOrderLookup.php';
require_once __DIR__ . '/GeminiSupportService.php';

/** Shared request handler; the optional model supports isolated transport tests. */
final class CustomerAssistantService
{
    public function __construct(private PDO $db, private ?GeminiSupportService $model = null) {}

    public function reply(int $customerId, array $input): string
    {
        DeliveryInput::only($input, ['message']);
        $message = DeliveryInput::text($input['message'] ?? null, 'message', 1500);
        $q = $this->db->prepare('SELECT app_language FROM users WHERE user_id = ?');
        $q->execute([$customerId]);
        $language = $q->fetchColumn() === 'en' ? 'en' : 'vi';
        $answer = AssistantOrderLookup::reply($this->db, $customerId, $message, $language);
        return $answer ?? ($this->model ?? new GeminiSupportService())->reply($message, $language);
    }
}
