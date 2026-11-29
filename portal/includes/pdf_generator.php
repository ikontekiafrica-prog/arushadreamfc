<?php
/**
 * Arusha Dream Football Centre - Formal A4 Application PDF Generator
 *
 * Pure-PHP PDF 1.4 generator (zero external dependencies) producing a crisp,
 * formal institutional enrollment form featuring the official Centre logo,
 * Player and Guardian passport photographs, structured tables, and signatures.
 */

declare(strict_types=1);

class AdfcApplicationPdf
{
    private const PAGE_W   = 595.28; // A4 width (pt)
    private const PAGE_H   = 841.89; // A4 height (pt)
    private const MARGIN_L = 44.0;
    private const MARGIN_R = 44.0;

    private string $stream = '';
    private float $y = 0.0;

    /**
     * Embedded JPEG XObjects: name => [width, height, bytes]
     *
     * @var array<string, array{w: int, h: int, data: string}>
     */
    private array $images = [];
    private int $imageSeq = 0;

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
     * Maps raw database status values cleanly to Pending, Accepted, or Rejected.
     */
    public static function formatStatus(string $raw): string
    {
        return match (strtolower(trim($raw))) {
            'accepted', 'enrolled' => 'ACCEPTED',
            'rejected', 'archived' => 'REJECTED',
            default                => 'PENDING',
        };
    }

