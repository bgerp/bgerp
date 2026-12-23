#!/usr/bin/env python3
"""
Генерира css/modern-v2-icons.css: плоски едноцветни SVG иконки (Tabler Icons, MIT,
https://tabler.io/icons) вместо PNG иконките img/16/*.png, които bgERP слага чрез ef_icon
като background-image на бутони и линкове.

Употреба:
    npm pack @tabler/icons   (или изтеглете пакета) и разархивирайте
    python3 _docs/theme-v2/gen_icons.py /път/до/tabler/package/icons/outline [ползвани-имена.txt] [разширения.txt] > css/modern-v2-icons.css

Подмяната в CSS е по името на PNG файла в инлайн стила на елемента; PNG файловете остават.
MAP: име на bgERP иконата (без .png) -> име на Tabler икона.
"""
import os
import sys
from collections import OrderedDict

COLOR_DEFAULT = '#4b5563'
COLOR_PRIMARY = '#ffffff'

MAP = {
    'task-low': 'checklist', 'task-high': 'checklist', 'task-critical': 'checklist', 'task-blue': 'checklist', 'task-red': 'checklist', 'task-red-blue': 'checklist',
    'nrrz': 'cash-banknote-off', 'vnb': 'building-bank',
    # най-ползвани действия
    'funnel': 'filter', 'filter': 'filter', 'close-red': 'x', 'gray-close': 'x', 'close': 'x',
    'cancel': 'x', 'cancel16': 'x', 'arrow_refresh': 'refresh', 'refresh': 'refresh', 'refresh-img': 'refresh',
    'update-icon': 'refresh', 'disk': 'device-floppy', 'save_and_new': 'device-floppy',
    'add': 'plus', 'add1-16': 'plus', 'add2-16': 'plus', 'plus': 'plus', 'small-plus': 'plus', 'tab-new': 'plus',
    'add-sub': 'plus-minus', 'minus-white': 'minus', 'minus-black': 'minus', 'minus2': 'minus', 'small-minus': 'minus',
    'edit': 'pencil', 'edit-icon': 'pencil', 'application_edit': 'pencil', 'page_white_edit': 'file-pencil',
    'email_edit': 'mail', 'delete': 'trash', 'deletered': 'trash', 'bin_closed': 'trash', 'recycle': 'recycle',
    'reject': 'ban', 'restore': 'arrow-back-up', 'arrow_undo': 'arrow-back-up', 'arrow-undo': 'arrow-back-up',
    'tick-circle-frame': 'circle-check', 'accept': 'check', 'mark': 'check', 'checked': 'square-check',
    'checked-green': 'square-check', 'checked-red': 'square-check', 'checked-orange': 'square-check',
    'checked-blue': 'square-check', 'checkbox_yes': 'square-check', 'checked-not-green': 'square',
    'checkbox_no': 'square-x', 'unmark': 'square', 'unchecked': 'square', 'radio-button': 'circle-dot',
    'radio-button-uncheck': 'circle', 'move': 'arrows-move', 'import': 'file-import', 'export': 'file-export',
    'download': 'download', 'debug_download': 'download', 'install': 'download', 'upload': 'upload',
    'table-import-icon': 'table-import', 'star_2': 'star', 'star_1': 'star', 'star_grey': 'star',
    'page_white_star': 'file-star', 'lightning': 'bolt', 'page_lightning-new': 'file-plus',
    'clock_history': 'history', 'history': 'history', 'clock': 'clock', 'clock_go': 'clock', 'timespan': 'clock',
    'alarm_clock': 'alarm', 'alarm_clock_add': 'alarm-plus', 'snooz': 'zzz', 'end-date': 'calendar-event',
    'shopping': 'shopping-cart', 'cart_go': 'shopping-cart', 'cart': 'shopping-cart', 'cart-black': 'shopping-cart',
    'shopping_carts': 'shopping-cart', 'shopping_carts_blue': 'shopping-cart', 'trolley': 'shopping-cart',
    'cart_put': 'shopping-cart-plus', 'cart_go_back': 'shopping-cart-x', 'bag-new': 'shopping-bag', 'ep-bag': 'shopping-bag',
    'printer': 'printer', 'print_go': 'printer', 'fax': 'printer', 'fax2': 'printer',
    'view': 'eye', 'see': 'eye', 'preview': 'eye', 'eye': 'eye', 'eye-open': 'eye',
    'find': 'search', 'search': 'search', 'magnifier': 'search', 'google-search-icon': 'search',
    'link': 'link', 'world_link': 'link', 'link_break': 'unlink',
    'chat': 'message', 'comment': 'message', 'comment_add': 'message-plus', 'converse': 'message-circle',
    'prosody': 'message', 'sms': 'message-2', 'sms_icon': 'message-2',
    # документи и файлове
    'invoice': 'file-invoice', 'invoice_0722143638': 'file-invoice', 'proforma': 'file-description',
    'quotation': 'file-euro', 'document_quote': 'file-dollar', 'report': 'report', 'report_user': 'contract',
    'file_extension_xls': 'file-spreadsheet', 'doc_pdf': 'file-type-pdf', 'file_extension_eml': 'mail',
    'page_white_text': 'file-text', 'text': 'file-text', 'trip_sheet': 'file-text', 'doc_empty': 'file',
    'doc_illustrator': 'file', 'documents16': 'files', 'page_add': 'file-plus', 'page_go': 'file-arrow-right',
    'page_paste': 'clipboard', 'paste_plain': 'clipboard', 'clipboard_text': 'clipboard-text',
    'clipboard_text_red': 'clipboard-text', 'Business-Survey-icon': 'clipboard-list',
    'document_accept': 'file-check', 'protocol_decay': 'file-off', 'article_decay': 'file-off',
    'page_red': 'file-alert', 'page_attach': 'paperclip', 'attach': 'paperclip', 'attach_2': 'paperclip',
    'paper-clip2': 'paperclip', 'email-attach': 'paperclip', 'declarations': 'file-certificate',
    'waybill': 'file-description', 'technical-sheet': 'file-description', 'specification': 'file-description',
    'doc_table': 'table', 'doc_resize': 'arrows-maximize', 'doc_convert': 'file-export', 'doc_tag': 'tag',
    'doc-note': 'note', 'memo': 'note', 'script': 'file-code', 'template': 'template', 'article': 'article',
    'article2': 'article', 'blog': 'news', 'blog_post': 'news', 'book': 'book', 'book_open': 'book-2',
    'duplicate': 'copy', 'copy16': 'copy', 'clone': 'copy', 'concatenate': 'arrows-join',
    'to_do_list': 'list-check', 'text_list_bullets': 'list', 'legend': 'report-money', 'action_log': 'list-details',
    'btn-order': 'list-numbers', 'application_view_list': 'list', 'application_view_tile': 'layout-grid',
    'application_view_columns': 'columns', 'application_view_xp_terminal': 'terminal-2', 'layout': 'layout',
    'layout_join_vertical': 'layout-rows', 'ui_saccordion': 'layout-list', 'html-icon': 'code',
    'text_allcaps': 'letter-case-upper', 'font': 'typography',
    # хора и контрагенти
    'vcard': 'user', 'vcard-green': 'user', 'vcard-gray': 'user', 'red-vcard': 'user', 'user-black': 'user',
    'user-profile': 'user-circle', 'profile': 'user-circle', 'vcard-add': 'user-plus', 'user_add': 'user-plus',
    'assign': 'user-check', 'user_group': 'users', 'group': 'users', 'group-icon': 'users',
    'stock_new_meeting': 'coin', 'grouping': 'folders', 'grouping1': 'folders', 'address-book': 'address-book',
    'client-card': 'id', 'office-building': 'building', 'office-building-red': 'building',
    'office-building-green': 'building', 'office-building-gray': 'building', 'office-building-add': 'building',
    'buildings': 'buildings', 'group-company': 'building-community', 'floor': 'building',
    'house': 'home', 'home-icon': 'home', 'application_home': 'home', 'big_house': 'home',
    'telephone2': 'phone', 'telephone2-add': 'phone-plus', 'call': 'phone', 'headset': 'headset',
    'emails': 'mail', 'email': 'mail', 'letter': 'mail', 'email_go': 'send', 'outgoing': 'send',
    'outgoing-failed': 'send-off', 'email_forward': 'mail-forward', 'email_open_image': 'mail-opened',
    'emailSettings': 'settings', 'incoming': 'inbox', 'incoming-redirected': 'inbox', 'incoming-failed': 'mail-x',
    'cover-inbox': 'inbox', 'inbox-image-icon': 'photo',
    # пари, банка, търговия
    'money': 'cash', 'money_add': 'cash', 'money_delete': 'cash-off', 'zone_money': 'cash', 'banknote': 'cash-banknote',
    'bank': 'building-bank', 'bank_add': 'building-bank', 'bank_rem': 'building-bank', 'own-bank': 'building-bank',
    'money_exchange': 'arrows-exchange', 'transfers': 'transfer', 'kwallet': 'wallet', 'cvc': 'credit-card',
    'cash-register': 'cash-register', 'store-receipt': 'receipt', 'discount': 'discount', 'bonuses': 'gift',
    'price_tag_label': 'tag', 'tag': 'tag', 'closeDeal': 'checkbox', 'pln': 'file-invoice',
    'calculator': 'calculator', 'numpad': 'calculator', 'table_sum': 'sum', 'sum2': 'sum',
    'chart_bar': 'chart-bar', 'barchart-multicolor-16': 'chart-bar', 'chart_pie': 'chart-pie',
    'chart_line': 'chart-line', 'stock_data_next': 'chart-line', 'chart_organisation': 'sitemap',
    'counter-icon': 'hash', 'progressbar': 'progress',
    # логистика и производство
    'wooden-box': 'package', 'package': 'package', 'shipment': 'briefcase', 'inventory': 'packages',
    'ep_old_product': 'package', 'pallet1': 'stack-2', 'silo': 'building-warehouse', 'rack': 'building-warehouse',
    'lorry_go': 'truck', 'lorry_add': 'truck', 'transpress': 'truck', 'speedy': 'truck', 'tractor': 'tractor',
    'delivery': 'truck-delivery', 'consignment': 'truck-delivery', 'produce_out': 'building-factory',
    'produce_in': 'building-factory', 'extruder': 'building-factory', 'equipment': 'tool', 'tools': 'tools',
    'hammer_screwdriver': 'tools', 'construction-work-icon': 'crane', 'ruler': 'ruler', 'scanner': 'scan',
    'scanner2': 'scan', 'barcode-icon': 'barcode', 'barcode-search-icon': 'barcode', 'passage': 'route',
    'location_pin': 'map-pin', 'draw_island': 'map', 'compass': 'compass', 'working-travel': 'plane',
    'anchor-image': 'photo', 'picture': 'photo', 'image': 'photo', 'pictures': 'photo', 'photos': 'photo',
    'extract_foreground_objects': 'photo', 'web_camera': 'camera', 'palette': 'palette', 'color_swatch_1': 'palette',
    'pipette': 'color-picker', 'vector': 'vector',
    # задачи, календар, състояния
    'task-normal': 'checklist', 'task': 'checklist', 'task-option': 'checklist', 'task-add': 'list-check',
    'sport_shuttlecock': 'checklist', 'calendar5': 'calendar', 'calendar_1': 'calendar', 'calendar_2': 'calendar',
    'reminders.png': 'bell', 'bell': 'bell', 'no-bell': 'bell-off', 'control_play': 'player-play',
    'control_pause': 'player-pause', 'stop': 'player-stop', 'gantt-arr-up': 'arrow-up', 'gantt-arr-down': 'arrow-down',
    'sick': 'first-aid-kit', 'leaves': 'leaf', 'death': 'skull', 'heart': 'heart', 'heart-red': 'heart',
    'heart_empty': 'heart', 'emotion_smile': 'mood-smile', 'emotion_alert_yellow': 'alert-triangle',
    'red-warning': 'alert-triangle', 'warning-gray': 'alert-triangle', 'error': 'alert-circle',
    'error-red': 'alert-circle', 'dialog_error': 'alert-circle', 'green-info': 'info-circle', 'info-icon': 'info-circle',
    'info-16': 'info-circle', 'help_contents': 'help', 'help_icon': 'help', 'support': 'lifebuoy',
    'lightbulb': 'bulb', 'lightbulb_off': 'bulb-off', 'hand-point': 'hand-click', 'choose-icon': 'hand-click',
    'hand': 'hand-stop', 'circle-icon': 'circle',
    # навигация
    'back16': 'arrow-left', 'red-back': 'arrow-left', 'back': 'arrow-left', 'back-img': 'arrow-left',
    'arrow_left': 'arrow-left', 'forward16': 'arrow-right', 'arrow_right': 'arrow-right', 'next-img': 'arrow-right',
    'application_go': 'arrow-right', 'arrow_out': 'arrow-up-right', 'arrow_up': 'arrow-up', 'up16': 'arrow-up',
    'arrow_down': 'chevron-down', 'down16': 'arrow-down', 'toggle1': 'chevron-down', 'toggle2': 'chevron-up',
    'arrow_switch': 'arrows-exchange', 'arrow_switch2': 'arrows-exchange', 'shape_move_back': 'arrow-back',
    'rowtools-btn': 'dots', 'rowtools-btn-grey-orange': 'dots', 'dots': 'dots', 'door_in': 'door-enter',
    'logout': 'logout', 'logout-white': 'logout', 'open': 'folder-open', 'pin': 'pin',
    # папки, система
    'folder-y': 'folder', 'folder-g': 'folder', 'folder': 'folder', 'folder-icon': 'folder',
    'folder_open_icon': 'folder-open', 'folder_new': 'folder-plus', 'folder-y-check': 'folder-check',
    'archive': 'archive', 'project-archive': 'archive', 'project-archive-add': 'archive', 'category-icon': 'category',
    'briefcase': 'briefcase', 'ticket': 'ticket', 'key': 'key', 'lock': 'lock', 'lock_unlock': 'lock-open',
    'safe-icon': 'lock', 'xxx': 'tool', 'shield-icon': 'shield', 'cog': 'settings', 'settings': 'settings',
    'customize': 'settings', 'monitor': 'device-desktop', 'Monitor-icon': 'device-desktop',
    'system-monitor': 'device-desktop', 'mobile-icon': 'device-mobile', 'mobile2': 'device-mobile', 'pwa': 'device-mobile',
    'world': 'world', 'globe': 'world', 'world_go': 'world', 'Maps-Globe-Earth-icon': 'world',
    'domain_names_advanced': 'world-www', 'network-ethernet-icon': 'network', 'server': 'server',
    'database': 'database', 'repository': 'database', 'plug': 'plug', 'distro': 'cloud-download',
    'bug': 'bug', 'bug-icon': 'bug', 'debug_bug': 'bug', 'testing': 'flask', 'github': 'brand-github',
    'agents': 'robot', 'cms_menu': 'menu-2', 'EN': 'truck-loading', 'table': 'table', 'bgerp': 'circle-letter-b',
}

