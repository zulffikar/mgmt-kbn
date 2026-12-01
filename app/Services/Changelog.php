<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The list of app updates the admins read ("What's new"), kept in resources/changelog.md in plain
 * Indonesian so it can be edited like any text file. Format of one entry:
 *
 *   ## 2026-12-03 10:00 Catatan pakan ayam
 *   Link: Buka Feed | /admin/feed-purchases
 *   - A point.
 *   - Another point.
 *
 * The date and time (Asia/Jakarta) decide what is new for an admin; the Link line is optional.
 */
class Changelog
{
    /** @return Collection<int, array{at: Carbon, title: string, points: array<int, string>, link: ?array{label: string, url: string}}> newest first */
    public static function entries(): Collection
    {
        $path = config('kebun.changelog_path');
        $entries = [];
        $current = null;

        foreach (is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [] as $line) {
            if (preg_match('/^##\s+(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})\s+(.+)$/u', $line, $m)) {
                $current !== null && $entries[] = $current;
                $current = ['at' => Carbon::createFromFormat('Y-m-d H:i', "{$m[1]} {$m[2]}", config('app.timezone')), 'title' => trim($m[3]), 'points' => [], 'link' => null];
            } elseif ($current !== null && preg_match('/^Link:\s*(.+?)\s*\|\s*(\S+)\s*$/u', $line, $m)) {
                $current['link'] = ['label' => $m[1], 'url' => str_starts_with($m[2], '/') ? url($m[2]) : $m[2]];
            } elseif ($current !== null && preg_match('/^-\s+(.+)$/u', $line, $m)) {
                $current['points'][] = trim($m[1]);
            }
        }
        $current !== null && $entries[] = $current;

        return collect($entries)->sortByDesc(fn (array $entry) => $entry['at']->timestamp)->values();
    }
}
