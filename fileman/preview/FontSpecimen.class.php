<?php


/** Select a compact specimen from the character map of one font face. */
class fileman_preview_FontSpecimen
{
    public static function forFile($rec, $face = 0)
    {
        $key = $rec->dataId . '-' . $face;
        $sample = core_Cache::get('fontSpecimen2', $key);
        if ($sample === false) {
            $path = fileman_Files::fetchByFh($rec->fileHnd, 'path');
            $sample = self::read($path, $face);
            if ($sample) {
                core_Cache::set('fontSpecimen2', $key, $sample, 10080);
            }
        }

        return $sample;
    }


    public static function read($path, $face = 0)
    {
        if (!$path || !is_file($path) || $face < 0 || $face > 4095 || !function_exists('proc_open')) {
            return null;
        }
        $commands = array(array('fc-query', '--index', (string) $face, '--format=%{charset}', $path));
        $helper = getFullPath('fileman/preview/font-charset.py');
        if (PHP_OS_FAMILY === 'Windows') {
            // The Windows Inkscape distribution includes Python and FreeType in the same directory.
            $python = getenv('ProgramFiles') . '/Inkscape/bin/python.exe';
            if (is_file($python)) {
                $commands[] = array($python, $helper, $path, (string) $face);
            }
            $commands[] = array('py', '-3', $helper, $path, (string) $face);
        } else {
            $commands[] = array('python3', $helper, $path, (string) $face);
        }
        foreach ($commands as $command) {
            $pipes = array();
            $process = @proc_open($command, array(1 => array('pipe', 'w'), 2 => array('file',
                PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'a')), $pipes, null, null, array('bypass_shell' => true));
            if (!is_resource($process)) {
                continue;
            }
            $charset = stream_get_contents($pipes[1], 1024 * 1024);
            fclose($pipes[1]);
            if (proc_close($process) === 0 && trim((string) $charset) !== '') {
                // A subset can map valid letters to empty outlines. GD can verify a standalone face.
                $signature = file_get_contents($path, false, null, 0, 4);
                $checkInk = function_exists('imagettfbbox') && in_array($signature, array("\0\1\0\0", 'OTTO', 'true'), true);
                $sample = self::fromRanges(trim($charset), $checkInk ? $path : null);
                if ($sample) {
                    $sample['charset'] = trim($charset);
                    return $sample;
                }
            }
        }

        return null;
    }


