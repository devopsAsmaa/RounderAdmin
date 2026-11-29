<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use ZipArchive;

class SimpleXlsxGenerator
{
    /**
     * Generate an Excel (.xlsx) file and return a BinaryFileResponse for immediate download.
     *
     * @param string $filename
     * @param string $sheetName
     * @param array<int, array{title: string, width?: float|int, align?: string, is_amount?: bool}> $columns
     * @param array<int, array<int, mixed>> $rows
     * @param array<int, mixed>|null $totalRow
     * @return BinaryFileResponse
     */
    public function download(
        string $filename,
        string $sheetName,
        array $columns,
        array $rows,
        ?array $totalRow = null,
        ?string $fallbackFilename = null
    ): BinaryFileResponse {
        $filePath = $this->generate($sheetName, $columns, $rows, $totalRow);

        $fallback = $fallbackFilename ?: (preg_replace('/[^A-Za-z0-9_\.-]/', '_', $filename) ?: 'export.xlsx');
        if (!str_ends_with($fallback, '.xlsx')) {
            $fallback .= '.xlsx';
        }

        $disposition = HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $filename,
            $fallback
        );

        return response()->download($filePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'max-age=0, must-revalidate',
            'Pragma' => 'public',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Generate the .xlsx file on disk and return its full path.
     *
     * @param string $sheetName
     * @param array<int, array{title: string, width?: float|int, align?: string, is_amount?: bool}> $columns
     * @param array<int, array<int, mixed>> $rows
     * @param array<int, mixed>|null $totalRow
     * @return string Full path to the created temporary file.
     */
    public function generate(
        string $sheetName,
        array $columns,
        array $rows,
        ?array $totalRow = null
    ): string {
        $tempPath = tempnam(sys_get_temp_dir(), 'xlsx_exp_');
        if ($tempPath === false) {
            throw new \RuntimeException('Failed to allocate temporary file for Excel export.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Failed to initialize ZipArchive for Excel export.');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($sheetName));
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->buildWorksheetXml($columns, $rows, $totalRow));

        $zip->close();

        return $tempPath;
    }