    /**
     * @param array<string, mixed> $app
     */
    private function build(array $app): string
    {
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;
        $rightEdge = self::PAGE_W - self::MARGIN_R;

        // ====================================================================
        // 1. FORMAL INSTITUTIONAL LETTERHEAD (WHITE PAPER, LOGO + CRISP RULES)
        // ====================================================================
        $topY = self::PAGE_H - 36.0;

        $logoPath = $this->resolveAssetPath('images/logo.png');
        $logoSize = 54.0;
        $hasLogo  = false;
        if ($logoPath !== null) {
            $logoId = $this->registerImage($logoPath, 220, 220, false);
            if ($logoId !== null) {
                $this->drawImage($logoId, self::MARGIN_L, $topY - $logoSize, $logoSize, $logoSize);
                $hasLogo = true;
            }
        }

        $headerTextX = $hasLogo ? (self::MARGIN_L + $logoSize + 14.0) : self::MARGIN_L;
        $this->text($headerTextX, $topY - 14.0, 'ARUSHA DREAM FOOTBALL CENTRE', 15.0, true, 0.08, 0.08, 0.08);
        $this->text($headerTextX, $topY - 27.0, 'National Sports Council of Tanzania  |  Registration No. NSC 15145', 8.4, true, 0.25, 0.25, 0.25);
        $this->text($headerTextX, $topY - 39.0, 'Plot No. 36/37DD, Kware Street, Elerai Ward, Sakina Area, P.O. Box 16622, Arusha, Tanzania', 8.0, false, 0.30, 0.30, 0.30);
        $this->text($headerTextX, $topY - 50.0, 'Tel: +255 752 553 876 / +255 655 424 590   |   Email: info@arushadreamfc.com   |   www.arushadreamfc.com', 8.0, false, 0.30, 0.30, 0.30);

        // Classic double horizontal rule
        $ruleY = $topY - 62.0;
        $this->drawLine(self::MARGIN_L, $ruleY, $rightEdge, $ruleY, 0.12, 0.12, 0.12, 1.3);
        $this->drawLine(self::MARGIN_L, $ruleY - 2.5, $rightEdge, $ruleY - 2.5, 0.35, 0.35, 0.35, 0.5);

        // Document Title
        $this->y = $ruleY - 21.0;
        $this->text(self::MARGIN_L, $this->y, 'OFFICIAL PLAYER ENROLLMENT APPLICATION FORM', 11.2, true, 0.08, 0.08, 0.08);
        $this->y -= 11.0;

        // ====================================================================
        // 2. APPLICATION REFERENCE & STATUS TABLE
        // ====================================================================
        $ref     = (string) ($app['application_ref'] ?? ('ADFC-' . date('Y') . '-0000'));
        $status  = self::formatStatus((string) ($app['status'] ?? 'pending'));
        $dateStr = !empty($app['created_at']) ? date('d M Y, H:i', strtotime((string) $app['created_at'])) : date('d M Y, H:i');

        $metaH = 28.0;
        $col1W = $contentW * 0.38;
        $col2W = $contentW * 0.34;
        $col3W = $contentW - $col1W - $col2W;

        $this->drawCell(self::MARGIN_L, $this->y - $metaH, $col1W, $metaH, 'APPLICATION REFERENCE', $ref, true);
        $this->drawCell(self::MARGIN_L + $col1W, $this->y - $metaH, $col2W, $metaH, 'DATE SUBMITTED', $dateStr, false);
        $this->drawCell(self::MARGIN_L + $col1W + $col2W, $this->y - $metaH, $col3W, $metaH, 'APPLICATION STATUS', $status, true);

        $this->y -= ($metaH + 14.0);

        // ====================================================================
        // 3. SECTION 1: PLAYER PERSONAL INFORMATION + PLAYER PASSPORT PHOTO
        // ====================================================================
        $this->sectionHeading('SECTION 1: PLAYER PERSONAL INFORMATION & APPLICATION GROUP');

        $photoW   = 86.0;
        $photoGap = 10.0;
        $leftW    = $contentW - $photoW - $photoGap;
        $rowH     = 26.5;
        $sec1H    = $rowH * 4;
        $sec1Top  = $this->y;

        $playerEmail = strtolower((string) ($app['account_email'] ?? $app['parent_email'] ?? '-'));
        $playerPhone = !empty($app['account_phone']) ? (string) $app['account_phone'] : '-';

        $this->drawRowInWidth(self::MARGIN_L, $leftW, $rowH, 'Player Full Name', (string) ($app['player_name'] ?? ''), 'Date of Birth', (string) ($app['dob_or_age'] ?? ''), 0.62);
        $this->drawRowInWidth(self::MARGIN_L, $leftW, $rowH, 'Gender', (string) ($app['gender'] ?? ''), 'Application Group', (string) ($app['age_category'] ?? ''), 0.45);
        $this->drawRowInWidth(self::MARGIN_L, $leftW, $rowH, 'Nationality', (string) ($app['nationality'] ?? 'TANZANIAN'), 'Region', (string) ($app['location'] ?? ''), 0.45);
        $this->drawRowInWidth(self::MARGIN_L, $leftW, $rowH, 'Account Email', $playerEmail, 'Player Contact', $playerPhone, 0.58);

        // Player Passport Photo Frame aligned cleanly with Section 1 rows
        $this->drawPhotoBox(
            self::MARGIN_L + $leftW + $photoGap,
            $sec1Top - $sec1H,
            $photoW,
            $sec1H,
            (string) ($app['passport_photo_url'] ?? ''),
            'PLAYER PHOTO'
        );

        $this->y -= 14.0;

        // ====================================================================
        // 4. SECTION 2: GUARDIAN & ALTERNATIVE CONTACT + GUARDIAN PASSPORT PHOTO
        // ====================================================================
        $this->sectionHeading('SECTION 2: GUARDIAN & ALTERNATIVE CONTACT DETAILS');

        $sec2RowH = 33.0;
        $sec2H    = $sec2RowH * 3;
        $sec2Top  = $this->y;

        $guardianName  = (string) ($app['parent_name'] ?? '');
        $guardianRel   = !empty($app['parent_relationship']) ? (string) $app['parent_relationship'] : '-';
        $guardianPhone = (string) ($app['parent_phone'] ?? '');
        $altName       = !empty($app['emergency_contact_name']) ? (string) $app['emergency_contact_name'] : '-';
        $altPhone      = !empty($app['emergency_contact_phone']) ? (string) $app['emergency_contact_phone'] : '-';

        // Row 1: Guardian Full Name (full width beside photo so 3 names never clip)
        $this->drawCell(self::MARGIN_L, $this->y - $sec2RowH, $leftW, $sec2RowH, 'GUARDIAN FULL NAME', $guardianName !== '' ? $guardianName : '-', true);
        $this->y -= $sec2RowH;

        // Row 2: Relationship | Guardian Phone
        $this->drawRowInWidth(self::MARGIN_L, $leftW, $sec2RowH, 'Relationship', $guardianRel, 'Guardian Phone', $guardianPhone, 0.48);

        // Row 3: Alternative Contact Name | Alternative Contact Phone
        $this->drawRowInWidth(self::MARGIN_L, $leftW, $sec2RowH, 'Alternative Contact Name', $altName, 'Alternative Contact Phone', $altPhone, 0.56);

        // Guardian Passport Photo Frame aligned cleanly with Section 2 rows
        $this->drawPhotoBox(
            self::MARGIN_L + $leftW + $photoGap,
            $sec2Top - $sec2H,
            $photoW,
            $sec2H,
            (string) ($app['guardian_photo_url'] ?? ''),
            'GUARDIAN PHOTO'
        );

        $this->y -= 14.0;

        // ====================================================================
        // 5. SECTION 3: MEDICAL INFORMATION & DECLARATION
        // ====================================================================
        $this->sectionHeading('SECTION 3: MEDICAL INFORMATION & SAFEGUARDING DECLARATION');

        $medical = trim((string) ($app['medical_notes'] ?? ''));
        if ($medical === '') {
            $medical = 'NONE DECLARED.';
        }
        $this->fullWidthBox('Medical Notes', $medical, 44.0);

        $declaration = 'I confirm that all information provided in this application is accurate and complete. I agree to abide by the Arusha Dream Football Centre Code of Conduct, Education-First Policy, and Child Safeguarding Standards.';
        $this->fullWidthBox('Safeguarding & Code of Conduct Declaration', $declaration, 50.0);

        $this->y -= 14.0;

        // ====================================================================
        // 6. SECTION 4: SIGNATURES & OFFICIAL USE ONLY
        // ====================================================================
        $halfW  = ($contentW - 14.0) / 2.0;
        $boxH   = 88.0;
        $boxBot = $this->y - $boxH;

        // Left Box: Applicant / Guardian Confirmation
        $this->strokeRect(self::MARGIN_L, $boxBot, $halfW, $boxH, 0.25, 0.25, 0.25, 0.7);
        $this->fillRect(self::MARGIN_L, $this->y - 18.0, $halfW, 18.0, 0.94, 0.94, 0.94);
        $this->strokeRect(self::MARGIN_L, $this->y - 18.0, $halfW, 18.0, 0.25, 0.25, 0.25, 0.7);
        $this->text(self::MARGIN_L + 8.0, $this->y - 12.2, 'APPLICANT / GUARDIAN CONFIRMATION', 7.8, true, 0.08, 0.08, 0.08);
        $this->text(self::MARGIN_L + 8.0, $this->y - 34.0, 'Guardian Name: ' . $this->clip($guardianName !== '' ? $guardianName : '-', 30), 8.2, false, 0.12, 0.12, 0.12);
        $this->text(self::MARGIN_L + 8.0, $this->y - 49.0, 'Digital Consent: CONFIRMED', 8.2, true, 0.12, 0.12, 0.12);
        $this->text(self::MARGIN_L + 8.0, $this->y - 65.0, 'Signature: _____________________________', 8.0, false, 0.20, 0.20, 0.20);
        $this->text(self::MARGIN_L + 8.0, $this->y - 79.0, 'Date: __________________________________', 8.0, false, 0.20, 0.20, 0.20);

        // Right Box: For Official Centre Use Only (no Assigned Squad / Coach line)
        $rightX = self::MARGIN_L + $halfW + 14.0;
        $this->strokeRect($rightX, $boxBot, $halfW, $boxH, 0.25, 0.25, 0.25, 0.7);
        $this->fillRect($rightX, $this->y - 18.0, $halfW, 18.0, 0.94, 0.94, 0.94);
        $this->strokeRect($rightX, $this->y - 18.0, $halfW, 18.0, 0.25, 0.25, 0.25, 0.7);
        $this->text($rightX + 8.0, $this->y - 12.2, 'FOR OFFICIAL CENTRE USE ONLY', 7.8, true, 0.08, 0.08, 0.08);
        $this->text($rightX + 8.0, $this->y - 34.0, 'Reviewed By: ___________________________', 8.0, false, 0.20, 0.20, 0.20);
        $this->text($rightX + 8.0, $this->y - 49.0, 'Status:  ' . $status, 8.2, true, 0.12, 0.12, 0.12);
        $this->text($rightX + 8.0, $this->y - 65.0, 'Official Stamp: ________________________', 8.0, false, 0.20, 0.20, 0.20);
        $this->text($rightX + 8.0, $this->y - 79.0, 'Approval Date: _________________________', 8.0, false, 0.20, 0.20, 0.20);

        // ====================================================================
        // 7. MINIMAL FORMAL FOOTER
        // ====================================================================
        $this->drawLine(self::MARGIN_L, 42.0, $rightEdge, 42.0, 0.35, 0.35, 0.35, 0.6);
        $this->text(
            self::MARGIN_L,
            29.0,
            'Arusha Dream Football Centre  |  NSC Reg. No. 15145  |  Official Enrollment Application Record  |  Ref: ' . $ref,
            7.5,
            false,
            0.35,
            0.35,
            0.35
        );

        return $this->compilePdf();
    }

