<?php

declare(strict_types=1);

namespace App\Support;

use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CsvDownload
{
    /** @param iterable<array<scalar|null>> $rows */
    public static function make(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            foreach ((function () use ($headers, $rows): Generator {
                yield $headers;
                yield from $rows;
            })() as $row) {
                $safe = array_map(function ($value): string {
                    $value = (string) ($value ?? '');

                    return preg_match('/^[=+\-@]/', mb_ltrim($value)) === 1 || preg_match('/^[\t\r\n]/', $value) === 1 ? "'".$value : $value;
                }, $row);
                fputcsv($stream, $safe, ',', '"', '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
