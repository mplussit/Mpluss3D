<?php
declare(strict_types=1);

/**
 * Felles for arkene til spillene (Kulespill og Blinkspill): sider av enkle
 * tegneelementer i millimeter fra øvre venstre hjørne:
 *
 *   ['k' => 'rect',   'x', 'y', 'w', 'h', 'f' => fyll, 's' => strek, 'lw', 'd' => [på, av]]
 *   ['k' => 'line',   'x1', 'y1', 'x2', 'y2', 's', 'lw', 'd']
 *   ['k' => 'circle', 'x', 'y', 'r', 'f', 's', 'lw', 'd']
 *   ['k' => 'poly',   'p' => [[x, y], …], 'f', 's', 'lw', 'open' => true for åpen linje]
 *   ['k' => 'text',   'x', 'y' (grunnlinje), 't', 'sz' (mm), 'b' (fet), 'c' (farge), 'a' (L, C, R)]
 *   ['k' => 'group',  'm' => [a, b, c, d, e, f], 'items' => [...]]
 *       elementer i et eget koordinatsystem: (x, y) → (a·x + c·y + e, b·x + d·y + f),
 *       som SVG-attributtet transform="matrix(a b c d e f)"
 *
 * MarblePdf tegner sidene i PDF-en, og public/js/sheet-svg.js tegner arket på
 * 3D-modellen. Tekstbredder måles med FPDFs Helvetica-metrikk.
 */
abstract class SheetPages
{
    public const PAGE_W = 210.0;
    public const PAGE_H = 297.0;

    protected const M = 18.0;                 // marg på oppgavesidene
    protected const INK = '#161616';
    protected const INK2 = '#5d5a55';
    protected const ACCENT = '#a33f0e';
    protected const ORANGE = '#f36d21';
    protected const RULE = '#d9d2c4';
    protected const SOFT = '#f3efe7';
    protected const ANSWER = '#c81e1e';
    private const PT = 25.4 / 72;             // mm per punkt

    /** Gjeldende side: alle sidene er liggende (som i M+ matematikk). */
    protected float $pw = self::PAGE_W;
    protected float $ph = self::PAGE_H;

    protected array $pages = [];
    protected array $warnings = [];
    /** Siden som lages nå, har svar. */
    protected bool $pageAnswers = false;
    private LabelPdf $metrics;

    /** @param bool $fasit fasitutgaven: svarene fylles inn */
    public function __construct(protected bool $fasit)
    {
        $this->metrics = new LabelPdf();
    }

    /** Øverst på hver side, f.eks. «M+ 3D  ·  BLINKSPILL». */
    abstract protected function kicker(): string;

    /** Bunnteksten (innstillingene), samme på alle sider. */
    abstract protected function footerText(): string;

    /** Et merke til venstre for tittelen (tomt når spillet ikke har noe). */
    protected function badge(float $x, float $y, float $size): array
    {
        return [];
    }

    /** @return list<list<int>> */
    public static function combinations(int $n, int $k, int $start = 0): array
    {
        if ($k === 0) {
            return [[]];
        }
        $out = [];
        for ($i = $start; $i <= $n - $k; $i++) {
            foreach (self::combinations($n, $k - 1, $i + 1) as $rest) {
                $out[] = array_merge([$i], $rest);
            }
        }
        return $out;
    }

    /** Regnetegnet slik det skrives på arket. «–» (tankestrek) har samme bredde som et siffer. */
    public static function opSign(string $op): string
    {
        return ['+' => '+', '-' => '–', '*' => '×', '/' => ':'][$op];
    }

    /* ------------------------------------------------------------- Sider */