# евристика по ключова дума за неописани имена
# ---------------------------------------------------------------------------
# Двуцветни иконки: документите и кориците са с черен контур и втори цвят по
# предназначение, за да се различават от пръв поглед. Файловите икони
# (fileman/icons/16/<ext>.png) също са двуцветни - максимум 3 цвята (черно, акцент, бяло).
# ---------------------------------------------------------------------------
COLOR_INK = '#1f2937'

GROUP_COLORS = {
    'finance': '#16a34a',        # счетоводство, банка, каса, фактури
    'commerce': '#2563eb',       # продажби, покупки, оферти, сделки
    'communication': '#7c3aed',  # имейли, коментари, бележки, обаждания, cms
    'logistics': '#ea580c',      # склад, транспорт, експедиция
    'production': '#0d9488',     # производство, рецепти, задания, артикули
    'hr': '#db2777',             # човешки ресурси
    'crm': '#d97706',            # контрагенти, организатор, папки
    'system': '#64748b',         # поддръжка, системни, справки
    # приоритети на задачите (иконата е една и съща, цветът носи приоритета)
    'prio-low': '#64748b', 'prio-high': '#ea580c', 'prio-critical': '#dc2626', 'prio-blue': '#2563eb',
}

DOC_GROUPS = {
    # счетоводство и финанси
    'blog': 'finance', 'table_sum': 'finance', 'doc_table': 'finance', 'bank': 'finance', 'nrrz': 'finance',
    'vnb': 'finance', 'money_exchange': 'finance', 'bank_add': 'finance', 'money': 'finance', 'own-bank': 'finance',
    'pln': 'finance', 'bank_rem': 'finance', 'safe-icon': 'finance', 'money_add': 'finance', 'money_delete': 'finance',
    'zone_money': 'finance', 'invoice': 'finance', 'proforma': 'finance', 'kwallet': 'finance', 'legend': 'finance',
    'stock_new_meeting': 'finance', 'declarations': 'finance', 'closeDeal': 'finance', 'cash-register': 'finance',
    # търговия
    'cart_go': 'commerce', 'cart_put': 'commerce', 'quotation': 'commerce', 'letter': 'commerce', 'shipment': 'commerce',
    'document_accept': 'commerce', 'trolley': 'commerce', 'globe': 'commerce', 'help_contents': 'commerce',
    'report': 'commerce', 'choose-icon': 'commerce', 'price_tag_label': 'commerce',
    # комуникация
    'emails': 'communication', 'address-book': 'communication', 'blog_post': 'communication', 'sms': 'communication',
    'incoming': 'communication', 'cms_menu': 'communication', 'domain_names_advanced': 'communication',
    'comment': 'communication', 'doc-note': 'communication', 'emailSettings': 'communication',
    'inbox-image-icon': 'communication', 'cover-inbox': 'communication', 'email': 'communication',
    'email_edit': 'communication', 'page_attach': 'communication', 'text_list_bullets': 'communication',
    'ui_saccordion': 'communication',
    # логистика
    'delivery': 'logistics', 'consignment': 'logistics', 'inventory': 'logistics', 'store-receipt': 'logistics',
    'EN': 'logistics', 'home-icon': 'logistics', 'transfers': 'logistics', 'passage': 'logistics', 'lorry_go': 'logistics',
    'trip_sheet': 'logistics', 'tractor': 'logistics', 'waybill': 'logistics', 'rack': 'logistics',
    'produce_in': 'logistics', 'produce_out': 'logistics', 'page_paste': 'logistics', 'protocol_decay': 'logistics',
    # производство и артикули
    'article2': 'production', 'article_decay': 'production', 'category-icon': 'production', 'grouping1': 'production',
    'wooden-box': 'production', 'equipment': 'production', 'big_house': 'production', 'clipboard_text': 'production',
    'task': 'production', 'pipette': 'production', 'ruler': 'production', 'technical-sheet': 'production',
    'draw_island': 'production', 'script': 'production', 'template': 'production', 'barcode-icon': 'production',
    'floor': 'production', 'layout': 'production',
    # човешки ресурси
    'bonuses': 'hr', 'banknote': 'hr', 'user_group': 'hr', 'report_user': 'hr', 'house': 'hr', 'leaves': 'hr',
    'timespan': 'hr', 'sick': 'hr', 'working-travel': 'hr', 'user-profile': 'hr',
    # контрагенти и организатор
    'office-building': 'crm', 'group': 'crm', 'location_pin': 'crm', 'vcard': 'crm', 'task-normal': 'crm',
    'alarm_clock': 'crm', 'calendar_1': 'crm', 'project-archive': 'crm', 'page_white_text': 'crm',
    'task-low': 'prio-low', 'task-high': 'prio-high', 'task-critical': 'prio-critical', 'task-red': 'prio-critical',
    'task-blue': 'prio-blue', 'task-red-blue': 'prio-high',
    # системни и поддръжка
    'xxx': 'system', 'support': 'system', 'system-monitor': 'system', 'distro': 'system', 'repository': 'system',
    'network-ethernet-icon': 'system', 'web_camera': 'system', 'edit': 'system',
}

