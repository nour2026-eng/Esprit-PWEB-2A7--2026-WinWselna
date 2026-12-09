<?php
/**
 * Controller/event/QrCode.php — QR code generator in pure PHP (no library, works offline).
 * Byte mode, error correction level M (15 % of the code can be damaged), versions 1 to 10
 * (up to 213 characters: enough for the URL of an event ticket).
 *
 *   $qr = QrCode::encode('https://…');   // matrix of booleans (true = dark module)
 *   echo QrCode::svg('https://…');       // <svg> to print in a page
 *   QrCode::matrix(…) is also drawn as vector squares in the PDF ticket (PdfDocument::qr).
 *
 * Steps (ISO/IEC 18004): data bits → Reed-Solomon error correction (GF(256)) → interleaving of the blocks
 * → placement in zigzag next to the function patterns (finders, timing, alignment) → best of the 8 masks
 * (lowest penalty) → format and version information.
 */
class QrCode
{
    /** Level M, versions 1–10: [total codewords, EC codewords per block, number of blocks] */
    private const VERSIONS = [
        1 => [26, 10, 1], 2 => [44, 16, 1], 3 => [70, 26, 1], 4 => [100, 18, 2], 5 => [134, 24, 2],
        6 => [172, 16, 4], 7 => [196, 18, 4], 8 => [242, 22, 4], 9 => [292, 22, 5], 10 => [346, 26, 5],
    ];
    /** Centers of the alignment patterns per version. */
    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];
    private const EC_LEVEL_M = 0;            // format bits of level M

    private int $size;
    private array $modules = [];             // [y][x] => bool
    private array $isFunction = [];          // [y][x] => bool

    /** @return bool[][] the matrix [row][column], true = dark */
    public static function encode(string $text): array
    {
        $len = strlen($text);
        $version = 0;
        foreach (self::VERSIONS as $v => [$total, $ec, $blocks]) {
            $capacityBits = ($total - $ec * $blocks) * 8;
            if (4 + ($v < 10 ? 8 : 16) + 8 * $len <= $capacityBits) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new InvalidArgumentException('Text too long for a QR code (max 213 bytes).');
        }
        $qr = new self($version);
        $qr->build($version, $text);
        return $qr->modules;
    }

    /** Inline SVG (crisp at any size, no JavaScript, CSP friendly). */
    public static function svg(string $text, int $px = 180, string $dark = '#0B2545'): string
    {
        $m = self::encode($text);
        $n = count($m);
        $quiet = 4;                                       // white margin required around the code
        $path = '';
        foreach ($m as $y => $row) {
            for ($x = 0; $x < $n; $x++) {
                if ($row[$x]) {                          // merge a run of dark modules in one rectangle
                    $start = $x;
                    while ($x + 1 < $n && $row[$x + 1]) {
                        $x++;
                    }
                    $path .= 'M' . ($start + $quiet) . ' ' . ($y + $quiet) . 'h' . ($x - $start + 1) . 'v1h-' . ($x - $start + 1) . 'z';
                }
            }
        }
        $box = $n + 2 * $quiet;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $box . ' ' . $box . '" width="' . $px . '" height="' . $px
             . '" shape-rendering="crispEdges" role="img" aria-label="QR code"><rect width="100%" height="100%" fill="#fff"/><path fill="'
             . $dark . '" d="' . $path . '"/></svg>';
    }

    // ==============================================================
    private function __construct(int $version)
    {
        $this->size = 17 + 4 * $version;
        $row = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);
    }

    private function build(int $version, string $text): void
    {
        [$total, $ecLen, $numBlocks] = self::VERSIONS[$version];
        $dataLen = $total - $ecLen * $numBlocks;

        // 1. data bits: mode "byte" (0100) + length + bytes + terminator + padding
        $bits = [];
        $push = function (int $value, int $count) use (&$bits): void {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $push(0b0100, 4);
        $push(strlen($text), $version < 10 ? 8 : 16);
        foreach (str_split($text) as $ch) {
            $push(ord($ch), 8);
        }
        $capacity = $dataLen * 8;
        $push(0, min(4, $capacity - count($bits)));
        $push(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $push($pad, 8);
        }
        $data = [];
        foreach (array_chunk($bits, 8) as $byte) {
            $data[] = bindec(implode('', $byte));
        }

        // 2. Reed-Solomon error correction per block, then interleaving
        $codewords = $this->addEccAndInterleave($data, $total, $ecLen, $numBlocks);

        // 3. function patterns, then the data in zigzag
        $this->drawFunctionPatterns($version);
        $this->drawCodewords($codewords);

        // 4. the mask with the lowest penalty
        $best = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $penalty = $this->penalty();
            if ($penalty < $bestPenalty) {
                $best = $mask;
                $bestPenalty = $penalty;
            }
            $this->applyMask($mask);                       // XOR again = undo
        }
        $this->applyMask($best);
        $this->drawFormatBits($best);
    }

    // ---------- error correction ----------
    private static function gfMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::gfMultiply($coef, $factor);
            }
        }
        return $result;
    }

    private function addEccAndInterleave(array $data, int $total, int $ecLen, int $numBlocks): array
    {
        $numShort = $numBlocks - $total % $numBlocks;
        $shortLen = intdiv($total, $numBlocks);
        $divisor = self::rsDivisor($ecLen);
        $blocks = [];
        for ($i = 0, $k = 0; $i < $numBlocks; $i++) {
            $dat = array_slice($data, $k, $shortLen - $ecLen + ($i < $numShort ? 0 : 1));
            $k += count($dat);
            $ecc = self::rsRemainder($dat, $divisor);
            if ($i < $numShort) {
                $dat[] = 0;                                  // placeholder, skipped below
            }
            $blocks[] = array_merge($dat, $ecc);
        }
        $result = [];
        for ($i = 0, $n = count($blocks[0]); $i < $n; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortLen - $ecLen || $j >= $numShort) {
                    $result[] = $block[$i];
                }
            }
        }
        return $result;
    }

    // ---------- placement ----------
    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(int $version): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) {                         // timing patterns
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {   // 3 finder patterns + separators
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $s && $y >= 0 && $y < $s) {
                        $dist = max(abs($dx), abs($dy));
                        $this->setFunction($x, $y, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }
        $pos = self::ALIGN[$version];                        // alignment patterns
        $last = count($pos) - 1;
        foreach ($pos as $i => $ay) {
            foreach ($pos as $j => $ax) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;                                // on a finder pattern
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->setFunction($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0);                            // reserves the format area
        if ($version >= 7) {                                 // version information (2 copies)
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = $version << 12 | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $s - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->setFunction($a, $b, $bit);
                $this->setFunction($b, $a, $bit);
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $data = self::EC_LEVEL_M << 3 | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rem) ^ 0x5412;
        $bit = fn(int $i) => (($bits >> $i) & 1) === 1;
        $s = $this->size;
        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($s - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $s - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $s - 8, true);                 // the "dark module"
    }

    private function drawCodewords(array $codewords): void
    {
        $s = $this->size;
        $total = count($codewords) * 8;
        $i = 0;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;                                  // skip the vertical timing column
            }
            for ($vert = 0; $vert < $s; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $s - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** Penalty score of the current matrix (lower = easier to scan). */
    private function penalty(): int
    {
        $s = $this->size;
        $m = $this->modules;
        $score = 0;
        $dark = 0;
        $lines = [];
        for ($i = 0; $i < $s; $i++) {
            $row = '';
            $col = '';
            for ($j = 0; $j < $s; $j++) {
                $row .= $m[$i][$j] ? '1' : '0';
                $col .= $m[$j][$i] ? '1' : '0';
            }
            $lines[] = $row;
            $lines[] = $col;
            $dark += substr_count($row, '1');
        }
        foreach ($lines as $line) {
            // N1: 5 or more modules of the same color in a row
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            foreach ($runs[0] as $run) {
                $score += 3 + strlen($run) - 5;
            }
            // N3: patterns that look like a finder (1:1:3:1:1 with 4 light modules)
            $score += 40 * (substr_count($line, '10111010000') + substr_count($line, '00001011101'));
        }
        // N2: 2×2 blocks of the same color
        for ($y = 0; $y < $s - 1; $y++) {
            for ($x = 0; $x < $s - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }
        // N4: balance dark / light
        $score += 10 * intdiv((int) abs($dark * 100 / ($s * $s) - 50), 5);
        return $score;
    }
}
