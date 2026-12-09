<?php
/**
 * Controller/event/PdfDocument.php — tiny PDF writer in pure PHP (no library), one A4 page.
 * Enough for the event TICKET and the participation CERTIFICATE: text (Helvetica / Helvetica-Bold),
 * filled rectangles, lines and a QR code drawn as vector squares (sharp when printed).
 *
 * Coordinates are in points (1 pt = 1/72 inch) from the TOP-LEFT corner of the page (converted for PDF).
 *   $pdf = new PdfDocument('Ticket');
 *   $pdf->rect(0, 0, 595, 90, '#0B2545');
 *   $pdf->text(40, 50, 'Hello', 20, '#FFFFFF', true);
 *   $pdf->qr(400, 200, 150, $url);
 *   $pdf->output('ticket.pdf');            // sends it to the browser
 *   $bytes = $pdf->render();               // or keeps it (mail attachment)
 */
require_once __DIR__ . '/QrCode.php';

class PdfDocument
{
    private const A4_SHORT = 595.28;        // A4 in points
    private const A4_LONG = 841.89;

    public readonly float $width;
    public readonly float $height;
    private string $content = '';
    private string $title;

    /** Character widths (1/1000 of the font size) of ASCII 32–126 for Helvetica and Helvetica-Bold (Adobe AFM). */
    private const W_REGULAR = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const W_BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    public function __construct(string $title = 'Document', bool $landscape = false)
    {
        $this->title = $title;
        $this->width = $landscape ? self::A4_LONG : self::A4_SHORT;
        $this->height = $landscape ? self::A4_SHORT : self::A4_LONG;
    }

    // ---------- drawing ----------
    public function rect(float $x, float $y, float $w, float $h, string $fill, ?string $stroke = null, float $lineWidth = 1): void
    {
        $op = 'f';
        $this->content .= $this->color($fill, false);
        if ($stroke !== null) {
            $this->content .= $this->color($stroke, true) . sprintf('%.2F w ', $lineWidth);
            $op = 'B';
        }
        $this->content .= sprintf("%.2F %.2F %.2F %.2F re %s\n", $x, $this->height - $y - $h, $w, $h, $op);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color = '#D7DCE3', float $width = 1): void
    {
        $this->content .= $this->color($color, true)
            . sprintf("%.2F w %.2F %.2F m %.2F %.2F l S\n", $width, $x1, $this->height - $y1, $x2, $this->height - $y2);
    }

    /** Text with its baseline at $y. $align: left | center | right ($x is then the center / the right edge). */
    public function text(float $x, float $y, string $text, float $size = 11, string $color = '#1B2B3A', bool $bold = false, string $align = 'left'): void
    {
        $encoded = self::toWinAnsi($text);
        if ($align !== 'left') {
            $w = $this->textWidth($text, $size, $bold);
            $x -= $align === 'center' ? $w / 2 : $w;
        }
        $escaped = strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->content .= 'BT ' . $this->color($color, false)
            . sprintf('/%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, $x, $this->height - $y, $escaped) . "\n";
    }

    /** Text wrapped to a maximum width; returns the y of the next line. */
    public function paragraph(float $x, float $y, float $maxWidth, string $text, float $size = 11, string $color = '#1B2B3A', bool $bold = false, float $leading = 1.45, string $align = 'left'): float
    {
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $this->textWidth($try, $size, $bold) > $maxWidth) {
                $this->text($align === 'center' ? $x + $maxWidth / 2 : $x, $y, $line, $size, $color, $bold, $align);
                $y += $size * $leading;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $this->text($align === 'center' ? $x + $maxWidth / 2 : $x, $y, $line, $size, $color, $bold, $align);
            $y += $size * $leading;
        }
        return $y;
    }

    /** QR code of $data as vector squares, $size points wide (white quiet zone included). */
    public function qr(float $x, float $y, float $size, string $data, string $color = '#0B2545'): void
    {
        $m = QrCode::encode($data);
        $n = count($m);
        $cell = $size / ($n + 8);
        $this->rect($x, $y, $size, $size, '#FFFFFF');
        $this->content .= $this->color($color, false);
        foreach ($m as $row => $cells) {
            for ($col = 0; $col < $n; $col++) {
                if ($cells[$col]) {
                    $start = $col;
                    while ($col + 1 < $n && $cells[$col + 1]) {
                        $col++;
                    }
                    $this->content .= sprintf("%.3F %.3F %.3F %.3F re\n", $x + ($start + 4) * $cell,
                        $this->height - $y - ($row + 5) * $cell, ($col - $start + 1) * $cell + 0.01, $cell + 0.01);
                }
            }
        }
        $this->content .= "f\n";
    }

    public function textWidth(string $text, float $size, bool $bold = false): float
    {
        $widths = $bold ? self::W_BOLD : self::W_REGULAR;
        $total = 0;
        foreach (str_split(self::toWinAnsi($text)) as $ch) {
            $code = ord($ch);
            $total += ($code >= 32 && $code <= 126) ? $widths[$code - 32] : 556;
        }
        return $total * $size / 1000;
    }

    // ---------- output ----------
    /** The PDF file as a string (objects + cross-reference table). */
    public function render(): string
    {
        $stream = gzcompress($this->content);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>', $this->width, $this->height),
            4 => '<< /Length ' . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            7 => '<< /Title (' . strtr(self::toWinAnsi($this->title), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ') /Producer (' . APP_NAME . ') /CreationDate (D:' . date('YmdHis') . ') >>',
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $n => $obj) {
            $offsets[$n] = strlen($pdf);
            $pdf .= "$n 0 obj\n$obj\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R /Info 7 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }

    /** Sends the PDF to the browser (inline = opened in the tab, else downloaded). */
    public function output(string $filename, bool $inline = false): never
    {
        $bytes = $this->render();
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-store');
        echo $bytes;
        exit;
    }

    // ---------- helpers ----------
    private function color(string $hex, bool $stroke): string
    {
        $hex = ltrim($hex, '#');
        [$r, $g, $b] = array_map(fn($c) => hexdec($c) / 255, str_split($hex, 2));
        return sprintf('%.3F %.3F %.3F %s ', $r, $g, $b, $stroke ? 'RG' : 'rg');
    }

    /** UTF-8 → Windows-1252 (the encoding of the standard PDF fonts): accents kept, other characters approximated. */
    private static function toWinAnsi(string $text): string
    {
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $out;
    }
}
