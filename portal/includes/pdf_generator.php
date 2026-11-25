<?php
/**
 * Arusha Dream Football Centre - Zero-Dependency Pure-PHP PDF Generator
 *
 * Generates a clean, valid, printable A4 PDF 1.4 application form for
 * every player registration without requiring Composer or external libraries.
 */

declare(strict_types=1);

class AdfcApplicationPdf
{
    private const PAGE_W = 595.28; // A4 width in pt
    private const PAGE_H = 841.89; // A4 height in pt
    private const MARGIN_L = 42.0;
    private const MARGIN_R = 42.0;

    private string $stream = '';
    private float $y = 0.0;

    /**
     * Generates raw PDF binary bytes for a player registration record.
     *
     * @param array<string, mixed> $app
     */
    public static function generate(array $app): string
    {
        $pdf = new self();
        return $pdf->build($app);
    }

    /**
     * @param array<string, mixed> $app
     */
    private function build(array $app): string
    {
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;

        // Top Brand Header Banner (Dark Navy #0f172a)
        $this->fillRect(0, self::PAGE_H - 96, self::PAGE_W, 96, 0.059, 0.090, 0.165);
        // Green bottom bar (#16a34a) + Gold thin stripe (#ffcb05)
        $this->fillRect(0, self::PAGE_H - 102, self::PAGE_W, 6, 0.086, 0.639, 0.290);
        $this->fillRect(0, self::PAGE_H - 105, self::PAGE_W, 3, 1.000, 0.796, 0.020);

        // Header Text
        $this->text(self::MARGIN_L, self::PAGE_H - 34, 'ARUSHA DREAM FOOTBALL CENTRE', 18, true, 1, 1, 1);
        $this->text(self::MARGIN_L, self::PAGE_H - 52, 'OFFICIAL PLAYER ENROLLMENT APPLICATION FORM', 9.5, true, 1.0, 0.796, 0.020);
        $this->text(self::MARGIN_L, self::PAGE_H - 68, 'Plot No. 36/37DD, Kware Street, Elerai Ward, Sakina Area, P.O. Box 16622, Arusha, Tanzania', 8.2, false, 0.80, 0.85, 0.91);
        $this->text(self::MARGIN_L, self::PAGE_H - 81, 'Tel: +255 752 553 876 / +255 655 424 590  |  Email: info@arushadreamfc.com  |  www.arushadreamfc.com', 8.2, false, 0.80, 0.85, 0.91);

        // Application Metadata Strip
        $this->y = self::PAGE_H - 124;
        $ref     = (string) ($app['application_ref'] ?? ('ADFC-' . date('Y') . '-0000'));
        $status  = strtoupper((string) ($app['status'] ?? 'NEW'));
        $dateStr = !empty($app['created_at']) ? date('d M Y, H:i', strtotime((string) $app['created_at'])) : date('d M Y, H:i');

        $this->fillRect(self::MARGIN_L, $this->y - 26, $contentW, 30, 0.941, 0.992, 0.957);
        $this->strokeRect(self::MARGIN_L, $this->y - 26, $contentW, 30, 0.525, 0.937, 0.675, 0.8);

        $this->text(self::MARGIN_L + 10, $this->y - 10, 'APPLICATION REF:', 8, true, 0.082, 0.502, 0.239);
        $this->text(self::MARGIN_L + 95, $this->y - 10, $ref, 9.5, true, 0.059, 0.090, 0.165);

        $this->text(self::MARGIN_L + 225, $this->y - 10, 'SUBMITTED:', 8, true, 0.082, 0.502, 0.239);
        $this->text(self::MARGIN_L + 282, $this->y - 10, $dateStr, 8.8, false, 0.059, 0.090, 0.165);

        $this->text(self::MARGIN_L + 405, $this->y - 10, 'STATUS:', 8, true, 0.082, 0.502, 0.239);
        $this->text(self::MARGIN_L + 448, $this->y - 10, $status, 8.8, true, 0.086, 0.639, 0.290);

        $this->text(self::MARGIN_L + 10, $this->y - 22, 'OFFICIAL RECORD: Verified player registration filed via Arusha Dream FC Applicant Portal.', 7.6, false, 0.086, 0.396, 0.204);

        $this->y -= 44;

        // Section 1: Player Personal Details
        $this->sectionHeading('1. PLAYER PERSONAL DETAILS');
        $this->twoColRow('Player Full Name', (string) ($app['player_name'] ?? ''), 'Date of Birth / Age', (string) ($app['dob_or_age'] ?? ''));
        $this->twoColRow('Gender', (string) ($app['gender'] ?? ''), 'Nationality', (string) ($app['nationality'] ?? 'Tanzanian'));
        $this->twoColRow('Applicant Account Email', (string) ($app['account_email'] ?? $app['parent_email'] ?? '-'), 'Residential Ward / Street', (string) ($app['location'] ?? ''));

        $this->y -= 10;

        // Section 2: Football Profile & Equipment Sizing
        $this->sectionHeading('2. FOOTBALL PROFILE & KIT SIZING');
        $this->twoColRow('Target Squad / Category', (string) ($app['age_category'] ?? ''), 'Preferred Position', (string) ($app['preferred_position'] ?? ''));
        $this->twoColRow('Preferred Foot', (string) ($app['preferred_foot'] ?? 'Right'), 'Previous Academy / Club', (string) ($app['previous_club'] ?? 'None'));
        $this->twoColRow('Jersey / Kit Size', !empty($app['jersey_size']) ? (string) $app['jersey_size'] : 'Not specified', 'Football Boot Size (EU)', !empty($app['boot_size']) ? (string) $app['boot_size'] : 'Not specified');

        $this->y -= 10;

        // Section 3: Education & Academic Commitment
        $this->sectionHeading('3. EDUCATION & SCHOOL INFORMATION');
        $this->twoColRow('School & Current Class/Grade', (string) ($app['school_grade'] ?? ''), 'Academic / Schedule Notes', !empty($app['academic_notes']) ? (string) $app['academic_notes'] : 'Attends regular school hours');

        $this->y -= 10;

        // Section 4: Parent / Guardian & Emergency Contact
        $this->sectionHeading('4. PARENT / GUARDIAN & EMERGENCY CONTACT');
        $this->twoColRow('Parent / Guardian Name', (string) ($app['parent_name'] ?? ''), 'Relationship', !empty($app['parent_relationship']) ? (string) $app['parent_relationship'] : 'Parent / Guardian');
        $this->twoColRow('Parent Phone / WhatsApp', (string) ($app['parent_phone'] ?? ''), 'Parent Email', !empty($app['parent_email']) ? (string) $app['parent_email'] : '-');
        $this->twoColRow('Emergency Contact Name', !empty($app['emergency_contact_name']) ? (string) $app['emergency_contact_name'] : (string) ($app['parent_name'] ?? '-'), 'Emergency Contact Phone', !empty($app['emergency_contact_phone']) ? (string) $app['emergency_contact_phone'] : (string) ($app['parent_phone'] ?? '-'));

        $this->y -= 10;

        // Section 5: Medical Notes & Safeguarding Declaration
        $this->sectionHeading('5. MEDICAL INFORMATION & SAFEGUARDING DECLARATION');
        $medical = trim((string) ($app['medical_notes'] ?? ''));
        if ($medical === '') {
            $medical = 'None declared. Player is fit to participate in structured youth football training.';
        }
        $this->fullWidthBox('Medical Conditions / Allergies / Special Notes', $medical, 44);

        $declaration = 'I confirm that all information provided in this application is accurate and complete. I agree to abide by the Arusha Dream Football Centre Code of Conduct, Education-First Policy, and Child Safeguarding Standards.';
        $this->fullWidthBox('Applicant / Guardian Declaration (Accepted Digitally)', $declaration, 52);

        $this->y -= 12;

        // Signature / Official Office Use Block
        $halfW = ($contentW - 14) / 2;
        $boxH = 66;
        // Left box: Applicant / Parent
        $this->strokeRect(self::MARGIN_L, $this->y - $boxH, $halfW, $boxH, 0.80, 0.84, 0.89, 0.7);
        $this->text(self::MARGIN_L + 8, $this->y - 14, 'APPLICANT / GUARDIAN CONFIRMATION', 8, true, 0.059, 0.090, 0.165);
        $this->text(self::MARGIN_L + 8, $this->y - 29, 'Name: ' . $this->clip((string) ($app['parent_name'] ?? ''), 34), 8.2, false, 0.20, 0.25, 0.33);
        $this->text(self::MARGIN_L + 8, $this->y - 43, 'Digital Consent: ACCEPTED', 8.2, true, 0.086, 0.639, 0.290);
        $this->text(self::MARGIN_L + 8, $this->y - 57, 'Signature / Date: ________________________', 8, false, 0.39, 0.45, 0.55);

        // Right box: Official Office Use
        $rightX = self::MARGIN_L + $halfW + 14;
        $this->strokeRect($rightX, $this->y - $boxH, $halfW, $boxH, 0.80, 0.84, 0.89, 0.7);
        $this->text($rightX + 8, $this->y - 14, 'FOR OFFICIAL CENTRE USE ONLY', 8, true, 0.059, 0.090, 0.165);
        $this->text($rightX + 8, $this->y - 29, 'Reviewed By: ___________________________', 8, false, 0.39, 0.45, 0.55);
        $this->text($rightX + 8, $this->y - 43, 'Assigned Squad / Coach: _________________', 8, false, 0.39, 0.45, 0.55);
        $this->text($rightX + 8, $this->y - 57, 'Stamp & Approval Date: __________________', 8, false, 0.39, 0.45, 0.55);

        // Footer bar
        $this->fillRect(0, 0, self::PAGE_W, 34, 0.059, 0.090, 0.165);
        $this->text(self::MARGIN_L, 14, 'Arusha Dream Football Centre  |  "Dream - Develop - Believe - Achieve"  |  Generated electronically via ADFC Portal', 7.8, false, 0.80, 0.85, 0.91);

        return $this->compilePdf();
    }

