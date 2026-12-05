<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cleaning;

/** Analiza y limpia la versión actual de un conjunto. */
final class DatasetCleaner
{
    public static function analyze(int $actorId, array $dataset, int $threshold): int
    {
        $model = new Cleaning();
        $jobId = $model->start($actorId, $dataset['owner_id'], (int) $dataset['id'], (int) $dataset['version_id'], $threshold);
        self::guard($jobId, static fn (): mixed => PythonRunner::run(
            $jobId,
            ['operation' => 'analyze', 'threshold' => $threshold] + self::input($dataset),
            static fn (array $manifest): mixed => $model->saveAnalysis($jobId, $manifest),
        ));

        return $jobId;
    }

    /** @param array<int, array{action: string, value: ?string}> $decisions */
    public static function apply(int $actorId, array $job, array $dataset, array $findings, array $decisions): array
    {
        $model = new Cleaning();
        $model->confirm($actorId, $job, $decisions);
        $list = [];
        foreach ($findings as $finding) {
            $list[] = $decisions[$finding['id']] + [
                'type' => $finding['finding_type'],
                'column' => $finding['details']['column'] ?? null,
            ];
        }

        return self::guard((int) $job['id'], static fn (): array => PythonRunner::run(
            (int) $job['id'],
            ['operation' => 'apply', 'decisions' => $list] + self::input($dataset),
            static function (array $manifest, string $output) use ($model, $actorId, $job, $dataset): array {
                if (!is_file($output) || is_link($output)) {
                    throw PythonRunner::error('internal');
                }
                $info = FileInspector::inspect($output, 'csv', ',');
                if ($info['rows'] !== $manifest['rows'] || $info['columns'] !== $manifest['columns']) {
                    throw PythonRunner::error('internal');
                }
                $checksum = (string) hash_file('sha256', $output);
                $size = (int) filesize($output);
                $path = DatasetStorage::storeResult($dataset['owner_id'], $output, $checksum);
                try {
                    $name = preg_replace('/(_limpio)?\z/', '', pathinfo((string) $dataset['original_filename'], PATHINFO_FILENAME), 1);
                    $model->finish($actorId, $job, $info + [
                        'path' => $path, 'size' => $size, 'checksum' => $checksum, 'filename' => $name . '_limpio.csv',
                    ]);
                } catch (\Throwable $exception) {
                    DatasetStorage::discard($path);
                    throw $exception;
                }

                return $manifest;
            },
        ));
    }

    /** Archivo de la versión, tras comprobar que no ha cambiado. */
    public static function input(array $dataset): array
    {
        $file = DatasetStorage::file($dataset['storage_path']);
        if (!is_file($file) || hash_file('sha256', $file) !== $dataset['checksum_sha256']) {
            throw PythonRunner::error('damaged');
        }

        return [
            'input' => $file,
            'format' => $dataset['format_code'],
            'delimiter' => $dataset['profile']['delimiter'] ?? ',',
            'encoding' => $dataset['profile']['encoding'] ?? 'UTF-8',
            // Excel importado con varias hojas con datos: se usan todas, apiladas en una tabla.
            'combine_sheets' => !empty($dataset['profile']['combined']),
        ];
    }

    private static function guard(int $jobId, callable $work): mixed
    {
        try {
            return $work();
        } catch (\Throwable $exception) {
            $error = $exception instanceof ImportException ? $exception : PythonRunner::error('internal');
            (new Cleaning())->fail($jobId, $error);
            if ($error !== $exception) {
                error_log((string) $exception);
            }
            throw $error;
        }
    }
}