# икони на кориците в заглавията (img/24/*.png): име -> (Tabler икона, група)
COVER24 = {
    'office-building': ('building', 'crm'), 'office-building-red': ('building', 'crm'),
    'office-building-green': ('building', 'crm'), 'office-building-gray': ('building', 'crm'),
    'red-building': ('building', 'crm'), 'my-company': ('building-community', 'crm'),
    'vcard': ('user', 'crm'), 'vcard-green': ('user', 'crm'), 'vcard-gray': ('user', 'crm'), 'red-vcard': ('user', 'crm'),
    'user-profile': ('user-circle', 'hr'), 'user_group': ('users', 'hr'), 'group': ('users', 'crm'),
    'safe-icon': ('lock', 'finance'), 'cash-register': ('cash-register', 'finance'), 'own-bank': ('building-bank', 'finance'),
    'dollar': ('cash', 'finance'), 'Money-icon': ('cash', 'finance'),
    'big_house': ('home', 'production'), 'wooden-box': ('package', 'production'), 'category-icon': ('category', 'production'),
    'home-icon': ('home', 'logistics'), 'tractor': ('tractor', 'logistics'),
    'project-archive': ('archive', 'crm'), 'cms_menu': ('menu-2', 'communication'), 'cover-inbox': ('inbox', 'communication'),
    'headset': ('headset', 'communication'), 'globe': ('world', 'commerce'), 'price_tag': ('tag', 'commerce'),
    'sale': ('shopping-cart', 'commerce'), 'system-monitor': ('device-desktop', 'system'),
}

