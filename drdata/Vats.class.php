<?php


/**
 * Клас 'drdata_Vats' -
 *
 *
 * @category  vendors
 * @package   drdata
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @todo:     Да се документира този клас
 */
class drdata_Vats extends core_Manager
{
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Sorting,drdata_Wrapper,plg_RowTools2';
    
    
    /**
     * Не е VAT номер, дори не е ЕИК
     * color:red
     */
    const statusNotVat = 'not_vat';
    
    
    /**
     * Това е ЕИК
     * color:red
     */
    const statusBulstat = 'bulstat';
    
    
    /**
     * Това е VAT номер, но с невалиден синтаксис
     * color:red
     */
    const statusSyntax = 'syntax';
    
    
    /**
     * Това е VAT номер с правилен синтаксис, но не е известно дали е валиден
     * color:green
     */
    const statusUnknown = 'unknown';
    
    
    /**
     * Това е VAT номер с правилен синтаксис, но не е валиден
     * color:red
     */
    const statusInvalid = 'invalid';
    
    
    /**
     * Това е валиден VAT номер
     * color:black
     */
    const statusValid = 'valid';
    
    
    /**
     * Колко най-много vat номера да бъдат обновени след залез?
     */
    const MAX_CNT_VATS_FOR_UPDATE = 1;
    
    
    /**
     * Колко най-много vat номера (по cron) да бъдат обновени след залез?
     */
    const CRON_MAX_CNT_VATS_FOR_UPDATE = 5;
    
    
    /**
     * След колко време да се проверяват unknown статусите
     * 24*60*60 - 1 ден
     */
    public static $unknowTTL = 86400;
    
    
    /**
     * Заглавие
     */
    public $title = 'Регистър на данъчните номера';
    
    
    /**
     * Кой  може да пише?
     */
    public $canWrite = 'admin';
    
    
    public $canAdd = 'no_one';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin';
    
    
    /**
     * Списък с VAT номера, които трябва да се обновят на shutdown
     */
    public $updateOnShutdown = array();
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('vat', 'drdata_vatType(64)', 'caption=VAT');
        $this->FLD('status', 'enum(not_vat,bulstat,syntax,unknown,valid,invalid)', 'caption=Състояние,input=none');
        $this->FLD('lastChecked', 'datetime(format=smartTime)', 'caption=Проверен на,input=none');
        $this->FLD('lastUsed', 'datetime(format=smartTime)', 'caption=Използван на,input=none');
        $this->FLD('info', 'varchar', 'caption=Информация');
        
