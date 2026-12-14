<?php

/** Aida uses the same publication service and rights as the file toolbar. */
class proofview_Toolbox
{
    public $interfaces = 'ai_ToolboxIntf';

    public function discoverTools()
    {
        $options = array(
            'displayName' => array('type' => 'string', 'description' => 'Optional client-facing name.'),
            'validForSeconds' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Link lifetime in seconds. Default: seven days.'),
        );
        return array(array(
            'name' => 'create_file_view_link', 'requiresPacks' => 'proofview',
            'systemGroups' => array(ai_ToolboxIntf::GROUP_FILES),
            'description' => 'Create an expiring raster viewing link by file handle for a PDF, TIFF, or other image with known dimensions exceeding 1,000,000 pixels (width × height). Anyone with the link can inspect the preview. Returns the URL and expiration time.',
            'parameters' => array('type' => 'object', 'required' => array('fh'), 'properties' => array(
                'fh' => array('type' => 'string', 'description' => 'Fileman file handle.'),
            ) + $options),
        ));
    }

    public function useTool($name, $params)
    {
        $params = (array) $params;
        $ttl = $params['validForSeconds'] ?? proofview_Links::DEFAULT_TTL;
        $displayName = $params['displayName'] ?? null;
        if ($displayName !== null && !is_string($displayName)) {
            return array('error' => 'Invalid display name.');
        }
        if ($name != 'create_file_view_link') {
            return array('error' => 'Unknown tool.');
        }
        $fh = $params['fh'] ?? null;
        $rec = is_string($fh) ? fileman_Files::fetchByFh($fh) : null;

        return proofview_Links::issue($rec, $ttl, $displayName);
    }
}
