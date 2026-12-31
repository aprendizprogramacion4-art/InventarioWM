<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

class InventoryReportXlsxExporter
{
    /**
     * Build a formatted XLSX workbook from the supplied product collection.
     *
     * @param  Collection<int, Product>  $products
     */
    public function build(Collection $products, ?string $company = null): string
    {
        $totalStock = 0;
        $totalInventoryValue = 0.0;
        $totalSalesValue = 0.0;
        $productRows = '';

        foreach ($products as $index => $product) {
            $stock = (int) $product->stock;
            $minimumStock = (int) $product->minimum_stock;
            $buyPrice = (float) $product->buy_price;
            $salePrice = (float) $product->sale_price;
            $inventoryValue = $stock * $buyPrice;
            $potentialSalesValue = $stock * $salePrice;

            $totalStock += $stock;
            $totalInventoryValue += $inventoryValue;
            $totalSalesValue += $potentialSalesValue;

            [$status, $statusStyle] = match (true) {
                $stock <= 0 => ['Agotado', 15],
                $stock <= $minimumStock => ['Stock bajo', 14],
                default => ['Disponible', 13],
            };

            $baseStyle = $index % 2 === 0 ? 7 : 8;
            $numberStyle = $index % 2 === 0 ? 9 : 10;
            $currencyStyle = $index % 2 === 0 ? 11 : 12;
            $rowNumber = 7 + $index;

            $productRows .= '<row r="'.$rowNumber.'" ht="22" customHeight="1">'
                .$this->xlsxTextCell('A'.$rowNumber, (string) ($product->sku ?? ''), $baseStyle)
                .$this->xlsxTextCell('B'.$rowNumber, (string) $product->name, $baseStyle)
                .$this->xlsxTextCell('C'.$rowNumber, (string) $product->category, $baseStyle)
                .$this->xlsxTextCell('D'.$rowNumber, (string) ($product->supplier?->name ?? 'Sin proveedor'), $baseStyle)
                .$this->xlsxNumberCell('E'.$rowNumber, $stock, $numberStyle)
                .$this->xlsxNumberCell('F'.$rowNumber, $minimumStock, $numberStyle)
                .$this->xlsxNumberCell('G'.$rowNumber, $buyPrice, $currencyStyle)
                .$this->xlsxNumberCell('H'.$rowNumber, $salePrice, $currencyStyle)
                .$this->xlsxNumberCell('I'.$rowNumber, $inventoryValue, $currencyStyle)
                .$this->xlsxNumberCell('J'.$rowNumber, $potentialSalesValue, $currencyStyle)
                .$this->xlsxTextCell('K'.$rowNumber, $status, $statusStyle)
                .'</row>';
        }

        $productCount = $products->count();
        $lastDataRow = 6 + $productCount;
        $totalRow = 7 + $productCount;
        $lastRow = $totalRow;
        $generatedAt = now()->format('d/m/Y H:i');
        $sheetRows = '';

        $sheetRows .= '<row r="1" ht="34" customHeight="1">'
            .$this->xlsxTextCell('A1', ($company ?: 'INVENTARIO WM').' | REPORTE GENERAL', 1)
            .'</row>';
        $sheetRows .= '<row r="2" ht="23" customHeight="1">'
            .$this->xlsxTextCell('A2', 'Control de existencias, costos, valoración comercial y alertas de stock', 2)
            .'</row>';
        $sheetRows .= '<row r="3" ht="10" customHeight="1"/>';
        $sheetRows .= '<row r="4" ht="27" customHeight="1">'
            .$this->xlsxTextCell('A4', 'Generado', 3)
            .$this->xlsxTextCell('B4', $generatedAt, 4)
            .$this->xlsxTextCell('D4', 'Productos', 3)
            .$this->xlsxNumberCell('E4', $productCount, 4)
            .$this->xlsxTextCell('G4', 'Unidades', 3)
            .$this->xlsxNumberCell('H4', $totalStock, 4)
            .$this->xlsxTextCell('J4', 'Costo del inventario', 3)
            .$this->xlsxNumberCell('K4', $totalInventoryValue, 5)
            .'</row>';
        $sheetRows .= '<row r="5" ht="10" customHeight="1"/>';
        $sheetRows .= '<row r="6" ht="38" customHeight="1">';
        foreach ([
            'SKU',
            'Producto',
            'Categoría',
            'Proveedor',
            'Existencias actuales',
            'Stock mínimo',
            'Costo unitario (COP)',
            'Precio de venta (COP)',
            'Valor del inventario (COP)',
            'Valor potencial de venta (COP)',
            'Estado del stock',
        ] as $index => $header) {
            $column = chr(65 + $index);
            $sheetRows .= $this->xlsxTextCell($column.'6', $header, 6);
        }
        $sheetRows .= '</row>';

        $sheetRows .= $productRows;
        $sheetRows .= '<row r="'.$totalRow.'" ht="27" customHeight="1">'
            .$this->xlsxTextCell('A'.$totalRow, 'TOTALES DEL INVENTARIO', 16)
            .$this->xlsxNumberCell('E'.$totalRow, $totalStock, 17)
            .$this->xlsxTextCell('F'.$totalRow, '—', 16)
            .$this->xlsxTextCell('G'.$totalRow, '—', 16)
            .$this->xlsxTextCell('H'.$totalRow, '—', 16)
            .$this->xlsxNumberCell('I'.$totalRow, $totalInventoryValue, 18)
            .$this->xlsxNumberCell('J'.$totalRow, $totalSalesValue, 18)
            .$this->xlsxTextCell('K'.$totalRow, $productCount.' productos', 16)
            .'</row>';

        $widths = [14, 30, 18, 24, 17, 15, 20, 21, 23, 26, 19];
        $columns = '';
        foreach ($widths as $index => $width) {
            $columnNumber = $index + 1;
            $columns .= '<col min="'.$columnNumber.'" max="'.$columnNumber.'" width="'.$width.'" customWidth="1"/>';
        }

        $autoFilter = $productCount > 0
            ? '<autoFilter ref="A6:K'.$lastDataRow.'"/>'
            : '';

        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<dimension ref="A1:K'.$lastRow.'"/>'
            .'<sheetViews><sheetView showGridLines="0" workbookViewId="0">'
            .'<pane ySplit="6" topLeftCell="A7" activePane="bottomLeft" state="frozen"/>'
            .'<selection pane="bottomLeft" activeCell="A7" sqref="A7"/>'
            .'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="19"/>'
            .'<cols>'.$columns.'</cols>'
            .'<sheetData>'.$sheetRows.'</sheetData>'
            .$autoFilter
            .'<mergeCells count="3"><mergeCell ref="A1:K1"/><mergeCell ref="A2:K2"/>'
            .'<mergeCell ref="A'.$totalRow.':D'.$totalRow.'"/></mergeCells>'
            .'<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            .'<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            .'</worksheet>';

        return $this->workbook($worksheet);
    }

