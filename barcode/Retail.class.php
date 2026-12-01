<?php


/**
 * EAN/UPC artwork for retail POS. Dimensions are from GS1 General Specifications 5.2.
 */
class barcode_Retail
{
    const NOMINAL_X = 0.33;


    public static function validateGtin($gtin, &$result)
    {
        if (!is_string($gtin) || !preg_match('/^(?:[0-9]{8}|[0-9]{12}|[0-9]{13})$/D', $gtin)) {
            $result['error'] = 'Очакват се 8, 12 или 13 цифри с включена контролна цифра';
            return;
        }
        if (!class_exists('BarcodeEAN', false)) {
            cls::load('barcode_Generator');
        }
        // UPC-A has the same bars as EAN-13 with an additional leading zero.
        $ean = strlen($gtin) == 12 ? '0' . $gtin : $gtin;
        $expected = BarcodeEAN::compute($ean, strlen($ean) == 8 ? 'ean8' : 'ean13');
        if ($ean !== $expected) {
            $result['error'] = 'Невалидна контролна цифра на GTIN';
        }
    }


    /**
     * Width and height refer to the complete symbol, including quiet zones and digits.
     */
    public static function render($gtin, $options = array())
    {
        $valid = array();
        self::validateGtin($gtin, $valid);
        if (isset($valid['error'])) {
            return array('error' => 'Expected a complete GTIN-8, GTIN-12 or GTIN-13 with a valid check digit.');
        }
        $ink = $options['color'] ?? '#000000';
        $paper = $options['background'] ?? '#ffffff';
        if (!preg_match('/^#[0-9a-f]{6}$/iD', $ink) || ($paper !== 'none' && !preg_match('/^#[0-9a-f]{6}$/iD', $paper))) {
            return array('error' => 'Invalid retail barcode ink or background.');
        }
        $ean8 = strlen($gtin) == 8;
        $upc = strlen($gtin) == 12;
        $left = $ean8 ? 7 : ($upc ? 9 : 11);
        $right = $upc ? 9 : 7;
        $ean = $upc ? '0' . $gtin : $gtin;
        $bits = BarcodeEAN::getDigit($ean, $ean8 ? 'ean8' : 'ean13');
        $modules = $left + strlen($bits) + $right;
        $nominalWidth = $modules * self::NOMINAL_X;
        $nominalHeight = $ean8 ? 21.31 : 25.93;
        $width = $options['width_mm'] ?? null;
        $height = $options['height_mm'] ?? null;
        $scale = $options['scale'] ?? 1;
        if (isset($width)) {
            $scale = $width / $nominalWidth;
        } elseif (isset($height)) {
            $scale = $height / $nominalHeight;
        }
        // Accept the published dimensions rounded to two decimal places.
        if ($scale * $nominalWidth < 0.8 * $nominalWidth - 0.005 || $scale * $nominalWidth > 2 * $nominalWidth + 0.005) {
            return array('error' => sprintf('Retail width with quiet zones must be %.2f to %.2f mm.', 0.8 * $nominalWidth, 2 * $nominalWidth));
        }
        $scale = max(0.8, min(2, $scale));
        if (isset($height) && abs($height - $scale * $nominalHeight) > 0.01) {
            return array('error' => sprintf('At this width the retail symbol is %.2f mm high. Omit height_mm to keep its proportions.', $scale * $nominalHeight));
        }
        $w = self::num($scale * $nominalWidth);
        $h = self::num($scale * $nominalHeight);
        $barH = ($ean8 ? 18.23 : 22.85) / self::NOMINAL_X;
        $canvasH = self::num($nominalHeight / self::NOMINAL_X);
        $guardH = $barH + 5;
        $digits = $ean8 ? $ean : substr($ean, 1);
        $half = intdiv(strlen($digits), 2);
        $middle = 3 + 7 * $half;
        $end = strlen($bits) - 3;
        $bars = self::bars('101', $left, $guardH) . self::bars('01010', $left + $middle, $guardH)
            . self::bars('101', $left + $end, $guardH);
        $baseline = self::num($canvasH - 0.25);
        $text = '';
        foreach (str_split($digits) as $i => $digit) {
            $onLeft = $i < $half;
            $offset = 3 + 7 * $i + ($onLeft ? 0 : 5);
            $pattern = substr($bits, $offset, 7);
            $outer = $upc && ($i == 0 || $i == strlen($digits) - 1);
            // Table 5-10: set A has odd dark parity. Keep each character seven modules wide.
            $adjust = 0;
            if (strpos('1278', $digit) !== false) {
                $setA = $onLeft && substr_count($pattern, '1') % 2;
                $adjust = (($digit == '1' || $digit == '2') == $setA ? -1 : 1) / 13;
            }
            $bars .= self::bars($pattern, $left + $offset, $outer ? $guardH : $barH, $adjust, $onLeft);
            $center = $left + $offset + 3.5;
            if ($outer) {
                $center = $i == 0 ? $left - 7 : $left + strlen($bits) + 7;
            }
            $text .= self::digit($digit, $center, $baseline, $outer ? 6 : 10.5);
        }
        if (!$ean8 && !$upc) {
            $text = self::digit($ean[0], $left - 7, $baseline, 10.5) . $text;
        }
        $background = $paper === 'none' ? '' : '<rect width="' . $modules . '" height="' . $canvasH . '" fill="' . $paper . '"/>';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . 'mm" height="' . $h . 'mm" viewBox="0 0 ' . $modules . ' ' . $canvasH . '">'
            . '<title>' . $gtin . '</title>' . $background . '<path fill="' . $ink . '" d="' . $bars . '"/>'
            . '<g fill="' . $ink . '" font-family="DejaVu Sans Mono, monospace" text-anchor="middle">' . $text . '</g></svg>';

        return array('svg' => $svg, 'symbol' => ($ean8 ? 'EAN8' : ($upc ? 'UPCA' : 'EAN13')) . " {$gtin}, {$w} x {$h} mm");
    }


    private static function bars($pattern, $x, $height, $adjust = 0, $onLeft = false)
    {
        preg_match_all('/1+/', $pattern, $runs, PREG_OFFSET_CAPTURE);
        $path = '';
        foreach ($runs[0] as $run) {
            $width = strlen($run[0]) + $adjust;
            $path .= 'M' . self::num($x + $run[1] - ($onLeft ? $adjust : 0)) . ',0h' . self::num($width)
                . 'v' . self::num($height) . 'h-' . self::num($width) . 'z';
        }

        return $path;
    }


    private static function digit($digit, $center, $baseline, $size)
    {
        return '<text x="' . self::num($center) . '" y="' . $baseline . '" font-size="' . self::num($size) . '">' . $digit . '</text>';
    }


    private static function num($value)
    {
        return rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
    }
}
