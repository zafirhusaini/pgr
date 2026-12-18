<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;

class Shop extends Site
{
    public const CATEGORIES = ['Camping Tents','Hiking Backpacks','Sleeping Equipment','Trekking Poles','Cooking Equipment','Lighting Equipment','Outdoor Accessories','Safety Equipment'];
    public function home()
    {
        $items = db_connect()->table('equipment_items')->where('is_active', 1)
            ->orderBy('item_code')->limit(4)->get()->getResultArray();
        return $this->page('Outdoor equipment rental', 'home', $this->dates() + compact('items'));
    }

    private function dates(bool $read = false): array
    {
        $start = max(date('Y-m-d'), session('pickup') ?? '');
        $end = max($start, session('due') ?? '');
        if ($read) {
            $a = queryValue('pickup', $start);
            $b = queryValue('due', $end);
            if ($this->validDates($a, $b)) {
                $start = $a;
                $end = $b;
                session()->set(['pickup'=>$a, 'due'=>$b]);
            } else {
                session()->setFlashdata('notice', 'Invalid dates. Showing the previous valid dates.');
            }
        }
        $days = max(1, (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days);
        return compact('start', 'end', 'days');
    }

    public function catalogue()
    {
        $dates = $this->dates(true);
        $q = db_connect()->table('equipment_items')->where('is_active', 1);
        if (($search = queryValue('q')) !== '') {
            $q->groupStart()->like('name', $search)->orLike('description', $search)->groupEnd();
        }
        if ($cat = queryValue('category')) {
            $q->where('category', $cat);
        }
        foreach (['min'=>'>=', 'max'=>'<='] as $key=>$operator) {
            $price = queryValue($key);
            if (preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $price)) {
                $q->where('daily_rate '.$operator, $price);
            } elseif ($price !== '') {
                session()->setFlashdata('notice', 'Enter a valid daily price in RM.');
            }
        }
        $sort = ['low'=>'daily_rate ASC', 'high'=>'daily_rate DESC'][queryValue('sort')] ?? 'name ASC';
        $results = resultPage($q->orderBy($sort)->orderBy('id'));
        $service = new \App\Libraries\RentalService();
        $items = $results['rows'];
        foreach ($items as &$row) {
            $row['available'] = max(0, $service->available($row, $dates['start'], $dates['end']));
        }
        session()->set('catalogue', http_build_query(array_intersect_key($this->request->getGet(),
            array_flip(['q','category','min','max','sort','page']))));
        return $this->page('Equipment catalogue', 'catalogue', $dates + $results + compact('items'));
    }

    public function item($id)
    {
        $item = $this->record('equipment_items', $id);
        if (!$item['is_active']) {
            throw PageNotFoundException::forPageNotFound();
        }
        $dates = $this->dates(true);
        if (!session('uid')) {
            session()->set('pending_item', (int)$id);
        }
        $available = max(0, (new \App\Libraries\RentalService())->available($item, $dates['start'], $dates['end']));
        $related = db_connect()->table('equipment_items')->where('is_active', 1)->where('id !=', $id)
            ->where('category', $item['category'])->limit(4)->get()->getResultArray();
        return $this->page($item['name'], 'item', $dates + compact('item','available','related'));
    }

    public function preview($id)
    {
        $start = $this->request->getPost('pickup');
        $end = $this->request->getPost('due');
        $quantity = $this->request->getPost('quantity');
        if (!$this->validDates($start,$end) || !is_string($quantity) || !preg_match('/^[1-9]\d{0,8}$/D',$quantity)) {
            return $this->done('/equipment/'.$id, 'Check quantity and rental dates.');
        }
        session()->set(['pickup'=>$start, 'due'=>$end]);
        if (!session('uid') && $this->request->getPost('action') === 'login') {
            session()->set(['pending_item'=>(int)$id, 'pending_quantity'=>(int)$quantity]);
            return redirect()->to(base_url('login'));
        }
        return redirect()->to(base_url('equipment/'.$id.'?quantity='.$quantity));
    }