    public function losses(array $losses, string $period): string
    {
        $rows = [
            ['Inventario WM', 'Pérdidas COP', $period],
            ['Causa', 'Unidades', 'Valor COP', 'Unid. estimadas', 'Sin costo positivo'],
            ...$losses,
            ['Total', array_sum(array_column($losses, 1)), array_sum(array_column($losses, 2)),
                array_sum(array_column($losses, 3)), array_sum(array_column($losses, 4))],
            ['Estimadas', 'Usan el costo actual al faltar el registro histórico.'],
        ];
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols><col min="1" max="5" width="26" customWidth="1"/></cols><sheetData>';
        foreach ($rows as $i => $row) {
            $xml .= '<row r="'.($i + 1).'" ht="24" customHeight="1">';
            foreach ($row as $col => $value) {
                $address = chr(65 + $col).($i + 1);
                $xml .= is_string($value) ? $this->xlsxTextCell($address, $value, $i < 2 ? 5 : 7)
                    : $this->xlsxNumberCell($address, $value, $col === 2 ? 11 : 9);
            }
            $xml .= '</row>';
        }

        return $this->workbook($xml.'</sheetData></worksheet>');
    }

    public function productTemplate(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" state="frozen"/></sheetView></sheetViews>'
            .'<cols><col min="1" max="1" width="24" style="19" customWidth="1"/>'
            .'<col min="2" max="3" width="34" customWidth="1"/><col min="4" max="5" width="21" customWidth="1"/></cols>'
            .'<sheetData><row r="1" ht="30" customHeight="1">';
        foreach (ProductWorkbook::HEADERS as $index => $header) {
            $xml .= $this->xlsxTextCell(chr(65 + $index).'1', $header, 6);
        }
        $xml .= '</row></sheetData><dataValidations count="1">'
            .'<dataValidation type="whole" operator="between" showErrorMessage="1" error="Escribe un entero entre 0 y 1000000" sqref="D2:E501">'
            .'<formula1>0</formula1><formula2>1000000</formula2></dataValidation></dataValidations></worksheet>';

        return $this->workbook($xml);
    }

