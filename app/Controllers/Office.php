<?php

namespace App\Controllers;

class Office extends Site
{
    public function dashboard()
    {
        $db = db_connect();
        $summary = \App\Libraries\Reports::query('dashboard_summary')->get()->getRowArray();
        $simulated = \App\Libraries\StripeCheckout::simulated();
        $summary['revenue_simulated'] = $simulated;
        $summary['net_revenue'] = $db->query("SELECT COALESCE(SUM(amount),0) AS net FROM payments WHERE status='paid' AND environment=? AND provider=?", $simulated ? ['test','simulated'] : ['live','stripe'])->getRow()->net;
        $year = queryValue('year') ?? '';
        $period = queryValue('period') ?? 'all'; $month = queryValue('month') ?? '';
        $from = $until = '';
        $category = queryValue('category') ?? ''; $status = queryValue('status') ?? '';
        $years = array_column($db->query("SELECT DISTINCT YEAR(pickup_date) AS yr FROM rentals ORDER BY yr DESC")->getResultArray(),'yr');
        $categories = array_column($db->table('equipment_items')->distinct()->select('category')->orderBy('category')->get()->getResultArray(),'category');
        if (!in_array($category,$categories,true)) $category='';
        if (!in_array($status,['confirmed','picked_up','returned','cancelled'],true)) $status='';
        if (!in_array($period,['all','year','month'],true)) $period='all';
        $error='';
        if ($period !== 'all') {
            if (!in_array((int)$year,array_map('intval',$years),true) || !preg_match('/^\\d{4}$/D',$year)) $year=(string)($years[0]??date('Y'));
            if ($period==='month') {
                if (!preg_match('/^(0[1-9]|1[0-2])$/D',$month)) $month=date('m');
                $from=$year.'-'.$month.'-01';
                $until=date('Y-m-t',strtotime($from));
            } else { $from=$year.'-01-01'; $until=$year.'-12-31'; }
        }
        if ($period==='all') $year='';
        if ($period!=='month') $month='';
        $q=\App\Libraries\Reports::query('rental_report');
        if ($error) $q->where('1=0',null,false);
        elseif ($from && $until) $q->where('pickup_date >=',$from)->where('pickup_date <=',$until);
        if ($status) $q->where('status',$status);
        if ($category) {
            $ids=$db->table('rental_items ri')->select('ri.rental_id')->join('equipment_items e','e.id=ri.equipment_id')->where('e.category',$category);
            $q->whereIn('id',$ids);
        }
        $performance=(clone $q)->select('COUNT(*) AS bookings, COALESCE(SUM(net_revenue),0) AS revenue, COALESCE(AVG(total_amount),0) AS average_value',false)->get()->getRowArray();
        $statusCounts=['confirmed'=>0,'picked_up'=>0,'returned'=>0,'cancelled'=>0];
        foreach ((clone $q)->select('status, COUNT(*) AS n',false)->groupBy('status')->get()->getResultArray() as $row) $statusCounts[$row['status']]=(int)$row['n'];
        $performance['completed']=$statusCounts['returned'];
        $series=[]; $revenueSeries=[];
        $bucket=$period==='month'?'%Y-%m-%d':'%Y-%m';
        foreach ((clone $q)->select("DATE_FORMAT(pickup_date,'$bucket') AS month, COUNT(*) AS n, SUM(net_revenue) AS revenue",false)->groupBy('month')->orderBy('month')->get()->getResultArray() as $row) {
            $series[$row['month']]=(int)$row['n']; $revenueSeries[$row['month']]=(float)$row['revenue'];
        }
        $filteredIds=(clone $q)->select('id');
        $recent = \App\Libraries\Reports::query('rental_report')->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();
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
        ) SELECT day,name,usable,reserved FROM demand WHERE reserved>usable ORDER BY day,name LIMIT 26")->getResultArray();
        $operations = $db->query("SELECT
            SUM(status='confirmed' AND pickup_date=CURDATE()) pickups,
            SUM(status='confirmed' AND return_due_date<CURDATE()) missed,
            SUM(status='picked_up' AND return_due_date=CURDATE()) returns_today,
            SUM(status='picked_up' AND return_due_date<CURDATE()) overdue,
            SUM(status='confirmed' AND pickup_date>CURDATE() AND pickup_date<=DATE_ADD(CURDATE(), INTERVAL 7 DAY)) upcoming
            FROM rentals")->getRowArray();
        $topQuery=$db->table('rental_items i')->select('e.name, SUM(i.quantity) AS units',false)->join('equipment_items e','e.id=i.equipment_id')->join('rentals r','r.id=i.rental_id')->where('r.status !=','cancelled')->whereIn('r.id',$filteredIds);
        if ($category) $topQuery->where('e.category',$category);
        $top=$topQuery->groupBy('e.id,e.name')->orderBy('units','DESC')->limit(5)->get()->getResultArray();
        $rented = $db->query("SELECT COALESCE(SUM(i.quantity),0) n FROM rental_items i JOIN rentals r ON r.id=i.rental_id WHERE r.status='picked_up'")->getRow()->n;
        return $this->page('Dashboard', 'management/dashboard', compact('summary', 'series', 'revenueSeries', 'performance', 'statusCounts', 'period', 'month', 'year', 'years', 'from', 'until', 'category', 'categories', 'status', 'error', 'recent', 'shortages', 'operations', 'top', 'rented'));
    }
    public function reports($format = null)
    {
        $types = ['rentals' => ['rental_report','rental_code','customer_name','pickup_date','return_due_date','status','total_amount','payment_status','net_revenue'],
            'inventory' => ['inventory_report','item_code','equipment_name','category','total_stock','available_stock','company_hold_stock','damaged_stock'],
            'payments' => ['payment_report','transaction_reference','rental_code','customer_name','amount','payment_method','payment_status','paid_at'],
            'adjustments' => ['stock_adjustment_report','created_at','item_code','equipment_name','adjustment_type','quantity','reason','admin_name']];
        $type = queryValue('type') ?? 'rentals';
        if (!isset($types[$type])) {
            $type = 'rentals';
        }
        $columns = $types[$type];
        $q = \App\Libraries\Reports::query(array_shift($columns));
        $filters = [];
        $periods = ['all'=>'All Time','today'=>'Today','week'=>'This Week','month'=>'This Month','last_month'=>'Last Month','year'=>'This Year','custom'=>'Custom Range'];
        $period = queryValue('period') ?: ((queryValue('from') || queryValue('until')) ? 'custom' : 'all');
        $today = new \DateTimeImmutable('today');
        $from = $until = '';
        $error = '';
        if ($type === 'inventory') $period = 'all';
        elseif ($period === 'custom') {
            $from = queryValue('from'); $until = queryValue('until');
            if (!validDay($from) || !validDay($until) || $until < $from) $error = 'Choose valid start and end dates in chronological order.';
        } elseif ($period !== 'all') {
            [$start,$end] = match($period) {
                'today'=>[$today,$today], 'week'=>[$today->modify('monday this week'),$today->modify('sunday this week')],
                'month'=>[$today->modify('first day of this month'),$today->modify('last day of this month')],
                'last_month'=>[$today->modify('first day of last month'),$today->modify('last day of last month')],
                'year'=>[$today->modify('first day of january'),$today->modify('last day of december')],
                default=>[$today,$today],
            };
            $from=$start->format('Y-m-d'); $until=$end->format('Y-m-d');
        }
        $params=['type'=>$type,'q'=>queryValue('q')];
        if ($type !== 'inventory') { $params['period']=$period; if ($period==='custom') $params += compact('from','until'); }
        if ($type==='adjustments') $params['action']=queryValue('action');
        $sortOptions = [
            'rentals'=>['newest'=>'Newest booking first','oldest'=>'Oldest booking first','pickup_asc'=>'Pickup date (earliest first)','pickup_desc'=>'Pickup date (latest first)','amount_high'=>'Booking value (high to low)','amount_low'=>'Booking value (low to high)','customer_az'=>'Customer (A–Z)'],
            'inventory'=>['equipment_az'=>'Equipment (A–Z)','equipment_za'=>'Equipment (Z–A)','stock_high'=>'Total stock (high to low)','stock_low'=>'Total stock (low to high)','available_high'=>'Available stock (high to low)','available_low'=>'Available stock (low to high)'],
            'payments'=>['newest'=>'Newest transaction first','oldest'=>'Oldest transaction first','payment_high'=>'Amount (high to low)','payment_low'=>'Amount (low to high)','customer_az'=>'Customer (A–Z)'],
            'adjustments'=>['newest'=>'Newest first','oldest'=>'Oldest first','equipment_az'=>'Equipment (A–Z)','quantity_high'=>'Quantity (high to low)','quantity_low'=>'Quantity (low to high)','adjustment_type'=>'Adjustment type'],
        ];
        $sort = queryValue('sort');
        if (!isset($sortOptions[$type][$sort])) $sort = array_key_first($sortOptions[$type]);
        $params['sort']=$sort;
        $category = $type==='inventory' ? queryValue('category') : '';
        if ($type==='inventory') {
            $params['category']=$category;
            if ($category!=='') { $q->where('category',$category); $filters[]='Category: '.$category; }
        }
        $periodLabel=$type==='inventory'?'Current inventory':($periods[$period]??'All Time').($from && $until && !$error ? ' ('.$from.' to '.$until.')' : '');
        $filters[]=$periodLabel;
        if ($error && $format) return $this->done('/management/reports?'.http_build_query($params),$error);
        if (($search = queryValue('q')) !== '') {
            $q->groupStart();
            foreach ($columns as $col) {
                $q->orLike($col, $search);
            }$q->groupEnd();
            $filters[] = 'Search: '.$search;
        }
        if ($type==='adjustments' && queryValue('action')!=='') {
            $q->where('adjustment_type',queryValue('action'));
            $filters[] = queryValue('action');
        }
        if ($error) $q->where('1=0',null,false);
        elseif ($type !== 'inventory' && $from && $until) {
            if ($type==='rentals') {
                $q->where('pickup_date >=',$from)->where('pickup_date <=',$until);
            } else {
                // Retain the inclusive reporting period without wrapping indexed timestamps in DATE().
                $q->where('created_at >=',$from.' 00:00:00')->where('created_at <=',$until.' 23:59:59');
            }
        }
        $reportStatus=queryValue('status') ?? '';
        $allowedStatuses=$type==='rentals'?['confirmed','picked_up','returned','cancelled']:($type==='payments'?['pending','paid','failed','refunded']:[]);
        if (!in_array($reportStatus,$allowedStatuses,true)) $reportStatus='';
        if ($reportStatus) { $q->where($type==='rentals'?'status':'payment_status',$reportStatus); $params['status']=$reportStatus; $filters[]='Status: '.$reportStatus; }
        $metrics=[];
        if ($type==='rentals') {
            $m=(clone $q)->select("COUNT(*) AS bookings, COALESCE(SUM(status='returned'),0) AS completed, COALESCE(SUM(status='cancelled'),0) AS cancelled, COALESCE(SUM(net_revenue),0) AS revenue",false)->get()->getRowArray();
            $metrics=['Bookings'=>$m['bookings'],'Completed'=>$m['completed'],'Cancelled'=>$m['cancelled'],'Net revenue'=>rm_currency($m['revenue'])];
        } elseif ($type==='inventory') {
            $m=(clone $q)->select('COALESCE(SUM(total_stock),0) AS total, COALESCE(SUM(available_stock),0) AS available, COALESCE(SUM(company_hold_stock),0) AS held, COALESCE(SUM(damaged_stock),0) AS damaged',false)->get()->getRowArray();
            $metrics=['Total units'=>$m['total'],'Available units'=>$m['available'],'Company-held units'=>$m['held'],'Damaged units'=>$m['damaged']];
        } elseif ($type==='payments') {
            $env=\App\Libraries\StripeCheckout::simulated()?'test':'live'; $provider=$env==='test'?'simulated':'stripe';
            $m=(clone $q)->select("COUNT(*) AS transactions, COALESCE(SUM(payment_status='paid'),0) AS paid, COALESCE(SUM(payment_status='refunded'),0) AS refunded",false)->get()->getRowArray();
            $net=(clone $q)->where('payment_status','paid')->where('environment',$env)->where('provider',$provider)->selectSum('amount','net')->get()->getRow()->net??0;
            $metrics=['Transactions'=>$m['transactions'],'Paid transactions'=>$m['paid'],'Refunded transactions'=>$m['refunded'],'Net revenue'=>rm_currency($net)];
        } else {
            $m=(clone $q)->select("COUNT(*) AS adjustments, COALESCE(SUM(CASE WHEN adjustment_type='stock_in' THEN quantity ELSE 0 END),0) AS added, COALESCE(SUM(CASE WHEN adjustment_type='stock_out' THEN quantity ELSE 0 END),0) AS removed, COALESCE(SUM(CASE WHEN adjustment_type='damaged' THEN quantity ELSE 0 END),0) AS damaged",false)->get()->getRowArray();
            $metrics=['Adjustments'=>$m['adjustments'],'Stock added'=>$m['added'],'Stock removed'=>$m['removed'],'Damage recorded'=>$m['damaged']];
        }
        $column = ['rentals'=>'net_revenue','inventory'=>'total_stock','adjustments'=>'quantity','payments'=>'amount'][$type];
        $sum = (clone $q)->selectSum($column,'amount')->get()->getRow()->amount ?? 0;
        [$sortColumn,$direction] = match($sort) {
            'oldest'=>['created_at','ASC'],
            'newest'=>[$type==='rentals'?'id':'created_at','DESC'],
            'equipment_az'=>['equipment_name','ASC'], 'equipment_za'=>['equipment_name','DESC'],
            'pickup_asc'=>['pickup_date','ASC'], 'pickup_desc'=>['pickup_date','DESC'],
            'amount_high'=>['total_amount','DESC'], 'amount_low'=>['total_amount','ASC'],
            'customer_az'=>['customer_name','ASC'],
            'payment_high'=>['amount','DESC'], 'payment_low'=>['amount','ASC'],
            'stock_high'=>['total_stock','DESC'], 'stock_low'=>['total_stock','ASC'],
            'available_high'=>['available_stock','DESC'], 'available_low'=>['available_stock','ASC'],
            'quantity_high'=>['quantity','DESC'], 'quantity_low'=>['quantity','ASC'],
            'adjustment_type'=>['adjustment_type','ASC'],
        };
        $q->orderBy($sortColumn,$direction);
        if (in_array($format,['pdf','csv','excel'],true)) {
            $q->orderBy('id','DESC');
            $q->limit($format==='pdf'?501:10001);
            $rows=$q->get()->getResultArray();
            if ($format==='pdf' && count($rows)>500) return $this->done('/management/reports','Narrow the reporting period or filters to 500 records or fewer for a PDF. CSV remains available.');
            if ($format!=='pdf' && count($rows)>10000) return $this->done('/management/reports','Narrow the reporting period or filters to 10,000 records or fewer for a CSV. No partial report was exported.');
            $results=['rows'=>$rows,'count'=>count($rows)];
            if ($type==='rentals') {
                $sum=\App\Libraries\RentalService::decimal(array_sum(array_map(static fn($row)=>(int)str_replace('.','',$row['net_revenue']),$rows)));
            } else $sum=array_sum(array_column($rows,$column));
        } else $results = resultPage($q->orderBy('id','DESC'),25);
        $summary = implode(' · ',array_merge($filters,[$results['count'].((int)$results['count']===1?' record':' records'), match ($type) {
            'rentals'=>rm_currency($sum).' net revenue.',
            'inventory'=>$sum.' units in physical inventory across matching items.',
            'payments'=>rm_currency($sum).' total recorded transaction amounts (all matching statuses; not net revenue).',
            'adjustments'=>$sum.' units moved across all matching adjustments, counting both directions.',
        }]));
        if ($format === 'pdf' && in_array($type,['rentals','payments'],true) && \App\Libraries\StripeCheckout::simulated()) $summary .= ' · Test data — not proof of payment.';
        if ($format === 'pdf') return $this->pdf(ucfirst($type).' report',$columns,$results['rows'],$summary);
        if (in_array($format,['csv','excel'],true)) {
            $stream = fopen('php://temp','w+');
            fwrite($stream,"\xEF\xBB\xBF");
            $financial=in_array($type,['rentals','payments'],true);
            $headers=array_map(static fn($c)=>ucwords(str_replace('_',' ',$c)),$columns);
            if ($financial) $headers[]='Payment Environment';
            fputcsv($stream,$headers,',','"','');
            $numeric=['amount','total_amount','net_revenue','total_stock','available_stock','company_hold_stock','damaged_stock','quantity'];
            foreach ($results['rows'] as $row) {
                $values=[];
                foreach ($columns as $col) {
                    $value=(string)($row[$col]??'');
                    // Prevent spreadsheet formula execution in user-controlled text.
                    if (!(in_array($col,$numeric,true)&&is_numeric($value)) && preg_match('/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u',$value)) $value="'".$value;
                    $values[]=$value;
                }
                if ($financial) $values[]=$row['payment_environment']??$row['environment']??'';
                fputcsv($stream,$values,',','"','');
                if (ftell($stream)>9000000) {
                    fclose($stream);
                    return $this->done('/management/reports','CSV exceeds the shared-host safety limit. Narrow the reporting period or filters.');
                }
            }
            rewind($stream);
            $csv=stream_get_contents($stream);
            fclose($stream);
            $suffix=$financial && \App\Libraries\StripeCheckout::simulated()?'-test':'';
            return $this->response->download('peakgear-'.$type.$suffix.'.csv',$csv)->setContentType('text/csv','UTF-8');
        }
        return $this->page('Reports','management/reports',compact('type','columns','summary','period','periods','from','until','params','error','sortOptions','sort','category','metrics','reportStatus','allowedStatuses')+$results);
    }
}
