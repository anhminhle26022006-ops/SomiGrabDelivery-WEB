<?php
declare(strict_types=1);

require_once __DIR__ . '/DeliveryApiError.php';

final class GeminiSupportService
{
    private ?Closure $transport;

    /** Optional transport is for dependency injection; HTTP callers cannot set it. */
    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport === null ? null : Closure::fromCallable($transport);
    }

    private const FAQ = [
        'Tạo đơn' => 'Chọn điểm lấy, điểm giao, loại kiện và thời gian; lấy báo giá rồi xác nhận tạo đơn.',
        'Báo giá' => 'Báo giá được tính theo tuyến, chính sách giá, thời điểm và thời tiết tại điểm lấy.',
        'Thanh toán' => 'Trạng thái thanh toán chỉ được xác nhận khi SOMI nhận kết quả hợp lệ từ nhà cung cấp thanh toán.',
        'Theo dõi đơn' => 'Mở mục Đơn hàng, chọn đơn cần xem để theo dõi trạng thái và lộ trình.',
        'Hủy đơn' => 'Khả năng hủy phụ thuộc trạng thái đơn. Mở chi tiết đơn để xem lựa chọn hiện có.',
        'Voucher' => 'Nhập mã voucher ở bước lấy báo giá. Voucher hợp lệ sẽ được áp dụng vào báo giá.',
        'Đánh giá' => 'Bạn có thể gửi đánh giá sau khi đơn được giao thành công.',
        'Hỗ trợ' => 'Nếu câu trả lời chưa giải quyết được vấn đề, mở mục Hỗ trợ để gửi yêu cầu đến nhân viên.',
    ];

    public function reply(string $message, string $language): string
    {
        $key = getenv('GEMINI_API_KEY');
        if (!is_string($key) || trim($key) === '') {
            throw new DeliveryApiError(503, 'GEMINI_NOT_CONFIGURED', 'Chatbot chưa được cấu hình.');
        }
        if ($this->transport === null && !function_exists('curl_init')) {
            throw new DeliveryApiError(503, 'GEMINI_CLIENT_UNAVAILABLE', 'Máy chủ chưa bật cURL.');
        }

        $faq = [];
        foreach (self::FAQ as $question => $answer) {
            $faq[] = "- {$question}: {$answer}";
        }

        $instruction = $language === 'en'
            ? "You are SOMI's customer-support assistant. Answer in English. Use only the approved FAQ below. If the FAQ does not answer the question, say that you are not sure and direct the customer to the Support page. Never claim to access an order, account, payment, or private customer data. Never perform refunds, cancellations, or account changes."
            : "Bạn là trợ lý hỗ trợ khách hàng của SOMI. Trả lời bằng tiếng Việt. Chỉ dùng FAQ được duyệt bên dưới. Nếu FAQ không trả lời được, hãy nói rõ bạn chưa chắc và hướng dẫn khách mở trang Hỗ trợ. Không được nói rằng bạn có thể xem đơn hàng, tài khoản, thanh toán hoặc dữ liệu riêng tư. Không tự thực hiện hoàn tiền, hủy đơn hay thay đổi tài khoản.";

        $payload = [
            'model' => getenv('GEMINI_MODEL') ?: 'gemini-3.8-flash',
            'input' => "FAQ đã duyệt:\n" . implode("\n", $faq) . "\n\nCâu hỏi khách hàng:\n" . $message,
            'system_instruction' => $instruction,
            'store' => false,
        ];

        try {
            $result = $this->send(trim($key), $payload);
        } catch (Throwable $error) {
            // Provider/transport details can contain customer input or credentials.
            error_log('[SOMI Gemini] Transport failure.');
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }
        $response = $result['body'] ?? null;
        $status = (int) ($result['status'] ?? 0);
        if (!is_string($response) || $response === '' || strlen($response) > 262144) {
            error_log('[SOMI Gemini] Empty or oversized provider response.');
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }

        $data = json_decode($response, true);
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            error_log('[SOMI Gemini] Invalid provider response, HTTP ' . $status . '.');
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }

        if (!is_array($data['steps'] ?? null)
            || (isset($data['status']) && $data['status'] !== 'completed')) {
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }
        $answer = '';
        foreach ($data['steps'] as $step) {
            if (!is_array($step)) {
                throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
            }
            if (($step['type'] ?? '') !== 'model_output') {
                continue;
            }
            if (!is_array($step['content'] ?? null)) {
                throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
            }
            foreach ($step['content'] as $part) {
                if (!is_array($part)) continue;
                if (($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                    $answer .= $part['text'];
                }
            }
        }

        $answer = trim($answer);
        if ($answer === '') {
            throw new DeliveryApiError(503, 'GEMINI_EMPTY_RESPONSE', 'Chatbot chưa tạo được câu trả lời. Vui lòng thử lại.');
        }

        return mb_substr($answer, 0, 4000);
    }

    private function send(string $key, array $payload): array
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/interactions';
        $headers = ['Content-Type: application/json', 'x-goog-api-key: ' . $key];
        if ($this->transport !== null) return ($this->transport)($url, $headers, $payload);

        $body = '';
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 262144) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        self::configureCaBundle($handle);
        $success = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        return ['status' => $status, 'body' => $success === false ? null : $body];
    }

    private static function configureCaBundle(CurlHandle $handle): bool
    {
        $caBundle = trim((string) (getenv('GEMINI_CA_BUNDLE') ?: ''));
        if ($caBundle === '') {
            return false;
        }
        return curl_setopt($handle, CURLOPT_CAINFO, $caBundle);
    }

}
