<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Read only the two required XLSX parts, without extracting any paths to disk. */
class WorkbookParts
{
    private const LIMIT = 2097152;

    private array $parts = [];

    public function __construct(private readonly string $bytes)
    {
        $end = strrpos($bytes, "PK\x05\x06");
        if ($end === false || $end + 22 > strlen($bytes) || strlen($bytes) > self::LIMIT) {
            $this->invalid();
        }
        $dir = unpack('vdisk/vstart/vcount/vtotal/Vsize/Voffset/vcomment', $bytes, $end + 4);
        $pos = $dir['offset'];
        if ($dir['disk'] || $dir['start'] || $dir['count'] !== $dir['total'] || $dir['count'] > 512
            || $pos + $dir['size'] !== $end || $end + 22 + $dir['comment'] !== strlen($bytes)) {
            $this->invalid();
        }

        for ($i = 0; $i < $dir['count']; $i++) {
            if ($pos + 46 > $end || unpack('Vvalue', $bytes, $pos)['value'] !== 0x02014B50) {
                $this->invalid();
            }
            $entry = unpack('vflags/vmethod/x4/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/x8/Voffset', $bytes, $pos + 8);
            $name = substr($bytes, $pos + 46, $entry['name']);
            $pos += 46 + $entry['name'] + $entry['extra'] + $entry['comment'];
            if (preg_match('~^xl/worksheets/sheet[0-9]+\.xml$~', $name) && $name !== 'xl/worksheets/sheet1.xml') {
                throw ValidationException::withMessages(['workbook' => 'Usa un libro con una sola hoja de productos.']);
            }
            if (! in_array($name, ['xl/sharedStrings.xml', 'xl/worksheets/sheet1.xml'], true)) {
                continue;
            }
            if (isset($this->parts[$name]) || ($entry['flags'] & 1) || $entry['size'] > self::LIMIT
                || $entry['offset'] + 30 > $dir['offset']) {
                $this->invalid();
            }
            $this->parts[$name] = $entry + ['end' => $dir['offset']];
        }
        if ($pos !== $end) {
            $this->invalid();
        }
    }

    public function has(string $name): bool
    {
        return isset($this->parts[$name]);
    }

    public function read(string $name): string
    {
        $entry = $this->parts[$name] ?? $this->invalid();
        $pos = $entry['offset'];
        $local = unpack('Vsignature/x2/vflags/vmethod/x16/vname/vextra', $this->bytes, $pos);
        $start = $pos + 30 + $local['name'] + $local['extra'];
        if ($local['signature'] !== 0x04034B50 || $local['method'] !== $entry['method']
            || ($local['flags'] & 1) || substr($this->bytes, $pos + 30, $local['name']) !== $name
            || $start + $entry['packed'] > $entry['end']) {
            $this->invalid();
        }
        $raw = substr($this->bytes, $start, $entry['packed']);
        $xml = match ($entry['method']) {
            0 => $raw,
            8 => function_exists('gzinflate') ? @gzinflate($raw, self::LIMIT) : false,
            default => false,
        };
        if ($xml === false || $entry['size'] !== strlen($xml) || $entry['crc'] !== crc32($xml)) {
            $this->invalid();
        }

        return $xml;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['workbook' => 'Revisa el archivo .xlsx. Usa un libro sin contraseña, con una hoja de hasta 2 MB y compresión estándar.']);
    }
}
