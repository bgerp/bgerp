<?php


/**
 * Брой измерения по подразбиране на векторното поле (ако не е зададен изрично)
 * Съответства на изхода на честo използвани ембединг модели (напр. OpenAI text-embedding-3-small)
 */
defIfNot('EF_VECTOR_DIMENSIONS', 1536);


/**
 * Клас 'type_Vector' - Тип за съхранение на векторни ембединги
 *
 * Ползва нативния за MariaDB (>= 11.7) тип `VECTOR(N)`, където N е броя измерения.
 * Стойността в базата се пази като пакетиран двоичен низ от 4-байтови little-endian
 * IEEE single-precision числа (форматът, който MariaDB очаква за VECTOR колони).
 *
 * Вътрешното PHP представяне е масив от числа с плаваща запетая.
 *
 * Пример за дефиниция на поле в модел:
 *   $this->FLD('embedding', 'vector(1536)', 'notNull');
 *   $this->FLD('embedding', 'vector(768,distance=cosine,m=16)', 'notNull');
 *   $this->setDbIndex('embedding');
 *
 * Когато поле от този тип има индекс, core_Mvc::setupMVC() автоматично създава
 * препоръчвания за MariaDB `VECTOR INDEX` с опции DISTANCE и M (виж
 * getRecommendedIndexOptions()).
 *
 * @category  ef
 * @package   type
 *
 * @author    Claude <noreply@anthropic.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class type_Vector extends core_Type
{
    /**
     * Тип на полето в MySQL/MariaDB таблица
     */
    public $dbFieldType = 'VECTOR';


    /**
     * Стойност по подразбиране (векторните колони с индекс трябва да са NOT NULL)
     */
    public $defaultValue = null;


    /**
     * Клас за <td> елемент, който показва данни от този тип
     */
    public $tdClass = 'small';


    /**
     * Връща размера (броя измерения) на векторното поле
     */
    public function getDbFieldSize()
    {
        $size = (int) parent::getDbFieldSize();

        if ($size <= 0) {
            $size = EF_VECTOR_DIMENSIONS;
        }

        return $size;
    }


    /**
     * Връща атрибутите на MySQL полето
     */
    public function getMysqlAttr()
    {
        $res = $this->_baseGetMysqlAttr();

        // Броят измерения влиза в скобите на типа - VECTOR(N)
        $res->size = $this->getDbFieldSize();

        return $res;
    }


    /**
     * Връща препоръчваните за MariaDB опции на VECTOR индекса.
     *
     * DISTANCE - функцията за близост (cosine|euclidean). По подразбиране 'cosine'.
     * M        - максимален брой връзки на възел в графа (HNSW). По подразбиране 8.
     *
     * Могат да се задават чрез параметрите на типа, напр. vector(1536,distance=euclidean,m=16)
     *
     * @return string напр. "DISTANCE=cosine M=8"
     */
    public function getRecommendedIndexOptions()
    {
        $distance = $this->params['distance'] ?? 'cosine';
        $m = $this->params['m'] ?? $this->params['M'] ?? 8;

        return "DISTANCE={$distance} M={$m}";
    }


    /**
     * Превръща вход от потребител/масив във вътрешно представяне (масив от числа)
     */
    public function fromVerbal($value)
    {
        return $this->toArray($value);
    }


    /**
     * Форматира вектора в удобен за четене вид - [x, y, z, ...]
     * При голяма размерност се показва съкратено.
     */
    public function toVerbal($value)
    {
        $vector = $this->toArray($value);

        if (!is_array($vector) || !countR($vector)) {

            return;
        }

        $cnt = countR($vector);
        $preview = array_slice($vector, 0, 8);

        $parts = array();
        foreach ($preview as $v) {
            $parts[] = rtrim(rtrim(sprintf('%.6F', $v), '0'), '.');
        }

        $str = '[' . implode(', ', $parts);
        if ($cnt > countR($preview)) {
            $str .= ', … (' . $cnt . ')';
        }
        $str .= ']';

        return type_Varchar::escape($str);
    }


    /**
     * Връща MySQL-ската стойност - пакетиран двоичен низ, подаден като hex литерал.
     *
     * Ползването на 0x... литерал спестява ескейпването на двоичните данни.
     */
    public function toMysql($value, $db, $notNull, $defValue)
    {
        $vector = $this->toArray($value);

        if (!is_array($vector) || !countR($vector)) {

            return parent::toMysql(null, $db, $notNull, $defValue);
        }

        // 'g' = 4-байтов little-endian IEEE single precision float (форматът на MariaDB)
        $packed = pack('g*', ...$vector);

        return '0x' . bin2hex($packed);
    }


    /**
     * Разпакетира двоичните данни от базата в масив от числа
     *
     * @param string $value
     *
     * @return array|null
     */
    public function fromMysql($value)
    {
        if ($value === null || $value === '') {

            return null;
        }

        // Ако вече е масив/текст - нормализираме
        if (is_array($value)) {

            return $value;
        }

        $unpacked = @unpack('g*', $value);

        if ($unpacked === false) {

            return null;
        }

        return array_values($unpacked);
    }


    /**
     * Нормализира произволен вход (масив, JSON/текст '[..]', 'x,y,z') в масив от числа
     *
     * @param mixed $value
     *
     * @return array|null
     */
    protected function toArray($value)
    {
        if ($value === null || $value === '') {

            return null;
        }

        if (is_array($value)) {

            return array_map('floatval', array_values($value));
        }

        if (is_string($value)) {
            $value = trim($value);

            // Двоичен низ (директно от базата) - разпакетираме
            // Текстовото представяне съдържа само цифри, запетаи, точки, знаци и скоби
            if (!preg_match('/^[\s\[\]\-\+\.,eE0-9]*$/', $value)) {

                return $this->fromMysql($value);
            }

            $value = trim($value, "[]() \t\n\r");

            if ($value === '') {

                return null;
            }

            $parts = preg_split('/\s*,\s*/', $value);

            return array_map('floatval', $parts);
        }

        return null;
    }
}