# файлови разширения: (Tabler икона, цвят)
FILE_COLORS = {
    'pdf': '#dc2626', 'doc': '#2563eb', 'sheet': '#16a34a', 'slides': '#ea580c', 'image': '#7c3aed',
    'archive': '#d97706', 'media': '#db2777', 'code': '#64748b', 'mail': '#0d9488', 'other': '#64748b',
}
FILE_TYPES = [
    (('pdf',), 'file-type-pdf', 'pdf'),
    (('doc', 'docx', 'docm', 'dot', 'dotx', 'odt', 'ott', 'rtf', 'wpd', 'wps', 'pages', 'document', 'documents', 'sxw', 'odm', 'oth'), 'file-type-doc', 'doc'),
    (('txt', 'text', 'log', 'asc', 'man', 'tex', 'debug'), 'file-type-txt', 'doc'),
    (('epub', 'mobi', 'djvu', 'chm', 'hlp', 'pdb'), 'book', 'doc'),
    (('xls', 'xlsx', 'xlt', 'xltx', 'xlsb', 'xlsm', 'xlw', 'ods', 'ots', 'sxc', 'numbers', 'wls', 'odc'), 'file-type-xls', 'sheet'),
    (('csv',), 'file-type-csv', 'sheet'),
    (('ppt', 'pptx', 'pps', 'ppsx', 'potx', 'odp', 'otp', 'sxi'), 'file-type-ppt', 'slides'),
    (('jpg', 'jpeg', 'jpe', 'jfif'), 'file-type-jpg', 'image'),
    (('png', 'apng'), 'file-type-png', 'image'),
    (('bmp', 'dib'), 'file-type-bmp', 'image'),
    (('svg', 'svgz'), 'file-type-svg', 'image'),
    (('gif', 'webp', 'tiff', 'tif', 'ico', 'heic', 'heif', 'avif', 'jxl', 'psd', 'psb', 'xcf', 'ai', 'eps', 'cdr', 'indd',
      'raw', 'cr2', 'cr3', 'crw', 'nef', 'arw', 'dng', 'orf', 'raf', 'rw2', 'rwl', 'pef', 'srw', 'sr2', 'x3f', 'k25', 'mrw',
      'mos', 'erf', 'fff', '3fr', 'r3d', 'dcm', 'exr', 'hdr', 'dpx', 'pcd', 'pcx', 'pict', 'pix', 'pbm', 'pgm', 'ppm', 'pnm',
      'xbm', 'xpm', 'rgb', 'sgi', 'tga', 'wbmp', 'jng', 'mng', 'j2k', 'jp2', 'emf', 'wmf', 'emz', 'wmz', 'odg', 'otc', 'sxd',
      'xar', 'cdl', 'ase', 'sct', 'rle', 'thm', 'yuv', 'sid', 'mcd', 'image', 'fla', 'wpg', 'qxd', 'ptb', 'hpgl', 'plt'), 'photo', 'image'),
    (('zip',), 'file-type-zip', 'archive'),
    (('rar', '7z', 'tar', 'gz', 'gzip', 'tgz', 'bz2', 'bzip2', 'xz', 'lzma', 'lha', 'lzh', 'lzx', 'ace', 'arj', 'cab', 'sit',
      'sitx', 'sea', 'hqx', 'dmg', 'iso', 'hfs', 'udf', 'vhd', 'wim', 'deb', 'rpm', 'msi', 'xpi', 'jar', 'bup', 'ifo', 'cbr', 'cbz', 'kmz'), 'file-zip', 'archive'),
    (('mp3', 'wav', 'aac', 'flac', 'ogg', 'm4a', 'm4b', 'm4p', 'wma', 'aiff', 'aif', 'amr', 'mid', 'opus', 'mpc', 'ram',
      'cda', 'dss', 'dvf', 'audio', 'mp2'), 'file-music', 'media'),
    (('mp4', 'm4v', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'mpg', 'mpeg', 'm2v', 'webm', 'ogv', 'rm', 'rmvb', 'vob', 'divx',
      'xvid', '3gp', 'asf', 'asx', 'video', 'swf', 'mswmm', 'evd', 'vcd', 'ses', 'sfw'), 'movie', 'media'),
    (('eml', 'msg', 'email', 'pst', 'mht', 'mbr'), 'mail', 'mail'),
    (('ics', 'calendar', 'schedule', 'vcf'), 'calendar-event', 'mail'),
    (('html', 'htm', 'xhtml'), 'file-type-html', 'code'),
    (('xml', 'kml', 'xsl'), 'file-type-xml', 'code'),
    (('js', 'jsx'), 'file-type-js', 'code'),
    (('ts', 'tsx'), 'file-type-ts', 'code'),
    (('css', 'scss'), 'file-type-css', 'code'),
    (('php',), 'file-type-php', 'code'),
    (('sql', 'mdb', 'odb', 'odi', 'qbb', 'qbw', 'dat', 'db'), 'file-type-sql', 'code'),
    (('json',), 'json', 'code'),
    (('c', 'cpp', 'cs', 'java', 'py', 'rb', 'pl', 'lua', 'sh', 'bat', 'vbs', 'cfm', 'cfc', 'class', 'm', 'mm', 'cfg', 'conf',
      'ini', 'bin', 'exe', 'dll', 'lnk', 'mso', 'odf', 'tmp'), 'file-code', 'code'),
    (('dwg', 'dxf', 'dae', 'vsd', 'vsdx', 'dng3d'), 'file-3d', 'mail'),
    (('ttf', 'otf', 'woff', 'woff2', 'ttc'), 'file-typography', 'code'),
    (('enc', 'pgp', 'sig', 'p7m', 'p7s', 'ppf'), 'file-certificate', 'code'),
    (('torrent',), 'file-download', 'other'),
    (('stop',), 'file-x', 'other'),
    (('postscript', 'ps'), 'file-vector', 'image'),
    (('pub',), 'file-description', 'doc'),
]