    private function sectionHeading(string $title): void
    {
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;
        $this->fillRect(self::MARGIN_L, $this->y - 18, $contentW, 18, 0.059, 0.090, 0.165);
        $this->fillRect(self::MARGIN_L, $this->y - 18, 4, 18, 0.086, 0.639, 0.290);
        $this->text(self::MARGIN_L + 10, $this->y - 12.5, $title, 8.8, true, 1, 1, 1);
        $this->y -= 22;
    }

    private function twoColRow(string $l1, string $v1, string $l2, string $v2): void
    {
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;
        $halfW    = $contentW / 2;
        $rowH     = 28.0;

        // Left cell
        $this->strokeRect(self::MARGIN_L, $this->y - $rowH, $halfW, $rowH, 0.85, 0.88, 0.92, 0.6);
        $this->text(self::MARGIN_L + 7, $this->y - 10, strtoupper($l1), 6.8, true, 0.39, 0.45, 0.55);
        $this->text(self::MARGIN_L + 7, $this->y - 22, $this->clip($v1 !== '' ? $v1 : '-', 44), 8.8, false, 0.059, 0.090, 0.165);

        // Right cell
        $this->strokeRect(self::MARGIN_L + $halfW, $this->y - $rowH, $halfW, $rowH, 0.85, 0.88, 0.92, 0.6);
        $this->text(self::MARGIN_L + $halfW + 7, $this->y - 10, strtoupper($l2), 6.8, true, 0.39, 0.45, 0.55);
        $this->text(self::MARGIN_L + $halfW + 7, $this->y - 22, $this->clip($v2 !== '' ? $v2 : '-', 44), 8.8, false, 0.059, 0.090, 0.165);

        $this->y -= $rowH;
    }

