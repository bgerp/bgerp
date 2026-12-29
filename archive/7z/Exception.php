<?php
/**
 *
 * This software is distributed under the GNU GPL v3.0 license.
 *
 * @author    Gemorroj
 * @copyright 2012 http://wapinet.ru
 * @license   http://www.gnu.org/licenses/gpl-3.0.txt
 * @link      https://github.com/Gemorroj/Archive_7z
 * @version   0.1 alpha
 *
 */
class Archive_7z_Exception extends Exception
{
    const PASSWORD = 'password';
    const UNSUPPORTED_METHOD = 'unsupportedMethod';
    const DAMAGED = 'damaged';

    public $reason;


    /** Exit codes 2 and 255 alone do not identify a password error. */
    public static function classify($diagnostic, $prompted)
    {
        if ($prompted || preg_match('/^ERROR:\s*(?:Wrong password\b|(?:Data Error|CRC Failed) in encrypted file\b|(?:.* : )?Can\s*not open encrypted archive\b)/im', $diagnostic)) {
            return self::PASSWORD;
        }
        if (preg_match('/^ERROR:\s*Unsupported Method\b/im', $diagnostic)) {
            return self::UNSUPPORTED_METHOD;
        }
        if (preg_match('/^(?:ERROR:\s*)?(?:CRC Failed|Data Error|Unexpected end of (?:data|archive)|Headers Error)\b/im', $diagnostic)) {
            return self::DAMAGED;
        }
    }
}
