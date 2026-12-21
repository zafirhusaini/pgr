<?php
namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class Input implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        foreach ($request->getGet() as $key=>$value) {
            if (!is_string($value) || mb_strlen($value)>150 ||
                ($key==='page' && !preg_match('/^[1-9]\d{0,6}$/D',$value))) {
                return $this->invalid();
            }
        }
        $path = trim($request->getUri()->getRoutePath(), '/');
        $route = preg_replace('~/[0-9]+(?=/|$)~', '/#', $path);
        $collectionRoute = in_array($route, [
            'management/collections', 'management/rentals/#', 'management/rentals/#/collect',
            'management/rentals/#/return', 'management/rentals/#/cancel',
        ], true);
        if (array_key_exists('source', $request->getGet())) {
            $source = $request->getGet('source');
            if (!(($path === 'rental-policy' && $source === 'review')
                || ($collectionRoute && $source === 'collections'))) return $this->invalid();
        }
        $statuses = ['confirmed','picked_up','returned','cancelled'];
        if ($collectionRoute || in_array($path, ['bookings', 'management/rentals'], true)) {
            $phases = array_keys(\App\Libraries\Reports::COLLECTION_STATUSES);
            $statuses = $collectionRoute ? $phases : array_merge($statuses, $phases);
        }
        if (in_array($path,['payments','management/payments','management/payments/pdf'],true)) {
            $statuses = array_keys(\App\Models\PaymentModel::STATUSES);
            if ($path!=='payments') $statuses[]='refund_due';
        }
        $reports = in_array($path,['management/reports','management/reports/pdf','management/reports/csv','management/reports/excel'],true);
        if ($reports) $statuses = queryValue('type')==='payments' ? array_keys(\App\Models\PaymentModel::STATUSES) : $statuses;
        $enums = [
            'category'=>in_array($path,['management/calendar','management/utilisation','management/utilisation/pdf','management/condition'],true) ? [...\App\Controllers\Shop::CATEGORIES,'all'] : \App\Controllers\Shop::CATEGORIES,
            'status'=>$path==='management/equipment' ? ['Available','Unavailable','Inactive'] : $statuses,
            'action'=>\App\Controllers\Gear::TYPES,
            'type'=>['rentals','inventory','adjustments','payments'],
            'period'=>['all','today','week','month','last_month','year','custom'],
            'condition'=>['damaged','undamaged','held'], 'overdue'=>['1'], 'due_today'=>['1'], 'missed'=>['1'], 'damaged'=>['1'],
            'months'=>['all','6','12','24','36'], 'sort'=>$reports ? ['newest','oldest','equipment_az','equipment_za','quantity_high','quantity_low','adjustment_type','pickup_asc','pickup_desc','amount_high','amount_low','customer_az','stock_high','stock_low','available_high','available_low','payment_high','payment_low'] : ['low','high'],
        ];
        foreach ($enums as $key=>$values) {
            if (queryValue($key)!=='' && !in_array(queryValue($key),$values,true)) return $this->invalid();
        }
        $from = queryValue('from');
        $until = queryValue('until');
        if (!$reports && (($from!=='' && !validDay($from)) || ($until!=='' && !validDay($until))
            || ($from && $until && $until<$from))) return $this->invalid();
        if ($path === 'management/calendar' && $from !== '' && ($from < date('Y-m-d') || $from > '9999-11-30' || ($until !== '' && $until > (new \DateTimeImmutable($from))->modify('+30 days')->format('Y-m-d')))) return $this->invalid();
        foreach (['item','customer','quantity'] as $field) {
            if (queryValue($field)!=='' && !preg_match('/^[1-9]\d{0,17}$/D',queryValue($field))) return $this->invalid();
        }
        foreach (['min','max'] as $key) {
            if (queryValue($key) !== '' && !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', queryValue($key))) {
                return $this->invalid();
            }
        }
        if ((int) queryValue('quantity') > 999999999 || preg_match('~(?:^|/)(?:0\d*|\d{19,})(?:/|$)~', $path)) {
            return $this->invalid();
        }
        if ($request->getMethod() !== 'POST') return;

        // Keep the browser's writable fields separate from server-owned data.
        $profile = ['fullname','email','phone','emergency'];
        $gear = ['name','description','category','daily_rate','active'];
        $fields = match ($route) {
            'register' => [...$profile, 'password','confirm'],
            'profile' => $profile,
            'login' => ['email','password'],
            'password', 'management/password' => ['current','password','confirm'],
            'equipment/#', 'cart/#' => ['action','quantity','pickup','due'],
            'checkout' => ['selected','quantities','pickup','due'],
            'checkout/confirm' => ['token'],
            'bookings/#/pay' => ['method'],
            'management/payments/#/refund' => ['refund_reference'],
            'management/equipment' => [...$gear, 'total_stock'],
            'management/equipment/#' => $gear,
            'management/equipment/#/adjust' => ['quantity','reason','type'],
            'management/danger-zone/preview' => ['scope','selected','mode'],
            'management/danger-zone/delete' => ['token','password','confirm'],
            'management/rentals/#/collect' => ['verified'],
            'management/rentals/#/return' => ['items','verified'],
            'management/rentals/#/cancel' => ['reason'],
            default => [], // logout, cancel, and delete need only CSRF
        };
        $fields[] = csrf_token();
        foreach ($request->getPost() as $key=>$value) {
            if (!in_array($key, $fields, true)
                || (!is_string($value) && !in_array($key, ['items','selected','quantities','verified'], true))) {
                return $this->invalid();
            }
        }
        $files = $request->getFiles();
        if ($files && (!in_array($route, ['management/equipment','management/equipment/#'], true)
            || array_keys($files) !== ['photo'] || is_array($files['photo']))) {
            return $this->invalid();
        }
        $action = $request->getPost('action');
        if (($action !== null && $action !== ($route === 'cart/#' ? 'add' : 'login'))
            || ($request->getPost('active') !== null && $request->getPost('active') !== '1')) {
            return $this->invalid();
        }
    }

    private function invalid()
    {
        return service('response')->setStatusCode(400)->setBody(view('errors/html/problem',[
            'status'=>400,'heading'=>'Check your input','help'=>'Reload the form and check the fields, filters and date range. Searches can contain up to 150 characters.',
        ]));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null) {}
}
