<?php
namespace App\Controllers;

use App\Libraries\RentalService;
use DateTimeImmutable;

class Operations extends Site
{
    public function customers()
    {
        $query = db_connect()->table('users u')
            ->select('u.id,u.name,COUNT(r.id) AS bookings,MAX(r.created_at) AS latest_booking')
            ->join('rentals r','r.user_id=u.id','left')->where('u.role','hiker');
        if (($term = queryValue('q')) !== '') {
            $query->groupStart()->like('u.name',$term)->orWhere('u.email',$term)->groupEnd();
        }
        return $this->page('Customers','management/customers',
            resultPage($query->groupBy('u.id,u.name')->orderBy('u.name')->orderBy('u.id')));
    }

    public function condition()
    {
        $rows = db_connect()->query("SELECT e.id,e.name,e.total_stock,e.damaged_stock,e.company_hold_stock,
            SUM(CASE WHEN a.adjustment_type='damaged' THEN a.quantity ELSE 0 END) AS damage_recorded,
            SUM(CASE WHEN a.adjustment_type='repaired' THEN a.quantity ELSE 0 END) AS repairs_recorded
            FROM equipment_items e LEFT JOIN stock_adjustments a ON a.equipment_id=e.id
            GROUP BY e.id ORDER BY e.damaged_stock DESC,e.name")->getResultArray();
        return $this->page('Equipment condition','management/condition', compact('rows'));
    }

    public function calendar()
    {
        $db = db_connect();
        $gear = $db->table('equipment_items')->orderBy('name')->get()->getResultArray();
        $item = array_column($gear,null,'id')[(int)queryValue('item')] ?? $gear[0] ?? null;
        $from = queryValue('from',date('Y-m-d'));
        if (!validDay($from) || $from < date('Y-m-d') || $from > '9999-11-30') {
            $from = date('Y-m-d');
        }
        $start = new DateTimeImmutable($from);
        $until = queryValue('until',$start->modify('+6 days')->format('Y-m-d'));
        if (!validDay($until) || $until < $from || $until > $start->modify('+30 days')->format('Y-m-d')) {
            $until = $start->modify('+6 days')->format('Y-m-d');
            session()->setFlashdata('notice','Select up to 31 consecutive days. Showing one week.');
        }
        $days = [];
        if ($item) {
            $reservations = $db->query("SELECT r.id,r.rental_code,r.pickup_date,r.return_due_date,
                r.status,i.quantity FROM rentals r JOIN rental_items i ON i.rental_id=r.id
                WHERE i.equipment_id=? AND ((r.status='confirmed' AND r.pickup_date<=? AND r.return_due_date>=?)
                OR (r.status='picked_up' AND (r.return_due_date<CURDATE() OR r.return_due_date>=?)))
                ORDER BY r.pickup_date",[$item['id'],$until,$from,$from])->getResultArray();
            $service = new RentalService();
            for ($date=$start; ($day=$date->format('Y-m-d')) <= $until; $date=$date->modify('+1 day')) {
                $days[$day] = ['remaining'=>$service->available($item,$day,$day,$reservations),'events'=>[]];
                foreach ($reservations as $r) {
                    $late = $r['status']==='picked_up' && $r['return_due_date'] < date('Y-m-d');
                    if (!$late && ($day > $r['return_due_date'] || ($r['status']==='confirmed' && $day < $r['pickup_date']))) {
                        continue;
                    }
                    $label = $late ? 'Overdue' : ($r['status']==='picked_up' ? 'Out' : 'Reserved');
                    if ($r['pickup_date']===$day) {
                        $label .= ' · Pickup';
                    }
                    if ($r['return_due_date']===$day) {
                        $label .= ' · Return due';
                    }
                    $days[$day]['events'][] = $r + compact('label');
                }
            }
        }
        return $this->page('Availability calendar','management/calendar',compact('gear','item','from','until','days'));
    }

    public function utilisation($format = null)
    {
        $from = queryValue('from') ?: date('Y-m-01');
        $until = queryValue('until') ?: date('Y-m-d');
        if (!validDay($from) || !validDay($until) || $until < $from) {
            return $this->done('/management/utilisation','Select a valid pickup window.');
        }
        $rows = db_connect()->query("SELECT e.item_code,e.name,
            COALESCE(SUM(i.quantity),0) booked_units,
            COALESCE(SUM(IF(i.actual_pickup_date IS NOT NULL,i.quantity,0)),0) collected_units,
            COALESCE(ROUND(100*SUM(IF(i.actual_pickup_date IS NOT NULL,i.quantity,0))/NULLIF(SUM(i.quantity),0),1),0) collected_percent
            FROM equipment_items e LEFT JOIN (
                SELECT ri.equipment_id,ri.quantity,r.actual_pickup_date
                FROM rentals r JOIN rental_items ri ON ri.rental_id=r.id
                WHERE r.status <> 'cancelled' AND r.pickup_date BETWEEN ? AND ?
            ) i ON e.id=i.equipment_id GROUP BY e.id ORDER BY collected_units DESC,e.name",[$from,$until])->getResultArray();
        $columns = ['item_code','name','booked_units','collected_units','collected_percent'];
        $summary = "Scheduled pickup $from through $until inclusive. Collection rate = units with a recorded pickup divided by booked units, excluding cancellations. Repeated rentals count separately. Zero when no bookings. This measures booking fulfilment, not time in use.";
        if ($format==='pdf') {
            return $this->pdf('Equipment utilisation',$columns,$rows,$summary);
        }
        return $this->page('Equipment utilisation','management/utilisation',compact('from','until','rows','columns','summary'));
    }
}
