<?php
declare(strict_types=1);

require_once __DIR__ . '/DeliveryApiError.php';

final class CustomerReviewService
{
    public function __construct(private PDO $db)
    {
    }

    public function detail(int $customerId, string $orderCode): array
    {
        $q = $this->db->prepare(
            "SELECT
                o.order_id,
                o.order_code,
                o.status,
                a.shipper_id,
                u.full_name AS shipper_name,
                sp.customer_rating_average,
                sp.customer_rating_count,
                r.review_id,
                r.rating,
                r.tags,
                r.comment,
                r.created_at AS review_created_at
             FROM orders o
             LEFT JOIN LATERAL (
                SELECT assignment_id, shipper_id
                FROM order_assignments
                WHERE order_id = o.order_id
                  AND assignment_status = 'COMPLETED'
                ORDER BY assignment_id DESC
                LIMIT 1
             ) a ON TRUE
             LEFT JOIN shipper_profiles sp ON sp.user_id = a.shipper_id
             LEFT JOIN users u ON u.user_id = a.shipper_id
             LEFT JOIN order_reviews r
                ON r.order_id = o.order_id
               AND r.customer_id = o.customer_id
             WHERE o.customer_id = :customer_id
               AND o.order_code = :order_code"
        );
        $q->execute([
            'customer_id' => $customerId,
            'order_code' => $orderCode,
        ]);

        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DeliveryApiError(404, 'ORDER_NOT_FOUND', 'Order not found.');
        }

        $tags = $row['tags'] ?? '[]';
        if (is_string($tags)) {
            $tags = json_decode($tags, true);
        }
        if (!is_array($tags)) {
            $tags = [];
        }

        $review = null;
        if ($row['review_id'] !== null) {
            $review = [
                'rating' => (int) $row['rating'],
                'tags' => array_values($tags),
                'comment' => $row['comment'],
                'created_at' => $row['review_created_at'],
            ];
        }

        $hasCompletedAssignment = $row['shipper_id'] !== null;
        $eligible = $row['status'] === 'DELIVERED'
            && $hasCompletedAssignment
            && $review === null;