    private function workbook(string $worksheet): string
    {
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
                .'</Relationships>',
            'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
                .'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
                .'xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
                .'<dc:title>Inventario WM - Reporte general</dc:title><dc:creator>Inventario WM</dc:creator>'
                .'<dc:description>Existencias, costos, valoración comercial y alertas de stock</dc:description>'
                .'<dcterms:created xsi:type="dcterms:W3CDTF">'.now()->toIso8601String().'</dcterms:created>'
                .'</cp:coreProperties>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Inventario" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'xl/styles.xml' => $this->xlsxStyles(),
            'xl/worksheets/sheet1.xml' => $worksheet,
        ];

        $xlsx = $this->createStoredZip($files);

        return $xlsx;
    }

    private function xlsxStyles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;$&quot; #,##0.00"/></numFmts>'
            .'<fonts count="12">'
            .'<font><sz val="10"/><name val="Aptos"/><color rgb="FF20262E"/></font>'
            .'<font><b/><sz val="18"/><name val="Aptos Display"/><color rgb="FFFFFFFF"/></font>'
            .'<font><i/><sz val="10"/><name val="Aptos"/><color rgb="FFD1D5DB"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF6B7280"/></font>'
            .'<font><b/><sz val="10"/><name val="Aptos"/><color rgb="FF252A31"/></font>'
            .'<font><b/><sz val="10"/><name val="Aptos"/><color rgb="FFF97316"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FFFFFFFF"/></font>'
            .'<font><sz val="10"/><name val="Aptos"/><color rgb="FF252A31"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF166534"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF92400E"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF991B1B"/></font>'
            .'<font><b/><sz val="10"/><name val="Aptos"/><color rgb="FFFFFFFF"/></font>'
            .'</fonts>'
            .'<fills count="10">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF252A31"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF343B45"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF3F4F6"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF7F8FA"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FFE5E7EB"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="medium"><color rgb="FFF97316"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="20">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="5" fillId="4" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
            .'<xf numFmtId="0" fontId="6" fillId="3" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="7" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="7" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="8" fillId="7" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="9" fillId="8" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="10" fillId="9" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="11" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="0" fontId="11" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="11" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private function xlsxTextCell(string $address, string $value, int $style): string
    {
        return '<c r="'.$address.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'
            .$this->escapeXml($value).'</t></is></c>';
    }

    private function xlsxNumberCell(string $address, int|float $value, int $style): string
    {
        return '<c r="'.$address.'" s="'.$style.'"><v>'.number_format((float) $value, 2, '.', '').'</v></c>';
    }

    private function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * Create a standards-compliant ZIP package using the ZIP "store" method.
     * XLSX is an Open XML package, so no compression extension is required.
     *
     * @param  array<string, string>  $files
     */
    private function createStoredZip(array $files): string
    {
        $archive = '';
        $centralDirectory = '';
        $fileCount = count($files);

        $time = ((int) date('H') << 11) | ((int) date('i') << 5) | (int) floor(((int) date('s')) / 2);
        $date = (((int) date('Y') - 1980) << 9) | ((int) date('m') << 5) | (int) date('d');

        foreach ($files as $name => $contents) {
            $nameLength = strlen($name);
            $size = strlen($contents);
            $crc = (int) hexdec(hash('crc32b', $contents));
            $offset = strlen($archive);

            $archive .= pack(
                'VvvvvvVVVvv',
                0x04034B50,
                20,
                0,
                0,
                $time,
                $date,
                $crc,
                $size,
                $size,
                $nameLength,
                0
            ).$name.$contents;

            $centralDirectory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0,
                0,
                $time,
                $date,
                $crc,
                $size,
                $size,
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $offset
            ).$name;
        }

        $centralOffset = strlen($archive);
        $centralSize = strlen($centralDirectory);

        return $archive.$centralDirectory.pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $fileCount,
            $fileCount,
            $centralSize,
            $centralOffset,
            0
        );
    }
}
