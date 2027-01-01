<?php

declare(strict_types=1);

namespace DropSafe\Agent;

use DropSafe\Core\Database;
use DropSafe\Integration\Courier;
use DropSafe\Service\Audit;
use DropSafe\Service\Links;
use DropSafe\Service\Orders;
use DropSafe\Service\Outbox;

final class OpsAgent
{
    public function __construct(
        private readonly Database $db,
        private readonly Toolbox $tools,
        private readonly Brain $brain,
        private readonly Orders $orders,
        private readonly Outbox $outbox,
        private readonly Courier $courier,
        private readonly Links $links,
        private readonly Audit $audit,
    ) {
    }

    /** @return array{id:int,summary:string,brain:string} */
    public function run(): array
    {
        $this->db->run("INSERT INTO agent_runs (brain, summary, steps) VALUES (?, 'Working', '[]')", [$this->brain->name()]);
        $runId = (int) $this->db->pdo->lastInsertId();
        $steps = [];
        $use = function (string $name, array $input) use ($runId, &$steps): array {
            $steps[] = $name === 'propose' ? 'propose ' . ($input['kind'] ?? '?') : $name;

            return $this->tools->call($runId, $name, $input);
        };
        $brain = $this->brain;
        try {
            $summary = $brain->think($this->tools, $use);
        } catch (\RuntimeException $e) {
            error_log('Agent fell back to rules: ' . $e->getMessage());
            $steps[] = 'fell back to rules';
            $brain = new RuleBrain();
            $summary = $brain->think($this->tools, $use);
        }
        $this->db->run(
            'UPDATE agent_runs SET brain = ?, summary = ?, steps = ? WHERE id = ?',
            [$brain->name(), $summary, json_encode($steps), $runId]
        );

        return ['id' => $runId, 'summary' => $summary, 'brain' => $brain->name()];
    }

    /** Only a signed-in admin reaches this. The action is checked again, because things may have changed since. */
    public function decide(int $actionId, bool $approve, int $adminId, string $ip): string
    {
        $claimed = $this->db->run(
            "UPDATE agent_actions SET status = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'proposed'",
            [$approve ? 'done' : 'rejected', $adminId, $actionId]
        )->rowCount();
        if ($claimed !== 1) {
            return 'Already decided.';
        }
        $action = $this->db->one('SELECT * FROM agent_actions WHERE id = ?', [$actionId]);
        $this->audit->log($adminId, $approve ? 'agent.approve' : 'agent.reject', "{$action['kind']} {$action['target']}", '', $ip);
        if (!$approve) {
            return 'Dismissed.';
        }
        try {
            $result = $this->perform($action);
        } catch (\RuntimeException $e) {
            $result = '';
            $this->db->run("UPDATE agent_actions SET result = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 300), $actionId]);
        }
        if ($result === '') {
            $this->db->run("UPDATE agent_actions SET status = 'failed' WHERE id = ?", [$actionId]);

            return 'That could not be done. The order has probably moved on since.';
        }
        $this->db->run('UPDATE agent_actions SET result = ? WHERE id = ?', [$result, $actionId]);

        return $result;
    }

    /** @param array<string,mixed> $action */
    private function perform(array $action): string
    {
        $target = (string) $action['target'];
        if ($action['kind'] === 'pause_coupon') {
            return $this->db->run('UPDATE coupons SET active = 0 WHERE code = ?', [$target])->rowCount() ? "Code $target is off." : '';
        }
        if ($action['kind'] === 'reorder_stock') {
            return "Purchase note drafted: {$action['qty']} units of $target. Send it to the supplier yourself.";
        }
        $order = $this->orders->byPublicId($target);
        if ($order === null) {
            return '';
        }
        $id = (int) $order['id'];

        return match ($action['kind']) {
            'send_payment_link' => $this->orders->sendPaymentLink($id, $this->links->track($target)) !== '' ? 'Payment link sent.' : '',
            'remind_cod' => $order['status'] === 'cod_verify' ? $this->remind($id) : '',
            'ship_order' => $this->orders->dispatch($id, $this->courier) ? 'Courier booked.' : '',
            default => '',
        };
    }

    private function remind(int $id): string
    {
        foreach (['whatsapp' => 'wa', 'email' => 'em'] as $topic => $short) {
            $this->outbox->add($topic, "$short:cod_reminder:$id", ['order_id' => $id, 'template' => 'cod_verify']);
        }

        return 'Reminder sent.';
    }
}
