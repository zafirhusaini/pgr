<?php
// Only run on a disposable local copy imported from database/peakgear.sql.
use App\Libraries\RentalService;

define('FCPATH', dirname(__DIR__) . '/public/');
define('ENVIRONMENT', 'production');
require FCPATH . '../app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootConsole($paths);
date_default_timezone_set('Asia/Kuala_Lumpur');
$config = config('Database')->default;
if ($config['hostname'] !== '127.0.0.1' || $config['database'] !== 'pgr_test' || getenv('PGR_ISOLATED') !== 'yes') {
    exit("Requires PGR_ISOLATED=yes and dedicated local pgr_test database.\n");
}
$db = db_connect();
$service = new RentalService();
function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
}
function reject(callable $action): void
{
    try {
        $action();
    } catch (DomainException $e) {
        echo 'Rejected as expected: '.$e->getMessage()."\n";
        return;
    }
    throw new RuntimeException('Expected rejection');
}
$tag = bin2hex(random_bytes(6));
foreach (['hiker','admin'] as $role) {
    $db->table('users')->insert(['name'=>'Test','email'=>"$tag.$role@example.invalid",'role'=>$role,'password'=>'!']);
    $actors[$role] = $db->insertID();
}
$user = $actors['hiker'];
$admin = $actors['admin'];
$db->table('equipment_items')->insert(['item_code'=>$tag,'category'=>'Camping Tents','name'=>'Test gear','total_stock'=>4,'daily_rate'=>'1.23']);
$id = $db->insertID();
$item = fn () => $db->table('equipment_items')->where('id', $id)->get()->getRowArray();
$today = date('Y-m-d');
$next = date('Y-m-d', strtotime('+1 day'));
$end = date('Y-m-d', strtotime('+3 days'));
$book = fn ($a,$b,$n) => $service->run('book', [$user,$a,$b,[['equipment_id'=>$id,'quantity'=>$n]]]);
$r = $book($today,$today,3);
$line = $db->table('rentals')->where('id',$r)->get()->getRowArray();
check($line['rental_days']==1 && $line['total_amount']==='3.69','same-day charge');
$future = $book($next,$end,2);
check($db->table('rentals')->where('id',$future)->get()->getRow()->total_amount==='4.92','two charged days');
check($service->available($item(),$today,$end)===1,'peak of disjoint bookings');
reject(fn () => $book($end,$end,3));
reject(fn () => $book($next,$today,1));
check($db->table('rentals')->where('user_id',$user)->countAllResults()===2,'rollback');
reject(fn () => $service->run('collect',[$future,$admin]));
$service->run('cancel',[$future,$user]);
$service->run('adjust',[$id,$admin,'company_hold',1,'test']);
reject(fn () => $service->run('adjust',[$id,$admin,'company_hold',1,'test']));
$service->run('collect',[$r,$admin]);
reject(fn () => $service->run('cancel',[$r,$user]));
$db->table('rentals')->where('id',$r)->update(['pickup_date'=>'2020-01-01','return_due_date'=>'2020-01-02']);
check($service->available($item(),$next,$end)===0,'overdue units and holds');
reject(fn () => $service->run('inspect',[$r,$admin,[$id=>['damaged_qty'=>4]]]));
$service->run('inspect',[$r,$admin,[$id=>['damaged_qty'=>1]]]);
check($service->available($item(),$today,$end)===2,'damage after return');
$service->run('adjust',[$id,$admin,'repaired',1,'test']);
check($service->available($item(),$today,$end)===3,'repair');
$db->table('equipment_items')->where('id',$id)->update(['is_active'=>0]);
