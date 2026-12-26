<?php

/** Rolling trade figures for a reviewed CRM folder, calculated without a model call. */
class ai_utility_CounterpartyVolume
{
    const SIDES = array(
        'Sales' => array('sales', 'sales_Sales', 'sales_Invoices', 'sales_reports_SalesByContragents', 'Customer role'),
        'Purchases' => array('purchase', 'purchase_Purchases', 'purchase_Invoices', 'purchase_reports_PurchasedItems', 'Supplier role'),
    );

    public static function snapshot($folderId, $date)
    {
        $to = substr($date, 0, 10);
        $from = dt::addDays(1, dt::addMonths(-12, $to, false), false);
        $volume = array('from' => $from, 'to' => $to, 'sides' => array());
        foreach (self::SIDES as $side => list($pack, $orderClass, $invoiceClass)) {
            if (!core_Packs::isInstalled($pack)) continue;
            $orders = $orderClass::getQuery();
            $orders->where(array('#folderId = [#1#]', (int) $folderId));
            $orders->where("#state IN ('active', 'closed') AND #closeWith IS NULL");
            $orders->between('valior', $from, $to);
            $orderCount = (int) $orders->count();

            $invoices = $invoiceClass::getQuery();
            $invoices->where(array("#folderId = [#1#] AND #state = 'active'", (int) $folderId));
            $invoices->between('date', $from, $to);
            // Legacy credit notes carry a positive base. Modern combined notes carry their sign.
            $invoices->XPR('net', 'double', "SUM(IF(#type = 'credit_note', -1, 1) * (#dealValue - COALESCE(#discountAmount, 0)))");
            $invoices->groupBy('date');
            $invoices->show('date,net');
            $amount = 0;
            $hasInvoices = false;
            while ($day = $invoices->fetch()) {
                $hasInvoices = true;
                $amount += deals_Helper::getSmartBaseCurrency($day->net, $day->date, $to);
            }
            $volume['sides'][$side] = array('orders' => $orderCount, 'net' => round($amount, 2), 'hasInvoices' => $hasInvoices);
        }
        if ($volume['sides']) $volume['currency'] = acc_Periods::getBaseCurrencyCode($to);

        return $volume;
    }

    /** Match the permissions of each side's aggregate report, including on subsequent reads. */
    public static function notes($volume, $visibleFacts)
    {
        $notes = array();
        $roles = array_column($visibleFacts, 'section');
        foreach ($volume['sides'] ?? array() as $side => $figures) {
            list($pack, , , $report, $role) = self::SIDES[$side];
            if (!$figures['orders'] && !$figures['hasInvoices'] && !in_array($role, $roles, true)) continue;
            if (!core_Packs::isInstalled($pack) || haveRole('noPrice') || !cls::get($report)->canSelectDriver()) continue;
            $notes[] = array('section' => $side, 'text' => sprintf('%d orders, %s %s net invoiced (excl. VAT) from %s to %s.',
                $figures['orders'], number_format($figures['net'], 2, '.', ','), $volume['currency'], $volume['from'], $volume['to']));
        }

        return $notes;
    }
}
