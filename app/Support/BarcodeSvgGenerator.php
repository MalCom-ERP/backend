<?php

namespace App\Support;

/**
 * Générateur SVG vectoriel pur PHP (zéro dépendance externe) pour codes-barres :
 * EAN-13, EAN-8, UPC-A (compatible EAN-13 préfixe 0) et Code 128B (universel).
 *
 * Important : n'invente jamais de préfixe fabricant officiel. Les codes internes
 * utilisent exclusivement la plage GS1 réservée magasin (préfixe 20).
 */
class BarcodeSvgGenerator
{
    private const EAN_L = [
        '0' => '0001101', '1' => '0011001', '2' => '0010011', '3' => '0111101', '4' => '0100011',
        '5' => '0110001', '6' => '0101111', '7' => '0111011', '8' => '0110111', '9' => '0001011',
    ];

    private const EAN_G = [
        '0' => '0100111', '1' => '0110011', '2' => '0011011', '3' => '0100001', '4' => '0011101',
        '5' => '0111001', '6' => '0000101', '7' => '0010001', '8' => '0001001', '9' => '0010111',
    ];

    private const EAN_R = [
        '0' => '1110010', '1' => '1100110', '2' => '1101100', '3' => '1000010', '4' => '1011100',
        '5' => '1001110', '6' => '1010000', '7' => '1000100', '8' => '1001000', '9' => '1110100',
    ];

    private const EAN13_PARITY = [
        '0' => 'LLLLLL', '1' => 'LLGLGG', '2' => 'LLGGLG', '3' => 'LLGGGL', '4' => 'LGLLGG',
        '5' => 'LGGLLG', '6' => 'LGGGLL', '7' => 'LGLGLG', '8' => 'LGLGGL', '9' => 'LGGLGL',
    ];

    /**
     * Motifs Code 128 (valeurs 0..106) en largeurs barre/espace.
     */
    private const CODE128_PATTERNS = [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
        '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
        '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
        '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
        '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
        '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
        '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
        '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
        '114131','311141','411131','211412','211214','211232','2331112',
    ];

    public static function computeEan13CheckDigit(string $first12): string
    {
        $digits = preg_replace('/\D/', '', $first12);
        if (strlen($digits) !== 12) {
            throw new \InvalidArgumentException('EAN-13 requiert exactement 12 chiffres avant la clé.');
        }

        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += ((int) $digits[$i]) * (($i % 2 === 0) ? 1 : 3);
        }