    protected function addPage(string $kind, string $label, ?int $variant, array $items): void
    {
        $items[] = $this->text(self::M, $this->ph - 6.5, $this->footerText(), 2.3, false, '#828282');
        if ($this->fasit && $this->pageAnswers) {
            // «FASIT» øverst til høyre (til venstre for «Sett n» hvis den står der).
            $x = $this->pw - self::M - ($variant ? $this->tw("Sett $variant", 2.82, true) + 5 : 0);
            $items[] = $this->text($x, 13, 'FASIT', 2.82, true, self::ANSWER, 'R');
        }
        $this->pages[] = [
            'kind' => $kind, 'label' => $label, 'variant' => $variant,
            'o' => $this->pw > $this->ph ? 'L' : 'P', 'w' => $this->pw, 'h' => $this->ph,
            'answers' => $this->pageAnswers,
            'items' => $items,
        ];
        $this->pageAnswers = false;
    }

    /** «Side n av m» på alle sidene. */
    protected function numberPages(): void
    {
        $total = count($this->pages);
        foreach ($this->pages as $i => &$page) {
            $page['items'][] = $this->text($page['w'] - self::M, $page['h'] - 6.5, 'Side ' . ($i + 1) . " av $total", 2.3, false, '#828282', 'R');
        }
        unset($page);
    }

    /** Liggende A4 (alle sidene); $landscape = false gir stående mål. */
    protected function orient(bool $landscape): void
    {
        [$this->pw, $this->ph] = $landscape ? [self::PAGE_H, self::PAGE_W] : [self::PAGE_W, self::PAGE_H];
    }

    /** Innhold slutter over bunnteksten. */
    protected function bottom(): float
    {
        return $this->ph - 21.0;
    }

    /** Topptekst, tittel og ingress som de andre PDF-ene. @return array{0:list<array>,1:float} */
    protected function header(string $title, ?int $num, string $lead): array
    {
        $badge = $this->badge(self::M, 17.5, 10.5);
        $tx = self::M + ($badge ? 14 : 0);
        $items = [
            ...$badge,
            $this->text($tx, 13, $this->kicker(), 2.82, true, self::ACCENT),
            $this->text($tx, 25, $title, 7.76, true, self::INK),
            ['k' => 'rect', 'x' => $tx, 'y' => 28.5, 'w' => 14, 'h' => 1.2, 'f' => self::ORANGE],
        ];
        if ($num) {
            $items[] = $this->text($this->pw - self::M, 13, "Sett $num", 2.82, true, self::INK2, 'R');
        }
        $y = 36.5;
        if ($lead !== '') {
            foreach ($this->wrap($lead, 3.7, $this->pw - 2 * self::M) as $line) {
                $items[] = $this->text(self::M, $y, $line, 3.7, false, self::INK2);
                $y += 5;
            }
            $y += 5;
        }
        return [$items, $y];
    }

    /* ------------------------------------------------------------- Tekst */

    /**
     * Et svar sentrert om (cx, midt) – bare i fasiten, men siden merkes alltid.
     * Skriften krympes så svaret får plass i bredden $w.
     */
    protected function answer(float $cx, float $mid, string $s, float $size, float $w): array
    {
        $this->pageAnswers = true;
        if (!$this->fasit) {
            return [];
        }
        $size = min($size, $size * $w / max(0.1, $this->tw($s, $size, true)));
        return [$this->text($cx, $mid + 0.359 * $size, $s, $size, true, self::ANSWER, 'C')];
    }

    protected function text(float $x, float $y, string $t, float $size, bool $bold, string $color, string $align = 'L'): array
    {
        return ['k' => 'text', 'x' => $x, 'y' => $y, 't' => $t, 'sz' => $size, 'b' => $bold, 'c' => $color, 'a' => $align];
    }

    /** Tekstbredde i mm (Helvetica, størrelse i mm). */
    public function tw(string $s, float $size, bool $bold = false): float
    {
        $this->metrics->SetFont('Helvetica', $bold ? 'B' : '', $size / self::PT);
        return $this->metrics->GetStringWidth(LabelPdf::enc($s));
    }

    /** @return list<string> */
    protected function wrap(string $text, float $size, float $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $try = $line === '' ? $word : "$line $word";
            if ($line !== '' && $this->tw($try, $size) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }
}
