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
        'Voucher' => 'Ở bước xác nhận thời gian, chọn một voucher đang hiển thị trong danh sách ưu đãi đủ điều kiện. SOMI sẽ tính mức giảm vào báo giá và kiểm tra lại khi xác nhận đơn.',
        'Đánh giá' => 'Bạn có thể gửi đánh giá sau khi đơn được giao thành công.',
        'Hỗ trợ' => 'Nếu câu trả lời chưa giải quyết được vấn đề, mở mục Hỗ trợ để gửi yêu cầu đến nhân viên.',
    ];

    public function reply(string $message, string $language): string
    {
        $key = getenv('GEMINI_API_KEY');
        if (!is_string($key) || trim($key) === '') {
            error_log('[SOMI Gemini] fallback=missing_key');
            return self::faqFallback($message, $language);
        }
        if ($this->transport === null && !function_exists('curl_init')) {
            error_log('[SOMI Gemini] fallback=curl_unavailable');
            return self::faqFallback($message, $language);
        }

        try {
            return $this->replyWithGemini($message, $language, trim($key));
        } catch (Throwable $error) {
            // Keep customer support available if the provider is not configured
            // correctly, rate limited, or temporarily unreachable.
            error_log('[SOMI Gemini] Provider unavailable; serving approved FAQ fallback.');
            return self::faqFallback($message, $language);
        }
    }

    private function replyWithGemini(string $message, string $language, string $key): string
    {

        $faq = [];
        foreach (self::FAQ as $question => $answer) {
            $faq[] = "- {$question}: {$answer}";
        }

        $instruction = $language === 'en'
            ? "You are SOMI's customer-support assistant. Answer in English. Use only the approved FAQ below. If the FAQ does not answer the question, say that you are not sure and direct the customer to the Support page. Never claim to access an order, account, payment, or private customer data. Never perform refunds, cancellations, or account changes."
            : "Bạn là trợ lý hỗ trợ khách hàng của SOMI. Trả lời bằng tiếng Việt. Chỉ dùng FAQ được duyệt bên dưới. Nếu FAQ không trả lời được, hãy nói rõ bạn chưa chắc và hướng dẫn khách mở trang Hỗ trợ. Không được nói rằng bạn có thể xem đơn hàng, tài khoản, thanh toán hoặc dữ liệu riêng tư. Không tự thực hiện hoàn tiền, hủy đơn hay thay đổi tài khoản.";

        $payload = [
            'model' => trim((string) getenv('GEMINI_MODEL')) ?: 'gemini-3.8-flash',
            'input' => "FAQ đã duyệt:\n" . implode("\n", $faq) . "\n\nCâu hỏi khách hàng:\n" . $message,
            'system_instruction' => $instruction,
            'store' => false,
        ];

        $result = $this->send($key, $payload);
        if (!empty($result['errno'])) {
            self::logTransportFailure($result);
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }
        $response = $result['body'] ?? null;
        $status = (int) ($result['status'] ?? 0);
        if (!is_string($response) || $response === '' || strlen($response) > 262144) {
            error_log('[SOMI Gemini] fallback=empty_or_oversized http=' . $status);
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }

        $data = json_decode($response, true);
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            error_log('[SOMI Gemini] fallback=' . ($status >= 200 && $status < 300 ? 'invalid_json' : 'http_error') . ' http=' . $status);
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }

        if (!is_array($data['steps'] ?? null)
            || (isset($data['status']) && $data['status'] !== 'completed')) {
            error_log('[SOMI Gemini] fallback=incomplete_or_missing_steps');
            throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
        }
        $answer = '';
        foreach ($data['steps'] as $step) {
            if (!is_array($step)) {
                error_log('[SOMI Gemini] fallback=invalid_step');
                throw new DeliveryApiError(503, 'GEMINI_UNAVAILABLE', 'Chatbot hiện chưa trả lời được. Vui lòng thử lại.');
            }
            if (($step['type'] ?? '') !== 'model_output') {
                continue;
            }
            if (!is_array($step['content'] ?? null)) {
                error_log('[SOMI Gemini] fallback=invalid_content');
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
            error_log('[SOMI Gemini] fallback=no_text');
            throw new DeliveryApiError(503, 'GEMINI_EMPTY_RESPONSE', 'Chatbot chưa tạo được câu trả lời. Vui lòng thử lại.');
        }

        return function_exists('mb_substr') ? mb_substr($answer, 0, 4000) : substr($answer, 0, 4000);
    }

    private static function faqFallback(string $message, string $language): string
    {
        // php -n disables mbstring, so the fallback must not depend on it.
        // Unicode-aware PCRE handles Vietnamese keywords.
        $text = trim($message);
        $english = $language === 'en';
        $topic = 'Hỗ trợ';
        if (preg_match('/voucher|mã giảm|giảm giá|ưu đãi|coupon/iu', $text)) {
            $topic = 'Voucher';
        } elseif (preg_match('/theo dõi|tracking|track|trạng thái đơn|đơn hàng của tôi/iu', $text)) {
            $topic = 'Theo dõi đơn';
        } elseif (preg_match('/báo giá|giá bao nhiêu|chi phí|phí giao|\bquote\b/iu', $text)
            || preg_match('/\b(?:delivery|shipping|courier|somi)\s+(?:fees?|prices?|rates?|costs?|charges?|pricing)\b/iu', $text)
            || preg_match('/\b(?:fee|price|cost|rate|charge)\s+(?:of|for)\s+(?:a |the )?(?:delivery|shipping)\b/iu', $text)
            || preg_match('/^(?:(?:what is|what\x{2019}s|what\x27s)\s+)?(?:the\s+)?price[?!.\s]*$/iu', $text)) {
            $topic = 'Báo giá';
        } elseif (preg_match('/thanh toán|payment|pay/iu', $text)) {
            $topic = 'Thanh toán';
        } elseif (preg_match('/hủy|cancel/iu', $text)) {
            $topic = 'Hủy đơn';
        } elseif (preg_match('/đánh giá|review/iu', $text)) {
            $topic = 'Đánh giá';
        } elseif (preg_match('/đặt|tạo đơn|gửi hàng|create order|place order|send a parcel|delivery/iu', $text)) {
            $topic = 'Tạo đơn';
        }

        $answer = self::FAQ[$topic];
        if ($english) {
            $translations = [
                'Tạo đơn' => 'Choose pickup and delivery locations, select the parcel type and schedule, review the quote, then confirm your order.',
                'Báo giá' => 'The quote is calculated from the route, pricing policies, time, and weather at pickup.',
                'Thanh toán' => 'Payment is confirmed only after SOMI receives a valid result from the payment provider.',
                'Theo dõi đơn' => 'Open Orders and select an order to see its status and route.',
                'Hủy đơn' => 'Cancellation depends on the order status. Open the order details to see available options.',
                'Voucher' => 'At the schedule step, choose an eligible voucher shown in the offers list. SOMI applies the discount to your quote and checks eligibility again when you confirm.',
                'Đánh giá' => 'You can submit a review after your order has been delivered successfully.',
                'Hỗ trợ' => 'For help with a specific issue, open Support and send a request to our team.',
            ];
            $answer = $translations[$topic];
            return 'Gemini is temporarily unavailable. Here is the verified SOMI FAQ: ' . $answer;
        }
        return 'Gemini đang tạm thời chưa kết nối. Mình trả lời theo FAQ của SOMI: ' . $answer;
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
            CURLOPT_CONNECTTIMEOUT => 8,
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
        $errno = $success === false ? curl_errno($handle) : 0;
        $timings = [];
        if ($errno !== 0) {
            // Cumulative milestones since request start, not individual durations.
            foreach ([
                'dns' => CURLINFO_NAMELOOKUP_TIME,
                'tcp' => CURLINFO_CONNECT_TIME,
                'tls' => CURLINFO_APPCONNECT_TIME,
                'first_byte' => CURLINFO_STARTTRANSFER_TIME,
                'total' => CURLINFO_TOTAL_TIME,
            ] as $name => $field) {
                $timings[$name] = (int) round(1000 * curl_getinfo($handle, $field));
            }
        }
        curl_close($handle);
        return ['status' => $status, 'body' => $success === false ? null : $body,
            'errno' => $errno, 'timings' => $timings];
    }

    private static function logTransportFailure(array $result): void
    {
        $errno = (int) $result['errno'];
        $times = $result['timings'] ?? [];
        // Only fixed labels and numeric metrics. Never log the full cURL info.
        error_log(sprintf(
            '[SOMI Gemini] cURL transport failed; errno=%d fallback=%s http=%d dns_ms=%d tcp_ms=%d tls_ms=%d first_byte_ms=%d total_ms=%d',
            $errno, $errno === 28 ? 'timeout' : 'transport', $result['status'] ?? 0,
            $times['dns'] ?? 0, $times['tcp'] ?? 0, $times['tls'] ?? 0,
            $times['first_byte'] ?? 0, $times['total'] ?? 0
        ));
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
