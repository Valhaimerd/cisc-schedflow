<?php

namespace Tests\Fixtures;

final class TukiPdfFixture
{
    public static function grid(int $rotation = 0, string $venue = 'CISC Room 1', string $heading = 'Class Schedule', bool $endVisible = true): string
    {
        $text = static function (int $x, int $top, string $value): string {
            $y = 245 - $top;

            return "BT /F1 11 Tf $x $y Td ($value) Tj ET\n";
        };
        $line = static fn (int $x, int $top, int $right, int $bottom): string => "$x ".(245 - $top)." m $right ".(245 - $bottom)." l S\n";
        $content = $text(25, 14, $heading).$text(25, 29, $venue);
        foreach ([20, 75, 180, 285, 390] as $x) {
            $content .= $line($x, 35, $x, 205);
        }
        foreach ([35, 55, 85, 115, 145, 175, 205] as $top) {
            $content .= (in_array($top, [85, 115, 145], true) || ($top === 175 && ! $endVisible))
                ? $line(20, $top, 75, $top).$line(180, $top, 390, $top)
                : $line(20, $top, 390, $top);
        }
        foreach (['09:00', '09:30', '10:00', '10:30', '11:00'] as $i => $time) {
            $content .= $text(30, 74 + 30 * $i, $time);
        }
        $content .= $text(26, 49, 'Time').$text(100, 49, 'Monday').$text(210, 49, 'Tuesday').$text(308, 49, 'Wednesday');
        $content .= $text(82, 72, 'IT 95').$text(82, 86, 'BSIT 3A').$text(198, 132, 'IT 53').$text(198, 143, 'BSIT 2B');

        return self::document([$content], $rotation);
    }

    public static function document(array $pages, int $rotation = 0, ?int $imageSide = null): string
    {
        $kids = [];
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        if ($imageSide !== null) {
            $objects[] = "<< /Type /XObject /Subtype /Image /Width $imageSide /Height $imageSide /ColorSpace /DeviceGray /BitsPerComponent 8 /Length 1 >>\nstream\n".chr(100)."\nendstream";
        }
        foreach ($pages as $content) {
            $page = count($objects) + 1;
            $stream = $page + 1;
            $kids[] = "$page 0 R";
            $image = $imageSide === null ? '' : ' /XObject << /Im1 4 0 R >>';
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 400 245] /Rotate $rotation /Resources << /Font << /F1 3 0 R >>$image >> /Contents $stream 0 R >>";
            $objects[] = '<< /Length '.strlen($content)." >>\nstream\n$content\nendstream";
        }
        $objects[1] = '<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ', $kids).'] >>';
        $pdf = "%PDF-1.4\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n$object\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;

        return $pdf."xref\n0 $size\n$offsets"."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
