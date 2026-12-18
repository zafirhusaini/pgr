<?php

namespace App\Controllers;

class Office extends Site
{
    public function dashboard()
    {
        $db = db_connect();
        $summary = \App\Libraries\Reports::query('dashboard_summary')->get()->getRowArray();
        $months = (int)queryValue('months');
        if (!in_array($months, [3,6,12], true)) {
            $months = 6;
        }
        $first = (new \DateTimeImmutable('first day of this month'))->modify('-'.($months - 1).' months');
        $series = [];
        for ($i = 0;$i < $months;$i++) {
            $series[$first->modify("+$i months")->format('Y-m')] = 0;
        }
        $counts = $db->query("SELECT DATE_FORMAT(created_at,'%Y-%m') month, COUNT(*) n FROM rentals WHERE created_at >= ? GROUP BY month", [$first->format('Y-m-d')])->getResultArray();
        foreach ($counts as $row) {
            if (isset($series[$row['month']])) {
                $series[$row['month']] = (int)$row['n'];
            }
        }
        $recent = \App\Libraries\Reports::query('rental_report')->orderBy('id', 'DESC')->limit(6)->get()->getResultArray();
        $upcoming = \App\Libraries\Reports::query('rental_report')->whereIn('status', ['confirmed','picked_up'])->orderBy("CASE WHEN status='confirmed' THEN pickup_date ELSE return_due_date END", 'ASC', false)->limit(8)->get()->getResultArray();
        // Demand can increase after collection becomes overdue or usable units are damaged.
        // In the future, demand can rise at a confirmed pickup boundary, or be high today.
        $shortages = $db->query("WITH dates AS (
            SELECT CURDATE() AS day UNION SELECT pickup_date FROM rentals
            WHERE status='confirmed' AND pickup_date>=CURDATE()
        ), demand AS (
            SELECT d.day, e.id, e.name, e.total_stock-e.company_hold_stock-e.damaged_stock usable,
                SUM(ri.quantity) reserved FROM dates d JOIN rentals r ON
                (r.status='confirmed' AND d.day BETWEEN r.pickup_date AND r.return_due_date)
                OR (r.status='picked_up' AND (r.return_due_date< CURDATE() OR d.day<=r.return_due_date))
            JOIN rental_items ri ON ri.rental_id=r.id JOIN equipment_items e ON e.id=ri.equipment_id
            GROUP BY d.day,e.id,e.name,e.total_stock,e.company_hold_stock,e.damaged_stock
        ) SELECT day,name,usable,reserved FROM demand WHERE reserved>usable ORDER BY day,name")->getResultArray();
        return $this->page('Dashboard', 'management/dashboard', compact('summary', 'series', 'months', 'recent', 'upcoming', 'shortages'));
    }
    public function reports($format = null)
    {
        $types = ['rentals' => ['rental_report','rental_code','customer_name','pickup_date','return_due_date','status','total_amount'],
            'inventory' => ['inventory_report','item_code','equipment_name','category','total_stock','available_stock','company_hold_stock','damaged_stock'],
            'adjustments' => ['stock_adjustment_report','created_at','item_code','equipment_name','adjustment_type','quantity','reason','admin_name']];
        $type = queryValue('type') ?: 'rentals';
        if (!isset($types[$type])) {
            $type = 'rentals';
        }
        $columns = $types[$type];
        $q = \App\Libraries\Reports::query(array_shift($columns));
        $filters = [];
        if ($search = queryValue('q')) {
            $q->groupStart();
            foreach ($columns as $col) {
                $q->orLike($col, $search);
            }$q->groupEnd();
            $filters[] = 'Search: '.$search;
        }
        if ($type === 'adjustments' && in_array(queryValue('action'),Gear::TYPES,true)) {
            $q->where('adjustment_type',queryValue('action'));
            $filters[] = queryValue('action');
        }
        if ($type !== 'inventory') {
            $date = $type === 'rentals' ? 'pickup_date' : 'DATE(created_at)';
            foreach (['from' => ' >=','until' => ' <='] as $key => $op) {
                if ($v = queryValue($key)) {
                    $q->where($date.$op, $v);
                    $filters[] = ucfirst($key).' '.$v;
                }
            }
        }
        $rows = $q->orderBy('id', 'DESC')->get()->getResultArray();
        $totalColumn = ['rentals' => 'total_amount','inventory' => 'total_stock','adjustments' => 'quantity'][$type];
        $summary = implode(' · ', $filters).' · '.count($rows).' records · '.str_replace('_', ' ', $totalColumn).' '.($type === 'rentals' ? \App\Libraries\RentalService::decimal(array_sum(array_map(static fn ($value) => (int)str_replace('.', '', $value), array_column($rows, $totalColumn)))) : array_sum(array_column($rows, $totalColumn)));
        if ($type === 'rentals') {
            $summary .= ' RM in booking values including cancellations. No payments recorded.';
        }
        if ($format === 'pdf') {
            return $this->pdf(ucfirst($type).' report', $columns, $rows, $summary);
        }
        return $this->page('Reports','management/reports',compact('type','columns','rows','summary'));
    }
}
