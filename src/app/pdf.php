<?php
declare(strict_types=1);

/*
 * Minimaler PDF-Erzeuger ohne Abhängigkeiten (A4, Helvetica, WinAnsi-Zeichensatz).
 * Reicht für Text, Überschriften, Wert-Listen und einfache Tabellen mit Zeilenumbruch
 * und automatischem Seitenumbruch.
 */
final class SimplePdf
{
    private const W = 595.28;
    private const H = 841.89;
    private const ML = 56.0;
    private const MR = 56.0;
    private const MT = 56.0;
    private const MB = 64.0;

    /** Zeichenbreiten (1/1000) für die Zeichen 32–126; andere Zeichen: Standardbreite. */
    private const WIDTHS = [
        'F1' => [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584],
        'F2' => [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584],
    ];

    /** @var string[] */
    private array $pages = [];
    private string $content = '';
    private float $y = 0;

    public function __construct(private string $footer = '')
    {
        $this->newPage();
    }

    public function newPage(): void
    {
        if ($this->content !== '' || $this->pages) {
            $this->pages[] = $this->content;
        }
        $this->content = '';
        $this->y = self::H - self::MT;
    }

    private function width(): float
    {
        return self::W - self::ML - self::MR;
    }

    private static function enc(string $s): string
    {
        $s = strtr($s, ["\u{2009}" => ' ', "\u{202F}" => ' ', "\u{00A0}" => ' ', '→' => '->', '✔' => '', '📞' => '', '✉' => '']);
        $out = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return is_string($out) ? $out : (string)preg_replace('/[^\x20-\x7E]/', '?', $s);
    }

