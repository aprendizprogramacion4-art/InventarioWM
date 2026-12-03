<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(): View
    {
        return view('reports.index', [
            'categories' => Product::selectRaw('category, COUNT(*) as product_count, SUM(stock) as units, ROUND(AVG(sale_price), 2) as average_price')
                ->groupBy('category')->orderBy('category')->get(),
            'movements' => InventoryMovement::query()
                ->selectRaw("product_id, SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END) as entries, SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END) as exits")
                ->with('product:id,name,sale_price')->groupBy('product_id')->orderByDesc('product_id')->limit(20)->get(),
            'totalEntries' => InventoryMovement::where('type', 'entry')->sum('quantity'),
            'totalExits' => InventoryMovement::where('type', 'exit')->sum('quantity'),
        ]);
    }

    /**
     * Download a styled Excel-compatible SpreadsheetML workbook.
     * This avoids requiring extra PHP packages or extensions in Codespaces.
     */
    public function excel(): Response
    {
        $products = Product::with('supplier:id,name')
            ->orderBy('category')
            ->orderBy('name')
            ->get(['sku', 'name', 'category', 'supplier_id', 'stock', 'minimum_stock', 'buy_price', 'sale_price']);

        $totalStock = 0;
        $totalInventoryValue = 0.0;
        $totalSalesValue = 0.0;

        $rows = '';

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
                $stock <= 0 => ['Agotado', 'StatusEmpty'],
                $stock <= $minimumStock => ['Stock bajo', 'StatusLow'],
                default => ['Disponible', 'StatusAvailable'],
            };

            $bodyStyle = $index % 2 === 0 ? 'Body' : 'BodyAlt';
            $numberStyle = $index % 2 === 0 ? 'Number' : 'NumberAlt';
            $currencyStyle = $index % 2 === 0 ? 'Currency' : 'CurrencyAlt';

            $rows .= '<Row ss:Height="22">'
                .$this->xmlCell((string) ($product->sku ?? ''), $bodyStyle)
                .$this->xmlCell((string) $product->name, $bodyStyle)
                .$this->xmlCell((string) $product->category, $bodyStyle)
                .$this->xmlCell((string) ($product->supplier?->name ?? 'Sin proveedor'), $bodyStyle)
                .$this->xmlNumber($stock, $numberStyle)
                .$this->xmlNumber($minimumStock, $numberStyle)
                .$this->xmlNumber($buyPrice, $currencyStyle)
                .$this->xmlNumber($salePrice, $currencyStyle)
                .$this->xmlNumber($inventoryValue, $currencyStyle)
                .$this->xmlNumber($potentialSalesValue, $currencyStyle)
                .$this->xmlCell($status, $statusStyle)
                .'</Row>';
        }

        $productCount = $products->count();
        $lastDataRow = 6 + $productCount;
        $expandedRows = 7 + $productCount;
        $generatedAt = now()->format('d/m/Y H:i');

        $filter = $productCount > 0
            ? '<AutoFilter x:Range="R6C1:R'.$lastDataRow.'C11" xmlns="urn:schemas-microsoft-com:office:excel"/>'
            : '';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" '
            .'xmlns:o="urn:schemas-microsoft-com:office:office" '
            .'xmlns:x="urn:schemas-microsoft-com:office:excel" '
            .'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" '
            .'xmlns:html="http://www.w3.org/TR/REC-html40">';
        $xml .= '<DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">'
            .'<Title>Inventario WM - Reporte general</Title>'
            .'<Subject>Existencias, costos y valoración del inventario</Subject>'
            .'<Author>Inventario WM</Author>'
            .'<Created>'.now()->toIso8601String().'</Created>'
            .'</DocumentProperties>';

        $xml .= '<Styles>'
            .'<Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Color="#20262E"/>'
            .'<Interior ss:Color="#FFFFFF" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="Title"><Alignment ss:Vertical="Center" ss:Horizontal="Left"/>'
            .'<Font ss:FontName="Aptos Display" ss:Size="18" ss:Bold="1" ss:Color="#FFFFFF"/>'
            .'<Interior ss:Color="#252A31" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="Subtitle"><Alignment ss:Vertical="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Italic="1" ss:Color="#D1D5DB"/>'
            .'<Interior ss:Color="#252A31" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="MetaLabel"><Alignment ss:Vertical="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="9" ss:Bold="1" ss:Color="#6B7280"/>'
            .'<Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="MetaValue"><Alignment ss:Vertical="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Bold="1" ss:Color="#252A31"/>'
            .'<Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="MetaCurrency"><Alignment ss:Vertical="Center" ss:Horizontal="Right"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Bold="1" ss:Color="#F97316"/>'
            .'<Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/>'
            .'<NumberFormat ss:Format="&quot;$&quot; #,##0.00"/></Style>'
            .'<Style ss:ID="Header"><Alignment ss:Vertical="Center" ss:Horizontal="Center" ss:WrapText="1"/>'
            .'<Font ss:FontName="Aptos" ss:Size="9" ss:Bold="1" ss:Color="#FFFFFF"/>'
            .'<Interior ss:Color="#343B45" ss:Pattern="Solid"/>'
            .'<Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#F97316"/></Borders></Style>'
            .'<Style ss:ID="Body"><Alignment ss:Vertical="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Color="#252A31"/>'
            .'<Interior ss:Color="#FFFFFF" ss:Pattern="Solid"/>'
            .'<Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="0.5" ss:Color="#E5E7EB"/></Borders></Style>'
            .'<Style ss:ID="BodyAlt"><Alignment ss:Vertical="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Color="#252A31"/>'
            .'<Interior ss:Color="#F7F8FA" ss:Pattern="Solid"/>'
            .'<Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="0.5" ss:Color="#E5E7EB"/></Borders></Style>'
            .'<Style ss:ID="Number" ss:Parent="Body"><Alignment ss:Vertical="Center" ss:Horizontal="Center"/></Style>'
            .'<Style ss:ID="NumberAlt" ss:Parent="BodyAlt"><Alignment ss:Vertical="Center" ss:Horizontal="Center"/></Style>'
            .'<Style ss:ID="Currency" ss:Parent="Body"><Alignment ss:Vertical="Center" ss:Horizontal="Right"/>'
            .'<NumberFormat ss:Format="&quot;$&quot; #,##0.00"/></Style>'
            .'<Style ss:ID="CurrencyAlt" ss:Parent="BodyAlt"><Alignment ss:Vertical="Center" ss:Horizontal="Right"/>'
            .'<NumberFormat ss:Format="&quot;$&quot; #,##0.00"/></Style>'
            .'<Style ss:ID="StatusAvailable"><Alignment ss:Vertical="Center" ss:Horizontal="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="9" ss:Bold="1" ss:Color="#166534"/>'
            .'<Interior ss:Color="#DCFCE7" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="StatusLow"><Alignment ss:Vertical="Center" ss:Horizontal="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="9" ss:Bold="1" ss:Color="#92400E"/>'
            .'<Interior ss:Color="#FEF3C7" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="StatusEmpty"><Alignment ss:Vertical="Center" ss:Horizontal="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="9" ss:Bold="1" ss:Color="#991B1B"/>'
            .'<Interior ss:Color="#FEE2E2" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="TotalLabel"><Alignment ss:Vertical="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>'
            .'<Interior ss:Color="#252A31" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="TotalNumber"><Alignment ss:Vertical="Center" ss:Horizontal="Center"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>'
            .'<Interior ss:Color="#252A31" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="TotalCurrency"><Alignment ss:Vertical="Center" ss:Horizontal="Right"/>'
            .'<Font ss:FontName="Aptos" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>'
            .'<Interior ss:Color="#252A31" ss:Pattern="Solid"/>'
            .'<NumberFormat ss:Format="&quot;$&quot; #,##0.00"/></Style>'
            .'</Styles>';

        $xml .= '<Worksheet ss:Name="Inventario"><Table ss:ExpandedColumnCount="11" ss:ExpandedRowCount="'.$expandedRows.'" x:FullColumns="1" x:FullRows="1">';
        foreach ([90, 210, 125, 155, 115, 105, 145, 150, 165, 185, 125] as $width) {
            $xml .= '<Column ss:AutoFitWidth="0" ss:Width="'.$width.'"/>';
        }

        $xml .= '<Row ss:Height="34"><Cell ss:StyleID="Title" ss:MergeAcross="10"><Data ss:Type="String">INVENTARIO WM | REPORTE GENERAL</Data></Cell></Row>';
        $xml .= '<Row ss:Height="22"><Cell ss:StyleID="Subtitle" ss:MergeAcross="10"><Data ss:Type="String">Control de existencias, costos, valoración comercial y alertas de stock</Data></Cell></Row>';
        $xml .= '<Row ss:Height="9"/>';
        $xml .= '<Row ss:Height="25">'
            .$this->xmlCell('Generado', 'MetaLabel')
            .$this->xmlCell($generatedAt, 'MetaValue')
            .'<Cell ss:Index="4" ss:StyleID="MetaLabel"><Data ss:Type="String">Productos</Data></Cell>'
            .$this->xmlNumber($productCount, 'MetaValue')
            .'<Cell ss:Index="7" ss:StyleID="MetaLabel"><Data ss:Type="String">Unidades</Data></Cell>'
            .$this->xmlNumber($totalStock, 'MetaValue')
            .'<Cell ss:Index="10" ss:StyleID="MetaLabel"><Data ss:Type="String">Costo del inventario</Data></Cell>'
            .$this->xmlNumber($totalInventoryValue, 'MetaCurrency')
            .'</Row>';
        $xml .= '<Row ss:Height="9"/>';
        $xml .= '<Row ss:Height="38">';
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
        ] as $header) {
            $xml .= $this->xmlCell($header, 'Header');
        }
        $xml .= '</Row>';

        $xml .= $rows;

        $xml .= '<Row ss:Height="26">'
            .'<Cell ss:StyleID="TotalLabel" ss:MergeAcross="3"><Data ss:Type="String">TOTALES DEL INVENTARIO</Data></Cell>'
            .$this->xmlNumber($totalStock, 'TotalNumber')
            .'<Cell ss:StyleID="TotalLabel"><Data ss:Type="String">—</Data></Cell>'
            .'<Cell ss:StyleID="TotalLabel"><Data ss:Type="String">—</Data></Cell>'
            .'<Cell ss:StyleID="TotalLabel"><Data ss:Type="String">—</Data></Cell>'
            .$this->xmlNumber($totalInventoryValue, 'TotalCurrency')
            .$this->xmlNumber($totalSalesValue, 'TotalCurrency')
            .'<Cell ss:StyleID="TotalLabel"><Data ss:Type="String">'.$productCount.' productos</Data></Cell>'
            .'</Row>';

        $xml .= '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">'
            .'<FreezePanes/><FrozenNoSplit/><SplitHorizontal>6</SplitHorizontal>'
            .'<TopRowBottomPane>6</TopRowBottomPane><ActivePane>2</ActivePane>'
            .$filter
            .'<ProtectObjects>False</ProtectObjects><ProtectScenarios>False</ProtectScenarios>'
            .'</WorksheetOptions></Worksheet></Workbook>';

        return response($xml, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inventario-wm.xls"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function csv(): Response
    {
        $products = Product::with('supplier:id,name')
            ->orderBy('category')
            ->orderBy('name')
            ->get(['sku', 'name', 'category', 'supplier_id', 'stock', 'minimum_stock', 'buy_price', 'sale_price']);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "sep=;\r\n");

        $headers = [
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
        ];

        fputcsv($stream, $headers, ';', '"', '', "\r\n");

        foreach ($products as $product) {
            $stock = (int) $product->stock;
            $buyPrice = (float) $product->buy_price;
            $salePrice = (float) $product->sale_price;

            $stockStatus = match (true) {
                $stock <= 0 => 'Agotado',
                $stock <= (int) $product->minimum_stock => 'Stock bajo',
                default => 'Disponible',
            };

            fputcsv($stream, [
                $this->safeSpreadsheetText((string) ($product->sku ?? '')),
                $this->safeSpreadsheetText((string) $product->name),
                $this->safeSpreadsheetText((string) $product->category),
                $this->safeSpreadsheetText((string) ($product->supplier?->name ?? 'Sin proveedor')),
                $stock,
                $product->minimum_stock,
                $this->formatSpreadsheetAmount($buyPrice),
                $this->formatSpreadsheetAmount($salePrice),
                $this->formatSpreadsheetAmount($stock * $buyPrice),
                $this->formatSpreadsheetAmount($stock * $salePrice),
                $stockStatus,
            ], ';', '"', '', "\r\n");
        }

        rewind($stream);
        $csv = "\xEF\xBB\xBF".stream_get_contents($stream);
        fclose($stream);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inventario-wm.csv"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private function xmlCell(string $value, string $style): string
    {
        return '<Cell ss:StyleID="'.$style.'"><Data ss:Type="String">'.$this->xml($value).'</Data></Cell>';
    }

    private function xmlNumber(int|float $value, string $style): string
    {
        return '<Cell ss:StyleID="'.$style.'"><Data ss:Type="Number">'.number_format((float) $value, 2, '.', '').'</Data></Cell>';
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function formatSpreadsheetAmount(float $value): string
    {
        return number_format($value, 2, ',', '');
    }

    /** Prevent spreadsheet applications from interpreting user text as a formula. */
    private function safeSpreadsheetText(string $value): string
    {
        if (preg_match('/^[\s\x00-\x1F]*[=+@-]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