    private function sectionHeading(string $title): void
    {
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;
        $h = 18.0;
        $this->fillRect(self::MARGIN_L, $this->y - $h, $contentW, $h, 0.93, 0.93, 0.93);
        $this->strokeRect(self::MARGIN_L, $this->y - $h, $contentW, $h, 0.25, 0.25, 0.25, 0.7);
        $this->text(self::MARGIN_L + 8.0, $this->y - 12.2, $title, 8.3, true, 0.08, 0.08, 0.08);
        $this->y -= $h;
    }

    private function drawCell(
        float $x,
        float $yBottom,
        float $w,
        float $h,
        string $label,
        string $value,
        bool $boldValue = false
    ): void {
        $this->strokeRect($x, $yBottom, $w, $h, 0.35, 0.35, 0.35, 0.55);
        $top = $yBottom + $h;
        $this->text($x + 6.5, $top - 9.5, strtoupper($label), 6.5, true, 0.38, 0.38, 0.38);

        $maxChars = max(12, (int) floor(($w - 13.0) / 4.9));
        $valY = $yBottom + max(6.5, ($h - 14.0) * 0.42);
        $this->text(
            $x + 6.5,
            $valY,
            $this->clip($value !== '' ? $value : '-', $maxChars),
            8.8,
            $boldValue,
            0.08,
            0.08,
            0.08
        );
    }

