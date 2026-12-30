<?php


/** Read-only commands. Resolve permissions and data in the installation of the user. */
class aida_command_Seo
{
    public function getCommands()
    {
        $base = array('siteId'=>array('type'=>'integer','minimum'=>1));
        $text = array('type'=>'string','maxLength'=>255);
        $url = array('type'=>'string','maxLength'=>1800);
        $date = array('type'=>'string','maxLength'=>10);
        $range = $base + array('from'=>$date, 'to'=>$date, 'page'=>$url,
            'limit'=>array('type'=>'integer','minimum'=>1,'maximum'=>50), 'offset'=>array('type'=>'integer','minimum'=>0));
        $filters = $range + array('comparison'=>array('type'=>'string','enum'=>array('previous','year')),
            'query'=>$text);
        $contract = function ($fields, $required) {
            return array('version'=>1, 'write'=>false, 'packs'=>'seo',
                'params'=>array('type'=>'object','properties'=>$fields,'required'=>$required,'additionalProperties'=>false));
        };

        return array(
            'seo.context'=>$contract($base, array()),
            'seo.compare'=>$contract($filters + array('view'=>$text,'channel'=>$text), array('siteId','view')),
            'seo.inspect'=>$contract($base + array('url'=>$url), array('siteId','url')),
            'seo.opportunities'=>$contract(array_diff_key($filters, array_flip(array('from','to','comparison'))), array('siteId')),
            'seo.changes'=>$contract($range, array('siteId')),
        );
    }


    public function run($command, $args, $context)
    {
        if (!cls::load('seo_Analytics', true)) return aida_Commands::error('unavailable', 'Missing SEO reports.');
        if (!haveRole('powerUser')) return aida_Commands::error('no_access', 'No permission for SEO reports.');
        $p = array_filter($args, function ($v) { return $v !== null; });
        $schema = $this->getCommands()[$command]['params'] ?? null;
        if (!$schema) return aida_Commands::error('unavailable', 'Unknown SEO operation.');
        foreach ($p as $key=>$v) {
            $field = $schema['properties'][$key] ?? array();
            if ((isset($field['maxLength']) && mb_strlen((string) $v) > $field['maxLength'])
                || (isset($field['minimum']) && $v < $field['minimum']) || (isset($field['maximum']) && $v > $field['maximum'])
                || (isset($field['enum']) && !in_array($v, $field['enum'], true))) {
                return aida_Commands::error('invalid_parameter', "Check {$key}.");
            }
        }
        $id = (int) ($p['siteId'] ?? 0);
        try {
            if ($command === 'seo.context') {
                if ($id) return seo_Analytics::context($id);
                $result = array('sites'=>array());
                foreach (seo_Sites::allowed() as $key=>$title) $result['sites'][] = array('siteId'=>$key, 'site'=>$title);

                return $result;
            }
            if ($command === 'seo.inspect') return seo_Analytics::inspect($id, $p['url']);
            if ($command === 'seo.opportunities') $p['view'] = 'opportunities';
            if ($command === 'seo.changes') $p['view'] = 'changes';
            $p['limit'] = $p['limit'] ?? 15;

            return seo_Analytics::compare($id, $p);
        } catch (DomainException $e) {
            return aida_Commands::error('no_access', $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return aida_Commands::error('invalid_filter', $e->getMessage());
        }
    }
}
