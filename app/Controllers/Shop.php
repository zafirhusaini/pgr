<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;

class Shop extends Site
{
    public const CATEGORIES = ['Camping Tents','Hiking Backpacks','Sleeping Equipment','Trekking Poles','Cooking Equipment','Lighting Equipment','Outdoor Accessories','Safety Equipment'];
    public function home()
    {
        $items = db_connect()->table('equipment_items')->where('is_active', 1)
            ->orderBy("item_code LIKE '%-001'", 'DESC', false)->orderBy('id')->limit(4)->get()->getResultArray();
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
        if (queryValue('min') !== '' && queryValue('max') !== '' && queryValue('min') > queryValue('max')) {
            return $this->done('/equipment','Check your category, price range and sort order.');
        }
        $q = db_connect()->table('equipment_items')->where('is_active', 1);
        if ($cat = queryValue('category')) {
            $q->where('category', $cat);
        }
        if (($search = queryValue('q')) !== '') {
            $q->groupStart()->like('name',$search)->orLike('item_code',$search)->groupEnd();
        }
        foreach (['min'=>'>=', 'max'=>'<='] as $key=>$operator) {
            $price = queryValue($key);
            if ($price !== '') $q->where('daily_rate '.$operator, $price);
        }
        $sort = ['low'=>'daily_rate ASC', 'high'=>'daily_rate DESC'][queryValue('sort')] ?? 'name ASC';
        $results = resultPage($q->orderBy($sort)->orderBy('id'));
        $items = (new \App\Libraries\RentalService())->withAvailability($results['rows'], $dates['start'], $dates['end']);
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
        $item = $this->record('equipment_items', $id);
        if (!$item['is_active']) throw PageNotFoundException::forPageNotFound();
        session()->set(['pickup'=>$start, 'due'=>$end]);
        if (!session('uid') && $this->request->getPost('action') === 'login') {
            session()->set(['pending_item'=>(int)$id, 'pending_quantity'=>(int)$quantity]);
            return redirect()->to(base_url('login'));
        }
        return redirect()->to(base_url('equipment/'.$id.'?quantity='.$quantity));
    }

    public function change($id)
    {
        $action = $this->request->getPost('action');
        $adding = $action === 'add';
        $quantityRule = $adding ? 'is_natural_no_zero' : 'is_natural';
        $cart = session('cart') ?? [];
        $destination = $adding ? '/equipment' : '/cart';
        if ($adding && $this->request->getPost('pickup') !== null) {
            $destination .= '/' . (int) $id;
        }
        if ((!$adding && ($action !== null || !isset($cart[$id])))
            || ($this->request->getPost('pickup') === null) !== ($this->request->getPost('due') === null)) {
            return $this->cartFeedback($destination, 'Check the cart item and dates.', $cart, 422);
        }
        if (!$this->validateData($this->request->getPost(), ['quantity' => "required|{$quantityRule}|less_than[1000000000]"])) {
            return $this->cartFeedback($destination, 'Enter a valid whole quantity.', $cart, 422);
        }
        $item = $this->record('equipment_items', $id);
        $qty = (int) $this->request->getPost('quantity');
        if ($adding) $qty += $cart[$id] ?? 0;
        $dates = $this->dates();
        $start = $this->request->getPost('pickup') ?? $dates['start'];
        $end = $this->request->getPost('due') ?? $dates['end'];
        if (!$this->validDates($start, $end)) {
            return $this->cartFeedback($destination, 'Check your rental dates.', $cart, 422);
        }
        if ($qty > 999999999 || ($qty && (!$item['is_active']
            || $qty > (new \App\Libraries\RentalService())->available($item, $start, $end)))) {
            return $this->cartFeedback($destination, 'Requested quantity exceeds availability for your selection. Your cart is unchanged.', $cart, 422);
        }
        session()->set(['pickup'=>$start, 'due'=>$end]);
        if ($qty) {
            $cart[$id] = $qty;
        } else {
            unset($cart[$id]);
        }
        session()->remove('quote');
        session()->set('cart', $cart);
        return $this->cartFeedback($destination, $adding ? $item['name'] . ' added to cart.' : 'Cart updated.', $cart);
    }

