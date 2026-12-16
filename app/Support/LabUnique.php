<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Tenant-safe uniqueness: same code/name/email may exist in other labs.
 */
class LabUnique
{
    public static function rule(string $table, string $column, ?int $ignoreId = null, ?int $labId = null): Unique
    {
        $labId = $labId ?? (auth()->user()->lab_id ?? null);

        $rule = Rule::unique($table, $column);

        if ($labId !== null) {
            $rule->where(fn ($query) => $query->where($table . '.lab_id', $labId)->whereNull($table . '.deleted_at'));
        } else {
            $rule->where(fn ($query) => $query->whereNull($table . '.deleted_at'));
        }

        if ($ignoreId !== null) {
            $rule->ignore($ignoreId);
        }

        return $rule;
    }

    public static function ignoreId(mixed $routeParam): ?int
    {
        if ($routeParam === null) {
            return null;
        }

        if (is_object($routeParam) && isset($routeParam->id)) {
            return (int) $routeParam->id;
        }

        return is_numeric($routeParam) ? (int) $routeParam : null;
    }
}
