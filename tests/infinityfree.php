<?php
// Integration tests against an explicitly disposable database; no real money or network gateway.
use App\Libraries\PaymentService;
use App\Libraries\RentalService;
use App\Libraries\StripeCheckout;

define('FCPATH', dirname(__DIR__).'/public/');
define('ENVIRONMENT','production');
require FCPATH.'../app/Config/Paths.php';
$paths=new Config\Paths();
require $paths->systemDirectory.'/Boot.php';
CodeIgniter\Boot::bootConsole($paths);
date_default_timezone_set('Asia/Kuala_Lumpur');
$config=config('Database')->default;
if (getenv('PGR_ISOLATED')!=='yes' || $config['hostname']!=='127.0.0.1' || $config['database']!=='pgr_sim_test') {
    fwrite(STDERR,"Requires a disposable local pgr_sim_test and PGR_ISOLATED=yes.\n");
    exit(1);
}
function check(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function reject(callable $operation,string $message): void {
    try { $operation(); } catch (DomainException $e) { check(true,$message); return; }
    throw new RuntimeException("Expected rejection: $message");
}
$app=config('App');
$app->baseURL='https://peakgear.example/';
$app->forceGlobalSecureRequests=true;
config('Cookie')->secure=true;
$_ENV['PAYMENTS_MODE']='simulated';
check(StripeCheckout::simulated(),'public HTTPS production simulation is enabled');
check((new StripeCheckout())->methods()===['card'=>'Debit or credit card'],'simulated checkout method available');
$app->forceGlobalSecureRequests=false;
check(!StripeCheckout::simulated() && !(new StripeCheckout())->methods(),'insecure production simulation denied');
$app->forceGlobalSecureRequests=true;
$_ENV['PAYMENTS_MODE']='live';
check(!(new StripeCheckout())->methods(),'live transactions disabled');
$_ENV['PAYMENTS_MODE']='simulated';
check(!\App\Controllers\DangerZone::maintenanceEnabled(),'public simulated cleanup protected by default');
$pdf=new \Dompdf\Dompdf(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'tempDir'=>WRITEPATH.'pdf']);
$pdf->loadHtml('<h1>PeakGear receipt</h1><p>Simulated payment RM 12.30</p>');
$pdf->render();
check(str_starts_with($pdf->output(),'%PDF-'),'Dompdf generates a PDF under PHP 8.4');
$db=db_connect();
$db->query("SET SESSION time_zone = '+08:00'");
$tag=bin2hex(random_bytes(5));
foreach (['hiker','admin','hiker'] as $number=>$role) {
    $db->table('users')->insert(['name'=>'QA synthetic','email'=>$tag.$number.'@example.invalid','password'=>password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),'role'=>$role]);
    $ids[]=(int)$db->insertID();
}
[$hiker,$admin,$other]=$ids;
$db->table('equipment_items')->insert(['item_code'=>$tag,'name'=>'QA tent','category'=>'Camping Tents','daily_rate'=>'12.30','total_stock'=>4]);
$gear=(int)$db->insertID();
$rental=new RentalService();
$payment=new PaymentService();
$today=date('Y-m-d');
$book=fn()=>$rental->run('book',[$hiker,$today,$today,[['equipment_id'=>$gear,'quantity'=>1]]]);
$row=fn($id)=>$db->table('payments')->where('id',$id)->get()->getRowArray();
$id=$book();
reject(fn()=>$rental->run('collect',[$id,$admin]),'unpaid collection rejected');
reject(fn()=>$payment->start($id,$other,'card'),'cross-account payment denied');
$p=$payment->start($id,$hiker,'card');
check($payment->start($id,$hiker,'card')===$p,'duplicate pending payment reuses transaction');
$payment->sync($p);
check($row($p)['status']==='paid' && $row($p)['provider']==='simulated' && $row($p)['amount']==='12.30','simulated payment verified with stored amount');
$payment->sync($p);
check($db->table('payments')->where('rental_id',$id)->countAllResults()===1,'replayed settlement remains idempotent');
$rental->run('collect',[$id,$admin]);
$rental->run('inspect',[$id,$admin,[$gear=>['damaged_qty'=>1,'notes'=>'QA']]]);
check($db->table('rentals')->where('id',$id)->get()->getRow()->status==='returned','collection and inspection complete');
check((int)$db->table('equipment_items')->where('id',$gear)->get()->getRow()->damaged_stock===1,'damage updates inventory');
$rental->run('adjust',[$gear,$admin,'repaired',1,'QA repair']);
$id=$book();
$p=$payment->start($id,$hiker,'card');
$payment->sync($p);
$rental->run('cancel',[$id,$hiker]);
reject(fn()=>$payment->refund($p,$hiker),'non-administrator refund denied');
$payment->refund($p,$admin);
check($row($p)['status']==='refunded' && $db->table('payment_refunds')->where(['payment_id'=>$p,'status'=>'succeeded'])->countAllResults()===1,'atomic simulated full refund and audit record');
reject(fn()=>$payment->refund($p,$admin),'duplicate refund denied');
$id=$book();
$p=$payment->start($id,$hiker,'card');
$db->query('UPDATE rentals SET payment_due_at=NOW()-INTERVAL 1 SECOND WHERE id=?',[$id]);
PaymentService::releaseExpired();
check($row($p)['status']==='failed' && $db->table('rentals')->where('id',$id)->get()->getRow()->status==='cancelled','expired simulated payment and reservation reconciled without cron');
check(\App\Libraries\Reports::query('rental_report')->where('id',$id)->get()->getRowArray()['net_revenue']==0,'failed simulated transaction has zero net revenue');
foreach (['rental_report','payment_report','inventory_report','stock_adjustment_report','rental_details','dashboard_summary'] as $name) {
    \App\Libraries\Reports::query($name)->limit(1)->get()->getResultArray();
    check(true,"report query: $name");
}