    private function drawRowInWidth(
        float $x,
        float $totalW,
        float $rowH,
        string $l1,
        string $v1,
        string $l2,
        string $v2,
        float $leftRatio = 0.5
    ): void {
        $w1 = $totalW * $leftRatio;
        $w2 = $totalW - $w1;
        $yBot = $this->y - $rowH;

        $this->drawCell($x, $yBot, $w1, $rowH, $l1, $v1, false);
        $this->drawCell($x + $w1, $yBot, $w2, $rowH, $l2, $v2, false);
        $this->y -= $rowH;
    }

    private function fullWidthBox(string $label, string $text, float $height): void
    {
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;
        $this->strokeRect(self::MARGIN_L, $this->y - $height, $contentW, $height, 0.35, 0.35, 0.35, 0.55);
        $this->text(self::MARGIN_L + 7.0, $this->y - 10.5, strtoupper($label), 6.6, true, 0.38, 0.38, 0.38);

        $lines = $this->wrapLines($text, 94, 3);
        $lineY = $this->y - 22.0;
        foreach ($lines as $ln) {
            $this->text(self::MARGIN_L + 7.0, $lineY, $ln, 8.2, false, 0.12, 0.12, 0.12);
            $lineY -= 11.0;
        }
        $this->y -= $height;
    }

    private function drawPhotoBox(
        float $x,
        float $yBottom,
        float $w,
        float $h,
        string $relativePath,
        string $caption
    ): void {
        $captionH = 14.0;
        $innerPad = 3.0;

        // Outer frame
        $this->strokeRect($x, $yBottom, $w, $h, 0.25, 0.25, 0.25, 0.7);

        // Caption strip at bottom of frame
        $this->fillRect($x, $yBottom, $w, $captionH, 0.94, 0.94, 0.94);
        $this->strokeRect($x, $yBottom, $w, $captionH, 0.25, 0.25, 0.25, 0.6);
        $captionX = $x + max(4.0, ($w - (strlen($caption) * 3.85)) / 2.0);
        $this->text($captionX, $yBottom + 4.3, $caption, 6.4, true, 0.18, 0.18, 0.18);

        $imgX = $x + $innerPad;
        $imgY = $yBottom + $captionH + $innerPad;
        $imgW = $w - ($innerPad * 2.0);
        $imgH = $h - $captionH - ($innerPad * 2.0);

        $absPath = $this->resolveAssetPath($relativePath);
        if ($absPath !== null) {
            $targetPxW = max(160, (int) round($imgW * 3.0));
            $targetPxH = max(180, (int) round($imgH * 3.0));
            $imgId = $this->registerImage($absPath, $targetPxW, $targetPxH, true);
            if ($imgId !== null) {
                $this->drawImage($imgId, $imgX, $imgY, $imgW, $imgH);
                return;
            }
        }

        // Formal fallback label if photo file is unavailable
        $this->text($x + 14.0, $imgY + ($imgH / 2.0), 'NO PHOTO', 7.2, false, 0.50, 0.50, 0.50);
    }

