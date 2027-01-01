<?php

declare(strict_types=1);

namespace DropSafe\Service;

/** Runs the model that ml/train.py learned, in plain PHP. It ranks parcels; it does not promise a probability. */
final class LateRisk
{
    /** @var array<string,mixed> */
    public readonly array $model;

    public function __construct(string $file)
    {
        $this->model = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
    }

    /** @param array<string,mixed> $o a row of real_orders, already handed to the courier
     *  @return array<string,float> */
    public static function inputs(array $o): array
    {
        $day = static fn (string $at): int => intdiv((int) strtotime(substr($at, 0, 10) . ' UTC'), 86400);
        $left = $day((string) $o['promised']) - $day((string) $o['handed']);

        return [
            'days_left' => (float) $left,
            'log_km' => log1p((float) $o['km']),
            'pace' => log1p((float) $o['km'] / max(1, $left)),
            'log_weight' => log1p((float) $o['grams'] / 1000),
            'log_volume' => log1p((float) $o['litres']),
            'days_used' => min(30.0, (strtotime("{$o['handed']} UTC") - strtotime("{$o['placed']} UTC")) / 86400),
            'route_late' => (float) $o['route_late'],
            'recent_late' => (float) $o['recent_late'],
        ];
    }

    /** @param array<string,float> $inputs */
    public function score(array $inputs): float
    {
        $sum = $this->model['intercept'];
        foreach ($this->model['inputs'] as $i) {
            $sum += $i['weight'] * ($inputs[$i['key']] - $i['mean']) / $i['scale'];
        }

        return 1 / (1 + exp(-$sum));
    }

    /** Out of 100 real parcels, how many looked safer than this one? */
    public function rank(float $score): int
    {
        $safer = count(array_filter($this->model['ranks'], static fn (float $r): bool => $r < $score));

        return max(0, min(99, $safer - 1));
    }
}
