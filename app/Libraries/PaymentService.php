<?php
namespace App\Libraries;

use DomainException;
use RuntimeException;

class PaymentService
{
    private $db;
    public function __construct(public readonly StripeCheckout $gateway = new StripeCheckout())
    {
        $this->db = db_connect();
    }

    // A verified payment clears its deadline under the same rental lock.
    // Legacy reservations have no deadline until their first payment attempt.
    public static function releaseExpired(): void
    {
        $db = db_connect();
        $db->query("UPDATE rentals SET status='cancelled',cancelled_at=NOW(),
            payment_due_at=NULL, remarks=CONCAT_WS(CHAR(10),remarks,'Payment deadline expired')
            WHERE payment_due_at<=NOW() AND status='confirmed'");
        // No remote reconciliation is needed for simulated payments. Recover an
        // interrupted checkout or cancellation on the next application request.
        $db->query("UPDATE payments p JOIN rentals r ON r.id=p.rental_id
            SET p.status='failed' WHERE p.provider='simulated' AND p.environment='test'
            AND p.status='pending' AND r.status='cancelled'");
    }

    public static function payable(array $r): bool
    {
        return $r['status']==='confirmed' && $r['return_due_date']>=date('Y-m-d')
            && (!$r['payment_due_at'] || $r['payment_due_at']>date('Y-m-d H:i:s'))
            && !in_array($r['payment_status']??'', ['paid','refunded'], true);
    }

    public static function cleared(array $r): bool
    {
        return $r['payment_status']==='paid' && self::accepts($r['payment_environment'], $r['payment_provider'] ?? 'stripe');
    }

    public static function accepts(string $environment, string $provider): bool
    {
        if ($provider === 'simulated') return $environment === 'test' && StripeCheckout::simulated();
        return $provider === 'stripe' && ($environment === 'live'
            || ($environment === 'test' && !StripeCheckout::simulated() && (new StripeCheckout())->mode === 'test'));
    }

    private function require(bool $ok, string $message='Payment verification failed.'): void
    {
        if (!$ok) throw new DomainException($message);
    }

    // Serialize by rental, including cancellation and collection. Never wait on Stripe inside a transaction.
    private function locked(int $rental, callable $operation)
    {
        if (!$this->db->transException(true)->transBegin()) throw new RuntimeException('Transaction unavailable.');
        try {
            $r = $this->db->query('SELECT * FROM rentals WHERE id=? FOR UPDATE',[$rental])->getRowArray();
            $this->require((bool)$r, 'Booking unavailable.');
            $result = $operation($r);
            if (!$this->db->transStatus() || !$this->db->transCommit()) throw new RuntimeException('Commit failed.');
            return $result;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function start(int $rental, int $owner, string $method): int
    {
        $this->require(isset($this->gateway->methods()[$method]), 'Choose an available payment method.');
        return $this->locked($rental, function ($r) use ($owner,$method) {
            $this->require((int)$r['user_id']===$owner && self::payable($r), 'This booking is unavailable for payment.');
            $existing = $this->db->table('payments')->where('active_rental',$r['id'])->get()->getRowArray();
            if ($existing) {
                $this->require($existing['status']==='pending' && $existing['environment']===$this->gateway->mode && $existing['provider']===(StripeCheckout::simulated()?'simulated':'stripe'),
                    'Payment has already been started or completed.');
                return (int)$existing['id'];
            }
            $lines = $this->db->query('SELECT SUM(quantity*daily_rate*CAST(? AS UNSIGNED)) total FROM rental_items WHERE rental_id=?',
                [$r['rental_days'],$r['id']])->getRowArray();
            $this->require($lines['total']===$r['total_amount'] && $r['total_amount']>0 && $r['total_amount']<1000000,
                'Please contact the rental team to check the booking amount.');
            if (!$r['payment_due_at']) {
                $this->db->query('UPDATE rentals SET payment_due_at=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id=?',[$r['id']]);
            }
            $this->db->table('payments')->insert(['rental_id'=>$r['id'],'transaction_reference'=>'PG-'.bin2hex(random_bytes(12)),
                'amount'=>$r['total_amount'],'payment_method'=>$method,'provider'=>StripeCheckout::simulated()?'simulated':'stripe','environment'=>$this->gateway->mode]);
            return (int)$this->db->insertID();
        });
    }

    private function payment(int $id): array
    {
        $p = $this->db->query("SELECT p.*,r.rental_code,r.status rental_status,r.payment_due_at
            FROM payments p JOIN rentals r ON r.id=p.rental_id WHERE p.id=?",[$id])->getRowArray();
        $this->require($p && $p['provider']===(StripeCheckout::simulated()?'simulated':'stripe') && $p['environment']===$this->gateway->mode,
            'This transaction is unavailable in the current payment environment.');
        return $p;
    }

    // Return a hosted URL only for a still-open, verified session.
    public function sync(int $id, bool $close=false, ?string $eventSession=null): ?string
    {
        $p = $this->payment($id);
        if ($p['status']!=='pending') return null;
        $this->db->table('payments')->where('id',$id)->update(['checked_at'=>date('Y-m-d H:i:s')]);
        if (StripeCheckout::simulated()) {
            $this->locked($p['rental_id'], function($r) use ($p,$close) {
                $current = $this->payment($p['id']);
                if ($current['status'] !== 'pending') return;
                if ($close || !self::payable($r)) {
                    $this->db->table('payments')->where('id',$p['id'])->update(['status'=>'failed']);
                    return;
                }
                $this->require($p['amount']===$r['total_amount']);
                $this->db->table('payments')->where('id',$p['id'])->update([
                    'status'=>'paid','paid_at'=>date('Y-m-d H:i:s'),'intent_id'=>'sim_'.$p['transaction_reference']]);
                $this->db->table('rentals')->where('id',$r['id'])->update(['payment_due_at'=>null]);
            });
            return null;
        }
        $session = $p['session_id'] ?? $eventSession;
        if (!$session) {
            // Never create a second session after the provider's idempotency window.
            $this->require(strtotime($p['created_at'])>time()-82800, 'Contact support to reconcile this transaction.');
            $created = $this->gateway->create($p);
            if (isset($created['rejected'])) {
                $this->db->table('payments')->where(['id'=>$id,'status'=>'pending','session_id'=>null])->update(['status'=>'failed']);
                return null;
            }
            $session = $created['id'];
            $this->db->table('payments')->where(['id'=>$id,'status'=>'pending','session_id'=>null])->update(['session_id'=>$session]);
        }
        $s = $this->gateway->session($session);
        $this->require($s['id']===$session && ($s['mode']??null)==='payment'
            && ($s['livemode']??null)===($p['environment']==='live')
            && ($s['amount_total']??null)===StripeCheckout::cents($p) && ($s['currency']??null)==='myr'
            && ($s['client_reference_id']??null)===$p['transaction_reference']
            && ($s['payment_method_types']??[])===[$p['payment_method']]);
        $this->db->table('payments')->where(['id'=>$id,'session_id'=>null])->update(['session_id'=>$session]);
        $p = $this->payment($id);
        $this->require($p['session_id']===$session);
        if ($p['status']!=='pending') return null;
        if ($s['status']==='open') {
            if ($close || $p['rental_status']!=='confirmed' || $p['payment_due_at']<=date('Y-m-d H:i:s')) {
                $this->gateway->expire($p);
                $this->db->table('payments')->where(['id'=>$id,'status'=>'pending'])->update(['status'=>'failed']);
                return null;
            }
            $this->require(str_starts_with($s['url']??'', 'https://checkout.stripe.com/'));
            return $s['url'];
        }
        $intent = $s['payment_intent'] ?? [];
        if ($s['payment_status']==='paid') {
            $charge = $intent['latest_charge'] ?? [];
            $this->require($s['status']==='complete' && ($intent['status']??'')==='succeeded'
                && ($intent['amount_received']??null)===$s['amount_total'] && ($intent['currency']??'')==='myr'
                && ($intent['metadata']['reference']??'')===$p['transaction_reference']
                && ($charge['paid']??false) && ($charge['captured']??false)
                && ($charge['payment_method_details']['type']??'')===$p['payment_method']
                && is_int($charge['created']??null) && !empty($intent['id']));
            $this->locked($p['rental_id'], function($r) use ($p,$intent,$charge) {
                $this->require($p['amount']===$r['total_amount']);
                $this->db->table('payments')->where(['id'=>$p['id'],'status'=>'pending'])->update([
                    'status'=>'paid','paid_at'=>date('Y-m-d H:i:s',$charge['created']),'intent_id'=>$intent['id']]);
                if ($this->db->affectedRows()!==1) return;
                // Late funds remain auditable and refundable, but never reclaim released stock.
                if ($r['status']==='confirmed' && !self::payable($r)) {
                    $this->db->query("UPDATE rentals SET status='cancelled',cancelled_at=NOW(),
                        remarks=CONCAT_WS(CHAR(10),remarks,'Payment verified after deadline') WHERE id=?",[$r['id']]);
                }
                $this->db->table('rentals')->where('id',$r['id'])->update(['payment_due_at'=>null]);
            });
        } elseif ($s['status']==='expired' || ($s['status']==='complete'
            && in_array($intent['status']??'', ['canceled','requires_payment_method'], true))) {
            $this->db->table('payments')->where(['id'=>$id,'status'=>'pending'])->update(['status'=>'failed']);
        }
        return null;
    }

    public function refund(int $id, int $admin): void
    {
        $p = $this->payment($id);
        $this->locked($p['rental_id'], function($r) use ($id,$admin) {
            $this->require($this->db->table('users')->where(['id'=>$admin,'role'=>'admin'])->countAllResults()===1);
            $p = $this->payment($id);
            $this->require($r['status']==='cancelled' && $p['status']==='paid'
                && !$this->db->table('payment_refunds')->where('active_payment',$id)->countAllResults(),
                'Only cancelled, paid bookings without an active refund can be refunded.');
            $reference = 'RF-'.bin2hex(random_bytes(12));
            $refund = ['payment_id'=>$id,'administrator_id'=>$admin,'reference'=>$reference];
            if (StripeCheckout::simulated()) {
                // No external gateway: commit the audit entry and refund together.
                $refund += ['provider_id'=>'sim_'.$reference,'status'=>'succeeded'];
                $this->db->table('payment_refunds')->insert($refund);
                $this->db->table('payments')->where(['id'=>$id,'status'=>'paid'])->update(['status'=>'refunded']);
                $this->require($this->db->affectedRows()===1);
            } else {
                $this->db->table('payment_refunds')->insert($refund);
            }
        });
        if (!StripeCheckout::simulated()) $this->syncRefund($id);
    }

    public function syncRefund(int $id): void
    {
        $p = $this->payment($id);
        $f = $this->db->table('payment_refunds')->where(['active_payment'=>$id,'status'=>'pending'])->get()->getRowArray();
        if (!$f || $p['status']!=='paid') return;
        $this->db->table('payments')->where('id',$id)->update(['checked_at'=>date('Y-m-d H:i:s')]);
        if (StripeCheckout::simulated()) {
            $this->locked($p['rental_id'], function() use ($f,$id) {
                $this->db->table('payment_refunds')->where(['id'=>$f['id'],'status'=>'pending'])
                    ->update(['provider_id'=>'sim_'.$f['reference'],'status'=>'succeeded']);
                if ($this->db->affectedRows()===1) {
                    $this->db->table('payments')->where(['id'=>$id,'status'=>'paid'])->update(['status'=>'refunded']);
                    $this->require($this->db->affectedRows()===1);
                }
            });
            return;
        }
        // Do not resubmit an uncertain refund after provider idempotency retention.
        $this->require($f['provider_id'] || strtotime($f['created_at'])>time()-82800,
            'Verify this refund with the payment provider before continuing.');
        $result = $this->gateway->refund($p,$f);
        $this->require(($result['payment_intent']??null)===$p['intent_id']
            && ($result['metadata']['reference']??null)===$f['reference']
            && ($result['amount']??null)===StripeCheckout::cents($p) && ($result['currency']??null)==='myr'
            && (!$f['provider_id'] || $f['provider_id']===$result['id']));
        $status = match ($result['status']) {
            'succeeded'=>'succeeded','failed','canceled'=>'failed',default=>'pending',
        };
        $this->locked($p['rental_id'], function() use ($f,$status,$result,$id) {
            $this->db->table('payment_refunds')->where(['id'=>$f['id'],'status'=>'pending'])
                ->update(['provider_id'=>$result['id'],'status'=>$status]);
            if ($this->db->affectedRows()===1 && $status==='succeeded') {
                $this->db->table('payments')->where(['id'=>$id,'status'=>'paid'])->update(['status'=>'refunded']);
                $this->require($this->db->affectedRows()===1);
            }
        });
    }
}
