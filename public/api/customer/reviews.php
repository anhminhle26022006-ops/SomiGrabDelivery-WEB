<?php
declare(strict_types=1);

require_once __DIR__ . '/../_delivery.php';
require_once __DIR__ . '/../../../app/Services/CustomerReviewService.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';

delivery_run(
    ['GET', 'POST'],
    $method === 'POST' ? 'review.create_own' : 'order.read_own',
    $method === 'POST',
    static function (PDO $db, int $customerId) use ($method): array {
        $service = new CustomerReviewService($db);

        if ($method === 'GET') {
            $code = DeliveryInput::text($_GET['code'] ?? null, 'code', 32);
            return [200, $service->detail($customerId, $code)];
        }

        $input = delivery_body();
        DeliveryInput::only($input, ['code', 'rating', 'tags', 'comment']);

        $code = DeliveryInput::text($input['code'] ?? null, 'code', 32);

        $ratingValue = $input['rating'] ?? null;
        if (
            (!is_int($ratingValue) && !is_string($ratingValue))
            || !preg_match('/^[1-5]$/D', (string) $ratingValue)
        ) {
            DeliveryInput::invalid('rating');
        }

        $tags = $input['tags'] ?? [];
        if (!is_array($tags) || !array_is_list($tags)) {
            DeliveryInput::invalid('tags');
        }

        $comment = DeliveryInput::text(
            $input['comment'] ?? null,
            'comment',
            500,
            false
        );

        $result = $service->create(
            $customerId,
            $code,
            (int) $ratingValue,
            $tags,
            $comment
        );

        return [201, $result];
    }
);
