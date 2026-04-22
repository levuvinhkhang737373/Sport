<?php

namespace App\Services\Matches;

class TieBreakerResolver
{
    public function rank(array $rows, callable $headToHeadScore): array
    {
        usort($rows, function (array $a, array $b) use ($headToHeadScore) {
            if ($a['points'] !== $b['points']) {
                return $b['points'] <=> $a['points'];
            }

            $h2hA = $headToHeadScore($a['db_id'], $b['db_id']);
            $h2hB = $headToHeadScore($b['db_id'], $a['db_id']);
            if ($h2hA !== $h2hB) {
                return $h2hB <=> $h2hA;
            }

            if ($a['gd'] !== $b['gd']) {
                return $b['gd'] <=> $a['gd'];
            }

            if ($a['gf'] !== $b['gf']) {
                return $b['gf'] <=> $a['gf'];
            }

            return strcmp((string) $a['n'], (string) $b['n']);
        });

        return array_values(array_map(function (array $row, int $index) {
            $row['rank'] = $index + 1;

            return $row;
        }, $rows, array_keys($rows)));
    }
}