    private function fullWidthBox(string $label, string $text, float $height): void
    {
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;
        $this->strokeRect(self::MARGIN_L, $this->y - $height, $contentW, $height, 0.85, 0.88, 0.92, 0.6);
        $this->text(self::MARGIN_L + 7, $this->y - 11, strtoupper($label), 6.8, true, 0.39, 0.45, 0.55);

        $lines = $this->wrapLines($text, 94, 3);
        $lineY = $this->y - 22;
        foreach ($lines as $ln) {
            $this->text(self::MARGIN_L + 7, $lineY, $ln, 8.3, false, 0.12, 0.16, 0.23);
            $lineY -= 11;
        }
        $this->y -= $height;
    }

    /**
     * @return list<string>
     */
    private function wrapLines(string $text, int $maxChars, int $maxLines): array
    {
        $clean = preg_replace('/\s+/', ' ', trim($text)) ?? '';
        $wrapped = wordwrap($clean, $maxChars, "\n", true);
        $parts = explode("\n", $wrapped);
        if (count($parts) > $maxLines) {
            $parts = array_slice($parts, 0, $maxLines);
            $parts[$maxLines - 1] = substr($parts[$maxLines - 1], 0, max(0, $maxChars - 3)) . '...';
        }
        return $parts;
    }

    private function clip(string $text, int $max): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($text)) ?? '';
        if (strlen($clean) <= $max) {
            return $clean;
        }
        return substr($clean, 0, $max - 3) . '...';
    }

    private function sanitizePdfText(string $text): string
    {
        // Convert common UTF-8 punctuation to safe WinAnsi / ASCII equivalents
        $map = [
            '•' => '-', '–' => '-', '—' => '-', '’' => "'", '‘' => "'",
            '“' => '"', '”' => '"', '…' => '...', '©' => '(c)',
        ];
        $text = strtr($text, $map);
        $text = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        return $text;
    }

    private function text(float $x, float $y, string $str, float $size, bool $bold, float $r, float $g, float $b): void
    {
        $font = $bold ? 'F2' : 'F1';
        $safe = $this->sanitizePdfText($str);
        $this->stream .= sprintf(
            "BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",
            $font,
            $size,
            $r,
            $g,
            $b,
            $x,
            $y,
            $safe
        );
    }

    private function fillRect(float $x, float $y, float $w, float $h, float $r, float $g, float $b): void
    {
        $this->stream .= sprintf(
            "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n",
            $r,
            $g,
            $b,
            $x,
            $y,
            $w,
            $h
        );
    }

    private function strokeRect(float $x, float $y, float $w, float $h, float $r, float $g, float $b, float $lw = 1.0): void
    {
        $this->stream .= sprintf(
            "%.2F w %.3F %.3F %.3F RG %.2F %.2F %.2F %.2F re S\n",
            $lw,
            $r,
            $g,
            $b,
            $x,
            $y,
            $w,
            $h
        );
    }

    private function compilePdf(): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[3] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            self::PAGE_W,
            self::PAGE_H
        );
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
        $objects[6] = sprintf("<< /Length %d >>\nstream\n%sendstream", strlen($this->stream), $this->stream);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];

        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";
        return $pdf;
    }
}
