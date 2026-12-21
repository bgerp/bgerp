<?php


/**
 * Registered company particulars used by the partner portal and incoming mail.
 */
class crm_CompanyRegistry
{
    const FIELDS = array('name' => 'Фирма', 'pCode' => 'Пощенски код', 'place' => 'Населено място', 'address' => 'Адрес');
    const LIMITS = array('name' => 255, 'pCode' => 16, 'place' => 64, 'address' => 255);

    /** Правни форми в началото или края на името; по-дългото изписване е преди това, което се съдържа в него */
    const LEGAL_FORMS = array(
        'еднолично дружество с ограничена отговорност' => 'еоод', 'дружество с ограничена отговорност' => 'оод',
        'еднолично акционерно дружество' => 'еад', 'акционерно дружество' => 'ад', 'командитно дружество с акции' => 'кда',
        'командитно дружество' => 'кд', 'събирателно дружество' => 'сд', 'едноличен търговец' => 'ет',
        'еоод' => 'еоод', 'оод' => 'оод', 'еад' => 'еад', 'ад' => 'ад', 'кда' => 'кда', 'кд' => 'кд', 'сд' => 'сд', 'ет' => 'ет',
        'eood' => 'еоод', 'ood' => 'оод', 'ead' => 'еад', 'ad' => 'ад');


    public static function eligible($company)
    {
        return $company && !empty($company->folderId) && !in_array($company->state, array('closed', 'rejected'))
            && $company->id != crm_Setup::BGERP_OWN_COMPANY_ID
            && !(core_Packs::isInstalled('holding') && holding_Companies::getRec($company->id));
    }


    public static function same($field, $left, $right)
    {
        $normalize = function ($value) use ($field) {
            $value = mb_strtolower(trim((string) $value));
            $value = preg_replace('/[„“”"«»]/u', '', $value);
            if ($field == 'address') {
                $value = preg_replace('/\b(?:улица|ул)\.?\s*/u', 'ул. ', $value);
                $value = preg_replace('/\b(?:булевард|бул)\.?\s*/u', 'бул. ', $value);
                // Регистърът и визитката се различават само по изписване: №, кирилица/латиница, празни "ап,", пунктуация
                $value = preg_replace('/(?<![\p{L}\d])(?:ап|ет|вх|бл|офис|стая)\.?\s*(?=,|$)/u', '', $value);
                $value = str_replace(array('№', 'а', 'е', 'о', 'р', 'с', 'х', 'у', 'і'), array(' ', 'a', 'e', 'o', 'p', 'c', 'x', 'y', 'i'), $value);
                $value = preg_replace('/[.,;:]+/u', ' ', $value);
            }

            return trim(preg_replace('/\s+/u', ' ', $value));
        };

        return $normalize($left) === $normalize($right);
    }


    /**
     * Името се различава само по изписване или с до 2 букви (най-много една пета от името), без друга правна форма.
     * ЕИК е същият, затова такава разлика е поправка на името, а не нова фирма.
     */
    public static function minorNameChange($from, $to)
    {
        list($fromCore, $fromForm) = self::nameParts($from);
        list($toCore, $toForm) = self::nameParts($to);
        if ($fromForm !== '' && $fromForm !== $toForm) return false;
        if ($fromCore === $toCore) return true;
        $length = max(mb_strlen($fromCore), mb_strlen($toCore));
        if (abs(mb_strlen($fromCore) - mb_strlen($toCore)) > 2) return false;

        // levenshtein() брои байтове, затова всяка буква става един байт
        $letters = array();
        $bytes = function ($text) use (&$letters) {
            $result = '';
            foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $letter) {
                if (!isset($letters[$letter])) $letters[$letter] = chr(count($letters));
                $result .= $letters[$letter];
            }

            return $result;
        };
        $distance = levenshtein($bytes($fromCore), $bytes($toCore));

