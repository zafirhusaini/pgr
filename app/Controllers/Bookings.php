<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;

class Bookings extends Site
{
    private function rental($id)
    {
        $r = $this->record('rentals', $id);
        if (session('role') !== 'admin' && $r['user_id'] != session('uid')) {
            throw PageNotFoundException::forPageNotFound();
        }
        return \App\Libraries\Reports::query('rental_report')->where('id', $id)->get()->getRowArray();
    }
    public function listing()
    {
        $db = db_connect();
        $q = \App\Libraries\Reports::query('rental_report', 'r');
        $admin = session('role') === 'admin';
        if (!$admin) {
            $q->select('r.*')->join('rentals b', 'b.id=r.id')->where('b.user_id', session('uid'));
        }
        if ($search = queryValue('q')) {
            $q->groupStart()->like('r.rental_code', $search)->orLike('r.customer_name', $search)->groupEnd();
        }
        foreach (['status' => 'r.status','from' => 'r.pickup_date >=','until' => 'r.pickup_date <='] as $key => $col) {
            if ($value = queryValue($key)) {
                $q->where($col, $value);
            }
        }
        if ($admin && queryValue('overdue')==='1') {
            $q->where('is_overdue','Yes');
        }
        if ($admin && ctype_digit(queryValue('customer'))) {
            $q->select('r.*')->join('rentals b','b.id=r.id')->where('b.user_id',(int)queryValue('customer'));
        }
        return $this->page($admin ? 'Rentals' : 'My bookings', 'customer/bookings',
            resultPage($q->orderBy('r.id', 'DESC')));
    }

    public function confirmation($id)
    {
        $r = $this->rental($id);
        if ($r['status'] !== 'confirmed') {
            return redirect()->to(base_url('bookings/'.$id));
        }
        return $this->page('Booking confirmed', 'customer/detail', [
            'r'=>$r, 'rows'=>$this->lines($id), 'confirmed'=>true,
        ]);
    }

    private function lines($id)
    {
        return \App\Libraries\Reports::query('rental_details', 'd')->select('d.*, e.id AS equipment_id')->join('equipment_items e', 'e.item_code=d.item_code')->where('rental_id', $id)->get()->getResultArray();
    }
    public function detail($id)
    {
        return $this->page('Rental details', 'customer/detail', ['r' => $this->rental($id),'rows' => $this->lines($id)]);
    }
    public function slip($id)
    {
        $r = $this->rental($id);
        return $this->pdf(
            $r['rental_code'],
            ['equipment_name','quantity','daily_rate','subtotal'],
            $this->lines($id),
            $r['customer_name'].' · '.$r['pickup_date'].' to '.$r['return_due_date'].' · '.$r['status'].' · Total RM '.$r['total_amount']
        );
    }
    public function cancel($id)
    {
        $this->rental($id);
        return $this->changeRental('cancel', [$id,session('uid')], '/bookings/'.$id, 'Booking cancelled.');
    }
    public function collect($id)
    {
        return $this->changeRental('collect', [$id,session('uid')], '/management/rentals/'.$id, 'Collection recorded.');
    }
    public function inspect($id)
    {
        $inspection = $this->request->getPost('items');
        if (!is_array($inspection)) {
            return $this->done('/management/rentals/'.$id, 'Inspect every item.');
        }
        foreach ($inspection as $line) {
            if (!is_array($line) || !$this->validateData($line, ['damaged_qty' => 'required|is_natural','notes' => 'permit_empty|max_length[1000]'])) {
                return $this->done('/management/rentals/'.$id, 'Check damaged quantities and notes.');
            }
        }
        return $this->changeRental('inspect',[$id,session('uid'),$inspection],'/management/rentals/'.$id,'Return inspection saved.');
    }
}
