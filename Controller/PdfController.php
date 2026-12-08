<?php
/**
 * Controller/PdfController.php
 * Builds a real PDF file in pure PHP (no external library): A4 landscape, Helvetica fonts,
 * site colours, table with a repeated header row, alternate row colours and "Page x / y".
 * Used by index.php?action=admin_users_pdf (ADMIN only) to export the users list exactly as filtered/sorted on screen.
 */
class PdfController
{
    private const W = 842;           // A4 landscape, in points (1 pt = 1/72 inch)
    private const H = 595;
    private const M = 36;            // page margin

    private array $pages = [];       // content stream of each page
    private string $cur = '';

    // Helvetica character widths (1/1000 of the font size) for ASCII 32..126 — used to fit the text in the columns
    private const HELV = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,
        278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,
        667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,
        500,722,500,500,500,334,260,334,584];

    private const NAVY = [0.043, 0.145, 0.271];
    private const RED  = [0.906, 0.0, 0.075];
    private const TEAL = [0.055, 0.498, 0.471];
    private const SAND = [0.969, 0.945, 0.910];
    private const GRAY = [0.420, 0.478, 0.561];
    private const INK  = [0.200, 0.267, 0.361];
    private const LINE = [0.902, 0.867, 0.812];

    // ==============================================================
    // USERS REPORT
    // ==============================================================
    /** @param UserModel[] $users */
    public function usersReport(array $users, array $filters, string $exportedBy): void
    {
        $cols = [   // [title, width, alignment]
            ['#', 34, 'L'], ['Full name', 150, 'L'], ['Email', 196, 'L'], ['Phone', 78, 'L'], ['Governorate', 88, 'L'],
            ['Role', 52, 'L'], ['Verified', 50, 'L'], ['Status', 52, 'L'], ['Created', 70, 'L'],
        ];
        $rows = [];
        foreach ($users as $u) {
            $rows[] = [
                'cells' => [(string) $u->getId(), $u->getFullName(), $u->getEmail(), $u->getPhone(), $u->getGovernorate(),
                            ucfirst(strtolower($u->getRole())), $u->isVerified() ? 'Yes' : 'No', $u->isBanned() ? 'Banned' : 'Active',
                            date('d M Y', strtotime($u->getCreatedAt()))],
                'banned' => $u->isBanned(),
            ];
        }

        // description of the filters, written under the title
        $parts = [];
        if ($filters['q'] !== '')        $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['role'] !== '')     $parts[] = 'role ' . ucfirst(strtolower($filters['role']));
        if ($filters['status'] !== '')   $parts[] = $filters['status'];
        if ($filters['verified'] !== '') $parts[] = $filters['verified'] === 'yes' ? 'verified' : 'not verified';
        if ($filters['gov'] !== '')      $parts[] = $filters['gov'];
        $meta = 'Exported on ' . date('d M Y \a\t H:i') . ' by ' . $exportedBy . '  ·  ' . count($rows) . ' account' . (count($rows) === 1 ? '' : 's')
              . '  ·  Filters: ' . ($parts ? implode(', ', $parts) : 'none')
              . '  ·  Sort: ' . (UserController::SORTS[$filters['sort']][0] ?? 'Newest first');

        // ---- pagination: first page has the title block, the others only the table ----
        $rowH = 20; $headH = 22;
        $firstTop = self::H - 150; $otherTop = self::H - 84; $bottom = 52;
        $perFirst = (int) floor(($firstTop - $headH - $bottom) / $rowH);
        $perOther = (int) floor(($otherTop - $headH - $bottom) / $rowH);
        $chunks = [array_slice($rows, 0, $perFirst)];
        for ($i = $perFirst; $i < count($rows); $i += $perOther) {
            $chunks[] = array_slice($rows, $i, $perOther);
        }
        $total = count($chunks);

        foreach ($chunks as $p => $chunk) {
            $this->cur = '';
            $this->brandHeader();
            if ($p === 0) {
                $this->text(self::M, self::H - 98, 'Users list', 18, true, self::NAVY);
                $this->text(self::M, self::H - 116, $this->fit($meta, 9, false, self::W - 2 * self::M), 9, false, self::GRAY);
                $y = $firstTop;
            } else {
                $y = $otherTop;
            }
            // table header
            $x = self::M;
            $this->rect(self::M, $y - $headH, self::W - 2 * self::M, $headH, self::NAVY);
            foreach ($cols as [$title, $w]) {
                $this->text($x + 6, $y - 14.5, strtoupper($title), 8, true, [1, 1, 1]);
                $x += $w;
            }
            $y -= $headH;
            // rows
            if (!$chunk) {
                $this->text(self::M + 6, $y - 16, 'No account matches these filters.', 10, false, self::GRAY);
            }
            foreach ($chunk as $i => $row) {
                if ($i % 2 === 1) {
                    $this->rect(self::M, $y - $rowH, self::W - 2 * self::M, $rowH, self::SAND);
                }
                $x = self::M;
                foreach ($cols as $c => [, $w]) {
                    $bold = $c === 1;
                    $color = $c === 7 ? ($row['banned'] ? self::RED : self::TEAL) : ($c === 0 ? self::GRAY : self::INK);
                    $this->text($x + 6, $y - 13.5, $this->fit($row['cells'][$c], 8.5, $bold || $c === 7, $w - 10), 8.5, $bold || $c === 7, $color);
                    $x += $w;
                }
                $y -= $rowH;
                $this->line(self::M, $y, self::W - self::M, $y, self::LINE);
            }
            // footer
            $this->line(self::M, 38, self::W - self::M, 38, self::LINE);
            $this->text(self::M, 24, 'Win Wselna?  ·  Users report  ·  Confidential: personal data, for administrators only', 8, false, self::GRAY);
            $label = 'Page ' . ($p + 1) . ' / ' . $total;
            $this->text(self::W - self::M - $this->width($label, 8, false), 24, $label, 8, false, self::GRAY);
            $this->pages[] = $this->cur;
        }

        $this->output('winwselna-users-' . date('Y-m-d') . '.pdf');
    }

    /** Navy band with the name of the site, the same on every page. */
    private function brandHeader(): void
    {
        $this->rect(0, self::H - 60, self::W, 60, self::NAVY);
        $this->rect(0, self::H - 63, self::W / 2, 3, self::RED);
        $this->rect(self::W / 2, self::H - 63, self::W / 2, 3, [0.075, 0.659, 0.620]);
        // one text object: the "?" (red) starts exactly where "WIN WSELNA" (white) ends
        $this->cur .= sprintf("BT /F2 20 Tf %.2F %.2F Td %s (WIN WSELNA) Tj %s (?) Tj ET\n",
            self::M, self::H - 37, $this->rgb([1, 1, 1], 'rg'), $this->rgb(self::RED, 'rg'));
        $this->text(self::M, self::H - 51, 'The state in your pocket', 8.5, false, [0.624, 0.702, 0.784]);
        $right = 'Back office  ·  Users & roles';
        $this->text(self::W - self::M - $this->width($right, 10, true), self::H - 37, $right, 10, true, [1, 1, 1]);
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

    // ==============================================================
    // PDF FILE (objects + cross-reference table)
    // ==============================================================
    private function output(string $filename): void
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
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R /Info << /Title (Win Wselna - Users) /Producer (Win Wselna?) >> >>\n"
              . "startxref\n$xref\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store');
        echo $pdf;
    }
}
