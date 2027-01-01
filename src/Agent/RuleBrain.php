<?php

declare(strict_types=1);

namespace DropSafe\Agent;

use DropSafe\Core\View;

/** Fixed rules. Used when no API key is set, and as the fallback when the API is down. */
final class RuleBrain implements Brain
{
    public function name(): string
    {
        return 'rules';
    }

    public function think(Toolbox $tools, callable $use): string
    {
        $sales = $use('sales', [])['last_7_days'];
        $stock = $use('stock', []);
        $stuck = $use('stuck_orders', []);
        $tracking = $use('tracking', []);
        $made = 0;
        $waiting = 0;
        $propose = static function (string $kind, string $target, string $reason, ?int $qty = null) use ($use, &$made, &$waiting): void {
            $answer = $use('propose', array_filter(compact('kind', 'target', 'reason', 'qty')));
            $made += (int) isset($answer['ok']);
            $waiting += (int) isset($answer['note']);
        };
        foreach (array_slice($stuck['late_to_ship'], 0, 2) as $id) {
            $propose('ship_order', $id, 'Confirmed more than 2 days ago and still not with a courier.');
        }
        foreach (array_slice($stuck['cod_not_confirmed'], 0, 2) as $id) {
            $propose('remind_cod', $id, 'No reply for 3 hours. The stock goes back on sale after 24.');
        }
        foreach (array_slice($stuck['unpaid_expired_today'], 0, 2) as $id) {
            $propose('send_payment_link', $id, 'The customer got as far as paying today, then stopped.');
        }
        foreach (array_slice(array_filter($stock, static fn (array $s): bool => $s['suggest'] > 0), 0, 2) as $s) {
            $propose('reorder_stock', $s['sku'], "{$s['free']} left, about {$s['days']} days at the current pace.", min(2000, $s['suggest']));
        }
        $change = $sales['change'] === null ? 'with no earlier week to compare' : sprintf(
            '%s %d%% on the week before',
            $sales['change'] >= 0 ? 'up' : 'down',
            abs((int) round($sales['change'] * 100))
        );
        $gap = $tracking['gap'] > $tracking['limit']
            ? sprintf(' GA4 is missing %.1f%% of orders, over the 5%% limit, so do not judge ads on it yet.', $tracking['gap'] * 100) : '';

        return sprintf(
            'Sales this week were %s from %d orders, %s.%s %s',
            View::inr($sales['sales'] - $sales['sales'] % 100),
            $sales['orders'],
            $change,
            $gap,
            match (true) {
                $made > 0 => "I have $made new " . ($made === 1 ? 'suggestion' : 'suggestions') . ' for you to approve.',
                $waiting > 0 => 'No new suggestions, but earlier ones still wait for you.',
                default => 'Nothing needs a decision today.',
            }
        );
    }
}
