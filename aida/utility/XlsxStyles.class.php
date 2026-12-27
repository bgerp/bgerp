<?php


/**
 * Таблица със стиловете на една работна книга: събира уникалните комбинации и рендира styles.xml
 */
class aida_utility_XlsxStyles
{
    /**
     * Регистрирани комбинации: ключ => индекс в cellXfs
     */
    protected $xfs = array('' => 0);


    /**
     * Стиловете по индекс
     */
    protected $list = array(array());


    /**
     * Индекс в cellXfs за стил на клетка (0 = без стил)
     *
     * @param array|null $style
     *
     * @return int
     */
    public function id($style)
    {
        if (empty($style)) return 0;
        ksort($style);
        $key = json_encode($style);
        if (!isset($this->xfs[$key])) {
            $this->xfs[$key] = countR($this->list);
            $this->list[] = $style;
        }

        return $this->xfs[$key];
    }


    /**
     * XML на styles.xml
     *
     * @return string
     */
    public function render()
    {
        $fonts = array('' => 0);
        $fills = array('' => 0);
        $numFmts = array();
        $fontsXml = '<font><sz val="11"/><name val="Calibri"/></font>';
        $fillsXml = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
        $numFmtsXml = '';
        $xfsXml = '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';

        foreach (array_slice($this->list, 1) as $style) {
            $fontKey = (!empty($style['bold']) ? 'b' : '') . (!empty($style['italic']) ? 'i' : '');
            if (!isset($fonts[$fontKey])) {
                $fonts[$fontKey] = countR($fonts);
                $fontsXml .= '<font>' . (!empty($style['bold']) ? '<b/>' : '') . (!empty($style['italic']) ? '<i/>' : '') . '<sz val="11"/><name val="Calibri"/></font>';
            }
            $fillKey = $style['fill'] ?? '';
            if (!isset($fills[$fillKey])) {
                $fills[$fillKey] = countR($fills) + 1;
                $fillsXml .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $fillKey . '"/><bgColor indexed="64"/></patternFill></fill>';
            }
            $numFmtId = 0;
            if (isset($style['number_format'])) {
                if (!isset($numFmts[$style['number_format']])) {
                    $numFmts[$style['number_format']] = 164 + countR($numFmts);
                    $numFmtsXml .= '<numFmt numFmtId="' . $numFmts[$style['number_format']] . '" formatCode="' . aida_utility_Xlsx::esc($style['number_format']) . '"/>';
                }
                $numFmtId = $numFmts[$style['number_format']];
            }
            $alignment = '';
            if (isset($style['align']) || !empty($style['wrap'])) {
                $alignment = '<alignment' . (isset($style['align']) ? ' horizontal="' . $style['align'] . '"' : '') . (!empty($style['wrap']) ? ' wrapText="1"' : '') . '/>';
            }
            $xfsXml .= '<xf numFmtId="' . $numFmtId . '" fontId="' . $fonts[$fontKey] . '" fillId="' . $fills[$fillKey] . '" borderId="0" xfId="0"'
                . ($fonts[$fontKey] ? ' applyFont="1"' : '') . ($fills[$fillKey] ? ' applyFill="1"' : '') . ($numFmtId ? ' applyNumberFormat="1"' : '') . ($alignment ? ' applyAlignment="1"' : '')
                . ($alignment ? '>' . $alignment . '</xf>' : '/>');
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="' . aida_utility_Xlsx::NS_MAIN . '">'
            . ($numFmtsXml ? '<numFmts count="' . countR($numFmts) . '">' . $numFmtsXml . '</numFmts>' : '')
            . '<fonts count="' . countR($fonts) . '">' . $fontsXml . '</fonts>'
            . '<fills count="' . (countR($fills) + 1) . '">' . $fillsXml . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . countR($this->list) . '">' . $xfsXml . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
