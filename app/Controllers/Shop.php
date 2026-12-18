<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;

class Shop extends Site
{
    public const CATEGORIES = ['Camping Tents','Hiking Backpacks','Sleeping Equipment','Trekking Poles','Cooking Equipment','Lighting Equipment','Outdoor Accessories','Safety Equipment'];
    public function home()
    {
        return $this->page('More adventure. Less baggage.', 'home', ['items' => db_connect()->table('equipment_items')->where('is_active', 1)->limit(3)->get()->getResultArray()]);
    }
    public function catalogue()
    {
        $q = db_connect()->table('equipment_items')->where('is_active', 1);
        if ($search = queryValue('q')) {
            $q->like('name', $search);
        }
        if ($cat = queryValue('category')) {
            $q->where('category', $cat);
        }
        return $this->page('Equipment catalogue', 'catalogue', ['items' => $q->orderBy('name')->get()->getResultArray()]);
    }
    public function item($id)
    {
        $item = $this->record('equipment_items', $id);
        if (!$item['is_active']) {
            throw PageNotFoundException::forPageNotFound();
        }
        if (!session('uid')) {
            session()->set('pending_item', (int)$id);
        }
        return $this->page($item['name'], 'item', compact('item'));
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
        if ($qty && (!$item['is_active'] || $qty > $item['total_stock'])) {
            return $this->done('/cart', 'Quantity exceeds stock.');
        }
        if ($qty) {
            $cart[$id] = $qty;
        } else {
            unset($cart[$id]);
        }
        session()->set('cart', $cart);
        return redirect()->to(base_url('cart'));
    }
    public function cart()
    {
        $start = queryValue('pickup') ?: max(date('Y-m-d'), session('pickup') ?? '');
        $end = queryValue('due') ?: max($start, session('due') ?? '');
        if (!$this->validDates($start, $end)) {
            return $this->done('/cart', 'Choose a valid pickup and return date.');
        }
        session()->set(['pickup' => $start,'due' => $end]);
        $days = max(1, (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days);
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
        return $this->page('Your rental cart', 'customer/cart', compact('start', 'end', 'days', 'items', 'total'));
    }
    private function validDates($start, $end)
    {
        return is_string($start) && is_string($end) && $this->validateData(['pickup' => $start,'due' => $end], ['pickup' => 'required|valid_date[Y-m-d]','due' => 'required|valid_date[Y-m-d]']) && $start >= date('Y-m-d') && $end >= $start;
    }
    public function checkout()
    {
        $start = $this->request->getPost('pickup');
        $end = $this->request->getPost('due');
        if (!$this->validDates($start, $end)) {
            return $this->done('/cart', 'Check your rental dates.');
        }
        $items = [];
        foreach (session('cart') ?? [] as $id => $qty) {
            $items[] = ['equipment_id' => $id,'quantity' => $qty];
        }
        return $this->changeRental('book',[session('uid'),$start,$end,$items],'/cart','Booking confirmed.');
    }
}
