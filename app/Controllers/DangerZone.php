<?php
namespace App\Controllers;

class DangerZone extends Site
{
    private const URL = 'management/danger-zone';
    private const CATEGORIES = ['bookings'=>'Bookings','payments'=>'Payments','hikers'=>'Hikers','equipment'=>'Equipment','adjustments'=>'Stock Adjustments'];
    public static function maintenanceEnabled(): bool
    {
        return \App\Libraries\StripeCheckout::simulated()
            && (ENVIRONMENT === 'development' || env('ALLOW_SIMULATED_CLEANUP', false) === true);
    }
    private function categories(): array { return self::CATEGORIES; }
    private function fail(string $message)
    {
        return redirect()->to(base_url(self::URL))->with('error',$message);
    }
    private function records($db, string $scope): array
    {
        if (in_array($scope,['bookings','collections','returns','inspections','demo','reset','history'],true)) {
            $sql = "SELECT id,rental_code AS label,status AS detail FROM rentals WHERE 1=1";
            if ($scope==='collections') $sql .= " AND actual_pickup_date IS NOT NULL";
            if (in_array($scope,['returns','inspections'],true)) $sql .= " AND actual_return_date IS NOT NULL";
            if ($scope==='demo') $sql .= " AND rental_code REGEXP '^PGDEMO-[0-9]+$'";
        } elseif ($scope==='payments') {
            $sql = "SELECT p.id,p.transaction_reference AS label, CONCAT(r.rental_code,' / RM ',p.amount,' / ',p.status) AS detail FROM payments p JOIN rentals r ON r.id=p.rental_id WHERE p.environment='test' AND p.provider='simulated'";
        } elseif ($scope==='hikers') {
            $sql = "SELECT u.id,u.name AS label,u.email AS detail FROM users u WHERE u.role='hiker'";
        } elseif ($scope==='equipment') {
            $sql = "SELECT e.id,e.name AS label,e.item_code AS detail FROM equipment_items e";
        } elseif ($scope==='lines') {
            $sql="SELECT i.id, CONCAT(r.rental_code,' / ',e.item_code) AS label, CONCAT(e.name,' × ',i.quantity) AS detail FROM rental_items i JOIN rentals r ON r.id=i.rental_id JOIN equipment_items e ON e.id=i.equipment_id";
        } elseif ($scope==='adjustments') {
            $sql="SELECT s.id, CONCAT(e.item_code,' / ',s.id) AS label, CONCAT(s.adjustment_type,' × ',s.quantity) AS detail FROM stock_adjustments s JOIN equipment_items e ON e.id=s.equipment_id";
        } else throw new \DomainException('Invalid record category.');
        return $db->query($sql.' ORDER BY 1')->getResultArray();
    }
    private ?array $tableNames = null;
    private ?array $availableRecords = null;
    private function plan($db, string $scope, array $ids, bool $clear=false): array
    {
        if (!isset(self::CATEGORIES[$scope]) && !in_array($scope,['reset','history'],true)) throw new \DomainException('Invalid category.');
        // Keep unknown financial dependencies protected.
        $tables = $this->tableNames ??= $db->listTables();
        foreach ($tables as $table) {
            if (in_array($table, ['payments','payment_refunds'], true)) continue;
            if (preg_match('/payment|transaction|invoice|refund/i',$table)) throw new \DomainException('Financial records detected. A retention policy is required before deletion.');
        }
        $available = array_map('strval',array_column($this->availableRecords ?? $this->records($db,$scope),'id'));
        if ($clear && !in_array($scope,['reset','history'],true)) $ids=$available;
        $ids=array_values(array_unique($ids)); sort($ids,SORT_STRING);
        if (!in_array($scope,['reset','history'],true) && (!$ids || (!$clear && count($ids)>500) || array_diff($ids,$available))) throw new \DomainException('No records selected, selection changed, or selected batch exceeds 500 records.');
        $keys=static function($builder): array {
            $result=array_map('strval',array_column($builder->select('id')->get()->getResultArray(),'id'));
            sort($result,SORT_STRING); return $result;
        };
        $rentals=[]; $users=[]; $equipment=[]; $adjustments=[]; $payments=[];
        if ($scope==='history') {
            if (!self::maintenanceEnabled()) throw new \DomainException('History cleanup requires explicitly enabled simulated-record maintenance.');
            $rentals=$keys($db->table('rentals'));
        } elseif ($scope==='reset') {
            $rentals=$keys($db->table('rentals'));
            $users=$keys($db->table('users')->where('role','hiker'));
            $equipment=$keys($db->table('equipment_items'));
            $adjustments=$keys($db->table('stock_adjustments'));
        } elseif ($scope==='hikers') {
            $users=$ids;
            $rentals=$keys($db->table('rentals')->groupStart()->whereIn('user_id',$ids)->orWhereIn('collected_by',$ids)->orWhereIn('returned_by',$ids)->groupEnd());
            $adjustments=$keys($db->table('stock_adjustments')->whereIn('admin_id',$ids));
            if ($rentals || $adjustments) throw new \DomainException('Remove linked history explicitly before deleting hikers.');
        } elseif ($scope==='equipment') {
            $equipment=$ids;
            $rentals=array_values(array_unique(array_map('strval',array_column($db->table('rental_items')->select('rental_id')->whereIn('equipment_id',$ids)->get()->getResultArray(),'rental_id'))));
            sort($rentals,SORT_STRING);
            $adjustments=$keys($db->table('stock_adjustments')->whereIn('equipment_id',$ids));
            if ($rentals || $adjustments) throw new \DomainException('Remove linked rental and adjustment history explicitly before deleting equipment.');
        } elseif ($scope==='payments') {
            $payments=$ids;
            if ($db->table('payments p')->join('rentals r','r.id=p.rental_id')->whereIn('p.id',$ids)->where('r.status','picked_up')->countAllResults()) throw new \DomainException('Return active rentals before deleting their payments.');
        } elseif ($scope==='adjustments') {
            throw new \DomainException('Protected: inventory adjustment history. Use a corrective stock adjustment instead.');
        } elseif ($scope==='lines') {
            $rentals=array_values(array_unique(array_map('strval',array_column($db->table('rental_items')->select('rental_id')->whereIn('id',$ids)->get()->getResultArray(),'rental_id'))));
            sort($rentals,SORT_STRING);
        } else $rentals=$ids;
        // Never release physical stock by deleting a collected rental.
        if ($rentals && $db->table('rentals')->whereIn('id',$rentals)->where('status','picked_up')->countAllResults()) {
            throw new \DomainException('Return and inspect all collected equipment before deleting these records.');
        }
        if (!self::maintenanceEnabled()) {
            if ($scope==='reset') throw new \DomainException('Full reset is available only when simulated-record maintenance is enabled.');
            if ($rentals && $db->table('rentals')->whereIn('id',$rentals)->whereNotIn('status',['cancelled'])->countAllResults()) {
                throw new \DomainException('Only cancelled bookings may be permanently deleted while simulated-record maintenance is disabled.');
            }
            if ($adjustments) throw new \DomainException('Stock adjustment history is protected while simulated-record maintenance is disabled.');
        }
        if ($rentals) {
            $payments=$keys($db->table('payments')->whereIn('rental_id',$rentals));
        }
        if ($payments && (!self::maintenanceEnabled() ||
            $db->table('payments')->whereIn('id',$payments)->groupStart()->where('environment !=','test')->orWhere('provider !=','simulated')->groupEnd()->countAllResults())) {
            throw new \DomainException('Payment history is protected unless simulated-record maintenance is enabled; non-simulated records are always protected.');
        }
        if ($scope==='payments' && $payments && $db->table('payments p')->join('rentals r','r.id=p.rental_id')->whereIn('p.id',$payments)->where('r.status','returned')->countAllResults()) {
            throw new \DomainException('Delete the completed booking together with its payment history instead of deleting its payment alone.');
        }
        $refunds=$payments?$keys($db->table('payment_refunds')->whereIn('payment_id',$payments)):[];
        $lines=$rentals?$keys($db->table('rental_items')->whereIn('rental_id',$rentals)):[];
        $plan=array_filter(['payment_refunds'=>$refunds,'payments'=>$payments,'rental_items'=>$lines,'rentals'=>$rentals,'stock_adjustments'=>$adjustments,'equipment_items'=>$equipment,'users'=>$users]);
        if (array_sum(array_map('count',$plan))>5000) throw new \DomainException('This operation exceeds the 5,000 linked-record safety limit. Use smaller batches.');
        if (!$plan) throw new \DomainException('No records to delete.');
        return $plan;
    }
    public function index()
    {
        if (queryValue('dismiss')==='1') {
            session()->remove('danger_review');
            return redirect()->to(base_url(self::URL).'?'.http_build_query(['scope'=>queryValue('scope')]));
        }
        $scope=queryValue('scope');
        $categories=$this->categories();
        if (!isset($categories[$scope])) $scope='bookings';
        $db=db_connect(); $rows=$this->records($db,$scope);
        $this->availableRecords = $rows;
        $total=count($rows);
        // Evaluate eligibility using the same policy as the deletion preview.
        foreach ($rows as &$row) {
            try { $this->plan($db,$scope,[(string)$row['id']]); $row['eligible']=true; $row['reason']=''; }
            catch (\DomainException $e) { $row['eligible']=false; $row['reason']=$e->getMessage(); }
        }
        unset($row);
        $eligibleCount=count(array_filter($rows,static fn($r)=>$r['eligible']));
        $eligibility=queryValue('eligibility');
        if (in_array($eligibility,['eligible','protected'],true)) $rows=array_values(array_filter($rows,static fn($r)=>$r['eligible']===($eligibility==='eligible')));
        $order=queryValue('order');
        if (in_array($order,['label','detail'],true)) {
            $dir=queryValue('dir')==='desc'?-1:1;
            usort($rows,static fn($a,$b)=>$dir*strnatcasecmp($a[$order],$b[$order]) ?: ((int)$a['id']<=>(int)$b['id']));
        }
        $q=mb_substr(queryValue('q'),0,150);
        if ($q!=='') $rows=array_values(array_filter($rows,static fn($r)=>mb_stripos($r['label'].' '.$r['detail'],$q)!==false));
        $eligibleIds=array_values(array_map('strval',array_column(array_filter($rows,static fn($r)=>$r['eligible']),'id')));
        $count=count($rows); $page=max(1,min((int)ceil($count/25),max(1,(int)queryValue('page'))));
        $rows=array_slice($rows,($page-1)*25,25);
        $review=session('danger_review');
        if ($review && $review['expires']<time()) {session()->remove('danger_review'); $review=null;}
        return $this->page('Danger Zone','management/danger_zone',compact('scope','rows','q','count','page','review','categories','total','eligibleCount','eligibility','eligibleIds'));
    }
    public function preview()
    {
        session()->remove('danger_review');
        $scope=$this->request->getPost('scope');
        $ids=$this->request->getPost('selected')??[];
        $mode=$this->request->getPost('mode')??'selected';
        if (!in_array($mode,['selected','clear','reset','history'],true)) return $this->fail('Invalid operation.');
        if (in_array($mode,['reset','history'],true)) $scope=$mode;
        elseif (in_array($scope,['reset','history'],true)) return $this->fail('Invalid operation.');
        $clear=$mode!=='selected';
        if (!is_string($scope)||!is_array($ids)||count($ids)>500) return $this->fail('Invalid selection.');
        foreach ($ids as $id) if (!is_string($id)||!preg_match('/^[1-9][0-9]{0,17}$/D',$id)) return $this->fail('Invalid record identifier.');
        try {
            $db=db_connect();
            if ($mode==='clear') {
                $ids=[];
                $this->availableRecords = $this->records($db,$scope);
                foreach ($this->availableRecords as $row) {
                    try { $this->plan($db,$scope,[(string)$row['id']]); $ids[]=(string)$row['id']; }
                    catch (\DomainException $e) {}
                }
                $clear=false;
            }
            $plan=$this->plan($db,$scope,$ids,$clear);
            session()->set('danger_review',['scope'=>$scope,'clear'=>$clear,'mode'=>$mode,'ids'=>$ids,'plan'=>$plan,'token'=>bin2hex(random_bytes(32)),'expires'=>time()+300,'actor'=>(string)session('uid')]);
            return redirect()->to(base_url(self::URL).'?scope='.$scope);
        } catch (\DomainException $e) {return $this->fail($e->getMessage());}
        catch (\Throwable $e) {return $this->fail('Unable to prepare deletion. No records changed.');}
    }
    private function audit(array $entry): void
    {
        $line=json_encode(['time'=>gmdate('c')]+$entry,JSON_THROW_ON_ERROR)."\n";
        $path=WRITEPATH.'logs/danger-zone-audit-'.gmdate('Y-m-d').'.jsonl';
        $file=fopen($path,'ab');
        if (!$file) throw new \RuntimeException('Audit unavailable.');
        try {
            if (!flock($file,LOCK_EX) || fstat($file)['size']+strlen($line)>9000000
                || fwrite($file,$line)!==strlen($line) || !fflush($file)) {
                throw new \RuntimeException('Audit unavailable or daily file limit reached.');
            }
        } finally {
            fclose($file);
        }
    }
    public function delete()
    {
        $review=session('danger_review'); session()->remove('danger_review');
        $token=$this->request->getPost('token'); $password=$this->request->getPost('password');
        if (!$review||$review['expires']<time()||$review['actor']!==(string)session('uid')||!is_string($token)||!hash_equals($review['token'],$token)||$this->request->getPost('confirm')!=='DELETE') return $this->fail('Confirmation expired or incorrect. Review the records again.');
        if (!service('throttler')->check('danger_'.hash('sha256',(string)session('uid')),5,60)) return $this->fail('Too many attempts. Wait one minute.');
        $db=db_connect(); $actor=$db->table('users')->where(['id'=>session('uid'),'role'=>'admin'])->get()->getRowArray();
        if (!$actor||!is_string($password)||strlen($password)>72||!password_verify($password,$actor['password'])) return $this->fail('Administrator password is incorrect.');
        $event=['actor'=>(string)$actor['id'],'operation'=>$review['scope'],'request'=>hash('sha256',$token),'records'=>$review['plan']];
        $started=false; $committed=false;
        try {
            $db->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            if (!$db->transException(true)->transBegin()) throw new \RuntimeException();
            $started=true;
            // Match the rental service lock order; FK checks remain enabled.
            $db->query('SELECT id FROM equipment_items ORDER BY id FOR UPDATE')->getResultArray();
            $db->query('SELECT id FROM rentals ORDER BY id FOR UPDATE')->getResultArray();
            $db->query('SELECT id FROM users ORDER BY id FOR UPDATE')->getResultArray();
            $plan=$this->plan($db,$review['scope'],$review['ids'],$review['clear']??false);
            if ($plan!==$review['plan']) throw new \DomainException('Records changed. Review the updated selection.');
            $this->audit($event+['outcome'=>'intent']);
            foreach ($plan as $table=>$ids) {
                foreach (array_chunk($ids,500) as $batch) {
                    if (!$db->table($table)->whereIn('id',$batch)->delete()||$db->affectedRows()!==count($batch)) throw new \RuntimeException();
                }
            }
            if (!$db->transStatus()||!$db->transCommit()) throw new \RuntimeException();
            $committed=true;
            $this->audit($event+['outcome'=>'committed']);
            return redirect()->to(base_url(self::URL))->with('notice',array_sum(array_map('count',$plan)).' records permanently deleted.');
        } catch (\Throwable $e) {
            if ($started&&!$committed) $db->transRollback();
            try {$this->audit($event+['outcome'=>$committed?'committed_audit_warning':'failed']);} catch (\Throwable $ignored) {}
            return $this->fail($committed?'Deletion committed, but audit completion could not be written. Contact the system administrator.':($e instanceof \DomainException?$e->getMessage():'Deletion could not be confirmed. Refresh and check records before retrying.'));
        }
    }
}
