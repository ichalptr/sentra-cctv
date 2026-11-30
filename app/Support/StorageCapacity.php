<?php

namespace App\Support;

class StorageCapacity
{
    public function measure(string $path): ?array
    {
        clearstatcache();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        return $free === false || $total === false || $total <= 0 || $free < 0 || $free > $total
            ? null : ['free' => $free, 'total' => $total];
    }

    public function report(?array $disk, array $settings, int $managed = 0, int $protected = 0): array
    {
        $daily = isset($settings['daily_gb']) ? (float) $settings['daily_gb'] * 1e9 : null;
        $allocation = isset($settings['allocation_gb']) ? (float) $settings['allocation_gb'] * 1e9 : null;
        $target = (int) $settings['retention'];
        $reserve = $disk ? max(1e9, $disk['total'] * 0.05) : null;
        $available = $disk ? max(0, $disk['free'] - $reserve) : null;
        if ($available !== null && $allocation !== null) {
            $available = min($available, max(0, $allocation - $managed));
        }
        $budget = $disk === null ? null : max(0, $disk['free'] - $reserve + max(0, $managed - $protected));
        if ($budget !== null && $allocation !== null) {
            $budget = min($budget, max(0, $allocation - $protected));
        }
        $days = $budget !== null && $daily > 0 ? (int) floor($budget / $daily) : null;
        $required = $daily > 0 ? $daily * $target : null;
        $status = match (true) {
            ! $settings['configured'] => 'unconfigured',
            $disk === null => 'unknown',
            $available <= 0 => 'full',
            $days === null => 'unestimated',
            $days < $target => 'insufficient',
            default => 'estimated',
        };

        return [
            'status' => $status,
            'checkedAt' => now()->toIso8601String(), 'totalBytes' => $disk['total'] ?? null,
            'freeBytes' => $disk['free'] ?? null, 'reserveBytes' => $reserve,
            'managedBytes' => $managed, 'protectedBytes' => $protected, 'availableBytes' => $available,
            'budgetBytes' => $budget, 'dailyBytes' => $daily, 'targetDays' => $target,
            'estimatedDays' => $days, 'requiredBytes' => $required,
            'shortfallBytes' => $budget !== null && $required !== null ? max(0, $required - $budget) : null,
        ];
    }
}
