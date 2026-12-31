<?php

namespace App\Services;

use DOMDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ProductWorkbook
{
    public const HEADERS = ['SKU', 'Nombre', 'Categoría', 'Cantidad inicial', 'Mínimo'];

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }

    private function xml(WorkbookParts $zip, string $name): DOMDocument
    {
        $data = $zip->read($name);
        $doc = new DOMDocument;
        if (! $data || str_contains($data, "\0") || stripos($data, '<!DOCTYPE') !== false
            || ! @$doc->loadXML($data, LIBXML_NONET | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0)) || $doc->doctype) {
            $this->reject('No se pudo leer el contenido del archivo Excel.');
        }

        return $doc;
    }

    public function read(UploadedFile $file): string
    {
        if (! class_exists(DOMDocument::class)) {
            $this->reject('Activa DOM en PHP o pega las celdas desde Excel.');
        }
        $zip = new WorkbookParts($file->get());

        $strings = [];
        if ($zip->has('xl/sharedStrings.xml')) {
            foreach ($this->xml($zip, 'xl/sharedStrings.xml')->getElementsByTagName('si') as $item) {
                $strings[] = $item->textContent;
            }
        }
        $sheet = $this->xml($zip, 'xl/worksheets/sheet1.xml');
        $rows = [];
        foreach ($sheet->getElementsByTagName('row') as $row) {
            $cells = [];
            foreach ($row->getElementsByTagName('c') as $cell) {
                $ref = $cell->getAttribute('r');
                if ($cell->getElementsByTagName('f')->length) {
                    $this->reject("Celda {$ref}: pega solo valores, sin fórmulas.");
                }
                $type = $cell->getAttribute('t');
                $value = $type === 'inlineStr' ? $cell->textContent : $cell->getElementsByTagName('v')->item(0)?->textContent;
                if ($value === null || $value === '') {
                    continue;
                }
                if ($type === 's' && ctype_digit($value)) {
                    $value = $strings[(int) $value] ?? null;
                } elseif (! in_array($type, ['', 'n', 'inlineStr', 'str'], true)) {
                    $this->reject("Celda {$ref}: usa números enteros o texto.");
                }
                if (! preg_match('/^([A-E])[1-9][0-9]*$/D', $ref, $match) || isset($cells[$match[1]])
                    || $value === null || preg_match('/\R|\t/u', $value) || strlen($value) > 600) {
                    $this->reject("Revisa la celda {$ref}. Usa las columnas A a E sin saltos de línea.");
                }
                $cells[$match[1]] = trim($value);
            }
            if (! $cells) {
                continue;
            }
            if (count($cells) !== 5) {
                $this->reject('Completa las cinco columnas en la fila '.$row->getAttribute('r').'.');
            }
            ksort($cells);
            $rows[] = implode("\t", $cells);
            if (count($rows) === 1 && array_values($cells) === self::HEADERS) {
                array_pop($rows);

                continue;
            }
            if (count($rows) > 500) {
                $this->reject('El archivo admite hasta 500 productos por importación.');
            }
        }
        if (! $rows) {
            $this->reject('La hoja no contiene productos.');
        }

        return implode("\n", $rows);
    }
}
