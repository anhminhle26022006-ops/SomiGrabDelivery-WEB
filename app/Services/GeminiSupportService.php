<?php
declare(strict_types=1);

require_once __DIR__ . '/DeliveryApiError.php';

final class GeminiSupportService
{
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
        if (!function_exists('curl_init')) {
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

        $handle = curl_init('https://generativelanguage.googleapis.com/v1beta/interactions');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . trim($key),
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);

        $response = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlError = curl_error($handle);
        curl_close($handle);

        if (!is_string($response) || $response === '') {
            error_log('[SOMI Gemini] Request failed: ' . $curlError);
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }

        $data = json_decode($response, true);
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            error_log('[SOMI Gemini] HTTP ' . $status . ': ' . substr($response, 0, 1000));
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }

        $answer = '';
        foreach (($data['steps'] ?? []) as $step) {
            if (($step['type'] ?? '') !== 'model_output') {
                continue;
            }
            foreach (($step['content'] ?? []) as $part) {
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
}