HINTS = [
    ('folder', 'folder'), ('mail', 'mail'), ('email', 'mail'), ('user', 'user'), ('vcard', 'user'),
    ('cart', 'shopping-cart'), ('money', 'cash'), ('cash', 'cash'), ('bank', 'building-bank'),
    ('lorry', 'truck'), ('truck', 'truck'), ('calendar', 'calendar'), ('clock', 'clock'), ('star', 'star'),
    ('lock', 'lock'), ('search', 'search'), ('find', 'search'), ('print', 'printer'), ('chart', 'chart-bar'),
    ('table', 'table'), ('link', 'link'), ('comment', 'message'), ('chat', 'message'), ('phone', 'phone'),
    ('world', 'world'), ('globe', 'world'), ('box', 'package'), ('package', 'package'), ('invoice', 'file-invoice'),
    ('report', 'report'), ('page', 'file'), ('doc', 'file'), ('file', 'file'), ('add', 'plus'), ('plus', 'plus'),
    ('delete', 'trash'), ('remove', 'trash'), ('edit', 'pencil'), ('refresh', 'refresh'), ('export', 'file-export'),
    ('import', 'file-import'), ('download', 'download'), ('upload', 'upload'), ('setting', 'settings'),
    ('cog', 'settings'), ('tool', 'tools'), ('check', 'check'), ('tick', 'check'), ('ok', 'check'),
    ('cancel', 'x'), ('close', 'x'), ('warning', 'alert-triangle'), ('error', 'alert-circle'), ('info', 'info-circle'),
    ('help', 'help'), ('image', 'photo'), ('picture', 'photo'), ('photo', 'photo'), ('tag', 'tag'),
    ('label', 'tag'), ('barcode', 'barcode'), ('key', 'key'), ('arrow', 'arrow-right'),
]

