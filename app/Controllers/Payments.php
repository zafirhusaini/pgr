<?php
namespace App\Controllers;

use App\Libraries\PaymentService;
use App\Libraries\Reports;
use App\Libraries\StripeCheckout;
use App\Models\PaymentModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class Payments extends Site
{
    private function history()
    {
        return model(PaymentModel::class)->history(session('role')==='admin' ? null : (int)session('uid'));
    }

    private function transaction(int $id): array
    {
        return $this->history()->where('p.id',$id)->get()->getRowArray() ?? throw PageNotFoundException::forPageNotFound();
    }

    public function listing($format=null)
    {
        $admin = session('role')==='admin';
        $q = $this->history();
        $search = queryValue('q');
        $status = queryValue('status');
        if ($search!=='') {
            $q->groupStart()->like('p.transaction_reference',$search)->orLike('r.rental_code',$search)
                ->orLike('p.payment_method',$search);
            if ($admin) $q->orLike('u.name',$search);
            $q->groupEnd();
        }
        if ($admin && $status==='refund_due') {
            $q->where('p.status','paid')->where('r.status','cancelled')->groupStart()
                ->where('f.id',null)->orWhere('f.status','failed')->groupEnd();
        } elseif ($status!=='') {
            $q->where('p.status',$status);
        }
        tableOrder($q,['transaction_reference'=>'p.transaction_reference','rental_code'=>'r.rental_code','hiker'=>'u.name','amount'=>'p.amount','payment_method'=>'p.payment_method','paid_at'=>'p.paid_at','status'=>'p.status'],'p.id','DESC')->orderBy('p.id','DESC');
        $params = ['q'=>$search,'status'=>$status];
        if ($admin && $format==='pdf') {
            $rows = $q->limit(501)->get()->getResultArray();
            if (count($rows)>500) return $this->done('/management/payments','Narrow the payment filters to 500 transactions or fewer for a PDF.');
            foreach ($rows as &$p) {
                $p['payment_method'] = $p['provider']==='simulated'?'Simulated payment':(PaymentModel::METHODS[$p['payment_method']]??$p['payment_method']);
                $p['payment'] = ucfirst($p['status']).($p['environment']==='test'?' (test)':'')
                    .($p['status']==='paid' && $p['rental_status']==='cancelled'?' · Refund '.($p['refund_status']??'due'):'');
            }
            return $this->pdf('Payments',['transaction_reference','rental_code','hiker','amount','payment_method','paid_at','payment'],
                $rows,count($rows).' transactions · '.ucfirst(str_replace('_',' ',$status?:'All statuses')).($search?' · Search: '.$search:''));
        }
        return $this->page($admin?'Payments':'Payment History','payments/history',resultPage($q,25)+compact('admin','params'));
    }

    public function checkout(int $id)
    {
        $r = Reports::query('rental_report')->where(['id'=>$id,'user_id'=>session('uid')])->get()->getRowArray();
        if (!$r) {
            throw PageNotFoundException::forPageNotFound();
        }
        if (!PaymentService::payable($r)) return redirect()->to(base_url('bookings/'.$id));
        if ($r['payment_status']==='pending') return redirect()->to(base_url('payments/'.$r['payment_id']));
        $rows = Reports::query('rental_details')->where('rental_id',$id)->get()->getResultArray();
        $gateway = new StripeCheckout();
        return $this->page('Checkout','payments/checkout',compact('r','rows')+['methods'=>$gateway->methods(),'mode'=>$gateway->mode]);
    }

    private function problem(string $path, \Throwable $error)
    {
        $message = 'We could not verify the transaction. Check Payment History before trying again.';
        if ($error instanceof \DomainException) $message = $error->getMessage();
        else log_message('error','Payment operation interrupted: {class}', ['class'=>$error::class]);
        return redirect()->to(base_url($path))->with('error',$message);
    }

    public function pay(int $rental)
    {
        $path = 'bookings/'.$rental.'/pay';
        try {
            if (!service('throttler')->check('pay_'.session('uid'),12,60)) throw new \DomainException('Please wait a minute before retrying.');
            $service = new PaymentService();
            $id = $service->start($rental,session('uid'),(string)$this->request->getPost('method'));
            $path = 'payments/'.$id;
            $url = $service->sync($id);
            return redirect()->to($url ?? base_url($path),303);
        } catch (\Throwable $e) {
            return $this->problem($path,$e);
        }
    }

    public function detail(int $id)
    {
        $p = $this->transaction($id);
        $admin = session('role')==='admin';
        $gateway = new StripeCheckout();
        $enabled = $gateway->mode===$p['environment'] && $p['provider']===(StripeCheckout::simulated()?'simulated':'stripe');
        $audit = $admin ? db_connect()->table('payment_refunds f')->select('f.*,u.name')->join('users u','u.id=f.administrator_id')
            ->where('payment_id',$id)->orderBy('f.id','DESC')->get()->getResultArray() : [];
        return $this->page('Payment details','payments/detail',compact('p','admin','enabled','audit'));
    }

    public function back(int $id)
    {
        $p = $this->transaction($id);
        if ($p['status']==='pending' && $p['session_id'] && service('throttler')->check('check_'.$id,10,60)) {
            try {
                (new PaymentService())->sync($id);
            } catch (\Throwable $e) {
                return $this->problem('payments/'.$id,$e);
            }
        }
        return redirect()->to(base_url('payments/'.$id));
    }

    public function close(int $id)
    {
        $p = $this->transaction($id);
        try {
            if ($p['status']==='pending') (new PaymentService())->sync($id,true);
            return redirect()->to(base_url('payments/'.$id));
        } catch (\Throwable $e) {
            return $this->problem('payments/'.$id,$e);
        }
    }

    public function receipt(int $id)
    {
        $p = $this->transaction($id);
        if (!$p['paid_at'] || !in_array($p['status'],['paid','refunded'],true)) throw PageNotFoundException::forPageNotFound();
        $p['payment_method'] = $p['provider']==='simulated'?'Simulated payment':(PaymentModel::METHODS[$p['payment_method']]??$p['payment_method']);
        $summary = $p['hiker'].' · '.$p['rental_code'].' · '.ucfirst($p['status']);
        if ($p['refund_status']) $summary .= ' · Refund '.$p['refund_status'].' '.$p['refund_date'];
        if ($p['environment']==='test') $summary .= ' · No real funds transferred';
        return $this->pdf('Payment Receipt',
            ['transaction_reference','payment_method','paid_at','amount'],[$p],$summary);
    }

    public function refund(int $id)
    {
        $path = 'management/payments/'.$id;
        try {
            if ($this->request->getPost('refund_reference')!==$this->transaction($id)['transaction_reference']) {
                throw new \DomainException('Confirm the transaction reference before issuing a refund.');
            }
            (new PaymentService())->refund($id,session('uid'));
            $state = $this->transaction($id)['refund_status'];
            if ($state==='failed') throw new \DomainException('Refund failed. Check the provider before retrying.');
            return $this->done($path,$state==='succeeded'?'Payment refunded.':'Refund submitted. Awaiting verification.');
        } catch (\Throwable $e) {
            return $this->problem($path,$e);
        }
    }

    public function webhook()
    {
        $service = new PaymentService();
        $event = $service->gateway->event((string)$this->request->getBody(),$this->request->getHeaderLine('Stripe-Signature'));
        if (!$event) return $this->response->setStatusCode(400)->setBody('');
        $object = $event['data']['object'];
        try {
            if (in_array($event['type'],['checkout.session.completed','checkout.session.expired',
                'checkout.session.async_payment_succeeded','checkout.session.async_payment_failed'],true)) {
                $ref = $object['client_reference_id']??'';
                $p = db_connect()->table('payments')->where('transaction_reference',$ref)->get()->getRowArray();
                if ($p) $service->sync($p['id'],false,$object['id']);
            } elseif (in_array($event['type'],['refund.created','refund.updated','refund.failed'],true)) {
                $f = db_connect()->table('payment_refunds')->where('reference',$object['metadata']['reference']??'')->get()->getRowArray();
                if ($f) $service->syncRefund($f['payment_id']);
            }
        } catch (\Throwable $e) {
            log_message('error','Payment callback needs reconciliation.');
            return $this->response->setStatusCode(503)->setBody('');
        }
        return $this->response->setStatusCode(204)->setBody('');
    }
}
