<?php
/**
 * Controller/TransportPdfController.php — Win Transport PDF exports (back office), pure PHP, no library.
 * Same engine and same look as the other reports of the site (A4 landscape, navy header, table, "Page x / y").
 * The lists export EXACTLY what is on screen: same filters, same sort (the router passes readFilters($_GET)).
 *   - linesReport()   → admin_lines_pdf   (ADMIN)
 *   - ticketsReport() → admin_tickets_pdf (ADMIN + AGENT)
 */
require_once __DIR__ . '/../Model/TransportLineModel.php';
require_once __DIR__ . '/../Model/TicketModel.php';

class TransportPdfController
{
    private const W = 842;           // A4 landscape, in points (1 pt = 1/72 inch)
    private const H = 595;
    private const M = 36;            // page margin

    private array $pages = [];
    private string $cur = '';

    // Helvetica character widths (1/1000 of the font size) for ASCII 32..126 — used to fit the text in the columns
    private const HELV = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,
        278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,
        667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,
        500,722,500,500,500,334,260,334,584];

    public const NAVY  = [0.043, 0.145, 0.271];
    public const RED   = [0.906, 0.0, 0.075];
    public const TEAL  = [0.055, 0.498, 0.471];
    public const BLUE  = [0.122, 0.341, 0.722];
    public const AMBER = [0.541, 0.384, 0.0];
    public const SAND  = [0.969, 0.945, 0.910];
    public const GRAY  = [0.420, 0.478, 0.561];
    public const INK   = [0.200, 0.267, 0.361];
    public const LINE  = [0.902, 0.867, 0.812];

    // ==============================================================
    // WIN TRANSPORT — lines report
    // ==============================================================
    private function tnd(float $n): string
    {
        return number_format($n, 3, '.', ' ');
    }

    private const LINE_STATUS_COLORS = ['ACTIVE' => self::TEAL, 'DISRUPTED' => self::AMBER, 'SUSPENDED' => self::RED];
    private const TICKET_STATUS_COLORS = ['VALID' => self::TEAL, 'USED' => self::GRAY, 'CANCELED' => self::RED];

    /** @param TransportLineModel[] $lines */
    public function linesReport(array $lines, array $filters, string $exportedBy): void
    {
        $rows = [];
        $revenue = 0.0; $tickets = 0; $running = 0;
        foreach ($lines as $l) {
            $revenue += $l->getRevenue();
            $tickets += $l->getTicketsCount();
            $running += $l->isBookable() ? 1 : 0;
            $rows[] = ['cells' => [(string) $l->getId(), $l->getName(), $l->getTypeLabel(), $l->getDeparture() . ' -> ' . $l->getArrival(),
                                   $l->getGovernorate(), $l->getFareLabel(), $l->getFrequencyMin() ? 'every ' . $l->getFrequencyMin() . ' min' : '-',
                                   $l->getStatusLabel(), (string) $l->getTicketsCount(), $this->tnd($l->getRevenue())],
                       'colors' => [0 => self::GRAY, 7 => self::LINE_STATUS_COLORS[$l->getStatus()] ?? self::INK], 'bold' => [1, 7]];
        }
        $parts = [];
        if ($filters['q'] !== '')      $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['type'] !== '')   $parts[] = TransportLineModel::TYPES[$filters['type']] ?? $filters['type'];
        if ($filters['status'] !== '') $parts[] = TransportLineModel::STATUSES[$filters['status']] ?? $filters['status'];
        if ($filters['gov'] !== '')    $parts[] = $filters['gov'];
        $this->report([
            'title'   => 'Transport lines',
            'section' => 'Back office  ·  Win Transport',
            'meta'    => $this->meta($exportedBy, count($rows), 'line', $parts, TransportLineController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Lines', (string) count($lines)], ['Running (not suspended)', $running . ' / ' . count($lines)],
                          ['Tickets sold', (string) $tickets], ['Revenue', $this->tnd($revenue) . ' TND']],
            'cols'    => [['#', 30], ['Line', 110], ['Type', 50], ['Route', 170], ['Governorate', 75], ['Fare', 50], ['Frequency', 75], ['Status', 70], ['Tickets', 50], ['Revenue', 90]],
            'rows'    => $rows,
            'empty'   => 'No line matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win Transport  ·  Lines report  ·  Fares and revenue in TND',
            'file'    => 'winwselna-lines-' . date('Y-m-d') . '.pdf',
        ]);
    }

    // ==============================================================
    // WIN TRANSPORT — tickets report
    // ==============================================================
    /** @param TicketModel[] $tickets */
    public function ticketsReport(array $tickets, array $filters, array $lineOptions, string $exportedBy): void
    {
        $rows = [];
        $revenue = 0.0; $passengers = 0; $used = 0;
        foreach ($tickets as $t) {
            if ($t->getStatus() !== 'CANCELED') {
                $revenue += $t->getTotalPrice();
                $passengers += $t->getQuantity();
            }
            $used += $t->getStatus() === 'USED' ? 1 : 0;
            $rows[] = ['cells' => [(string) $t->getId(), $t->getQrCode(), $t->getUserFullName(), $t->getLineName(),
                                   $t->getDeparture() . ' -> ' . $t->getArrival(), date('d M Y', strtotime($t->getTravelDate())),
                                   (string) $t->getQuantity(), $this->tnd($t->getTotalPrice()), $t->getDisplayStatus()],
                       'colors' => [0 => self::GRAY, 8 => $t->isExpired() ? self::GRAY : (self::TICKET_STATUS_COLORS[$t->getStatus()] ?? self::INK)],
                       'bold' => [1, 8]];
        }
        $parts = [];
        if ($filters['q'] !== '')      $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['status'] !== '') $parts[] = TicketModel::STATUSES[$filters['status']] ?? $filters['status'];
        if ($filters['when'] !== '')   $parts[] = TicketController::WHEN[$filters['when']] ?? $filters['when'];
        if ($filters['line'] !== '') {
            foreach ($lineOptions as $op) {
                if ((string) $op['id'] === $filters['line']) $parts[] = 'line "' . $op['name'] . '"';
            }
        }
        $this->report([
            'title'   => 'Tickets',
            'section' => 'Back office  ·  Win Transport',
            'meta'    => $this->meta($exportedBy, count($rows), 'ticket', $parts, TicketController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Tickets', (string) count($tickets)], ['Passengers (not canceled)', (string) $passengers],
                          ['Checked on board', (string) $used], ['Revenue (not canceled)', $this->tnd($revenue) . ' TND']],
            'cols'    => [['#', 30], ['QR code', 92], ['Client', 120], ['Line', 95], ['Route', 160], ['Travel date', 75], ['Qty', 34], ['Total (TND)', 80], ['Status', 84]],
            'rows'    => $rows,
            'empty'   => 'No ticket matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win Transport  ·  Tickets report  ·  Contains personal data, internal use only',
            'file'    => 'winwselna-tickets-' . date('Y-m-d') . '.pdf',
        ]);
    }

    /** "Exported on … by …  ·  N items  ·  Filters: …  ·  Sort: …" */
    private function meta(string $by, int $n, string $noun, array $filters, string $sort): string
    {
        return 'Exported on ' . date('d M Y \a\t H:i') . ' by ' . $by . '  ·  ' . $n . ' ' . $noun . ($n === 1 ? '' : 's')
             . '  ·  Filters: ' . ($filters ? implode(', ', $filters) : 'none') . ($sort !== '' ? '  ·  Sort: ' . $sort : '');
    }

    // ==============================================================
    // GENERIC REPORT ENGINE
    // ==============================================================
    /**
     * $o: title, section (top right), meta (grey line), cards (optional [[label, value], …] max 4),
     *     text (optional paragraph), heading (optional title above the table),
     *     cols [[title, width], …] (total 770), rows [['cells' => [...], 'colors' => [i => rgb], 'bold' => [i, …]]],
     *     empty, footer, file
     */
    public function report(array $o): void
    {
        $tableW = self::W - 2 * self::M;
        $rowH = 20; $headH = 22; $bottom = 52;

        // ---- height of the first page's top block (title, meta, cards, text, heading) ----
        $y = self::H - 98;                      // title baseline
        $y -= 18;                               // meta
        $cardsY = null; $textLines = []; $textY = null; $headingY = null;
        if (!empty($o['cards'])) {
            $y -= 14; $cardsY = $y; $y -= 44;
        }
        if (!empty($o['text'])) {
            $textLines = $this->wrap((string) $o['text'], 9.5, false, $tableW, 6);
            $y -= 8; $textY = $y; $y -= 13 * count($textLines);
        }
        if (!empty($o['heading'])) {
            $y -= 14; $headingY = $y; $y -= 8;
        }
        $firstTop = $y - 10;
        $otherTop = self::H - 84;
        $perFirst = max(0, (int) floor(($firstTop - $headH - $bottom) / $rowH));
        $perOther = (int) floor(($otherTop - $headH - $bottom) / $rowH);
        $chunks = [array_slice($o['rows'], 0, $perFirst)];
        for ($i = $perFirst; $i < count($o['rows']); $i += $perOther) {
            $chunks[] = array_slice($o['rows'], $i, $perOther);
        }
        $total = count($chunks);

        foreach ($chunks as $pi => $chunk) {
            $this->cur = '';
            $this->brandHeader($o['section']);
            if ($pi === 0) {
                $this->text(self::M, self::H - 98, $this->fit($o['title'], 18, true, $tableW), 18, true, self::NAVY);
                $this->text(self::M, self::H - 116, $this->fit($o['meta'], 9, false, $tableW), 9, false, self::GRAY);
                if ($cardsY !== null) {
                    $n = count($o['cards']); $gap = 10; $cw = ($tableW - $gap * ($n - 1)) / $n;
                    foreach (array_values($o['cards']) as $k => [$label, $value]) {
                        $x = self::M + $k * ($cw + $gap);
                        $this->rect($x, $cardsY - 38, $cw, 38, self::SAND);
                        $this->rect($x, $cardsY - 38, 3, 38, self::TEAL);
                        $this->text($x + 12, $cardsY - 14, strtoupper($label), 7, true, self::GRAY);
                        $this->text($x + 12, $cardsY - 30, $this->fit($value, 12, true, $cw - 20), 12, true, self::NAVY);
                    }
                }
                foreach ($textLines as $k => $line) {
                    $this->text(self::M, $textY - $k * 13 - 4, $line, 9.5, false, self::INK);
                }
                if ($headingY !== null) {
                    $this->text(self::M, $headingY, $o['heading'], 12, true, self::NAVY);
                }
                $y = $firstTop;
            } else {
                $y = $otherTop;
            }
            // table header
            $this->rect(self::M, $y - $headH, $tableW, $headH, self::NAVY);
            $x = self::M;
            foreach ($o['cols'] as [$title, $w]) {
                $this->text($x + 6, $y - 14.5, strtoupper($title), 8, true, [1, 1, 1]);
                $x += $w;
            }
            $y -= $headH;
            if (!$o['rows']) {
                $this->text(self::M + 6, $y - 16, $o['empty'], 10, false, self::GRAY);
            }
            foreach ($chunk as $i => $row) {
                if ($i % 2 === 1) {
                    $this->rect(self::M, $y - $rowH, $tableW, $rowH, self::SAND);
                }
                $x = self::M;
                foreach ($o['cols'] as $c => [, $w]) {
                    $bold = in_array($c, $row['bold'] ?? [], true);
                    $color = $row['colors'][$c] ?? self::INK;
                    $this->text($x + 6, $y - 13.5, $this->fit((string) ($row['cells'][$c] ?? ''), 8.5, $bold, $w - 10), 8.5, $bold, $color);
                    $x += $w;
                }
                $y -= $rowH;
                $this->line(self::M, $y, self::W - self::M, $y, self::LINE);
            }
            // footer
            $this->line(self::M, 38, self::W - self::M, 38, self::LINE);
            $this->text(self::M, 24, $this->fit($o['footer'], 8, false, $tableW - 80), 8, false, self::GRAY);
            $label = 'Page ' . ($pi + 1) . ' / ' . $total;
            $this->text(self::W - self::M - $this->width($label, 8, false), 24, $label, 8, false, self::GRAY);
            $this->pages[] = $this->cur;
        }
        $this->output($o['file'], 'Win Wselna - ' . $o['title']);
    }


    /** Navy band with the name of the site, the same on every page. */
    private function brandHeader(string $section): void
    {
        $this->rect(0, self::H - 60, self::W, 60, self::NAVY);
        $this->rect(0, self::H - 63, self::W / 2, 3, self::RED);
        $this->rect(self::W / 2, self::H - 63, self::W / 2, 3, [0.075, 0.659, 0.620]);
        // one text object: the "?" (red) starts exactly where "WIN WSELNA" (white) ends
        $this->cur .= sprintf("BT /F2 20 Tf %.2F %.2F Td %s (WIN WSELNA) Tj %s (?) Tj ET\n",
            self::M, self::H - 37, $this->rgb([1, 1, 1], 'rg'), $this->rgb(self::RED, 'rg'));
        $this->text(self::M, self::H - 51, 'The state in your pocket', 8.5, false, [0.624, 0.702, 0.784]);
        $this->text(self::W - self::M - $this->width($section, 10, true), self::H - 37, $section, 10, true, [1, 1, 1]);
    }

    // ==============================================================
    // DRAWING PRIMITIVES (PDF operators)
    // ==============================================================
    private function rgb(array $c, string $op): string
    {
        return sprintf('%.3F %.3F %.3F %s', $c[0], $c[1], $c[2], $op);
    }

    private function rect(float $x, float $y, float $w, float $h, array $color): void
    {
        $this->cur .= $this->rgb($color, 'rg') . sprintf(" %.2F %.2F %.2F %.2F re f\n", $x, $y, $w, $h);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, array $color): void
    {
        $this->cur .= $this->rgb($color, 'RG') . sprintf(" 0.6 w %.2F %.2F m %.2F %.2F l S\n", $x1, $y1, $x2, $y2);
    }

    private function text(float $x, float $y, string $txt, float $size, bool $bold, array $color): void
    {
        $this->cur .= sprintf("BT /%s %.1F Tf %s %.2F %.2F Td (%s) Tj ET\n",
            $bold ? 'F2' : 'F1', $size, $this->rgb($color, 'rg'), $x, $y, $this->escape($this->ansi($txt)));
    }

    /** UTF-8 → Windows-1252 (the encoding of the standard PDF fonts); unknown letters become "?" */
    private function ansi(string $s): string
    {
        $s = str_replace(['→', '✔'], ['->', 'v'], $s);   // not in Windows-1252 ("·" and accents are)
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $out === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }

    private function escape(string $s): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s);
    }

    private function width(string $s, float $size, bool $bold): float
    {
        $w = 0;
        foreach (str_split($this->ansi($s)) as $ch) {
            $o = ord($ch);
            $w += ($o >= 32 && $o <= 126) ? self::HELV[$o - 32] : 556;
        }
        return $w * $size / 1000 * ($bold ? 1.06 : 1);
    }

    /** Cuts the text with "…" so that it fits in $max points. */
    private function fit(string $s, float $size, bool $bold, float $max): string
    {
        if ($this->width($s, $size, $bold) <= $max) {
            return $s;
        }
        while (mb_strlen($s) > 1 && $this->width($s . '…', $size, $bold) > $max) {
            $s = mb_substr($s, 0, -1);
        }
        return rtrim($s) . '…';
    }

    /** Splits a paragraph into lines of at most $max points (at most $maxLines lines, the last one cut with "…"). */
    private function wrap(string $s, float $size, bool $bold, float $max, int $maxLines): array
    {
        $lines = [];
        foreach (preg_split('/\R/', trim($s)) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->width($try, $size, $bold) <= $max) {
                    $line = $try;
                } else {
                    if ($line !== '') $lines[] = $line;
                    $line = $this->fit($word, $size, $bold, $max);
                }
            }
            $lines[] = $line;
        }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = $this->fit($lines[$maxLines - 1] . ' …', $size, $bold, $max);
        }
        return $lines;
    }

    // ==============================================================
    // PDF FILE (objects + cross-reference table)
    // ==============================================================
    private function output(string $filename, string $docTitle = 'Win Wselna - Users'): void
    {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $first = 5;                                       // 3 and 4 are the fonts
        foreach ($this->pages as $i => $stream) {
            $pageId = $first + $i * 2;
            $kids[] = "$pageId 0 R";
            $objs[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] '
                           . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($pageId + 1) . ' 0 R >>';
            $objs[$pageId + 1] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($objs);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R /Info << /Title (" . $this->escape($this->ansi($docTitle)) . ") /Producer (Win Wselna?) >> >>\n"
              . "startxref\n$xref\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store');
        echo $pdf;
    }
}
