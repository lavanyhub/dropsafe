<?php

declare(strict_types=1);

namespace DropSafe\Agent;

use DropSafe\Core\Database;
use DropSafe\Service\Reconciler;
use DropSafe\Service\Reports;

/**
 * The only things the agent can touch. Every tool reads. The one that writes, propose, writes a suggestion
 * that does nothing until a person presses Approve. No names, phones, emails or addresses leave this class.
 */
final class Toolbox
{
    public const KINDS = [
        'send_payment_link' => 'Offer an unpaid or COD order a way to pay online. Target: order id.',
        'remind_cod' => 'Ask a customer again to confirm a flagged COD order. Target: order id.',
        'ship_order' => 'Book a courier for a confirmed order that is late. Target: order id.',
        'pause_coupon' => 'Stop a discount code. Target: coupon code.',
        'reorder_stock' => 'Draft a purchase note for the supplier. Target: SKU. Needs qty.',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly Reports $reports,
        private readonly Reconciler $reconciler,
    ) {
    }

    /** @return list<array<string,mixed>> tool definitions in the Claude Messages API format */
    public function definitions(): array
    {
        $read = static fn (string $name, string $what): array => [
            'name' => $name, 'description' => $what, 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()],
        ];

        return [
            $read('sales', 'Sales, orders and the funnel for the last 7 days, next to the 7 days before.'),
            $read('stock', 'Each SKU with units free, units sold in 14 days, days of stock left and a suggested reorder quantity.'),
            $read('stuck_orders', 'Orders that need help: late to ship, COD not confirmed, or unpaid and expired. Ids only.'),
            $read('tracking', 'How far GA4 is from real orders, and how many messages are waiting or failing.'),
            $read('speed', 'Real-visitor LCP, INP and CLS at the 75th percentile.'),
            $read('coupons', 'Discount codes with use and the share of orders that used them.'),
            [
                'name' => 'propose',
                'description' => 'Suggest ONE action for a person to approve. Nothing happens until they do. Kinds: '
                    . json_encode(self::KINDS),
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => array_keys(self::KINDS)],
                        'target' => ['type' => 'string'],
                        'qty' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 2000],
                        'reason' => ['type' => 'string', 'description' => 'One plain sentence with the number behind it.'],
                    ],
                    'required' => ['kind', 'target', 'reason'],
                ],
            ],
        ];
    }

    /** @param array<string,mixed> $input
     *  @return array<mixed> */
    public function call(int $runId, string $name, array $input): array
    {
        return match ($name) {
            'sales' => ['last_7_days' => $this->reports->headline(7), 'funnel' => $this->reports->funnel(7), 'money_unit' => 'paise'],
            'stock' => array_map(
                static fn (array $r): array => array_intersect_key($r, array_flip(['sku', 'free', 'sold14', 'days', 'suggest'])),
                $this->reports->stock()
            ),
            'stuck_orders' => $this->stuck(),
            'tracking' => $this->tracking(),
            'speed' => $this->reports->vitals(),
            'coupons' => $this->db->all('SELECT code, kind, value, prepaid_only, used, usage_limit, active FROM coupons'),
            'propose' => $this->propose($runId, $input),
            default => ['error' => 'No such tool'],
        };
    }

    /** @return array<string,mixed> */
    public function stuck(): array
    {
        $ids = fn (string $where): array => array_column($this->db->all(
            "SELECT public_id FROM orders WHERE channel = 'site' AND $where ORDER BY total DESC LIMIT 5"
        ), 'public_id');

        return [
            'late_to_ship' => $ids("status = 'confirmed' AND confirmed_at < UTC_TIMESTAMP() - INTERVAL 2 DAY"),
            'cod_not_confirmed' => $ids("status = 'cod_verify' AND created_at < UTC_TIMESTAMP() - INTERVAL 3 HOUR"),
            'unpaid_expired_today' => $ids("status = 'expired' AND payment_method = 'prepaid' AND marketing_ok = 1
                AND payment_link_id IS NULL AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY"),
        ];
    }

    /** @return array<string,mixed> */
    public function tracking(): array
    {
        $r = $this->reconciler->report();
        $queue = $this->db->one('SELECT COALESCE(SUM(sent_at IS NULL AND attempts < 6), 0) waiting,
            COALESCE(SUM(sent_at IS NULL AND attempts >= 6), 0) failed FROM outbox');

        return ['orders' => $r['site'], 'ga4' => $r['ga4'], 'gap' => round($r['gap'], 3), 'limit' => 0.05] + $queue;
    }

    /** @param array<string,mixed> $input
     *  @return array<string,mixed> */
    private function propose(int $runId, array $input): array
    {
        $kind = (string) ($input['kind'] ?? '');
        $target = (string) ($input['target'] ?? '');
        $qty = isset($input['qty']) ? (int) $input['qty'] : null;
        // The model's word is never trusted: kind, target and quantity are all checked against the database.
        $exists = match ($kind) {
            'send_payment_link', 'remind_cod', 'ship_order' => $this->db->value('SELECT 1 FROM orders WHERE public_id = ?', [$target]),
            'pause_coupon' => $this->db->value('SELECT 1 FROM coupons WHERE code = ? AND active = 1', [$target]),
            'reorder_stock' => $qty !== null && $qty > 0 && $qty <= 2000
                && $this->db->value('SELECT 1 FROM variants WHERE sku = ?', [$target]),
            default => false,
        };
        if (!$exists) {
            return ['error' => 'Refused: unknown kind, target or quantity.'];
        }
        if ($this->db->value("SELECT 1 FROM agent_actions WHERE kind = ? AND target = ? AND status = 'proposed'", [$kind, $target])) {
            return ['note' => 'Already waiting for approval.'];
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM agent_actions WHERE run_id = ?', [$runId]) >= 8) {
            return ['error' => 'Refused: eight suggestions per run is the limit.'];
        }
        $this->db->run(
            'INSERT INTO agent_actions (run_id, kind, target, qty, reason) VALUES (?, ?, ?, ?, ?)',
            [$runId, $kind, $target, $qty, mb_substr((string) ($input['reason'] ?? ''), 0, 300)]
        );

        return ['ok' => 'Waiting for approval.'];
    }
}
