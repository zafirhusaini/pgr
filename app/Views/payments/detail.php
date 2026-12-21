<?php
$path=$admin?'/management/payments':'/payments';
$url=$path.'/'.intval($p['id']);
$booking=($admin?'/management/rentals/':'/bookings/').intval($p['rental_id']);
$paid=$p['status']==='paid';
$cancelled=$p['rental_status']==='cancelled';
$eligible=$p['rental_status']==='confirmed' && $p['return_due_date']>=date('Y-m-d');
$refundable=$paid && $cancelled && $p['refund_status']!=='pending';
?>
<main class="page-wrap rental-flow payment-page">
<a class="page-back" href="<?=$path?>">← <?=$admin?'Payments':'Payment History'?></a>
<header class="review-heading"><h1><?=$paid && $eligible?'Booking confirmed':'Payment details'?></h1></header>
<?php if ($p['environment']==='test'): ?><p class="small text-muted">No real funds transferred.</p><?php endif ?>
<div class="review-grid">
<section class="panel">
<h2 class="h5">Transaction <?=view('payments/badge',['status'=>$p['status'],'mode'=>$p['environment']])?></h2>
<dl class="payment-data">
<div><dt>Transaction reference</dt><dd><?=esc($p['transaction_reference'])?></dd></div>
<div><dt>Booking reference</dt><dd><a href="<?=$booking?>"><?=esc($p['rental_code'])?></a></dd></div>
<?php if ($admin): ?><div><dt>Hiker</dt><dd><a href="/management/rentals?customer=<?=intval($p['user_id'])?>"><?=esc($p['hiker'])?></a></dd></div><?php endif ?>
<div><dt>Payment method</dt><dd><?=esc(($p['provider']==='simulated'?'Simulated payment':(\App\Models\PaymentModel::METHODS[$p['payment_method']]??$p['payment_method'])))?></dd></div>
<div><dt>Payment date</dt><dd><?=$p['paid_at']?date('j M Y, g:i A',strtotime($p['paid_at'])).' MYT':'—'?></dd></div>
<?php if ($p['refund_status']): ?><div><dt>Refund</dt><dd><?=esc(ucfirst($p['refund_status']))?> · <?=esc($p['refund_date'])?></dd></div><?php endif ?>
</dl>
<?php foreach ($audit as $item): ?><p class="small"><?=esc($item['reference'].' · '.$item['status'].' · '.$item['name'].' · '.$item['created_at'])?></p><?php endforeach ?>
</section>
<aside class="panel review-summary">
<div class="review-total"><span><?=$p['status']==='refunded'?'Amount refunded':'Payment amount'?></span><strong><?=rm_currency($p['amount'])?></strong></div>
<?php if ($cancelled): ?><p>Booking cancelled. <?=$refundable?($admin?'A full refund is due.':'The rental team will review your refund.'):''?></p><?php endif ?>
<?php if ($p['status']==='pending'): ?><p>Payment is awaiting verification. Check the status before trying again.</p>
<?php elseif ($p['status']==='failed'): ?><p>This checkout ended without a successful payment.</p><?php endif ?>
<?php if ($admin && $refundable && !$enabled): ?><p class="alert alert-warning">Refunds are unavailable in the current payment environment.</p><?php endif ?>
<div class="booking-actions">
<?php if ($p['paid_at']): ?><a class="btn btn-green" href="<?=$url?>/receipt">Download receipt (PDF)</a><?php endif ?>
<?php if ($admin && $refundable && $enabled): ?>
<form method="post" data-payment action="<?=$url?>/refund" data-confirm="Refund <?=rm_currency($p['amount'])?> to the original payment method for <?=esc($p['rental_code'])?>?">
<?=csrf_field()?>
<label class="d-flex align-items-start gap-2 my-2 small"><input type="checkbox" required class="form-check-input flex-shrink-0" name="refund_reference" value="<?=esc($p['transaction_reference'])?>">I verified the booking and refund amount.</label>
<button class="btn btn-outline-danger w-100">Issue full refund</button></form>
<?php elseif (!$admin && $eligible && $p['status']==='failed'): ?>
<a class="btn btn-green" href="<?=$booking?>/pay">Retry payment</a>
<?php elseif (!$admin && $p['status']==='pending' && $enabled): ?>
<a class="btn btn-outline-green" href="<?=$url?>/return">Check payment status</a>
<?php if ($eligible): ?>
<form method="post" data-payment action="<?=$booking?>/pay"><?=csrf_field()?><input type="hidden" name="method" value="<?=esc($p['payment_method'])?>"><button class="btn btn-green w-100">Continue payment</button></form>
<form method="post" data-payment action="<?=$url?>/close" data-confirm="Close this payment session to choose a different method?"><?=csrf_field()?><button class="btn btn-outline-green w-100">Change payment method</button></form>
<?php endif; endif ?>
<a class="btn btn-outline-green" href="<?=$booking?>">View booking</a>
<?php if (!$admin): ?><a class="btn btn-outline-green" href="/">Back to Home</a><?php endif ?>
</div></aside></div></main>