        $this->setDbUnique('vat');
    }
    
    
    /**
     * @todo Проверява за съществуващ VAT номер
     */
    public function act_Check()
    {
        requireRole('admin');

        $form = cls::get('core_Form');
        $form->title = 'Проверка на VAT номер';
        $form->FNC('vat', 'varchar(32)', 'caption=VAT номер,input');
        $form->toolbar->addSbBtn('Провери');
        $form->input();
        
        if ($form->isSubmitted()) {
            if (!(strlen($vat = core_Type::escape(trim($form->input()->vat))))) {
                $res = new Redirect(array($this, 'Check'), '|Не сте въвели VAT номер');
            } else {
                list($status, ) = $this->check($vat, true);
                switch ($status) {
                    case 'valid':
                        $res = new Redirect(array($this), "|VAT номера|* <i>'{$vat}'</i> |е валиден|*");
                        break;
                    case 'bulstat':
                        $res = new Redirect(array($this), "|Номера|* <i>'{$vat}'</i> |е валиден БУЛСТАТ/ЕИК|*");
                        break;
                    case 'syntax':
                        $res = new Redirect(array($this), "|VAT номера|* <i>'{$vat}'</i> |е синтактично грешен|*");
                        break;
                    case 'invalid':
                        $res = new Redirect(array($this), "|VAT номера|* <i>'{$vat}'</i> |е невалиден|*");
                        break;
                    case 'unknown':
                        $res = new Redirect(array($this), "|Не може да се определи статуса на VAT номера|* <i>'{$vat}'</i>");
                        break;
                    case 'not_vat':
                        $res = new Redirect(array($this), "|Това не е VAT номер|* - <i>'{$vat}'</i>");
                        break;
                    default: expect(false);
                }
            }
            
            return $res;
        }
        
        return $this->renderWrapping($form->renderHtml());
    }
    
    
    /**
     * Генерира бутон, който препраща в страница за проверка на VAT номер
     */
    public static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        $data->toolbar->addBtn('Проверка на VAT номер', array($mvc, 'Check'));
    }
    
    
    /**
     * Подреждане - първо новите
     */
    public static function on_BeforePrepareListRecs($mvc, &$res, $data)
    {
        $data->query->orderBy('lastChecked', 'DESC');
    }
    
    
    /**
     * Пълна проверка на VAT номер - синтактична + онлайн проверка.
     *
     * @param string $vat
     * @param bool   $force
     *
     * @return string 'syntax', 'valid', 'invalid', 'unknown'
     */
    public function check($vat, $force = false)
    {
        $canonocalVat = $this->canonize($vat);
        
        $rec = $this->fetch(array("#vat = '[#1#]'", $canonocalVat));
        
        if (!$rec) {
            // Ако нямаме кеширан запис за този VAT номер, създаваме нов и го записваме
            $rec = new stdClass();
            list($rec->status, $rec->info) = $this->checkStatus($canonocalVat);
            $rec->vat = $canonocalVat;
            $rec->lastUsed = $rec->lastChecked = dt::verbal2mysql();
            if (in_array($rec->status, array('valid', 'invalid', 'unknown'))) {
                $this->save($rec, NULL, 'IGNORE');
            }
        } else {
            // Проверяваме дали кеша не е изтекъл
            $expDate = dt::subtractSecs(drdata_Setup::get('VAT_TTL'));
            $lastUsedExp = dt::subtractSecs(drdata_Setup::get('LAST_USED_EXP'));
            $expUnknown = dt::subtractSecs(self::$unknowTTL);
            
            $rec->lastUsed = dt::verbal2mysql();
            $this->save($rec, 'lastUsed');
            
            // Ако информацията за данъчния номер е остаряла или той е неизвестен и не сме го проверявали последните 24 часа
            if ($force || ((($rec->lastChecked <= $expDate) && ($rec->lastUsed >= $lastUsedExp)) || ($rec->status == self::statusUnknown && $rec->lastChecked < $expUnknown))) {
                
                // Ако не е достигнат максимума, добавяме и този запис за обновяване
                if (countR($this->updateOnShutdown) < self::MAX_CNT_VATS_FOR_UPDATE) {
                    $this->updateOnShutdown[] = $rec;
                }
            }
        }
        
        return array($rec->status, $rec->info);
    }
    
    
    /**
     * Проверка за валидността на VAT номер, включително и чрез сървиз на EC
     *
     * @param string $vat Каноничен ват
     *
     * @return string 'valid', 'invalid', 'unknown'
     */
    public function checkStatus($vat)
	{
		// Директните извиквания могат да подават малки букви и интервали; пазим + и * в ирландските номера.
		$vat = strtoupper(preg_replace('/\s+/', '', $vat ?? ''));
		$res = null;
		$info = null;

		// Подготвяме дефолтен резултат, за да няма notice при ->name/->address
		$result = (object) array('valid' => null, 'name' => null, 'address' => null);

		// Ако номера не е VAT, тогава само проверяваме, дали не е валиден BULSTAT
		if (!$this->isHaveVatPrefix($vat)) {
			if (self::isBulstat($vat)) {
				$res = self::statusBulstat;
			} else {
				$res = self::statusNotVat;
			}

			return array($res, $info, $result->name ?? null, $result->address ?? null);
		}

		/**
		 * Локалната (regex) проверка е „помощна“ и може да остарее при промяна на национални формати.
		 * Затова:
		 *  - ако е явно невъзможен (неразумна дължина/символи) -> statusSyntax
		 *  - иначе (плаузибилен) -> опитваме VIES и приемаме неговия отговор като водещ
		 */
		$syntaxOk = $this->checkSyntax($vat);
		$plausible = $this->isPlausibleVat($vat);

		if (!$syntaxOk && !$plausible) {
			$res = self::statusSyntax;

			return array($res, $info, $result->name ?? null, $result->address ?? null);
		}

		// Конвериране на български 13-цифрени данъчни номера към 9-цифрени
		if ((strpos($vat, 'BG')) === 0 && (strlen($vat) == 15)) {
			$vat = substr($vat, 0, 11);
		}

		$countryCode = substr($vat, 0, 2);
		$vatNumber = substr($vat, 2);

		// Разпознаваме тези VAT префикси, но VIES не обслужва техните регистри.
		if (in_array($countryCode, array('GB', 'NO'), true)) {
			return array(self::statusUnknown, "VIES не поддържа проверка на VAT номера с префикс {$countryCode}.", null, null);
		}

		try {
			$client = @new SoapClient(
				'https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl',
				array(
					'connection_timeout' => 4,
					// WSDL все още посочва HTTP адрес за SOAP заявките.
					'location' => 'https://ec.europa.eu/taxation_customs/vies/services/checkVatService'
				)
			);

			$params = array('countryCode' => $countryCode, 'vatNumber' => $vatNumber);
			$result = @$client->checkVat($params);
		} catch (SoapFault $f) {

			// Очакваните откази на VIES не са грешка в кода - логват се като предупреждение
			if (trim($f->faultstring ?? $f->getMessage()) === 'INVALID_INPUT') {
				$this->logWarning("VIES отхвърли входните данни за {$vat}: INVALID_INPUT");
			} elseif (self::isTemporaryViesFault($f)) {
				$this->logWarning("VIES недостъпен за {$vat}: " . $f->getMessage());
			} else {
				reportException($f);
			}

			$result = (object) array('valid' => null, 'name' => null, 'address' => null);
		} catch (core_exception_Redirect $e) {
		    throw $e;
		} catch (Exception $e) {
			reportException($e);
			$result = (object) array('valid' => null, 'name' => null, 'address' => null);
		} catch (Throwable $t) {
			reportException($t);
			$result = (object) array('valid' => null, 'name' => null, 'address' => null);
		}

		if (is_object($result)) {
			if (($result->valid ?? null) === true) {
				$res = self::statusValid;
				$info = ($result->name ?? '') . "\n" . ($result->address ?? '');
			} elseif (($result->valid ?? null) === false) {
				$res = self::statusInvalid;
			}
		}

		if (!$res) {
			$res = self::statusUnknown;
		}

		// Ако локалният regex не е разпознал формата, но сме питали VIES – добавяме неутрална бележка
		if (!$syntaxOk && $plausible) {
			$note = "Забележка: форматът не съвпада с познатите локални модели, но е направена онлайн проверка (VIES).";
			$info = trim($info ?? '') ? ($info . "\n" . $note) : $note;
		}

		return array($res, $info, $result->name ?? null, $result->address ?? null);
	}


	/**
	 * Дали SOAP грешката е временен отказ на VIES, а не проблем в кода
	 *
	 * @param SoapFault $f
	 *
	 * @return bool
	 */
	protected static function isTemporaryViesFault($f)
	{
		$temporary = array('MS_MAX_CONCURRENT_REQ', 'GLOBAL_MAX_CONCURRENT_REQ', 'MS_UNAVAILABLE',
			'SERVICE_UNAVAILABLE', 'TIMEOUT', 'IP_BLOCKED', 'VAT_BLOCKED');

		$code = isset($f->faultstring) ? $f->faultstring : $f->getMessage();

		// HTTP грешка на транспорта (Not Found, Bad Gateway, без връзка) - VIES връща такива периодично
		if (($f->faultcode ?? null) === 'HTTP') {
			return true;
		}

		if (stripos($code, 'SOAP-ERROR: Parsing WSDL: Couldn\'t load from') !== false) {
			return true;
		}

		foreach ($temporary as $fault) {
			if (stripos($code, $fault) !== false) {

				return true;
			}
		}

		return false;
	}
    
    
    /**
     * Обновяване на статуса на VAT номера след залез
     */
    public static function on_Shutdown($mvc)
    {
        foreach ($mvc->updateOnShutdown as $rec) {
            list($status, $info) = $mvc->checkStatus($rec->vat);
            
            // Недостъпен VIES не заменя последния известен резултат; нов опит след ден, като при неизвестен
            if ($status == self::statusUnknown && in_array($rec->status ?? null, array(self::statusValid, self::statusInvalid))) {
                $rec->lastChecked = dt::addSecs(self::$unknowTTL - drdata_Setup::get('VAT_TTL'));
            } else {
                $rec->status = $status;
                $rec->info = $info;
                $rec->lastChecked = dt::verbal2mysql();
            }
            $mvc->save($rec, 'status, info, lastChecked');
        }
    }
    
    
    /**
     * Проверява дали номерът започва с префикс, като за VAT
     */
    public static function isHaveVatPrefix($value)
    {
        $vatPrefixes = arr::make('BE,BG,CY,CZ,DK,EE,EL,DE,PT,FR,FI,HR,HU,LU,MT,SI,IE,IT,LV,LT,NL,PL,SK,RO,SE,ES,GB,AT,XI,NO', true);
        
        if (isset($vatPrefixes[substr(strtoupper(trim($value)), 0, 2)])) {
            return true;
        }
        
        return false;
    }
	
	
	protected function isPlausibleVat($vat)
	{
		$vat = $this->canonize($vat);

		if (!$this->isHaveVatPrefix($vat)) {
			return false;
		}

		// dbFieldLen в VatType е 18, така че пазим разумен диапазон
		$len = strlen($vat);
		if ($len < 4 || $len > 18) {
			return false;
		}

		// След канонизацията остават само букви/цифри
		if (!preg_match('/^[A-Z]{2}[0-9A-Z]{2,16}$/', $vat)) {
			return false;
		}

		return true;
	}
    
    
    /**
     * Синтактична валидация на VAT номер от Европейския съюз
     *
     * @see http://php.net/manual/de/function.preg-match.php
     *
     * @param int $vat VAT number to test e.g. GB123 4567 89
     *
     * @return int -1 if country not included OR 1 if the VAT Num matches for the country OR 0 if no match
     */
    public function checkSyntax(&$vat)
    {
        switch (strtoupper(substr($vat, 0, 2))) {
            case 'AT':
                $regex = '/^ATU[0-9]{8}$/i';
                break;
            case 'BE':
				// Белгия: срещат се номера и с 9, и с 10 цифри след префикса (вкл. серии, започващи с 1)
				$regex = '/^BE[0-9]{9,10}$/i';
				break;
            case 'BG':
                if (strlen($vat) == 15) {
                    $vat = substr($vat, 0, 11);
                }
                
                $regex = '/^BG[0-9]{9,10}$/i';
                break;
            case 'CY':
                $regex = '/^CY[0-9]{8}[A-Z]$/i';
                break;
            case 'CZ':
                $regex = '/^CZ[0-9]{8,10}$/i';
                break;
            case 'DK':
                $regex = '/^DK([0-9]{2}[\ ]{0,1}){3}[0-9]{2}$/i';
                break;
            case 'EE':
            case 'DE':
            case 'PT':
            case 'EL':
                $regex = '/^(EE|EL|DE|PT)[0-9]{9}$/i';
                break;
            case 'FR':
                $regex = '/^FR[0-9A-Z]{2}[\ ]{0,1}[0-9]{9}$/i';
                break;
            case 'FI':
            case 'HU':
            case 'LU':
            case 'MT':
            case 'SI':
                $regex = '/^(FI|HU|LU|MT|SI)[0-9]{8}$/i';
                break;
            case 'HR':
                $regex = '/^HR(\d{11})$/';
                break;
            case 'IE':
                $regex = '/^IE[0-9][0-9A-Z\+\*][0-9]{5}[A-Z]{1,2}$/i';
                break;
            case 'IT':
            case 'LV':
                $regex = '/^(IT|LV)[0-9]{11}$/i';
                break;
            case 'LT':
                $regex = '/^LT([0-9]{9}|[0-9]{12})$/i';
                break;
            case 'NL':
                $regex = '/^NL[0-9]{9}B[0-9]{2}$/i';
                break;
            case 'PL':
            case 'SK':
                $regex = '/^(PL|SK)[0-9]{10}$/i';
                break;
            case 'RO':
                $regex = '/^RO[0-9]{2,10}$/i';
                break;
            case 'SE':
                $regex = '/^SE[0-9]{12}$/i';
                break;
            case 'ES':
                $regex = '/^ES([0-9A-Z][0-9]{7}[A-Z])|([A-Z][0-9]{7}[0-9A-Z])$/i';
                break;
            case 'GB':
                $regex = '/^GB([1-9][0-9]{2}[\ ]{0,1}[0-9]{4}[\ ]{0,1}[0-9]{2})|([1-9][0-9]{2}[\ ]{0,1}[0-9]{4}[\ ]{0,1}[0-9]{2}[\ ]{0,1}[0-9]{3})|((GD|HA)[0-9]{3})$/i';
                break;
            case 'XI':
                $regex = '/^XI[0-9]{9}$/i';
                break;
            default:
                
                return false;
        }
        
        return preg_match($regex, $vat);
    }
    
    
    /**
     * Дали номерът е фиктивен вместо истински - само деветки, почти само деветки (напр. 999999982),
     * поне 4 еднакви цифри (напр. 11111) или поне 6 цифри само от 9 и 1 (напр. 991191111)
     *
     * @param string|null $number - ДДС № или национален номер
     *
     * @return bool
     */
    public static function isDummyNumber($number)
    {
        // Без интервали, тирета, # и др. знаци (напр. #999999999), после без кода на държавата
        $number = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim($number ?? '')));
        $number = preg_replace('/^[A-Z]{2}/', '', $number);
        if (preg_match('/^9+$/', $number) || preg_match('/^(\d)\1{3,}$/', $number) || preg_match('/^[19]{6,}$/', $number)) {

            return true;
        }

        // Уникалните фиктивни номера се различават от деветките с 1-2 цифри
        return preg_match('/^\d{6,}$/', $number) && (strlen($number) - substr_count($number, '9')) <= 2;
    }


    /**
	 * Връща каноническото представяне на VAT номер - големи букви, без интервали.
	 *
	 * @param string $vat
	 *
	 * @return string
	 */
	public function canonize($vat)
	{
		// Без ДДС номер (напр. "Моята фирма" без ЕИК) се подава null - в PHP 8.1+ preg_replace го отхвърля
		$canonicalVat = preg_replace('/[^a-z\d]/i', '', $vat ?? '');
		$canonicalVat = strtoupper($canonicalVat);

		// BE legacy: ако е BE + 9 цифри, допълваме водеща 0 (често срещан стар формат)
		if (preg_match('/^BE\d{9}$/', $canonicalVat)) {
			$canonicalVat = 'BE0' . substr($canonicalVat, 2);
		}

		return $canonicalVat;
	}
    
    
    /**
     * Проверява дали това е валиден български булстат
     */
    public static function isBulstat($inBULSTAT)
    {
        $BULSTAT = '';

        for ($i = 0 ; $i <= strlen($inBULSTAT); $i++) {
            $c = substr($inBULSTAT, $i, 1);
            
            if ($c >= '0' && $c <= '9') {
                $BULSTAT .= $c;
            }
        }
        
        switch (strlen($BULSTAT)) {
            case 9:
                for ($i = 0; $i < 8; $i++) {
                    $c = (int) $c + ((int) substr($BULSTAT, $i, 1)) * ($i + 1);
                }
                $c = $c % 11;
                
                if ($c == 10) {
                    $c = 0;
                    
                    for ($i = 0; $i < 8; $i++) {
                        $c = $c + ((int) substr($BULSTAT, $i, 1)) * ($i + 3);
                    }
                    $c = ($c % 11) % 10;
                }
                
                return (int) substr($BULSTAT, 8, 1) == $c;

            case 10:
                $v = array(4, 3, 2, 7, 6, 5, 4, 3, 2);
                $c = 0;

                for ($i = 0; $i < 9; $i++) {
                    $currentChar = (int) substr($BULSTAT, $i, 1);
                    $c += $currentChar * $v[$i];
                }

                $c = 11 - ($c % 11);
                if ($c == 10 || $c == 11) {
                    $c = 0;
                }

                $lastDigit = (int) substr($BULSTAT, 9, 1);

                return $lastDigit == $c;
                
            case 13:
                $v1 = array(2, 7, 3, 5);
                $v2 = array(4, 9, 5, 7);

                $c = 0;
                for ($i = 8; $i < 12; $i++) {
                    $c = $c + ((int) substr($BULSTAT, $i, 1)) * $v1[$i - 8] ;
                }
                $c = $c % 11;
                
                if ($c == 10) {
                    $c = 0;
                    
                    for ($i = 8; $i < 12; $i++) {
                        $c = $c + ((int) substr($BULSTAT, $i, 1)) * $v2[$i - 8];
                    }
                    $c = ($c % 11) % 10;
                }
                
                return ((int) substr($BULSTAT, 12, 1) == $c) && drdata_Vats::isBULSTAT(substr($BULSTAT, 0, 9)) ;
        }
        
        return false;
    }
    
    
    /**
     * Функция връщаща ЕИК то по зададен VAT номер, Ако е подаден ЕИК се връща
     * директно
     *
     * @param string $vatNo - Ват номер
     *
     * @return string - ЕИК номера извлечен от Ват-а, или ако е ЕИК
     *                директно го връща
     */
    public static function getUicByVatNo($vat)
    {
        $self = cls::get(get_called_class());
        
        $vat = $self->canonize($vat);
        $uic = null;
        
        if (substr($vat, 0, 2) == 'BG') {
            $uic = substr($vat, 2);
        }
        
        return $uic;
    }
    
    
    /**
     * Изпълнява се след подготвянето на формата за филтриране
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     *
     * @return bool
     */
    protected static function on_AfterPrepareListFilter($mvc, &$res, $data)
    {
        $data->listFilter->FNC('vatNum', 'varchar', 'caption=VAT номер, input');
        $data->listFilter->showFields = 'vatNum';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', array($mvc, 'list'), 'id=filter', 'ef_icon = img/16/funnel.png');
        
        $data->listFilter->input('vatNum');
        
        if (!empty($data->listFilter->rec->vatNum)) {
            $data->query->like('vat', $data->listFilter->rec->vatNum);
        }
        
        // Сортиране на записите по num
        $data->query->orderBy('lastChecked', 'DESC');
        $data->query->orderBy('lastUsed', 'DESC');
        $data->query->orderBy('vat');
    }
    
    
    /**
     * Извиква се от крона. Премахва старите статус съобщения
     */
    public function cron_checkVats()
    {
        // За да се стартира on_ShutDown
        cls::get(get_called_class());
        
        $expDate = dt::subtractSecs(drdata_Setup::get('VAT_TTL'));
        $lastUsedExp = dt::subtractSecs(drdata_Setup::get('LAST_USED_EXP'));
        $unknownExpDate = dt::subtractSecs(self::$unknowTTL);
        
        $statusUnknown = self::statusUnknown;
        
        $query = $this->getQuery();
        $query->where("#lastChecked <= '{$expDate}'");
        $query->where("#lastUsed >= '{$lastUsedExp}'");
        $query->orWhere("#status = '{$statusUnknown}' AND #lastChecked <= '{$unknownExpDate}'");
        
        $query->limit(self::CRON_MAX_CNT_VATS_FOR_UPDATE);
        
        $query->orderBy('lastChecked', 'ASC');
        
        while ($rec = $query->fetch()) {
            $this->updateOnShutdown[] = $rec;
        }
    }
    
    
    /**
     * Изпълнява се след създаването на модела
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        // Данни за работата на cron
        $rec = new stdClass();
        $rec->systemId = 'checkVats';
        $rec->description = 'Проверка на VAT номера';
        $rec->controller = $mvc->className;
        $rec->action = 'checkVats';
        $rec->period = 10;
        $rec->offset = rand(0, 8);
        $rec->isRandOffset = true;
        $rec->delay = 0;
        $rec->timeLimit = 200;
        $res .= core_Cron::addOnce($rec);
    }
    
    
    /**
     * Връща данните от търговския регистър по зададения БГ ддс номер или ЕИК
     *
     * @param string $eik - ЕИК номер
     * @param int|null $timeout - таймаут на заявката в секунди
     *
     * @return false|stdClass - обект с данни или false, ако не намери нищо
     *                        o name    - име
     *                        o country - ид на държава
     *                        o pCode   - пощенски код
     *                        o place   - населено място
     *                        o address - адрес
     */
    public static function getFromBrra($eik, $timeout = null)
    {
        // Ако е валиден български ЕИК, прави се опит за извличане от търговския регистър
        if (preg_match('/^(?:\d{9}|\d{13})$/D', (string) $eik) && drdata_Vats::isBulstat($eik)) {
            $contextOptions = [
                "http" => ["follow_location" => 0],
                "ssl" => [
                        "verify_peer" => true,
                        "verify_peer_name" => true,
                    ]
            ];

            // Без таймаут заявката чака до default_socket_timeout
            if (isset($timeout)) {
                $contextOptions['http']['timeout'] = $timeout;
            }
            $context = stream_context_create($contextOptions);
            $registryContent = @file_get_contents("https://portal.registryagency.bg/CR/api/Deeds/{$eik}", false, $context);
            $result = $registryContent === false ? null : json_decode($registryContent);
            
            // Ако е намерена фирма, извлича се
            if (isset($result->fullName) && is_string($result->fullName) && trim($result->fullName) !== '' && (!isset($result->uic) || (is_scalar($result->uic) && (string) $result->uic === (string) $eik))) {
                $data = new stdClass();
                $data->name = $result->fullName;
                $data->country = drdata_Countries::fetchField("#letterCode2 = 'BG'", 'id');
                
                // Отговорът е външен - всяко ниво се проверява, за да не гръмне при непълни данни
                $sections = $result->sections ?? null;
                if (is_array($sections)) {
                    foreach ($sections as $section) {
                        $subDeeds = is_object($section) ? ($section->subDeeds ?? null) : null;
                        $subDeed = is_array($subDeeds) ? ($subDeeds[0] ?? null) : null;
                        $groups = is_object($subDeed) ? ($subDeed->groups ?? null) : null;
                        $group = is_array($groups) ? ($groups[0] ?? null) : null;
                        $fields = is_object($group) ? ($group->fields ?? null) : null;
                        if (is_array($fields)) {
                            $foundAddress = array_filter($fields, function ($a) {
                                return is_object($a) && ($a->nameCode ?? null) == 'CR_F_5_L';
                            });
                            if (countR($foundAddress) == 1) {
                                $foundAddress = array_values($foundAddress);
                                $addressHtml = $foundAddress[0]->htmlData ?? null;
                                
                                if (!empty($addressHtml)) {
                                    $addressHtml = str_replace('<br />', ' ', $addressHtml);
                                    $address = strip_tags(str_replace('<br/>', ' ', $addressHtml));

                                    $shortAddress = $address;

                                    $shortAddress = preg_replace('/(бул.\s*\/+)*(ул\.\s*)+(бул.\s*)/ui', 'бул. ', $shortAddress);
                                    $shortAddress = preg_replace('/(бул.\s*\/+)*(ул\.\s*)+/ui', 'ул. ', $shortAddress);
                                    $shortAddress = str::removeWhiteSpace($shortAddress, ' ');

                                    $cutPos1 = mb_strpos($shortAddress, 'Населено място');
                                    if ($cutPos1 !== false) {
                                        $shortAddress = mb_substr($shortAddress, $cutPos1);
                                        $shortAddress = str_replace('Населено място: ', '', $shortAddress);
                                    }
                                    $cutPos2 = mb_strpos($shortAddress, 'Телефон:');
                                    if ($cutPos2 !== false) {
                                        $shortAddress = mb_substr($shortAddress, 0, $cutPos2);
                                    }
                                    
                                    $cutPos3 = mb_strpos($shortAddress, 'Адрес на електронна поща:');
                                    if ($cutPos3 !== false) {
                                        $shortAddress = mb_substr($shortAddress, 0, $cutPos3);
                                    }
                                    
                                    $parsedAddress = drdata_ParseAddressBg::parse($shortAddress);
                                    
                                    $data->pCode = $parsedAddress['п.код'] ?? null;
                                    $data->address = $parsedAddress['addr'] ?? null;
                                    $data->place = $parsedAddress['гр.'] ?? $parsedAddress['place'] ?? null;
                                }
                                
                                break;
                            }
                        }
                    }
                }
                
                return $data;
            }
        }
        
        return false;
    }
    
    
    /**
     * Връща данните от VIES
     *
     * @param string $string - ват номер
     *
     * @return false|stdClass - обект с данни или false, ако не намери нищо
     *                        o name    - име
     *                        o country - ид на държава
     *                        o pCode   - пощенски код
     *                        o place   - населено място
     *                        o address - адрес
     */
    public static function getFromVies($vat)
    {
        // Проверка дали е валиден ват номер
        list($status, , $name, $address) = cls::get('drdata_Vats')->checkStatus($vat);
        if ($status == 'valid') {
            
            // Ако е валиден извлича се името
            $data = new stdClass();
            $data->name = $name;
            $countryCode = substr($vat, 0, 2);
            $data->country = drdata_Countries::fetchField(array("#letterCode2 = '[#1#]'", $countryCode), 'id');
            $address = str::removeWhiteSpace($address, ' ');
            
            // Ако фирмата е от България, прави се опит за парсиране на български адрес
            if ($countryCode == 'BG') {
                $parsedAddress = drdata_ParseAddressBg::parse($address);
                foreach (array('pCode' => 'п.код', 'place' => 'place', 'address' => 'addr') as $fld => $key) {
                    if (!empty($parsedAddress[$key])) {
                        $data->{$fld} = $parsedAddress[$key];
                    }
                }
                
                if (!empty($data->place)) {
                    $data->place = trim(str_replace('гр.', '', $data->place));
                }
            } else {
                $data->address = $address;
            }
            
            return $data;
        }
        
        return false;
    }
}
