<?php

namespace Tests\Unit;

use App\Support\XlsxWorkbook;
use Tests\TestCase;

class XlsxWorkbookTest extends TestCase
{
    public function test_spreadsheet_xml_can_be_opened_by_excel_without_the_zip_extension(): void
    {
        $xml = XlsxWorkbook::spreadsheetXml('Trabalhos', [
            ['ID', 'TRABALHO', 'AUTOR PRINCIPAL', 'TIPO'],
            [1, 'Trabalho & exportado', 'Autor Principal', 'Resumo Simples'],
        ]);

        $this->assertStringContainsString('<?mso-application progid="Excel.Sheet"?>', $xml);
        $this->assertStringContainsString('ss:Type="Number">1<', $xml);
        $this->assertStringContainsString('Trabalho &amp; exportado', $xml);
        $this->assertStringContainsString('AUTOR PRINCIPAL', $xml);
        $this->assertStringNotContainsString('Avaliadores', $xml);
    }
}