    /**
     * Content types mapping for OpenXML.
     */
    protected function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' . "\n"
            . '  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' . "\n"
            . '  <Default Extension="xml" ContentType="application/xml"/>' . "\n"
            . '  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . "\n"
            . '  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' . "\n"
            . '  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . "\n"
            . '</Types>';
    }

    /**
     * Root relationships.
     */
    protected function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . "\n"
            . '  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' . "\n"
            . '</Relationships>';
    }

    /**
     * Workbook relationships.
     */
    protected function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . "\n"
            . '  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' . "\n"
            . '  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' . "\n"
            . '</Relationships>';
    }

    /**
     * Workbook structure.
     */
    protected function buildWorkbookXml(string $sheetName): string
    {
        $safeName = $this->escapeXml($sheetName ?: 'Sheet1');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' . "\n"
            . '  <sheets>' . "\n"
            . '    <sheet name="' . $safeName . '" sheetId="1" r:id="rId1"/>' . "\n"
            . '  </sheets>' . "\n"
            . '</workbook>';
    }

    /**
     * Custom styles with Rounder brand orange header, crisp borders, and right-to-left typography.
     */
    protected function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . "\n"
            . '  <fonts count="4">' . "\n"
            . '    <font><sz val="11"/><color rgb="FF1E293B"/><name val="Segoe UI"/></font>' . "\n"
            . '    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Segoe UI"/></font>' . "\n"
            . '    <font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Segoe UI"/></font>' . "\n"
            . '    <font><b/><sz val="11"/><color rgb="FF0D9488"/><name val="Segoe UI"/></font>' . "\n"
            . '  </fonts>' . "\n"
            . '  <fills count="4">' . "\n"
            . '    <fill><patternFill patternType="none"/></fill>' . "\n"
            . '    <fill><patternFill patternType="gray125"/></fill>' . "\n"
            . '    <fill><patternFill patternType="solid"><fgColor rgb="FFFB822F"/><bgColor indexed="64"/></patternFill></fill>' . "\n"
            . '    <fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>' . "\n"
            . '  </fills>' . "\n"
            . '  <borders count="2">' . "\n"
            . '    <border><left/><right/><top/><bottom/><diagonal/></border>' . "\n"
            . '    <border>' . "\n"
            . '      <left style="thin"><color rgb="FFE2E8F0"/></left>' . "\n"
            . '      <right style="thin"><color rgb="FFE2E8F0"/></right>' . "\n"
            . '      <top style="thin"><color rgb="FFE2E8F0"/></top>' . "\n"
            . '      <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>' . "\n"
            . '      <diagonal/>' . "\n"
            . '    </border>' . "\n"
            . '  </borders>' . "\n"
            . '  <cellStyleXfs count="1">' . "\n"
            . '    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>' . "\n"
            . '  </cellStyleXfs>' . "\n"
            . '  <cellXfs count="8">' . "\n"
            . '    <!-- 0: Default -->' . "\n"
            . '    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' . "\n"
            . '    <!-- 1: Header Center (Orange Fill, White Bold) -->' . "\n"
            . '    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">' . "\n"
            . '      <alignment horizontal="center" vertical="center" wrapText="1"/>' . "\n"
            . '    </xf>' . "\n"
            . '    <!-- 2: Regular Right (Arabic text) -->' . "\n"
            . '    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1">' . "\n"
            . '      <alignment horizontal="right" vertical="center"/>' . "\n"
            . '    </xf>' . "\n"
            . '    <!-- 3: Regular Center (IDs, Phones, Dates) -->' . "\n"
            . '    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1">' . "\n"
            . '      <alignment horizontal="center" vertical="center"/>' . "\n"
            . '    </xf>' . "\n"
            . '    <!-- 4: Regular Left (URLs) -->' . "\n"
            . '    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1">' . "\n"
            . '      <alignment horizontal="left" vertical="center"/>' . "\n"
            . '    </xf>' . "\n"
            . '    <!-- 5: Amount Cell Center (Teal Bold) -->' . "\n"
            . '    <xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1">' . "\n"
            . '      <alignment horizontal="center" vertical="center"/>' . "\n"
            . '    </xf>' . "\n"
            . '    <!-- 6: Total Cell Right (Bold Dark, Light Fill) -->' . "\n"
            . '    <xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">' . "\n"
            . '      <alignment horizontal="right" vertical="center"/>' . "\n"
            . '    </xf>' . "\n"
            . '    <!-- 7: Total Cell Center (Bold Dark, Light Fill) -->' . "\n"
            . '    <xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">' . "\n"
            . '      <alignment horizontal="center" vertical="center"/>' . "\n"
            . '    </xf>' . "\n"
            . '  </cellXfs>' . "\n"
            . '  <cellStyles count="1">' . "\n"
            . '    <cellStyle name="Normal" xfId="0" builtinId="0"/>' . "\n"
            . '  </cellStyles>' . "\n"
            . '</styleSheet>';
    }

    /**
     * Builds worksheet XML with columns width, right-to-left viewing, data rows and total row.
     *
     * @param array<int, array{title: string, width?: float|int, align?: string, is_amount?: bool}> $columns
     * @param array<int, array<int, mixed>> $rows
     * @param array<int, mixed>|null $totalRow
     * @return string
     */
    protected function buildWorksheetXml(array $columns, array $rows, ?array $totalRow = null): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . "\n";
        // Native Right-To-Left view for Arabic, Left-To-Right for English
        $isRtl = in_array(app()->getLocale(), ['ar']);
        $xml .= '  <sheetViews>' . "\n";
        $xml .= '    <sheetView tabSelected="1" workbookViewId="0"' . ($isRtl ? ' rightToLeft="1"' : '') . '/>' . "\n";
        $xml .= '  </sheetViews>' . "\n";
        $xml .= '  <sheetFormatPr defaultRowHeight="22"/>' . "\n";

        // Columns definitions (with explicit widths so Excel never renders #######)
        $xml .= '  <cols>' . "\n";
        foreach ($columns as $idx => $col) {
            $colNum = $idx + 1;
            $width = isset($col['width']) ? (float) $col['width'] : 20.0;
            $xml .= '    <col min="' . $colNum . '" max="' . $colNum . '" width="' . $width . '" customWidth="1"/>' . "\n";
        }
        $xml .= '  </cols>' . "\n";

        $xml .= '  <sheetData>' . "\n";

        // Row 1: Header Row
        $rowNumber = 1;
        $xml .= '    <row r="' . $rowNumber . '" ht="30" customHeight="1">' . "\n";
        foreach ($columns as $cIdx => $col) {
            $cellRef = $this->getColumnLetter($cIdx + 1) . $rowNumber;
            $safeTitle = $this->escapeXml($col['title'] ?? '');
            $xml .= '      <c r="' . $cellRef . '" s="1" t="inlineStr"><is><t xml:space="preserve">' . $safeTitle . '</t></is></c>' . "\n";
        }
        $xml .= '    </row>' . "\n";

        // Data Rows
        foreach ($rows as $row) {
            $rowNumber++;
            $xml .= '    <row r="' . $rowNumber . '" ht="24">' . "\n";
            foreach ($columns as $cIdx => $col) {
                $cellRef = $this->getColumnLetter($cIdx + 1) . $rowNumber;
                $val = $row[$cIdx] ?? '';
                $valStr = (string) $val;

                // Pick style based on column alignment or amount
                if (!empty($col['is_amount'])) {
                    $styleId = 5; // Amount Teal Bold
                } elseif (($col['align'] ?? '') === 'right') {
                    $styleId = 2; // Text Right
                } elseif (($col['align'] ?? '') === 'left') {
                    $styleId = 4; // URL Left
                } else {
                    $styleId = 3; // Center (IDs, Dates, Phones)
                }

                $safeVal = $this->escapeXml($valStr);
                $xml .= '      <c r="' . $cellRef . '" s="' . $styleId . '" t="inlineStr"><is><t xml:space="preserve">' . $safeVal . '</t></is></c>' . "\n";
            }
            $xml .= '    </row>' . "\n";
        }

        // Optional Total Row (سطر الإجمالي)
        if ($totalRow !== null && !empty($totalRow)) {
            $rowNumber++;
            $xml .= '    <row r="' . $rowNumber . '" ht="28" customHeight="1">' . "\n";
            foreach ($columns as $cIdx => $col) {
                $cellRef = $this->getColumnLetter($cIdx + 1) . $rowNumber;
                $val = $totalRow[$cIdx] ?? '';
                $valStr = (string) $val;

                // For total row: Right aligned if text, else centered
                $styleId = (($col['align'] ?? '') === 'right') ? 6 : 7;
                $safeVal = $this->escapeXml($valStr);

                $xml .= '      <c r="' . $cellRef . '" s="' . $styleId . '" t="inlineStr"><is><t xml:space="preserve">' . $safeVal . '</t></is></c>' . "\n";
            }
            $xml .= '    </row>' . "\n";
        }

        $xml .= '  </sheetData>' . "\n";
        $xml .= '</worksheet>';

        return $xml;
    }

    /**
     * Converts a 1-based column index to an Excel column letter (1 -> A, 27 -> AA).
     */
    protected function getColumnLetter(int $colIndex): string
    {
        $letter = '';
        while ($colIndex > 0) {
            $rem = ($colIndex - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $colIndex = (int) (($colIndex - 1) / 26);
        }

        return $letter;
    }

    /**
     * Escapes XML special characters and strips non-printable ASCII control characters.
     */
    protected function escapeXml(string $string): string
    {
        // Strip non-printable ASCII control characters except \t, \n, \r
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $string) ?? $string;

        return htmlspecialchars($cleaned, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
