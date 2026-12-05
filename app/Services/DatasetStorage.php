<?php

declare(strict_types=1);

namespace App\Services;

/** Archivos privados de los conjuntos, dentro de storage/. */
final class DatasetStorage
{
    /**
     * Guarda un archivo subido, o sacado de un ZIP ($uploaded false), comprueba la copia y devuelve su ruta relativa.
     */
    public static function store(int $ownerId, string $temporary, string $format, string $checksum, bool $uploaded = true): string
    {
        return self::keep("uploads/$ownerId/" . bin2hex(random_bytes(16)) . ".$format", $temporary, $checksum, $uploaded);
    }

    /** Igual que store(), para un documento. */
    public static function storeDocument(int $ownerId, string $temporary, string $format, string $checksum, bool $uploaded = true): string
    {
        return self::keep("documents/$ownerId/" . bin2hex(random_bytes(16)) . ".$format", $temporary, $checksum, $uploaded);
    }

    private static function keep(string $path, string $temporary, string $checksum, bool $uploaded): string
    {
        $file = self::file($path);
        if (!is_dir(dirname(dirname($file))) && !@mkdir(dirname(dirname($file)), 0770) && !is_dir(dirname(dirname($file)))) {
            throw new \RuntimeException('No se pudo crear la carpeta privada de archivos.');
        }
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0770) && !is_dir(dirname($file))) {
            throw new \RuntimeException('No se pudo crear la carpeta privada de archivos.');
        }
        if (!($uploaded ? @move_uploaded_file($temporary, $file) : @rename($temporary, $file))) {
            throw new \RuntimeException('No se pudo guardar el archivo subido.');
        }
        @chmod($file, 0660);
        if (hash_file('sha256', $file) !== $checksum) {
            self::discard($path);
            throw new \RuntimeException('La copia guardada no coincide con el archivo subido.');
        }

        return $path;
    }

    /** Guarda el resultado de una limpieza y devuelve su ruta relativa. */
    public static function storeResult(int $ownerId, string $source, string $checksum): string
    {
        $path = "uploads/$ownerId/" . bin2hex(random_bytes(16)) . '.csv';
        $file = self::file($path);
        if (!@rename($source, $file)) {
            throw new \RuntimeException('No se pudo guardar el resultado.');
        }
        @chmod($file, 0660);
        if (hash_file('sha256', $file) !== $checksum) {
            self::discard($path);
            throw new \RuntimeException('El resultado guardado no coincide.');
        }

        return $path;
    }

    /** Guarda la imagen de un gráfico y devuelve su ruta relativa. */
    public static function storeImage(int $ownerId, string $source, string $checksum): string
    {
        $path = "visualizations/$ownerId/" . bin2hex(random_bytes(16)) . '.png';
        $file = self::file($path);
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0770) && !is_dir(dirname($file))) {
            throw new \RuntimeException('No se pudo crear la carpeta privada de gráficos.');
        }
        if (!@rename($source, $file)) {
            throw new \RuntimeException('No se pudo guardar el gráfico.');
        }
        @chmod($file, 0660);
        if (hash_file('sha256', $file) !== $checksum) {
            self::discard($path);
            throw new \RuntimeException('El gráfico guardado no coincide.');
        }

        return $path;
    }

    /** Quita un archivo que ningún conjunto ha llegado a usar. */
    public static function discard(string $path): void
    {
        $file = self::file($path);
        if (is_file($file) && !@unlink($file)) {
            error_log("No se pudo quitar $path");
        }
    }

    public static function file(string $path): string
    {
        if (!preg_match('#\A(uploads/\d+/[0-9a-f]{32}\.(csv|xlsx?|json|xml|sql)|visualizations/\d+/[0-9a-f]{32}\.png'
            . '|documents/\d+/[0-9a-f]{32}\.(pdf|txt|md|py|ipynb))\z#', $path)) {
            throw new \InvalidArgumentException('Ruta de archivo no válida.');
        }

        return dirname(__DIR__, 2) . '/storage/' . $path;
    }
}
