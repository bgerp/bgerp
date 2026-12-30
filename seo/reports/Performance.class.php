<?php


/**
 * Store filters alone. Never persist a privileged reader's results in a shared report.
 * @title Сайт » SEO на съдържанието в CMS
 */
class seo_reports_Performance extends frame2_driver_Proto
{
    public $canSelectDriver = 'powerUser';


    public function canSelectDriver($userId = null)
    {
        return parent::canSelectDriver($userId) && (bool) seo_Sites::allowed($userId);
    }


    public function getTitle($rec, $isPlain = false)
    {
        $site = seo_Sites::allowed()[$rec->seoSiteId ?? 0] ?? '';
        $view = seo_Analytics::VIEWS[$rec->view ?? 'inventory'] ?? 'Съдържание';

        return 'SEO · ' . tr($view) . ($site ? ' · ' . $site : '');
    }


    public function addFields(core_Fieldset &$fieldset)
    {
        $fieldset->FLD('seoSiteId', 'int', 'caption=Сайт,mandatory,single=none,after=title');
        $fieldset->setOptions('seoSiteId', seo_Sites::allowed());
        seo_View::fields($fieldset);
        // Hide inactive dates before plg_SelectPeriod creates and validates its selector.
        if ($fieldset instanceof core_Form) {
            $fieldset->input('view', 'silent');
            $filters = seo_View::filters($fieldset->rec->view ?? 'inventory');
            foreach (array_diff(seo_View::FIELDS, $filters) as $field) {
                $fieldset->setField($field, 'input=none');
            }
        }
    }


    protected static function on_AfterPrepareEditForm(frame2_driver_Proto $Driver, embed_Manager $Embedder, &$data)
    {
        $form = $data->form;
        if ($period = $form->getField('selectPeriod', false)) {
            unset($period->options['gr0']);
            $traffic = in_array($form->rec->view ?? '', array('referrals', 'landing'), true);
            $form->setDefault('selectPeriod', $traffic ? 'last_month' : 'last30');
        }
    }


    protected static function on_AfterInputEditForm(frame2_driver_Proto $Driver, embed_Manager $Embedder, &$form)
    {
        if (!$form->isSubmitted()) return;
        $rec = $form->rec;
        $params = seo_View::options($rec);
        try {
            $site = seo_Sites::authorized($rec->seoSiteId ?? 0);
            if (isset($params['page'])) seo_Rules::pageUrl($site, $params['page']);
        } catch (DomainException $e) {
            $form->setError('seoSiteId', $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $form->setError('page', $e->getMessage());
        }
        if (isset($params['from']) || isset($params['to'])) {
            try {
                seo_Rules::period($params);
            } catch (InvalidArgumentException $e) {
                $form->setError('from,to', $e->getMessage());
            }
        }
    }


    public function getNextRefreshDates($rec)
    {
        return false;
    }


    public function prepareData($rec)
    {
        return (object) array('live'=>true);
    }


    public function renderData($rec)
    {
        return seo_View::render((int) ($rec->seoSiteId ?? 0), seo_View::options($rec), $rec->id ?? null);
    }
}