    private function cartFeedback(string $destination, string $message, array $cart, int $status = 200)
    {
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode($status)->setJSON([
                'message' => $message, 'count' => array_sum($cart),
                'csrfName' => csrf_token(), 'csrfHash' => csrf_hash(),
            ]);
        }
        return $this->done($destination, $message);
    }
    public function cart()
    {
        $items = [];
        $today = date('Y-m-d');
        $start = max($today, session('pickup') ?? $today);
        $end = max($start, session('due') ?? $start);
        $cart = session('cart') ?? [];
        foreach ($this->cartRows() as $id=>$item) {
            $item['quantity'] = $cart[$id];
            $items[] = $item;
        }
        return $this->page('Your rental cart', 'customer/cart', compact('items', 'today', 'start', 'end'));
    }
    public function availability()
    {
        $start = $this->request->getGet('pickup');
        $end = $this->request->getGet('due');
        if (!$this->validDates($start, $end)) {
            return $this->response->setStatusCode(422)->setJSON(['message' => 'Choose valid rental dates.']);
        }
        $availability = [];
        $service = new \App\Libraries\RentalService();
        foreach ($service->withAvailability($this->cartRows(), $start, $end) as $item) {
            $availability[$item['id']] = $item['available'];
        }
        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['items' => $availability]);
    }

    private function cartRows(): array
    {
        $cart = session('cart') ?? [];
        if (!$cart) return [];
        $items = db_connect()->table('equipment_items')->whereIn('id',array_keys($cart))->get()->getResultArray();
        $items = array_column($items,null,'id');
        if (count($items) !== count($cart)) {
            session()->set('cart',array_intersect_key($cart,$items));
            session()->remove('quote');
            session()->setFlashdata('notice','A removed product was cleared from your cart.');
        }
        return $items;
    }

    private function validDates($start, $end)
    {
        return validDay($start) && validDay($end) && $start >= date('Y-m-d') && $end >= $start;
    }
    public function expiredReview()
    {
        return $this->done('/cart', 'This review has expired. Check My bookings before confirming again.');
    }

    public function checkout()
    {
        $start = $this->request->getPost('pickup');
        $end = $this->request->getPost('due');
        if (!$this->validDates($start, $end)) {
            return $this->done('/cart', 'Check your rental dates.');
        }
        $selected = $this->request->getPost('selected');
        $quantities = $this->request->getPost('quantities');
        $cart = session('cart') ?? [];
        if (!is_array($selected) || !array_is_list($selected) || !$selected || !is_array($quantities)
            || count($quantities) !== count($cart)) {
            return $this->done('/cart', 'Select equipment to book.');
        }
        $lines = [];
        foreach ($selected as $id) {
            if (!is_string($id) || !ctype_digit($id) || !isset($cart[$id]) || isset($lines[$id])
                || ($quantities[$id] ?? null) !== (string) $cart[$id]) {
                return $this->done('/cart', 'Your cart changed. Review the selection and try again.');
            }
            $lines[$id] = ['equipment_id' => (int) $id, 'quantity' => $cart[$id]];
        }
        if (count($lines) !== count($cart)) {
            return $this->done('/cart', 'Your cart changed. Review all items before booking.');
        }
        $days = max(1, (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days);
        $rows = [];
        $total = 0;
        $service = new \App\Libraries\RentalService();
        $stock = $service->withAvailability($this->cartRows(), $start, $end);
        foreach ($lines as $line) {
            $item = $stock[$line['equipment_id']] ?? null;
            if (!$item || $line['quantity'] > $item['available']) {
                return $this->done('/cart', 'Some equipment is unavailable for these dates. Adjust the dates or remove the item.');
            }
            $rate = (int) str_replace('.', '', $item['daily_rate']);
            if ($rate <= 0 || $line['quantity'] > intdiv(99999999 - $total, $rate * $days)) {
                return $this->done('/cart', 'The selected booking exceeds the supported total.');
            }
            $subtotal = $rate * $days * $line['quantity'];
            $total += $subtotal;
            $rows[] = ['item' => $item, 'quantity' => $line['quantity'], 'subtotal' => \App\Libraries\RentalService::decimal($subtotal)];
        }
        $total = \App\Libraries\RentalService::decimal($total);
        $token = bin2hex(random_bytes(24));
        foreach ($rows as $row) {
            $lines[$row['item']['id']]['rate'] = $row['item']['daily_rate'];
        }
        session()->set(['pickup'=>$start, 'due'=>$end, 'quote'=>compact('token','start','end','lines','cart')]);
        $gateway = new \App\Libraries\StripeCheckout();
        return $this->page('Review booking', 'customer/checkout', compact('token', 'rows', 'start', 'end', 'days', 'total','gateway'));
    }
    public function confirmCheckout()
    {
        $quote = session('quote');
        $token = $this->request->getPost('token');
        if (!$quote || !is_string($token) || !hash_equals($quote['token'], $token)
            || $quote['cart'] !== session('cart') || !$quote['cart']
            || $quote['start'] !== session('pickup') || $quote['end'] !== session('due')) {
            return $this->done('/cart', 'This review has expired. Check your cart and bookings.');
        }
        if (!(new \App\Libraries\StripeCheckout())->methods()) {
            return redirect()->to(base_url('cart'))->with('error','Online payments are unavailable. Your cart has been saved.');
        }
        if (!service('throttler')->check('booking_'.session('uid'), 10, 3600)) {
            return redirect()->to(base_url('cart'))->with('error','Too many booking attempts. Please try again later.');
        }
        session()->remove('quote');
        return $this->changeRental('book', [
            session('uid'), $quote['start'], $quote['end'], array_values($quote['lines']), $quote['token'],
        ], '/cart', 'Equipment held for one hour. Complete payment to confirm your booking.');
    }
}