    public function change($id)
    {
        if (!$this->validateData($this->request->getPost(), ['quantity' => 'required|is_natural|less_than[1000000000]'])) {
            return $this->invalid('/cart');
        }
        $item = $this->record('equipment_items', $id);
        $cart = session('cart') ?? [];
        $qty = (int)$this->request->getPost('quantity');
        if ($this->request->getPost('action') === 'add') {
            $qty += ($cart[$id] ?? 0);
        }
        $dates = $this->dates();
        if ($qty && $this->request->getPost('action') === 'add') {
            $start = $this->request->getPost('pickup');
            $end = $this->request->getPost('due');
            if (!$this->validDates($start, $end)) {
                return $this->done('/equipment/'.$id, 'Check your rental dates.');
            }
            session()->set(['pickup'=>$start, 'due'=>$end]);
            $dates = $this->dates();
        }
        $available = (new \App\Libraries\RentalService())->available($item, $dates['start'], $dates['end']);
        if ($qty && (!$item['is_active'] || $qty > $available)) {
            $url = $item['is_active'] && $this->request->getPost('action') === 'add' ? '/equipment/'.$id : '/cart';
            return $this->done($url, 'Quantity exceeds availability for these dates.');
        }
        if ($qty) {
            $cart[$id] = $qty;
        } else {
            unset($cart[$id]);
        }
        session()->remove('quote');
        session()->set('cart', $cart);
        return redirect()->to(base_url('cart'));
    }
    public function cart()
    {
        ['start'=>$start, 'end'=>$end, 'days'=>$days] = $this->dates(true);
        $items = [];
        $total = 0;
        foreach (session('cart') ?? [] as $id => $qty) {
            $item = db_connect()->table('equipment_items')->where('id', $id)->get()->getRowArray();
            if (!$item) {
                $cart = session('cart') ?? [];
                unset($cart[$id]);
                session()->set('cart', $cart);
                continue;
            }
            $item['available'] = max(0, (new \App\Libraries\RentalService())->available($item, $start, $end));
            $rate = (int)str_replace('.', '', $item['daily_rate']);
            if ($rate <= 0 || $qty > intdiv(999999999999 - $total, $days * $rate)) {
                $item['subtotal'] = 'Over limit';
            } else {
                $cents = $qty * $days * $rate;
                $total += $cents;
                $item['subtotal'] = \App\Libraries\RentalService::decimal($cents);
            }
            $item['quantity'] = $qty;
            $items[] = $item;
        }
        $total = in_array('Over limit', array_column($items, 'subtotal'), true) ? 'Over limit' : \App\Libraries\RentalService::decimal($total);
        $token = bin2hex(random_bytes(24));
        $rates = array_column($items, 'daily_rate', 'id');
        $cart = session('cart') ?? [];
        session()->set('quote', compact('token','rates','start','end','cart'));
        return $this->page('Your rental cart', 'customer/cart', compact('start', 'end', 'days', 'items', 'total', 'token'));
    }
    private function validDates($start, $end)
    {
        return validDay($start) && validDay($end) && $start >= date('Y-m-d') && $end >= $start;
    }
    public function checkout()
    {
        $quote = session('quote');
        $token = $this->request->getPost('token');
        if (!$quote || !is_string($token) || !hash_equals($quote['token'], $token)
            || $quote['cart'] !== session('cart') || !$quote['cart']
            || $quote['start'] !== session('pickup') || $quote['end'] !== session('due')) {
            return $this->done('/cart', 'Cart changed or already submitted. Review before confirming.');
        }
        session()->remove('quote');
        ['start'=>$start, 'end'=>$end] = $quote;
        $items = [];
        foreach ($quote['cart'] as $id => $qty) {
            $items[] = ['equipment_id'=>$id, 'quantity'=>$qty, 'rate'=>$quote['rates'][$id]];
        }
        return $this->changeRental('book',[session('uid'),$start,$end,$items],'/cart','Booking confirmed.');
    }
}
