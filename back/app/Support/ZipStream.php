<?php

namespace App\Support;

/**
 * Écrit une archive .zip au fil de l'eau (sans extension PHP « zip », sans tout charger en mémoire). Les fichiers sont stockés tels
 * quels, sans compression : les photos du site sont déjà compressées.
 */
final class ZipStream
{
    /** @var resource */
    private $out;

    private int $offset = 0;

    /** @var array<int, array{name: string, crc: int, size: int, offset: int, time: int, date: int}> */
    private array $entries = [];

    /** @param  resource  $out */
    public function __construct($out)
    {
        $this->out = $out;
    }

    public function addString(string $name, string $content): void
    {
        $this->add($name, hexdec(hash('crc32b', $content)), strlen($content), function () use ($content): void {
            $this->write($content);
        });
    }

    public function addFile(string $name, string $path): void
    {
        $size = filesize($path);
        $crc = hash_file('crc32b', $path);

        if ($size === false || $crc === false) {
            return;
        }

        $this->add($name, hexdec($crc), $size, function () use ($path): void {
            $handle = fopen($path, 'rb');

            if ($handle === false) {
                return;
            }

            while (! feof($handle)) {
                $chunk = fread($handle, 1 << 20);

                if ($chunk !== false && $chunk !== '') {
                    $this->write($chunk);
                }
            }

            fclose($handle);
        });
    }

    /**
     * La taille exacte de l'archive finale (entrées stockées sans compression) : de quoi annoncer `Content-Length` avant d'écrire le moindre
     * octet, pour que le navigateur montre une vraie progression et le temps restant.
     *
     * @param  array<string, int>  $sizes  nom de l'entrée => taille de son contenu en octets
     */
    public static function totalSize(array $sizes): int
    {
        $total = 22; // fin d'archive

        foreach ($sizes as $name => $size) {
            $length = strlen(str_replace('\\', '/', (string) $name));
            $total += 30 + $length + $size + 46 + $length; // en-tête local + contenu + entrée de l'index
        }

        return $total;
    }

    /** Écrit l'index de fin : l'archive est alors complète. */
    public function finish(): void
    {
        $start = $this->offset;

        foreach ($this->entries as $e) {
            $this->write(pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0x0800, 0, $e['time'], $e['date'], $e['crc'], $e['size'], $e['size'], strlen($e['name']), 0, 0, 0, 0, 0, $e['offset']).$e['name']);
        }

        $this->write(pack('VvvvvVVv', 0x06054B50, 0, 0, count($this->entries), count($this->entries), $this->offset - $start, $start, 0));
    }

    private function add(string $name, int $crc, int $size, callable $body): void
    {
        $name = str_replace('\\', '/', $name);
        $time = (int) date('G') << 11 | (int) date('i') << 5 | (int) (date('s') / 2);
        $date = ((int) date('Y') - 1980) << 9 | (int) date('n') << 5 | (int) date('j');

        $this->entries[] = ['name' => $name, 'crc' => $crc, 'size' => $size, 'offset' => $this->offset, 'time' => $time, 'date' => $date];
        // 0x0800 : le nom est en UTF-8.
        $this->write(pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, 0, $time, $date, $crc, $size, $size, strlen($name), 0).$name);
        $body();
    }

    private function write(string $data): void
    {
        fwrite($this->out, $data);
        $this->offset += strlen($data);
    }
}
