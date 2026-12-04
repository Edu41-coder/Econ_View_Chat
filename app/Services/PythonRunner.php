<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Lang;

/** Ejecuta un programa de Python (limpieza, gráficos o contexto del chat) en una carpeta privada que se borra al terminar. */
final class PythonRunner
{
    private const MEMORY_MB = 2048;
    private const MAX_MANIFEST = 4 * 1024 * 1024;

    /**
     * @param callable(array<string, mixed>, string): mixed $onSuccess Recibe el manifiesto y la ruta del resultado.
     */
    public static function run(int $jobId, array $request, callable $onSuccess, string $program = 'clean'): mixed
    {
        $output = ['clean' => 'output.csv', 'chart' => 'output.png', 'context' => 'output.csv'][$program];
        $directory = dirname(__DIR__, 2) . "/storage/jobs/$jobId-" . bin2hex(random_bytes(6));
        if (!@mkdir($directory, 0700)) {
            throw new \RuntimeException('No se pudo crear la carpeta del trabajo.');
        }
        $timeout = max(5, (int) Config::get('app.python_timeout'));
        try {
            $request += [
                'timeout' => $timeout,
                'memory_mb' => self::MEMORY_MB,
                'output_mb' => 200,
                'max_rows' => (int) Config::get('app.max_import_rows'),
                'max_columns' => FileInspector::MAX_COLUMNS,
            ];
            file_put_contents("$directory/request.json", json_encode($request, JSON_THROW_ON_ERROR));
            self::execute($directory, $timeout, $program);

            return $onSuccess(self::manifest("$directory/manifest.json"), "$directory/$output");
        } finally {
            self::remove($directory);
        }
    }

    /** Borra la carpeta del trabajo, sin seguir enlaces. */
    private static function remove(string $directory): void
    {
        foreach (array_diff(@scandir($directory) ?: [], ['.', '..']) as $name) {
            $path = "$directory/$name";
            if (is_dir($path) && !is_link($path)) {
                self::remove($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }

    private static function execute(string $directory, int $timeout, string $program): void
    {
        set_time_limit($timeout + 60);
        $process = proc_open(
            [(string) Config::get('app.python_binary'), '-I', '-B', dirname(__DIR__) . "/Python/$program.py", $directory],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            $directory,
            // Entorno limpio: las bibliotecas de XAMPP no sirven para Python.
            ['PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8', 'HOME' => $directory, 'MPLCONFIGDIR' => $directory,
                'OPENBLAS_NUM_THREADS' => '1'],
        );
        if ($process === false) {
            throw self::error('python');
        }
        $end = microtime(true) + $timeout;
        do {
            usleep(50000);
            $status = proc_get_status($process);
            if ($status['running'] && microtime(true) > $end) {
                proc_terminate($process, 9);
                proc_close($process);
                throw self::error('timeout');
            }
        } while ($status['running']);
        proc_close($process);
        if ($status['exitcode'] !== 0) {
            throw self::error($status['exitcode'] === 127 ? 'python' : 'internal');
        }
    }

    private static function manifest(string $file): array
    {
        $size = is_file($file) ? filesize($file) : false;
        $data = $size === false || $size > self::MAX_MANIFEST ? null : json_decode((string) file_get_contents($file), true);
        if (!is_array($data)) {
            throw self::error('internal');
        }
        if (isset($data['error'])) {
            $known = ['library', 'too_large', 'empty', 'nothing_left', 'not_numeric', 'matplotlib', 'too_many', 'no_data', 'content', 'no_table'];
            if ($data['error'] === 'internal') {
                error_log('Python: ' . preg_replace('/\W/', '', (string) ($data['kind'] ?? '')));
            }
            throw self::error(in_array($data['error'], $known, true) ? $data['error'] : 'internal');
        }
        foreach (['rows', 'columns'] as $key) {
            if (!is_int($data[$key] ?? null) || $data[$key] < 1) {
                throw self::error('internal');
            }
        }

        return $data;
    }

    public static function error(string $code): ImportException
    {
        return new ImportException($code, Lang::get("cleaning.error.$code"));
    }
}