    private static function fromRanges($charset, $inkPath = null)
    {
        $ranges = array();
        foreach (preg_split('/\s+/', $charset) as $range) {
            if (!preg_match('/^([\da-f]{1,6})(?:-([\da-f]{1,6}))?$/iD', $range, $m)) {
                return null;
            }
            $ranges[] = array(hexdec($m[1]), hexdec($m[2] ?? $m[1]));
        }
        $ink = array();
        $visible = function ($char) use ($inkPath, &$ink) {
            if (!$inkPath || $char === ' ') return true;
            if (!isset($ink[$char])) {
                $box = @imagettfbbox(32, 0, $inkPath, $char);
                $ink[$char] = $box && max($box[1], $box[3], $box[5], $box[7]) > min($box[1], $box[3], $box[5], $box[7]);
            }
            return $ink[$char];
        };
        $has = function ($char) use ($ranges, $visible) {
            $code = mb_ord($char, 'UTF-8');
            foreach ($ranges as list($first, $last)) {
                if ($code < $first) return false;
                if ($code <= $last) return $visible($char);
            }
            return false;
        };
        $lines = array();
        $used = array();
        foreach (array('АБВГДЕЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЬЮЯ', 'абвгдежзийклмнопрстуфхцчшщъьюя',
            'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz') as $alphabet) {
            $chars = array_filter(mb_str_split($alphabet), $has);
            if ($chars) {
                $lines[] = implode('', $chars);
                $used += array_fill_keys($chars, true);
            }
        }
        $alphabetSize = count($used);
        $figures = array_filter(mb_str_split('0123456789'), $has);
        $marks = array_filter(mb_str_split('€£$%&@!?.,:;()'), $has);
        $numbers = implode('', $figures) . ($figures && $marks && $has(' ') ? '   ' : '') . implode('', $marks);
        if ($numbers !== '') $lines[] = $numbers;
        $used += array_fill_keys($figures, true) + array_fill_keys($marks, true);

        // A symbol font may also map a handful of Latin characters or digits.
        $extra = array();
        $otherRanges = $alphabetSize < 24 ? $ranges : array();
        foreach ($otherRanges as list($first, $last)) {
            for ($cp = max(33, $first); $cp <= min($last, 0x10ffff); $cp++) {
                $ch = mb_chr($cp, 'UTF-8');
                if ($ch && !isset($used[$ch]) && preg_match('/^[\pL\pN\pP\pS\p{Co}]$/u', $ch) && $visible($ch)) {
                    $extra[] = $ch;
                    if (count($extra) === 48) break 2;
                }
                if (count($ink) >= 1024) break 2;
            }
        }
        foreach (array_chunk($extra, 24) as $group) {
            $lines[] = implode('', $group);
        }
        if (!$lines) return null;

        foreach (array('Велико Търново', 'Пример', 'Typography', 'ВЕЛИКО ТЪРНОВО', 'TYPEFACE', 'Αλφάβητο', 'אבגדה', 'مرحبا', '日本語') as $word) {
            $chars = mb_str_split($word);
            if (count(array_filter($chars, $has)) === count($chars)) {
                return array('text' => $word, 'lines' => $lines);
            }
        }
        $text = mb_substr($lines[0], 0, 12);
        $icons = array_values(preg_grep('/^\p{Co}$/u', $extra));
        $letters = array_values(preg_grep('/^[\pL\p{So}]$/u', $extra));
        $featured = $icons ?: $letters;
        if ($featured) $text = implode('', array_slice($featured, 0, 8));

        return array('text' => $text, 'lines' => $lines);
    }


    /** Fit each row to the sheet using its own FreeType bounding box. */
    public static function jpeg($path, $sample)
    {
        if (!$sample || !function_exists('imagettftext') || !function_exists('imagejpeg')) return null;

        $width = 960;
        $margin = 40;
        $top = $margin;
        $rows = array();
        $rule = null;
        foreach (array_merge(array($sample['text']), $sample['lines']) as $index => $line) {
            $size = $index ? 25 : 62;
            $maxHeight = $index ? 56 : 108;
            do {
                $box = @imagettfbbox($size, 0, $path, $line);
                if (!$box) break;
                $left = min($box[0], $box[2], $box[4], $box[6]);
                $right = max($box[0], $box[2], $box[4], $box[6]);
                $high = min($box[1], $box[3], $box[5], $box[7]);
                $low = max($box[1], $box[3], $box[5], $box[7]);
                $scale = min(($width - 2 * $margin) / max(1, $right - $left), $maxHeight / max(1, $low - $high));
                if ($scale >= 1 || $size <= 1) break;
                $size = max(1, floor($size * $scale));
            } while (true);
            if (!$box || $low <= $high || $right <= $left || $scale < 1) continue;
            $rows[] = array($line, $size, $margin - $left, $top - $high);
            $top += $low - $high + 15;
            if (!$index) {
                $rule = $top + 6;
                $top += 30;
            }
        }
        if (!$rows) return null;
        $image = imagecreatetruecolor($width, $top + $margin - 15);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        if ($rule !== null) imageline($image, $margin, $rule, $width - $margin, $rule, imagecolorallocate($image, 215, 215, 215));
        $ink = imagecolorallocate($image, 36, 35, 35);
        foreach ($rows as list($line, $size, $x, $y)) {
            imagettftext($image, $size, 0, $x, $y, $ink, $path, $line);
        }
        ob_start();
        $ok = imagejpeg($image, null, 90);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        return $ok ? $jpeg : null;
    }
}
