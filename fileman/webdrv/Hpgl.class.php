<?php


/**
 * Драйвер за работа с .hpgl файлове.
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_webdrv_Hpgl extends fileman_webdrv_Inkscape
{
    protected static function addPngPreviewCommand($Script, $fRec, $errFilePath)
    {
        // Под Linux импортерът може да поиска диалог дори при конверсия без графична среда.
        if (PHP_OS_FAMILY === 'Linux' && !getenv('DISPLAY') && !fconv_Remote::canRunRemote('inkscape')) {
            $path = fileman_Files::fetchByFh($fRec->fileHnd ?? '', 'path');
            $byWidth = false;
            $svg = self::lineDrawing($path, $byWidth);
            if ($svg !== null) {
                core_Os::requireDir($Script->tempDir);
                $input = $Script->tempDir . 'drawing.svg';
                if (file_put_contents($input, $svg) === strlen($svg)) {
                    $Script->setFile('INPUTF', $input);
                    self::addInkscapePngCommand($Script, $errFilePath, $byWidth);

                    return;
                }
            }
        }

        // Inkscape избира HPGL импортера по разширението на работното копие.
        $Script->fileName['INPUTF'] = 'drawing.hpgl';
        parent::addPngPreviewCommand($Script, $fRec, $errFilePath);
    }


    /**
     * Само линейни чертежи. При друга команда оставяме целия файл на HPGL импортера.
     */
    private static function lineDrawing($path, &$byWidth)
    {
        if (!$path || !is_readable($path)) return null;
        $limit = 4 * 1024 * 1024;
        $data = file_get_contents($path, false, null, 0, $limit + 1);
        if (!$data || strlen($data) > $limit || strpos($data, "\0") !== false) return null;

        $penDown = false;
        $x = $y = 0;
        $minX = $minY = INF;
        $maxX = $maxY = -INF;
        $lines = '';
        $points = 0;
        for ($command = strtok($data, ';'); $command !== false; $command = strtok(';')) {
            $command = strtoupper(trim($command));
            if ($command === '' || preg_match('/^(?:SP|VS|FS)[\d., ]*$/D', $command)) continue;
            if ($command === 'IN') {
                $penDown = false;
                $x = $y = 0;
                continue;
            }
            $op = substr($command, 0, 2);
            if ($op === 'PU' || $op === 'PD') {
                $penDown = $op === 'PD';
            } elseif ($op !== 'PA') {
                return null;
            }

            $length = strlen($command);
            $offset = 2;
            $move = true;
            while ($offset < $length) {
                if (++$points > 100000 || !preg_match('/\G\s*([+-]?\d{1,7})\s*,\s*([+-]?\d{1,7})\s*(?:,|$)/D', $command, $pair, 0, $offset)) {
                    return null;
                }
                $offset += strlen($pair[0]);
                $nextX = (int) $pair[1];
                $nextY = (int) $pair[2];
                if ($penDown && ($x !== $nextX || $y !== $nextY)) {
                    if ($move) $lines .= "M{$x},{$y}";
                    $lines .= "L{$nextX},{$nextY}";
                    $move = false;
                    $minX = min($minX, $x, $nextX);
                    $maxX = max($maxX, $x, $nextX);
                    $minY = min($minY, $y, $nextY);
                    $maxY = max($maxY, $y, $nextY);
                }
                $x = $nextX;
                $y = $nextY;
            }
        }

        if ($lines === '') return null;
        $byWidth = $maxX - $minX > $maxY - $minY;

        // 40 единици на mm, перо 0.2 mm и начало долу вляво.
        return '<svg xmlns="http://www.w3.org/2000/svg"><path transform="scale(1,-1)" fill="none" stroke="black" stroke-width="8" d="' . $lines . '"/></svg>';
    }
}