def load_svg(outline_dir, name, color, accent=None, size=16):
    path = os.path.join(outline_dir, name + '.svg')
    if not os.path.exists(path):
        return None
    s = open(path).read()
    # премахваме празния фон и класовете, фиксираме цвета
    s = s.replace('<path stroke="none" d="M0 0h24v24H0z" fill="none" />', '')
    s = ' '.join(s.split())
    s = s.replace('> <', '><')
    s = s.replace('stroke="currentColor"', 'stroke="%s"' % color)
    import re
    s = re.sub(r'\s*class="[^"]*"', '', s)
    # собствен размер 16px: така <img> без width/height и фонове без background-size остават 16px
    s = re.sub(r'\s*width="24"\s*height="24"', ' width="%d" height="%d"' % (size, size), s)
    if accent:
        paths = re.findall(r'<path\b[^>]*/>', s)
        if len(paths) == 1:
            s = s.replace(paths[0], paths[0].replace('<path', '<path stroke="%s"' % accent, 1))
        elif paths:
            longest = max(paths, key=lambda p: len(re.search(r'd="([^"]*)"', p).group(1)))
            for ptag in paths:
                if ptag is not longest:
                    s = s.replace(ptag, ptag.replace('<path', '<path stroke="%s"' % accent, 1), 1)
    s = s.replace('<', '%3C').replace('>', '%3E').replace('#', '%23').replace('"', "'")
    return 'url("data:image/svg+xml,' + s + '")'

