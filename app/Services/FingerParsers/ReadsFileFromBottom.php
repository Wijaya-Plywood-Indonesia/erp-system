<?php

namespace App\Services\FingerParsers;

use Generator;

trait ReadsFileFromBottom
{
    /**
     * Membaca baris file dari bawah ke atas menggunakan chunked fseek
     * agar hemat RAM untuk file log berukuran besar.
     *
     * @return Generator<int, string>
     */
    protected function readLinesFromBottom(string $absolutePath, int $chunkSize = 65536): Generator
    {
        $handle = fopen($absolutePath, 'rb');

        if (! $handle) {
            return;
        }

        try {
            fseek($handle, 0, SEEK_END);
            $position = ftell($handle);
            $buffer = '';

            while ($position > 0) {
                $readSize = min($chunkSize, $position);
                $position -= $readSize;
                fseek($handle, $position, SEEK_SET);

                $chunk = fread($handle, $readSize);
                if ($chunk === false) {
                    break;
                }

                $buffer = $chunk.$buffer;
                $lines = explode("\n", $buffer);

                // Elemen pertama mungkin terpotong di tengah baris, simpan untuk chunk berikutnya.
                $buffer = array_shift($lines);

                for ($i = count($lines) - 1; $i >= 0; $i--) {
                    yield $lines[$i];
                }
            }

            if ($buffer !== '') {
                yield $buffer;
            }
        } finally {
            fclose($handle);
        }
    }
}
