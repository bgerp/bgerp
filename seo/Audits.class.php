<?php


/** Only daily counts. Article revisions belong to change_Log. */
class seo_Audits extends seo_Internal
{
    public $title = 'Проверки на публичното съдържание';


    public function description()
    {
        $this->FLD('siteId', 'key(mvc=seo_Sites,select=name)', 'caption=Сайт,mandatory');
        $this->FLD('day', 'date');
        $this->FLD('pages', 'int');
        $this->FLD('issues', 'int');
        $this->FLD('missing', 'int');
        $this->FLD('duplicates', 'int');
        $this->setDbUnique('siteId,day');
    }


    public static function record($site, $report)
    {
        $rec = (object) array('siteId'=>$site->id, 'day'=>dt::today(), 'pages'=>count($report['rows']),
            'issues'=>$report['issues'], 'missing'=>$report['missing'], 'duplicates'=>$report['duplicates']);
        self::save($rec, null, 'REPLACE');
    }



    public static function history($siteId, $from, $to)
    {
        $query = self::getQuery();
        $query->where('#siteId = ' . (int) $siteId);
        $query->where(array("#day >= '[#1#]' AND #day <= '[#2#]'", $from, $to));
        $query->show('day,pages,issues,missing,duplicates');
        $query->orderBy('day', 'DESC');
        $rows = array();
        while ($r = $query->fetch()) {
            $rows[] = array('date'=>$r->day, 'pages'=>(int) $r->pages, 'issues'=>(int) $r->issues,
                'missing'=>(int) $r->missing, 'duplicates'=>(int) $r->duplicates);
        }

        return $rows;
    }
}