def main():
    if len(sys.argv) < 2:
        sys.stderr.write('Използване: gen_icons.py /път/до/tabler/icons/outline [списък-с-имена.txt]\n')
        sys.exit(1)
    outline = sys.argv[1]
    names = list(MAP.keys())
    if len(sys.argv) > 2:
        for line in open(sys.argv[2]):
            n = line.strip()
            if n and n not in MAP:
                names.append(n)
    mapping = OrderedDict()
    missing, unmapped = [], []
    for n in names:
        target = MAP.get(n)
        if not target:
            low = n.lower()
            for key, t in HINTS:
                if key in low:
                    target = t
                    break
        if not target:
            unmapped.append(n)
            continue
        if not os.path.exists(os.path.join(outline, target + '.svg')):
            missing.append('%s -> %s' % (n, target))
            continue
        mapping.setdefault(target, []).append(n)
    if missing:
        sys.stderr.write('Липсващи Tabler икони: ' + ', '.join(missing) + '\n')
    if unmapped:
        sys.stderr.write('Без съответствие (остават PNG): ' + ', '.join(unmapped) + '\n')

    out = ["/* Тема v2: плоски едноцветни иконки (Tabler Icons, MIT - https://tabler.io/icons) вместо PNG иконките img/16/*.png.",
           "   Генериран файл - виж _docs/theme-v2/gen_icons.py. Подмяната е по името на файла в инлайн стила (ef_icon); PNG файловете остават. */"]
    def emit(prefix, names, uri, uri_w, extra=''):
        sels, psels, isels = [], [], []
        # на retina екрани (мобилни) ядрото подменя img/16/ с img/32/ за същото име (core_Master::getIcon_)
        prefixes = (prefix, prefix.replace('/img/16/', '/img/32/')) if prefix == '/img/16/' else (prefix,)
        for n in names:
            for pre in prefixes:
                for suffix in ('_', '.png'):
                    sels.append('.modern-v2 [style*="%s%s%s"]' % (pre, n, suffix))
                    psels.append('.modern-v2 form[method="post"] input[type="submit"][style*="%s%s%s"]' % (pre, n, suffix))
                    isels.append('.modern-v2 img[src*="%s%s%s"]' % (pre, n, suffix))
        if prefix == '/img/16/':
            extra += ' background-size: 16px 16px !important;'
        out.append(',\n'.join(sels) + ' {\n    background-image: %s !important;%s\n}' % (uri, extra))
        if uri_w:
            out.append(',\n'.join(psels) + ' {\n    background-image: %s !important;\n}' % uri_w)
        out.append(',\n'.join(isels) + ' {\n    content: %s;\n}' % uri)

    for target, items in mapping.items():
        plain = [n for n in items if n not in DOC_GROUPS]
        if plain:
            emit('/img/16/', plain, load_svg(outline, target, COLOR_DEFAULT), load_svg(outline, target, COLOR_PRIMARY))
        # документи и корици: черен контур + цвят на групата
        by_group = OrderedDict()
        for n in items:
            if n in DOC_GROUPS:
                by_group.setdefault(DOC_GROUPS[n], []).append(n)
        for group, names in by_group.items():
            emit('/img/16/', names, load_svg(outline, target, COLOR_INK, GROUP_COLORS[group]),
                 load_svg(outline, target, COLOR_PRIMARY))

    out.append('/* икони на кориците в заглавията (img/24) */')
    for n, (target, group) in COVER24.items():
        if not os.path.exists(os.path.join(outline, target + '.svg')):
            sys.stderr.write('Липсва Tabler икона за корица: %s -> %s\n' % (n, target))
            continue
        emit('/img/24/', [n], load_svg(outline, target, COLOR_INK, GROUP_COLORS[group], 24), None,
             ' background-size: 24px 24px !important;')

    out.append('/* файлови типове (fileman/icons/16/<ext>.png): контур + цвят по вида на файла */')
    seen = set()
    for exts, target, group in FILE_TYPES:
        if not os.path.exists(os.path.join(outline, target + '.svg')):
            sys.stderr.write('Липсва Tabler икона за файлове: %s\n' % target)
            continue
        names = [e for e in exts if e not in seen]
        seen.update(names)
        emit('fileman/icons/16/', names, load_svg(outline, target, COLOR_INK, FILE_COLORS[group]), None)
    # всички останали разширения - общата икона
    if len(sys.argv) > 3:
        rest = [l.strip() for l in open(sys.argv[3]) if l.strip() and l.strip() not in seen]
        if rest:
            emit('fileman/icons/16/', rest, load_svg(outline, 'file', COLOR_INK, FILE_COLORS['other']), None)
    sys.stdout.write('\n'.join(out) + '\n')
    sys.stderr.write('Иконки: %d имена -> %d Tabler икони\n' % (sum(len(v) for v in mapping.values()), len(mapping)))

if __name__ == '__main__':
    main()