        return (string) ((10 - ($sum % 10)) % 10);
    }

    public static function validateEan13(string $code): bool
    {
        $clean = trim($code);
        if (!preg_match('/^\d{13}$/', $clean)) {
            return false;
        }

        return self::computeEan13CheckDigit(substr($clean, 0, 12)) === $clean[12];
    }

    public static function computeEan8CheckDigit(string $first7): string
    {
        $digits = preg_replace('/\D/', '', $first7);
        if (strlen($digits) !== 7) {
            throw new \InvalidArgumentException('EAN-8 requiert exactement 7 chiffres avant la clé.');
        }

        $sum = 0;
        for ($i = 0; $i < 7; $i++) {
            $sum += ((int) $digits[$i]) * (($i % 2 === 0) ? 3 : 1);
        }

        return (string) ((10 - ($sum % 10)) % 10);
    }

    public static function validateEan8(string $code): bool
    {
        $clean = trim($code);
        if (!preg_match('/^\d{8}$/', $clean)) {
            return false;
        }

        return self::computeEan8CheckDigit(substr($clean, 0, 7)) === $clean[7];
    }

    public static function validateUpcA(string $code): bool
    {
        $clean = trim($code);
        if (!preg_match('/^\d{12}$/', $clean)) {
            return false;
        }

        return self::computeEan13CheckDigit('0' . substr($clean, 0, 11)) === $clean[11];
    }

    public static function detectFormat(string $code): string
    {
        $clean = trim($code);
        if ($clean === '') {
            return 'INTERNE';
        }
        if (str_starts_with(strtoupper($clean), 'MC-')) {
            return 'INTERNE';
        }
        if (preg_match('/^\d{13}$/', $clean) && self::validateEan13($clean)) {
            if (str_starts_with($clean, '20')) {
                return 'INTERNE';
            }
            return 'EAN13';
        }
        if (preg_match('/^\d{8}$/', $clean) && self::validateEan8($clean)) {
            return 'EAN8';
        }
        if (preg_match('/^\d{12}$/', $clean) && self::validateUpcA($clean)) {
            return 'UPCA';
        }

        return 'CODE128';
    }

    /**
     * Génère un EAN-13 interne GS1 magasin (préfixe 20) : 20 + boutique(3) + séquence(7) + clé(1).
     */
    public static function generateInternalEan13(int $boutiqueId, int $sequence): string
    {
        $b = str_pad((string) (abs($boutiqueId) % 1000), 3, '0', STR_PAD_LEFT);
        $s = str_pad((string) (abs($sequence) % 10000000), 7, '0', STR_PAD_LEFT);
        $first12 = '20' . $b . $s;

        return $first12 . self::computeEan13CheckDigit($first12);
    }

    public static function toSvg(string $code, ?string $format = null, int $height = 46, bool $showText = true): string
    {
        $clean = trim($code);
        if ($clean === '') {
            return '';
        }

        $h = max(24, min(140, $height));
        $fmt = strtoupper(trim((string) ($format ?: self::detectFormat($clean))));

        if (($fmt === 'EAN13' || ($fmt === 'INTERNE' && preg_match('/^\d{13}$/', $clean))) && self::validateEan13($clean)) {
            return self::renderEan13Svg($clean, $h, $showText);
        }

        if ($fmt === 'UPCA' && self::validateUpcA($clean)) {
            return self::renderEan13Svg('0' . $clean, $h, $showText);
        }

        if ($fmt === 'EAN8' && self::validateEan8($clean)) {
            return self::renderEan8Svg($clean, $h, $showText);
        }

        return self::renderCode128BSvg($clean, $h, $showText);
    }

    public static function toSvgDataUri(string $code, ?string $format = null, int $height = 46, bool $showText = true): string
    {
        $svg = self::toSvg($code, $format, $height, $showText);
        if ($svg === '') {
            return '';
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private static function renderEan13Svg(string $code, int $height, bool $showText): string
    {
        $first = $code[0];
        $leftDigits = substr($code, 1, 6);
        $rightDigits = substr($code, 7, 6);
        $parity = self::EAN13_PARITY[$first] ?? 'LLLLLL';

        $bits = '101';
        for ($i = 0; $i < 6; $i++) {
            $d = $leftDigits[$i];
            $bits .= ($parity[$i] === 'L') ? self::EAN_L[$d] : self::EAN_G[$d];
        }
        $bits .= '01010';
        for ($i = 0; $i < 6; $i++) {
            $bits .= self::EAN_R[$rightDigits[$i]];
        }
        $bits .= '101';

        return self::renderBitsSvg($bits, $code, $height, $showText, 11);
    }

    private static function renderEan8Svg(string $code, int $height, bool $showText): string
    {
        $bits = '101';
        for ($i = 0; $i < 4; $i++) {
            $bits .= self::EAN_L[$code[$i]];
        }
        $bits .= '01010';
        for ($i = 4; $i < 8; $i++) {
            $bits .= self::EAN_R[$code[$i]];
        }
        $bits .= '101';

        return self::renderBitsSvg($bits, $code, $height, $showText, 9);
    }

    private static function renderCode128BSvg(string $code, int $height, bool $showText): string
    {
        // Convertir accents/non-ASCII éventuels en caractères imprimables ASCII 32..126
        $safe = preg_replace('/[^\x20-\x7E]/', '-', $code) ?: '0';

        $values = [104]; // Start B
        $checksum = 104;
        $len = strlen($safe);
        for ($i = 0; $i < $len; $i++) {
            $val = ord($safe[$i]) - 32;
            $values[] = $val;
            $checksum += $val * ($i + 1);
        }
        $values[] = $checksum % 103;
        $values[] = 106; // Stop

        $bits = '';
        foreach ($values as $v) {
            $pattern = self::CODE128_PATTERNS[$v] ?? '212222';
            $isBar = true;
            $pLen = strlen($pattern);
            for ($j = 0; $j < $pLen; $j++) {
                $width = (int) $pattern[$j];
                $bits .= str_repeat($isBar ? '1' : '0', $width);
                $isBar = !$isBar;
            }
        }

        return self::renderBitsSvg($bits, $code, $height, $showText, 10);
    }

    private static function renderBitsSvg(string $bits, string $label, int $height, bool $showText, int $quietModules): string
    {
        $totalModules = strlen($bits) + ($quietModules * 2);
        $moduleWidth = 1.6;
        $width = round($totalModules * $moduleWidth, 2);
        $textSpace = $showText ? 14 : 0;
        $svgHeight = $height + $textSpace;

        $rects = '';
        $bLen = strlen($bits);
        $i = 0;
        while ($i < $bLen) {
            if ($bits[$i] === '1') {
                $start = $i;
                while ($i < $bLen && $bits[$i] === '1') {
                    $i++;
                }
                $x = round(($quietModules + $start) * $moduleWidth, 2);
                $w = round(($i - $start) * $moduleWidth, 2);
                $rects .= "<rect x=\"{$x}\" y=\"0\" width=\"{$w}\" height=\"{$height}\" fill=\"#172033\"/>";
            } else {
                $i++;
            }
        }

        $textEl = '';
        if ($showText) {
            $escaped = htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $midX = round($width / 2, 2);
            $textY = $height + 11;
            $textEl = "<text x=\"{$midX}\" y=\"{$textY}\" text-anchor=\"middle\" font-family=\"monospace\" font-size=\"10.5\" font-weight=\"700\" fill=\"#172033\">{$escaped}</text>";
        }

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$width} {$svgHeight}\" width=\"{$width}\" height=\"{$svgHeight}\" role=\"img\" aria-label=\"" . htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "\">"
            . "<rect x=\"0\" y=\"0\" width=\"{$width}\" height=\"{$svgHeight}\" fill=\"#FFFFFF\"/>"
            . $rects
            . $textEl
            . '</svg>';
    }
}