        return [
            'order' => [
                'order_id' => (string) $row['order_id'],
                'order_code' => $row['order_code'],
                'status' => $row['status'],
            ],
            'shipper' => $hasCompletedAssignment
                ? [
                    'user_id' => (string) $row['shipper_id'],
                    'name' => $row['shipper_name'],
                    'rating_average' => (int) ($row['customer_rating_count'] ?? 0) === 0 || $row['customer_rating_average'] === null
                        ? null
                        : (float) $row['customer_rating_average'],
                    'rating_count' => (int) ($row['customer_rating_count'] ?? 0),
                ]
                : null,
            'eligible' => $eligible,
            'review' => $review,
        ];
    }

    public function create(
        int $customerId,
        string $orderCode,
        int $rating,
        array $tags,
        ?string $comment
    ): array {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Review creation requires a transaction.');
        }

        if ($rating < 1 || $rating > 5) {
            throw new DeliveryApiError(422, 'INVALID_RATING', 'Rating must be from 1 to 5.');
        }

        if (count($tags) > 8) {
            throw new DeliveryApiError(422, 'INVALID_TAGS', 'Choose no more than 8 review tags.');
        }

        $cleanTags = [];
        foreach ($tags as $tag) {
            if (!is_string($tag)) {
                throw new DeliveryApiError(422, 'INVALID_TAGS', 'Review tags are invalid.');
            }

            $tag = trim($tag);
            if ($tag === '' || mb_strlen($tag) > 50) {
                throw new DeliveryApiError(422, 'INVALID_TAGS', 'Review tags are invalid.');
            }

            $cleanTags[$tag] = $tag;
        }
        $cleanTags = array_values($cleanTags);

        if ($comment !== null && mb_strlen($comment) > 500) {
            throw new DeliveryApiError(422, 'INVALID_COMMENT', 'Review comment is too long.');
        }

        $q = $this->db->prepare(
            'SELECT order_id, status
             FROM orders
             WHERE customer_id = :customer_id
               AND order_code = :order_code
             FOR UPDATE'
        );
        $q->execute([
            'customer_id' => $customerId,
            'order_code' => $orderCode,
        ]);
        $order = $q->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            throw new DeliveryApiError(404, 'ORDER_NOT_FOUND', 'Order not found.');
        }

        if ($order['status'] !== 'DELIVERED') {
            throw new DeliveryApiError(
                409,
                'REVIEW_NOT_ALLOWED',
                'Only delivered orders can be reviewed.'
            );
        }

        $assignmentQuery = $this->db->prepare(
            "SELECT shipper_id
             FROM order_assignments
             WHERE order_id = :order_id
               AND assignment_status = 'COMPLETED'
             ORDER BY assignment_id DESC
             LIMIT 1"
        );
        $assignmentQuery->execute(['order_id' => $order['order_id']]);
        $shipperId = $assignmentQuery->fetchColumn();

        if (!$shipperId) {
            throw new DeliveryApiError(
                409,
                'SHIPPER_NOT_COMPLETED',
                'A completed shipper assignment is required before reviewing.'
            );
        }

        $existingQuery = $this->db->prepare(
            'SELECT review_id
             FROM order_reviews
             WHERE order_id = :order_id'
        );
        $existingQuery->execute(['order_id' => $order['order_id']]);

        if ($existingQuery->fetchColumn()) {
            throw new DeliveryApiError(
                409,
                'REVIEW_ALREADY_EXISTS',
                'This order has already been reviewed.'
            );
        }

        // Lock the shared aggregate BEFORE inserting. Different orders for the
        // same shipper must serialize so the following AVG/COUNT sees the prior
        // committed review at the API's READ COMMITTED isolation level.
        $shipperLock = $this->db->prepare(
            'SELECT user_id FROM shipper_profiles WHERE user_id = :shipper_id FOR UPDATE'
        );
        $shipperLock->execute(['shipper_id' => $shipperId]);
        if (!$shipperLock->fetchColumn()) {
            throw new DeliveryApiError(409, 'SHIPPER_NOT_FOUND', 'Shipper profile is unavailable.');
        }

        $insert = $this->db->prepare(
            'INSERT INTO order_reviews
                (order_id, customer_id, shipper_id, rating, tags, comment)
             VALUES
                (:order_id, :customer_id, :shipper_id, :rating, CAST(:tags AS jsonb), :comment)
             RETURNING review_id, rating, tags, comment, created_at'
        );
        $insert->execute([
            'order_id' => $order['order_id'],
            'customer_id' => $customerId,
            'shipper_id' => $shipperId,
            'rating' => $rating,
            'tags' => json_encode($cleanTags, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'comment' => $comment,
        ]);
        $review = $insert->fetch(PDO::FETCH_ASSOC);

        $aggregate = $this->db->prepare(
            'SELECT
                COALESCE(AVG(rating), 0)::numeric(4,2) AS average,
                COUNT(*) AS total
             FROM order_reviews
             WHERE shipper_id = :shipper_id'
        );
        $aggregate->execute(['shipper_id' => $shipperId]);
        $score = $aggregate->fetch(PDO::FETCH_ASSOC);

        $updateScore = $this->db->prepare(
            'UPDATE shipper_profiles
             SET customer_rating_average = :average,
                 customer_rating_count = :total
             WHERE user_id = :shipper_id'
        );
        $updateScore->execute([
            'average' => $score['average'],
            'total' => $score['total'],
            'shipper_id' => $shipperId,
        ]);

        $reviewTags = $review['tags'] ?? '[]';
        if (is_string($reviewTags)) {
            $reviewTags = json_decode($reviewTags, true);
        }

        return [
            'review' => [
                'review_id' => (string) $review['review_id'],
                'rating' => (int) $review['rating'],
                'tags' => is_array($reviewTags) ? array_values($reviewTags) : [],
                'comment' => $review['comment'],
                'created_at' => $review['created_at'],
            ],
        ];
    }
}
