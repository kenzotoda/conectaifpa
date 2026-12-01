<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

class XlsxWorkbook
{
    /**
     * @param  list<list<int|string|null>>  $rows
     * @return array{body: string, extension: string, mime: string}
     */
    public static function make(string $sheetName, array $rows): array
    {
        if (class_exists(ZipArchive::class)) {
            return [
                'body' => self::xlsx($sheetName, $rows),
                'extension' => 'xlsx',
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ];
        }

        return [
            'body' => self::spreadsheetXml($sheetName, $rows),
            'extension' => 'xls',
            'mime' => 'application/vnd.ms-excel',
        ];
    }

    /**
     * Planilha XML que o Excel abre sem a extensão Zip do PHP.
     *
     * @param  list<list<int|string|null>>  $rows
     */
    public static function spreadsheetXml(string $sheetName, array $rows): string
    {
        $name = self::sheetName($sheetName);
        $body = '';

        foreach ($rows as $index => $row) {
            $body .= '<Row>';
            foreach (array_values($row) as $value) {
                $style = $index === 0 ? ' ss:StyleID="Header"' : '';
                $type = $index > 0 && is_int($value) ? 'Number' : 'String';
                $text = $type === 'Number'
                    ? (string) $value
                    : self::xmlText($value);
                $body .= '<Cell'.$style.'><Data ss:Type="'.$type.'">'.$text.'</Data></Cell>';
            }
            $body .= '</Row>';
        }

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<?mso-application progid="Excel.Sheet"?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
 <Styles>
  <Style ss:ID="Header"><Font ss:Bold="1"/></Style>
 </Styles>
 <Worksheet ss:Name="{$name}">
  <Table>
   <Column ss:Width="50"/>
   <Column ss:Width="320"/>
   <Column ss:Width="200"/>
   <Column ss:Width="160"/>
   {$body}
  </Table>
 </Worksheet>
</Workbook>
XML;
    }

    /**
     * @param  list<list<int|string|null>>  $rows
     */
    private static function xlsx(string $sheetName, array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($path === false) {
            throw new RuntimeException('Não foi possível criar o arquivo da planilha.');
        }

        unlink($path);

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Não foi possível criar o arquivo da planilha.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook(self::sheetName($sheetName)));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($rows));
        $zip->close();

        $binary = file_get_contents($path);
        @unlink($path);

        if ($binary === false) {
            throw new RuntimeException('Não foi possível ler a planilha gerada.');
        }

        return $binary;
    }

    private static function contentTypes(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>
XML;
    }

    private static function rootRels(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>
XML;
    }

    private static function workbookRels(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>
XML;
    }

    private static function styles(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>
    <font><b/><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>
  </fonts>
  <fills count="2">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
  </fills>
  <borders count="1">
    <border><left/><right/><top/><bottom/><diagonal/></border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="2">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>
  </cellXfs>
  <cellStyles count="1">
    <cellStyle name="Normal" xfId="0" builtinId="0"/>
  </cellStyles>
</styleSheet>
XML;
    }

    private static function sheetName(string $sheetName): string
    {
        $name = preg_replace('/[\:\\\\\/\?\*\[\]]/u', ' ', $sheetName) ?? 'Planilha';
        $name = trim(mb_substr($name, 0, 31));

        return $name !== '' ? htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8') : 'Planilha';
    }

    private static function xmlText(int|string|null $value): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $value) ?? '';

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function workbook(string $escaped): string
    {

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="{$escaped}" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>
XML;
    }

    /**
     * @param  list<list<int|string|null>>  $rows
     */
    private static function sheet(array $rows): string
    {
        $rowCount = max(count($rows), 1);
        $columnCount = 1;
        foreach ($rows as $row) {
            $columnCount = max($columnCount, count($row));
        }
        $lastColumn = self::columnLetter($columnCount - 1);
        $body = '';

        foreach ($rows as $index => $row) {
            $line = $index + 1;
            $body .= '<row r="'.$line.'">';
            foreach (array_values($row) as $column => $value) {
                $ref = self::columnLetter($column).$line;
                if ($index > 0 && is_int($value)) {
                    $body .= '<c r="'.$ref.'"><v>'.$value.'</v></c>';

                    continue;
                }
                $style = $index === 0 ? ' s="1"' : '';
                $body .= '<c r="'.$ref.'" t="inlineStr"'.$style.'>'.self::inlineString($value).'</c>';
            }
            $body .= '</row>';
        }

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <dimension ref="A1:{$lastColumn}{$rowCount}"/>
  <sheetViews>
    <sheetView workbookViewId="0">
      <pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>
    </sheetView>
  </sheetViews>
  <sheetFormatPr defaultRowHeight="15"/>
  <cols>
    <col min="1" max="1" width="10" customWidth="1"/>
    <col min="2" max="2" width="55" customWidth="1"/>
    <col min="3" max="3" width="32" customWidth="1"/>
    <col min="4" max="4" width="28" customWidth="1"/>
  </cols>
  <sheetData>{$body}</sheetData>
</worksheet>
XML;
    }

    private static function inlineString(int|string|null $value): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $value) ?? '';
        $escaped = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $space = preg_match('/^\s|\s$/u', $text) === 1 ? ' xml:space="preserve"' : '';

        return '<is><t'.$space.'>'.$escaped.'</t></is>';
    }

    private static function columnLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $index--;
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }
}