    /**
     * Resolves a site-relative image path safely within the project root.
     */
    private function resolveAssetPath(string $relativePath): ?string
    {
        $clean = trim(str_replace('\\', '/', $relativePath));
        if ($clean === '' || str_contains($clean, '..')) {
            return null;
        }
        $clean = ltrim($clean, './');
        $siteRoot = dirname(__DIR__, 2); // d:\my-workshop\projects\arushadreamfc
        $candidate = $siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }
        return null;
    }

    /**
     * Loads any GD-supported image, flattens alpha onto white, fits/crops cleanly,
     * and encodes it as RGB JPEG bytes for PDF /DCTDecode embedding.
     */
    private function registerImage(string $absPath, int $targetW, int $targetH, bool $coverCrop): ?string
    {
        if (!extension_loaded('gd')) {
            return null;
        }
        $raw = @file_get_contents($absPath);
        if ($raw === false || $raw === '') {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if (!$src) {
            return null;
        }

        // Auto-orient smartphone JPEG uploads when EXIF is available
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($absPath);
            if (is_array($exif) && !empty($exif['Orientation'])) {
                $ori = (int) $exif['Orientation'];
                if ($ori === 3) {
                    $rot = @imagerotate($src, 180, 0);
                    if ($rot) { imagedestroy($src); $src = $rot; }
                } elseif ($ori === 6) {
                    $rot = @imagerotate($src, -90, 0);
                    if ($rot) { imagedestroy($src); $src = $rot; }
                } elseif ($ori === 8) {
                    $rot = @imagerotate($src, 90, 0);
                    if ($rot) { imagedestroy($src); $src = $rot; }
                }
            }
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        if ($srcW <= 0 || $srcH <= 0) {
            imagedestroy($src);
            return null;
        }

        $dst = imagecreatetruecolor($targetW, $targetH);
        if (!$dst) {
            imagedestroy($src);
            return null;
        }

        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $white);
        imagealphablending($dst, true);

        if ($coverCrop) {
            // Cover-crop portrait photos (centered X, slight upper bias Y so faces stay framed)
            $srcRatio = $srcW / $srcH;
            $dstRatio = $targetW / $targetH;
            if ($srcRatio > $dstRatio) {
                $cropH = $srcH;
                $cropW = (int) round($srcH * $dstRatio);
                $srcX  = (int) round(($srcW - $cropW) / 2);
                $srcY  = 0;
            } else {
                $cropW = $srcW;
                $cropH = (int) round($srcW / $dstRatio);
                $srcX  = 0;
                $srcY  = (int) round(($srcH - $cropH) * 0.25);
            }
            imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $targetW, $targetH, $cropW, $cropH);
        } else {
            // Contain-fit logos cleanly on white without cropping
            $scale = min($targetW / $srcW, $targetH / $srcH);
            $drawW = max(1, (int) round($srcW * $scale));
            $drawH = max(1, (int) round($srcH * $scale));
            $dstX  = (int) round(($targetW - $drawW) / 2);
            $dstY  = (int) round(($targetH - $drawH) / 2);
            imagecopyresampled($dst, $src, $dstX, $dstY, 0, 0, $drawW, $drawH, $srcW, $srcH);
        }

        ob_start();
        imagejpeg($dst, null, 88);
        $jpegData = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        if ($jpegData === '') {
            return null;
        }

        $this->imageSeq++;
        $name = 'Im' . $this->imageSeq;
        $this->images[$name] = [
            'w'    => $targetW,
            'h'    => $targetH,
            'data' => $jpegData,
        ];
        return $name;
    }

    private function drawImage(string $name, float $x, float $y, float $w, float $h): void
    {
        $this->stream .= sprintf(
            "q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n",
            $w,
            $h,
            $x,
            $y,
            $name
        );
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
        return substr($clean, 0, max(1, $max - 3)) . '...';
    }

    private function sanitizePdfText(string $text): string
    {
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

    private function drawLine(float $x1, float $y1, float $x2, float $y2, float $r, float $g, float $b, float $lw = 0.8): void
    {
        $this->stream .= sprintf(
            "%.2F w %.3F %.3F %.3F RG %.2F %.2F m %.2F %.2F l S\n",
            $lw,
            $r,
            $g,
            $b,
            $x1,
            $y1,
            $x2,
            $y2
        );
    }

    private function compilePdf(): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
        $objects[6] = sprintf("<< /Length %d >>\nstream\n%sendstream", strlen($this->stream), $this->stream);

        $xObjectEntries = [];
        $nextObjNum = 7;
        foreach ($this->images as $name => $img) {
            $objNum = $nextObjNum++;
            $xObjectEntries[] = "/{$name} {$objNum} 0 R";
            $objects[$objNum] = sprintf(
                "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                $img['w'],
                $img['h'],
                strlen($img['data']),
                $img['data']
            );
        }

        $xObjDict = $xObjectEntries ? (' /XObject << ' . implode(' ', $xObjectEntries) . ' >>') : '';
        $objects[3] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R >>%s >> /Contents 6 0 R >>',
            self::PAGE_W,
            self::PAGE_H,
            $xObjDict
        );

        ksort($objects);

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
