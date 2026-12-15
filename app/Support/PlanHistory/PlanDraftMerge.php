<?php

namespace App\Support\PlanHistory;

/**
 * Carries a draft onto the live plan as it is now (docs/plan-config-drafts-plan.md, section 2): a three-way merge of
 * the plan as the draft was cut from it (base), the plan now (live) and the draft.
 *
 * A setting changed on one side only is taken from that side; changed to the same on both is taken as it is. A
 * setting changed differently on both is a conflict, and stays out of the result until it is said which side wins.
 * Maps are walked into, so two settings of one map do not conflict; a list is one value.
 */
final class PlanDraftMerge
{
    public const LIVE = 'live';

    public const DRAFT = 'draft';

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $live
     * @param  array<string, mixed>  $draft
     * @param  array<string, string>  $take  the side to take for a conflicting path: `live` or `draft`
     * @return array{merged: array<string, mixed>, conflicts: array<int, string>}
     */
    public static function merge(array $base, array $live, array $draft, array $take = []): array
    {
        $conflicts = [];
        $merged = self::walk($base, $live, $draft, '', $take, $conflicts);

        return ['merged' => $merged, 'conflicts' => $conflicts];
    }

    /**
     * The paths that differ on both sides since the base, and differently.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $live
     * @param  array<string, mixed>  $draft
     * @return array<int, string>
     */
    public static function conflicts(array $base, array $live, array $draft): array
    {
        return self::merge($base, $live, $draft)['conflicts'];
    }

    /**
     * @param  array<string, string>  $take
     * @param  array<int, string>  $conflicts
     * @return array<string, mixed>
     */
    private static function walk(array $base, array $live, array $draft, string $prefix, array $take, array &$conflicts): array
    {
        $merged = [];

        foreach (array_unique([...array_keys($base), ...array_keys($live), ...array_keys($draft)]) as $key) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            $values = [
                [array_key_exists($key, $base), $base[$key] ?? null],
                [array_key_exists($key, $live), $live[$key] ?? null],
                [array_key_exists($key, $draft), $draft[$key] ?? null],
            ];

            if (self::same($values[0], $values[1])) {
                // Only the draft changed it, or nobody did
                $picked = $values[2];
            } elseif (self::same($values[0], $values[2]) || self::same($values[1], $values[2])) {
                $picked = $values[1];
            } elseif (self::isMap($values[0][1]) && self::isMap($values[1][1]) && self::isMap($values[2][1])) {
                $merged[$key] = self::walk($values[0][1], $values[1][1], $values[2][1], $path, $take, $conflicts);

                continue;
            } elseif (($take[$path] ?? null) === self::LIVE || ($take[$path] ?? null) === self::DRAFT) {
                $picked = $take[$path] === self::LIVE ? $values[1] : $values[2];
            } else {
                $conflicts[] = $path;

                continue;
            }

            if ($picked[0]) {
                $merged[$key] = $picked[1];
            }
        }

        return $merged;
    }

    /**
     * @param  array{0: bool, 1: mixed}  $one
     * @param  array{0: bool, 1: mixed}  $other
     */
    private static function same(array $one, array $other): bool
    {
        // A value kept as null is not a value that is gone
        return $one[0] === $other[0] && json_encode($one[1]) === json_encode($other[1]);
    }

    private static function isMap(mixed $value): bool
    {
        return is_array($value) && $value !== [] && ! array_is_list($value);
    }
}