        return $distance >= 0 && $distance <= 2 && $distance * 5 <= $length;
    }


    /** Основата на името без кавички, пунктуация и интервали, и правната му форма */
    private static function nameParts($name)
    {
        // Латинските букви, които изглеждат като кирилски, се четат като кирилски
        $lookalike = array('a' => 'а', 'b' => 'в', 'c' => 'с', 'e' => 'е', 'h' => 'н', 'k' => 'к', 'm' => 'м', 'o' => 'о', 'p' => 'р', 't' => 'т', 'x' => 'х', 'y' => 'у');
        $value = strtr(mb_strtolower(trim((string) $name)), $lookalike);
        $value = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value));
        // "О.О.Д." и "О О Д" стават "оод"
        $value = (string) preg_replace('/(?<![\p{L}\p{N}])(\p{L}) (?=\p{L}(?![\p{L}\p{N}]))/u', '$1', $value);
        $form = '';
        foreach (self::LEGAL_FORMS as $text => $code) {
            $text = strtr($text, $lookalike);
            $length = strlen($text) + 1;
            if (substr($value, -$length) === ' ' . $text) {
                $value = substr($value, 0, -$length);
            } elseif (substr($value, 0, $length) === $text . ' ') {
                $value = substr($value, $length);
            } else {
                continue;
            }
            $form = $code;
            break;
        }

        return array(str_replace(' ', '', $value), $form);
    }


    /** A missing field in either input never proposes erasing a CRM value. */
    public static function changes($company, $values)
    {
        $result = array();
        foreach (self::FIELDS as $field => $caption) {
            $value = trim((string) ($values[$field] ?? ''));
            if ($value !== '' && !self::same($field, $company->{$field} ?? '', $value)) {
                $result[$field] = $value;
            }
        }

        return $result;
    }


    public static function snapshot($company)
    {
        $values = array('uicId' => $company->uicId, 'country' => $company->country, 'vatId' => $company->vatId);
        foreach (self::FIELDS as $field => $caption) {
            $values[$field] = (string) ($company->{$field} ?? '');
        }

        return $values;
    }


    /** The bulletin can trigger a fresh BRRA lookup; it has no postal address. */
    public static function lookup($company, $fetch = true)
    {
        $uic = trim((string) $company->uicId);
        if (crm_Setup::get('REGISTRY_USE_BRRA') != 'yes'
            || $company->country != drdata_Countries::getIdByName('Bulgaria') || !preg_match('/^(?:\d{9}|\d{13})$/D', $uic) || !drdata_Vats::isBulstat($uic)) {
            return array('status' => 'unsupported', 'values' => array());
        }

        $signal = '';
        $vatReview = '';
        if (drdata_VatRegister::isActual()) {
            $vat = drdata_VatRegister::fetch(array("#vatNo = '[#1#]'", "BG{$uic}"));
            if ($vat) {
                $signal = $vat->name . $vat->state . $vat->regDate . $vat->deregDate;
                $currentVat = strtoupper(preg_replace('/\s+/', '', (string) ($company->vatId ?? '')));
                if ($vat->state == 'registered' && !$currentVat) {
                    $vatReview = 'Според бюлетина на НАП фирмата е регистрирана по ЗДДС с номер ' . $vat->vatNo . ' от ' . $vat->regDate;
                } elseif ($vat->state == 'deregistered' && $currentVat === $vat->vatNo) {
                    $vatReview = 'Според бюлетина на НАП регистрацията по ЗДДС на ' . $vat->vatNo . ' е прекратена на ' . $vat->deregDate;
                }
            }
        }
        $key = $uic . md5($signal);
        $result = core_Cache::get('companyRegistry', $key);
        if (is_array($result)) return $result + array('vatReview' => $vatReview);
        if (!$fetch) return array('status' => 'unchecked', 'values' => array());

        $row = drdata_Vats::getFromBrra($uic, 4);
        $values = array();
        foreach (self::LIMITS as $field => $length) {
            $value = trim((string) ($row->{$field} ?? ''));
            if ($value !== '' && mb_strlen($value) <= $length && !preg_match('/[<>\x00-\x1f]/u', $value)) {
                $values[$field] = $value;
            }
        }
        $result = array('status' => isset($values['name']) ? 'verified' : 'unavailable', 'values' => isset($values['name']) ? $values : array());
        core_Cache::set('companyRegistry', $key, $result, $result['status'] == 'verified' ? 1440 : 15);

        return $result + array('vatReview' => $vatReview);
    }


    /** Return the CRM address matching the original From. Registry evidence authorizes public field updates. */
    public static function contactAddress($company, $mail)
    {
        $from = $mail->headers['from'] ?? array();
        $sender = trim((string) ($mail->fromEml ?? ''));
        if (!$company || !is_array($from) || count($from) != 1 || !$sender) return null;
        $parser = new email_Rfc822Addr();
        if (!$parser->ParseAddressList(reset($from), $parsed) || count($parsed) != 1 || strcasecmp($parsed[0]['address'], $sender) != 0) {
            return null;
        }
        foreach (type_Emails::toArray($company->email ?? '') as $address) {
            if (strcasecmp($address, $sender) == 0) return $address;
        }
        $q = crm_Persons::getQuery();
        $q->where(array("#buzCompanyId = [#1#] AND #state != 'rejected' AND #state != 'closed' AND #buzEmail IS NOT NULL", $company->id));
        $q->show('buzEmail');
        while ($person = $q->fetch()) {
            foreach (type_Emails::toArray($person->buzEmail) as $address) {
                if (strcasecmp($address, $sender) == 0) return $address;
            }
        }

        return null;
    }
}
