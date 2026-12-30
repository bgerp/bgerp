<?php


/** Technical data is available only through the report API. */
abstract class seo_Internal extends core_Manager
{
    public $canAdmin = 'no_one';
    public $canRead = 'no_one';
    public $canWrite = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canList = 'no_one';
    public $canSingle = 'no_one';
    public $canDelete = 'no_one';
    public $canExport = 'no_one';
    public $canImport = 'no_one';
}
