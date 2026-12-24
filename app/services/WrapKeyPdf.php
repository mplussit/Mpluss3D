<?php
declare(strict_types=1);

/** Regnenøkkel: veiledning til læreren og teststrimmel i målestokk 1:1, på én liggende A4. */
final class WrapKeyPdf extends WorksheetPdf
{
    /** Det læreren må vite før arkene skrives ut. */
    public const NOTICE = 'Skriv ut oppgavene i M+ i 100 % (faktisk størrelse), ikke “tilpass til side”. Lag oppgavene på siden Regnenøkkel i M+.';
    public const STRIP_Y = 138.0;

    private array $p = [];

    public function __construct(private WrapKeyModel $model)
    {
    }

    protected function kicker(): string
    {
        return 'M+ 3D  ·  REGNENØKKEL';
    }

    protected function pageCount(): int
    {
        return 1;
    }

    protected function footerText(): string
    {
        $d = $this->model->definition();
        $f = [ParameterValidator::class, 'fmt'];
        return 'Regnenøkkel · hakk: ' . mb_strtolower($d['notches'][$this->p['notch']])
            . ' · håndtak: ' . mb_strtolower($d['handles'][$this->p['handle']]['label'])
            . ' · tykkelse ' . $f($this->p['thickness']) . ' mm · snor ' . $f($this->p['cord'])
            . ' mm · ' . $f($this->p['distance']) . ' mm fra første til siste uttrykk';
    }

    public function render(array $p): string
    {
        $this->p = $p;
        $this->newDocument('Regnenøkkel');
        $y = $this->header(1, 'Regnenøkkel', 'Print nøkkelen, og skriv ut oppgavene på papir fra M+.', 'L', 'Veiledning');
        $pdf = $this->pdf;

        $y -= 4;
        $pdf->SetFillColor(255, 243, 205);
        $pdf->SetDrawColor(230, 180, 60);
        $pdf->SetLineWidth(0.3);
        $pdf->RectExact(self::M, $y, $this->contentW(), 8, 'FD');
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->SetTextColor(...self::INK);
        $pdf->TextUtf8(self::M + 3, $y + 5.3, self::NOTICE);
        $y += 15;

        $cord = ParameterValidator::fmt($p['cord']);
        $left = [
            ['h', 'Du trenger'],
            ['li', 'regnenøkkelen'],
            ['li', "ca. 1,8 m snor, $cord mm tykk"],
            ['li', 'en strikk og en saks'],
            ['gap', 5],
            ['h', 'Montering'],
            ['li', 'Klipp ut strimmelen. Brett den på midten, rundt den rette enden av nøkkelen.'],
            ['li', 'Legg forsiden av strimmelen på forsiden av nøkkelen. Fest den med strikken i sporet ved håndtaket.'],
            ['li', 'Tre snoren gjennom snorhullet, og lag en knute på forsiden.'],
        ];
        $middle = [
            ['h', 'Slik brukes nøkkelen'],
            ['li', 'Hold håndtaket ned og forsiden mot deg. Snorhullet er øverst til venstre.'],
            ['li', 'Før snoren bak nøkkelen til hakk 1 på venstre side, og gjennom hakket til forsiden.'],
            ['li', 'Legg snoren over forsiden til hakket ved uttrykket med samme verdi.'],
            ['li', 'Før snoren rundt kanten og over baksiden til neste hakk på venstre side.'],
            ['li', 'Fortsett til alle ti er brukt. Snu nøkkelen: Ligger snoren på strekene, er svarene riktige.'],
        ];
        $this->flowText($left, [[self::M, $y, 76.0]], 9, 4.3);
        $this->flowText($middle, [[self::M + 82, $y, 76.0]], 9, 4.3);

        $x = self::M + 164;
        $this->subheadingAt($x, $y, 'Kontroller utskriften');
        $this->paragraph($y + 2.5, 'Teststrimmelen nederst viser om nøkkelen passer til målene du har valgt. Den viser ikke om '
            . 'oppgavearket fra M+ er skrevet ut riktig. Blir arket krympet til 97 %, står det siste uttrykket ca. 4 mm feil.', 9, 4.3, $x, 96);
        $pdf->Ruler100($x - 2, $y + 47, 'Kontrollinje: 100 mm', 'Mål linjen. Er den ikke 100 mm, skriver du ut på nytt i 100 %.', true);

        $this->strip();
        $this->footer();
        return $pdf->Output('S');
    }

    /** Teststrimmelen. Håndtaket er mot høyre: startsiden er nederst, forsiden er høyre halvdel. */
    private function strip(): void
    {
        $pdf = $this->pdf;
        $sheet = $this->model->definition()['sheet'];
        $fold = $this->pageW() / 2;
        $y1 = self::STRIP_Y;
        $y2 = $y1 + $sheet['width'];

        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(...self::INK);
        $pdf->TextUtf8(self::M, $y1 - 2.5, 'Teststrimmel i målestokk 1:1. Klipp langs kanten og brett på den stiplede linjen.');

        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(0.2);
        $pdf->RectExact($fold - $sheet['half'], $y1, 2 * $sheet['half'], $sheet['width']);
        $pdf->SetDash(2, 1.5);
        $pdf->LineExact($fold, $y1, $fold, $y2);
        $pdf->SetDash();

        // Tall og streker på forsiden. Teksten leses med håndtaket ned, derfor er den dreid.
        foreach ($this->model->shape($this->p)->paperX() as $i => $dx) {
            $x = $fold + $dx;
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(0.25);
            $pdf->LineExact($x, $y1, $x, $y1 + 2.5);
            $pdf->LineExact($x, $y2 - 2.5, $x, $y2);
            $pdf->LineExact($x, $y1 + 8.5, $x, $y2 - 8.5);
            $s = (string) ($i + 1);
            $pdf->SetFont('Helvetica', 'B', 11);
            $w = $pdf->GetStringWidth($s);
            foreach ([$y1 + 5.5, $y2 - 5.5] as $cy) {
                $pdf->TextRotated($x + $this->capH(11) / 2, $cy + $w / 2, $s, 90);
            }
        }
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(...self::INK2);
        foreach ([[$fold + 8, 'FORSIDE'], [$fold - 6, 'BAKSIDE']] as [$x, $s]) {
            $pdf->TextRotated($x, $y1 + ($sheet['width'] + $pdf->GetStringWidth($s)) / 2, $s, 90);
        }
    }
}
