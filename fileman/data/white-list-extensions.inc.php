<?php


/**
 * Масив с позволените разширения
 */
const WHITE_LIST_EXTENSIONS = array('pdf', 'dwg', 'dxf', 'doc', 'docx', 'ods', 'dot', 'odg',
                                    'odp', 'odt', 'ots', 'ott', 'pps', 'ppt', 'pptx', 'rtf',
                                    'xls', 'xlsm', 'xlsx', 'xlt', 'xlw', 'aai', 'art', 'bmp',
                                    'jpg', 'png', 'ogv', 'mp4', 'webm', 'flv', 'wav', 'mp3',
                                    'oga', 'ogg', 'aac', 'txt', '7z', 'gz', 'gzip', 'rar',
                                    'tar', 'tgz', 'zip', 'dae', 'csv', 'svg', 'jpeg', 'ppf',
                                    'webm', 'webp', 'avif', 'mov', 'qt', 'gif', 'html',
                                    // Corel и Adobe
                                    'cdr', 'cdt', 'cmx', 'cpt', 'ai', 'ait', 'eps', 'psd',
                                    'psb', 'indd', 'indt', 'idml',
                                    // Популярни формати без макроси и изпълним код
                                    'tif', 'tiff', 'heic', 'heif', 'jfif', 'otf', 'ttf', 'woff',
                                    'woff2', 'dotx', 'xltx', 'potx', 'ppsx', 'pages', 'numbers',
                                    'epub', 'xml', 'json', 'avi', 'mkv', 'm4v', 'mpeg', 'mpg',
                                    '3gp', 'm4a', 'flac', 'stp', 'step', 'stl', 'igs', 'iges');