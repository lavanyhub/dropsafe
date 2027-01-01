<?php

declare(strict_types=1);

namespace DropSafe\Service;

/**
 * Return-to-origin risk as a transparent points system, not machine learning.
 * Weights are starting guesses: re-tune them against real delivered/RTO outcomes.
 */
final class RtoRisk
{
    public const VERIFY_FROM = 40;

    /**
     * @param array{method:string,total:int,address:string,name:string,past_rto:int,past_delivered:int} $order
     * @return array{score:int,reasons:list<string>}
     */
    public function score(array $order): array
    {
        if ($order['method'] !== 'cod') {
            return ['score' => 0, 'reasons' => []];
        }
        $score = 20;
        $reasons = ['Cash on delivery'];
        $add = static function (bool $when, int $points, string $reason) use (&$score, &$reasons): void {
            if ($when) {
                $score += $points;
                $reasons[] = $reason;
            }
        };
        $address = trim($order['address']);
        $add(mb_strlen($address) < 25, 20, 'Address is very short');
        $add(!preg_match('/\d/', $address), 15, 'No house or street number');
        $add($order['total'] > 300000, 10, 'High order value');
        $add((bool) preg_match('/(.)\1{3,}/u', $address . $order['name']), 25, 'Repeated characters');
        $add($order['past_rto'] > 0, 35, 'This number refused a parcel before');
        $add($order['past_delivered'] > 0 && $order['past_rto'] === 0, -20, 'Accepted a parcel before');

        return ['score' => max(0, min(100, $score)), 'reasons' => $reasons];
    }
}
