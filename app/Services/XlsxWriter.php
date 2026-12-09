<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/**
 * Bộ ghi tệp Excel .xlsx (Office Open XML) tối giản, chỉ dùng ext-zip có sẵn của PHP.
 * Không cần Composer hay thư viện ngoài, cài đặt tái lập trên XAMPP PHP 8.2.
 *
 * - Chuỗi ghi dạng inlineStr, không bao giờ là công thức. Chuỗi mở đầu bằng = + - @ hoặc ký tự
 *   điều khiển được gắn style quotePrefix để Excel luôn coi là văn bản kể cả khi sửa ô.
 * - Số nguyên/thập phân ghi dạng số. null ghi ô trống (khác với 0).
 * - Ngày (DateTimeInterface) ghi dạng số sê-ri Excel với định dạng dd/mm/yyyy hoặc dd/mm/yyyy hh:mm.
 */
final class XlsxWriter
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const STYLE_DEFAULT = 0;
    private const STYLE_BOLD = 1;
    private const STYLE_TEXT_PREFIX = 2;
    private const STYLE_DATE = 3;
    private const STYLE_DATETIME = 4;
    private const STYLE_DECIMAL = 5;
    private const STYLE_HEADER = 6;
    private const STYLE_TITLE = 7;

    /** @var list<array{name: string, rows: list<array{cells: list<mixed>, style: ?string}>, widths: list<float>}> */
    private array $sheets = [];

    /**
     * Thêm trang tính. Mỗi dòng là ['cells' => [...], 'style' => null|'title'|'header'|'bold'].
     * Giá trị ô: null, string, int, float, bool, DateTimeInterface, hoặc ['decimal' => float] để
     * ép định dạng 2 chữ số thập phân.
     */
    public function addSheet(string $name, array $rows, array $widths = []): void
    {
        $name = trim(preg_replace('~[\[\]:*?/\\\\]~u', ' ', $name) ?? '');
        $name = mb_substr($name === '' ? 'Sheet' . (count($this->sheets) + 1) : $name, 0, 31);
        $this->sheets[] = ['name' => $name, 'rows' => array_values($rows), 'widths' => array_values($widths)];
    }

    /** Ghi ra tệp. Ném RuntimeException nếu không tạo được tệp zip. */
    public function save(string $path): void
    {
        if ($this->sheets === []) {
            $this->addSheet('Sheet1', []);
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được tệp Excel.');
        }
        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $index => $sheet) {
            $zip->addFromString('xl/worksheets/sheet' . ($index + 1) . '.xml', $this->sheetXml($sheet));
        }
        if (!$zip->close()) {
            throw new RuntimeException('Không ghi được tệp Excel.');
        }
    }

    /** Trả về nội dung nhị phân của tệp .xlsx. */
    public function toString(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx_');
        try {
            $this->save($path);
            return (string)file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /** Ô văn bản có nguy cơ bị hiểu là công thức khi nhập lại / sửa ô. */
    public static function looksLikeFormula(string $value): bool
    {
        return $value !== '' && (strpbrk($value[0], "=+-@\t\r\n") !== false || str_starts_with($value, '|'));
    }

    private function sheetXml(array $sheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if ($sheet['widths'] !== []) {
            $xml .= '<cols>';
            foreach ($sheet['widths'] as $i => $width) {
                $n = $i + 1;
                $xml .= sprintf('<col min="%d" max="%d" width="%.1F" customWidth="1"/>', $n, $n, (float)$width);
            }
            $xml .= '</cols>';
        }
        $xml .= '<sheetData>';
        foreach ($sheet['rows'] as $r => $row) {
            $rowNumber = $r + 1;
            $rowStyle = match ($row['style'] ?? null) {
                'title' => self::STYLE_TITLE,
                'header' => self::STYLE_HEADER,
                'bold' => self::STYLE_BOLD,
                default => null,
            };
            $xml .= '<row r="' . $rowNumber . '">';
            foreach (array_values($row['cells'] ?? []) as $c => $value) {
                $xml .= $this->cell(self::column($c) . $rowNumber, $value, $rowStyle);
            }
            $xml .= '</row>';
        }
        return $xml . '</sheetData></worksheet>';
    }

    private function cell(string $ref, mixed $value, ?int $rowStyle): string
    {
        if ($value === null || $value === '') {
            return $rowStyle !== null ? '<c r="' . $ref . '" s="' . $rowStyle . '"/>' : '';
        }
        if (is_array($value) && array_key_exists('decimal', $value)) {
            if ($value['decimal'] === null) {
                return '';
            }
            return '<c r="' . $ref . '" s="' . self::STYLE_DECIMAL . '"><v>' . self::number((float)$value['decimal']) . '</v></c>';
        }
        if (is_bool($value)) {
            return '<c r="' . $ref . '" t="b"' . self::styleAttr($rowStyle) . '><v>' . ($value ? 1 : 0) . '</v></c>';
        }
        if (is_int($value) || is_float($value)) {
            return '<c r="' . $ref . '"' . self::styleAttr($rowStyle) . '><v>' . self::number((float)$value) . '</v></c>';
        }
        if ($value instanceof DateTimeInterface) {
            $hasTime = $value->format('H:i:s') !== '00:00:00';
            $style = $hasTime ? self::STYLE_DATETIME : self::STYLE_DATE;
            return '<c r="' . $ref . '" s="' . $style . '"><v>' . self::number(self::serial($value)) . '</v></c>';
        }
        $text = self::clean((string)$value);
        $style = self::looksLikeFormula($text) ? self::STYLE_TEXT_PREFIX : $rowStyle;
        return '<c r="' . $ref . '" t="inlineStr"' . self::styleAttr($style) . '><is><t xml:space="preserve">'
            . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
    }

    private static function styleAttr(?int $style): string
    {
        return $style === null ? '' : ' s="' . $style . '"';
    }

    private static function number(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        return $text === '-0' || $text === '' ? '0' : $text;
    }

    /** Số sê-ri ngày Excel (hệ 1900), tính theo giờ địa phương đã có trong đối tượng. */
    private static function serial(DateTimeInterface $date): float
    {
        $local = new DateTimeImmutable($date->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
        $epoch = new DateTimeImmutable('1899-12-30 00:00:00', new \DateTimeZone('UTC'));
        return ($local->getTimestamp() - $epoch->getTimestamp()) / 86400;
    }

    /** Loại ký tự XML không hợp lệ và chuẩn hóa UTF-8. */
    private static function clean(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';
    }

    private static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26) . $name;
        }
        return $name;
    }

    private function contentTypes(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        foreach (array_keys($this->sheets) as $i) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1)
                . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return $xml . '</Types>';
    }

    private function workbook(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        foreach ($this->sheets as $i => $sheet) {
            $xml .= '<sheet name="' . htmlspecialchars($sheet['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8')
                . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }
        return $xml . '</sheets></workbook>';
    }

    private function workbookRels(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $count = count($this->sheets);
        for ($i = 1; $i <= $count; $i++) {
            $xml .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $xml .= '<Relationship Id="rId' . ($count + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return $xml . '</Relationships>';
    }

    private function styles(): string
    {
        // cellXfs: 0 mặc định, 1 đậm, 2 văn bản quotePrefix, 3 ngày, 4 ngày giờ, 5 thập phân 0.00,
        //          6 tiêu đề cột (đậm, nền xám, viền), 7 tiêu đề báo cáo (đậm, cỡ 14)
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/>'
            . '<numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/></numFmts>'
            . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE7EEF7"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="8">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" quotePrefix="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