    private static function textWidth(string $enc, string $font, float $size): float
    {
        $w = 0;
        $len = strlen($enc);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($enc[$i]);
            $w += ($c >= 32 && $c <= 126) ? self::WIDTHS[$font][$c - 32] : 556;
        }
        return $w * $size / 1000;
    }

    /** Text (bereits WinAnsi) auf Zeilen der Breite $max umbrechen. */
    private static function wrap(string $enc, string $font, float $size, float $max): array
    {
        $lines = [];
        foreach (preg_split("/\r\n|\n|\r/", $enc) as $para) {
            $words = preg_split('/ +/', $para);
            $line = '';
            foreach ($words as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if (self::textWidth($try, $font, $size) <= $max) {
                    $line = $try;
                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
                // Überlange Wörter (z. B. URLs) hart trennen
                while (self::textWidth($word, $font, $size) > $max && strlen($word) > 1) {
                    $cut = strlen($word);
                    while ($cut > 1 && self::textWidth(substr($word, 0, $cut), $font, $size) > $max) {
                        $cut--;
                    }
                    $lines[] = substr($word, 0, $cut);
                    $word = substr($word, $cut);
                }
                $line = $word;
            }
            $lines[] = $line;
        }
        return $lines;
    }

    private static function esc(string $enc): string
    {
        return strtr($enc, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => '']);
    }

    private function put(float $x, float $y, string $enc, string $font, float $size, string $gray = '0'): void
    {
        $this->content .= sprintf("BT %s g /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $gray, $font, $size, $x, $y, self::esc($enc));
    }

    private function ensure(float $h): void
    {
        if ($this->y - $h < self::MB) {
            $this->newPage();
        }
    }

    public function space(float $h): void
    {
        $this->y -= $h;
    }

    /** Absatz mit Umbruch. */
    public function text(string $s, float $size = 10, bool $bold = false, bool $muted = false, float $indent = 0): void
    {
        $font = $bold ? 'F2' : 'F1';
        $lh = $size * 1.3;
        foreach (self::wrap(self::enc($s), $font, $size, $this->width() - $indent) as $line) {
            $this->ensure($lh);
            $this->y -= $lh;
            $this->put(self::ML + $indent, $this->y + $size * 0.3, $line, $font, $size, $muted ? '0.4' : '0');
        }
    }

    public function heading(string $s, int $level = 1): void
    {
        $size = [1 => 16, 2 => 12.5, 3 => 10.5][$level] ?? 10;
        $this->ensure($size * 3.2);           // Überschrift nicht allein am Seitenende
        $this->space($level === 1 ? 4 : ($level === 2 ? 10 : 6));
        $this->text($s, $size, true);
        if ($level === 2) {
            $this->content .= sprintf("0.75 G 0.6 w %.2F %.2F m %.2F %.2F l S\n", self::ML, $this->y - 2, self::W - self::MR, $this->y - 2);
            $this->space(4);
        }
    }

    /** Wert-Liste: Bezeichnung links, Wert rechts mit Umbruch. */
    public function pairs(array $pairs, float $labelWidth = 150, float $size = 9.5): void
    {
        $lh = $size * 1.3;
        foreach ($pairs as [$label, $value]) {
            $value = trim((string)$value) === '' ? '–' : (string)$value;
            $l = self::wrap(self::enc((string)$label), 'F1', $size, $labelWidth - 8);
            $v = self::wrap(self::enc($value), 'F1', $size, $this->width() - $labelWidth);
            $n = max(count($l), count($v));
            $this->ensure(min($n, 4) * $lh);
            for ($i = 0; $i < $n; $i++) {
                $this->ensure($lh);
                $this->y -= $lh;
                if (isset($l[$i])) {
                    $this->put(self::ML, $this->y + $size * 0.3, $l[$i], 'F1', $size, '0.4');
                }
                if (isset($v[$i])) {
                    $this->put(self::ML + $labelWidth, $this->y + $size * 0.3, $v[$i], 'F1', $size);
                }
            }
            $this->space(2);
        }
    }

    /** Einfache Tabelle; $cols sind Anteile der Breite (Summe 1). */
    public function table(array $headers, array $rows, array $cols, float $size = 8.5): void
    {
        $lh = $size * 1.3;
        $widths = array_map(fn($c) => $c * $this->width(), $cols);
        $row = function (array $cells, string $font) use ($widths, $size, $lh): void {
            $wrapped = [];
            foreach (array_values($cells) as $i => $c) {
                $wrapped[] = self::wrap(self::enc(trim((string)$c) === '' ? '–' : (string)$c), $font, $size, $widths[$i] - 6);
            }
            $n = max(array_map('count', $wrapped));
            $this->ensure($n * $lh + 3);
            for ($line = 0; $line < $n; $line++) {
                $this->y -= $lh;
                $x = self::ML;
                foreach ($wrapped as $i => $lines) {
                    if (isset($lines[$line])) {
                        $this->put($x, $this->y + $size * 0.3, $lines[$line], $font, $size);
                    }
                    $x += $widths[$i];
                }
            }
            $this->y -= 3;
            $this->content .= sprintf("0.85 G 0.4 w %.2F %.2F m %.2F %.2F l S\n", self::ML, $this->y + 1, self::W - self::MR, $this->y + 1);
        };
        $row($headers, 'F2');
        foreach ($rows as $r) {
            $row($r, 'F1');
        }
        $this->space(4);
    }

    public function output(string $title = ''): string
    {
        $pages = $this->pages;
        $pages[] = $this->content;
        $total = count($pages);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $kids = [];
        $next = 5;
        foreach ($pages as $i => $content) {
            $foot = self::enc(trim($this->footer . '   ' . ($i + 1) . ' / ' . $total));
            $content .= sprintf("BT 0.45 g /F1 7.5 Tf %.2F %.2F Td (%s) Tj ET\n", self::ML, self::MB / 2, self::esc($foot));
            $stream = function_exists('gzcompress') ? gzcompress($content) : $content;
            $filter = function_exists('gzcompress') ? ' /Filter /FlateDecode' : '';
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = "$pageId 0 R";
            $objects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $contentId);
            $objects[$contentId] = '<< /Length ' . strlen($stream) . $filter . " >>\nstream\n" . $stream . "\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $total . ' >>';
        $infoId = $next;
        $objects[$infoId] = '<< /Title (' . self::esc(self::enc($title)) . ') /Producer (EmergencyContacts) /CreationDate (D:' . date('YmdHis') . ') >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . ($infoId + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $infoId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . ($infoId + 1) . " /Root 1 0 R /Info $infoId 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $pdf;
    }
}
