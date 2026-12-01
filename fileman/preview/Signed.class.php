<?php


/** Inspect CMS SignedData without interpreting the enclosed document. */
abstract class fileman_preview_Signed extends fileman_preview_Browser
{
    public function act_Preview()
    {
        $rec = $this->getPreviewRecord();
        $path = fileman_Files::fetchByFh($rec->fileHnd ?? '', 'path');
        Mode::set('wrapper', 'page_Empty');
        if (!$path || !is_readable($path) || filesize($path) > 48 * 1024 * 1024) {
            return tr('Файлът е недостъпен или надхвърля 48 MiB.');
        }
        if (!function_exists('proc_open') || !function_exists('openssl_x509_parse')) {
            return tr('За прегледа са необходими PHP OpenSSL и достъп до програмата openssl.');
        }
        $tmp = fileman_Files::getTempPath();
        try {
            $info = self::inspect($path, $tmp);
            if (is_string($info)) return tr($info);

            $html = '<section style="padding:12px"><h3>' . tr('Електронен подпис') . '</h3>';
            foreach ($info['signers'] as $cert) {
                $subject = $cert['subject'] ?? array();
                $issuer = $cert['issuer'] ?? array();
                $name = self::certName($subject);
                $html .= '<p><strong>' . tr('Подписващ') . '</strong> ' . self::escape($name) . '<br>' .
                    tr('Издател на сертификата') . ' — ' . self::escape(self::certName($issuer)) . '<br>' .
                    tr('Сериен номер') . ' — ' . self::escape($cert['serialNumberHex'] ?? $cert['serialNumber'] ?? '') . '</p>';
            }
            $html .= '<p>' . tr('Данните са прочетени от подписа. Валидността му не е проверена.') . '</p>';
            if ($info['detached']) {
                return new ET($html . '<p>' . tr('Отделен подпис. За проверката е необходим оригиналният документ.') . '</p></section>');
            }
            $content = $tmp . '/original';
            $mime = function_exists('mime_content_type') ? @mime_content_type($content) : null;
            $name = pathinfo($rec->name ?? '', PATHINFO_FILENAME);
            if (!fileman_Files::getExt($name)) {
                $exts = fileman_Mimes::getExtByMime($mime ?: 'application/octet-stream');
                $name .= '.' . ($exts[0] ?? 'bin');
            }
            if (Request::get('original', 'int')) {
                core_Session::pause();
                while (ob_get_level()) ob_end_clean();
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="document"; filename*=UTF-8\'\'' . rawurlencode($name));
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: private, no-store');
                readfile($content);
            } else {
                $html .= '<p><strong>' . tr('Вложен документ') . '</strong> ' . self::escape($name) . ' (' .
                    self::escape($mime ?: 'application/octet-stream') . ', ' . number_format(filesize($content), 0, '.', ' ') .
                    ' B)</p>' . ht::createLink(tr('Свали вложения документ'), array($this, 'preview', $rec->fileHnd ?? '', 'original' => 1));

                return new ET($html . '</section>');
            }
        } finally {
            core_Os::deleteDir($tmp);
        }
        core_App::shutdown(false);
    }


    private static function escape($value)
    {
        return core_ET::escape(htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }


    private static function certName($dn)
    {
        $fields = array();
        foreach (array('CN', 'O') as $key) {
            foreach ((array) ($dn[$key] ?? array()) as $value) $fields[] = $value;
        }
        if (!$fields) $fields = (array) ($dn['emailAddress'] ?? array());

        return implode(', ', array_unique($fields));
    }


    protected static function inspect($path, $tmp)
    {
        $prefix = (string) file_get_contents($path, false, null, 0, 2048);
        $format = 'DER';
        if (substr($prefix, 0, 1) !== "\x30") {
            if (preg_match('/^\s*-----BEGIN (CMS|PKCS7)-----/', $prefix) || preg_match('/^M[A-Za-z0-9+\/=\s]+$/D', substr(trim($prefix), 0, 48))) {
                $encoded = str_replace(array('-----BEGIN CMS-----', '-----END CMS-----', '-----BEGIN PKCS7-----', '-----END PKCS7-----'), '', file_get_contents($path));
                $der = base64_decode($encoded, true);
                $path = $tmp . '/message.der';
                if ($der === false || file_put_contents($path, $der) !== strlen($der)) return 'Неразпознат подпис.';
                unset($encoded, $der);
            } else {
                $format = 'SMIME';
            }
        }

        $binary = 'openssl';
        if (PHP_OS_FAMILY === 'Windows') {
            foreach (array(dirname(PHP_BINARY) . '/openssl.exe', dirname(dirname(PHP_BINARY)) . '/apache/bin/openssl.exe',
                getenv('ProgramFiles') . '/Git/usr/bin/openssl.exe') as $candidate) {
                if (is_file($candidate)) { $binary = $candidate; break; }
            }
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $signerPath = $tmp . '/signers.pem';
        $errors = $tmp . '/errors';
        // -signer exports certificates referenced by SignerInfo, excluding unrelated chain certificates.
        $cmd = array($binary, 'cms', '-verify', '-nosigs', '-noverify', '-binary', '-inform', $format,
            '-in', $path, '-signer', $signerPath, '-out', $tmp . '/original');
        $io = array(0 => array('file', $null, 'r'), 1 => array('file', $null, 'w'), 2 => array('file', $errors, 'w'));
        $detached = false;
        while (true) {
            $proc = @proc_open($cmd, $io, $pipes, $tmp, null, array('bypass_shell' => true));
            $status = is_resource($proc) ? proc_close($proc) : -1;
            if ($status === 0) break;
            $error = is_file($errors) ? (string) file_get_contents($errors, false, null, 0, 8192) : '';
            if ($status === -1 || $status === 127 || $error === '') return 'Програмата openssl е недостъпна.';
            if ($detached || stripos($error, 'no content') === false) {
                return 'Контейнерът не съдържа четим подпис със сертификат.';
            }
            // Supply an empty detached input only to read signer identities; no verification is asserted.
            $cmd[] = '-content';
            $cmd[] = $null;
            $detached = true;
        }
        $pem = is_file($signerPath) ? file_get_contents($signerPath) : '';
        preg_match_all('/-----BEGIN CERTIFICATE-----[^-]+-----END CERTIFICATE-----/', $pem ?: '', $matches);
        $signers = array();
        foreach ($matches[0] as $block) {
            $cert = openssl_x509_parse($block);
            if ($cert) $signers[] = $cert;
        }

        return $signers ? array('detached' => $detached, 'signers' => $signers) : 'Липсва сертификат на подписващия.';
    }
}
