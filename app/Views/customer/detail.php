<?php
$admin = session('role') === 'admin';
$list = $admin ? '/management/rentals' : '/bookings';
$base = $list.'/'.$r['id'];
$inWindow = $r['pickup_date'] <= date('Y-m-d') && date('Y-m-d') <= $r['return_due_date'];
?>
<main class="page-wrap">
<a href="<?=$list?>">← All bookings</a>
<h1><?=esc($title)?></h1>
<?php if (!empty($confirmed)): ?>
<p>Your equipment is reserved. Save your slip for collection. No online payment was taken.</p>
<?php endif ?>
<div class="basket">
<section class="panel">
<span class="eyebrow"><?=esc(str_replace('_',' ',$r['status']))?></span>
<h2 class="h4"><?=esc($r['rental_code'])?></h2>
<p><?=esc($r['customer_name'])?> · <?=esc($r['customer_email'])?> · <?=esc($r['customer_phone']??'')?></p>
<p>Pickup <?=esc($r['pickup_date'])?> · Due <?=esc($r['return_due_date'])?> · <?=$r['rental_days']?> billable day(s)</p>
<?php foreach ($rows as $row): ?>
<div class="py-3 border-top">
<h3 class="h5"><?=esc($row['equipment_name'])?></h3>
<div class="d-flex flex-wrap justify-content-between gap-2">
<span><?=$row['quantity']?> × RM <?=esc($row['daily_rate'])?> / day</span>
<strong>RM <?=esc($row['subtotal'])?></strong>
</div>
<?php if ($r['status']==='returned'): ?>
<p><?=$row['returned_qty']?> returned · <?=$row['damaged_qty']?> damaged<br><?=esc($row['inspection_notes']??'')?></p>
<?php endif ?>
</div>
<?php endforeach ?>
<h3 class="border-top pt-3 mb-4">Total RM <?=esc($r['total_amount'])?></h3>
<a class="btn btn-green" href="<?=$base?>/pdf">Download rental slip (PDF)</a>
</section>
<aside class="panel mt-3 mt-md-0">
<h2 class="h4">Rental timeline</h2>
<?php foreach (['created_at'=>'Booked','actual_pickup_date'=>'Collected','actual_return_date'=>'Returned','cancelled_at'=>'Cancelled'] as $field=>$event): ?>
<?php if ($r[$field]): ?><p><strong><?=$event?></strong> · <?=esc($r[$field])?></p><?php endif; endforeach ?>
<?php if ($r['status']==='confirmed'): ?>
<p><?=$admin ? 'Verify the booking and physical stock before collection.' : 'Confirm arrangements with staff and bring your slip during the rental period.'?></p>
<?php if (!$admin || $inWindow): ?>
<form method="post" action="<?=$base?>/<?=$admin?'collect':'cancel'?>" data-confirm="<?=$admin?'Confirm equipment collection?':'Cancel this booking?'?>">
<?=csrf_field()?><button class="btn btn-outline-green"><?=$admin?'Record collection':'Cancel booking'?></button></form>
<?php else: ?><p>Outside the collection period.</p><?php endif ?>
<?php elseif ($r['status']==='picked_up'): ?>
<p>Return all items together for inspection by <?=esc($r['return_due_date'])?>. <?=$r['is_overdue']==='Yes'?'Overdue. Please return promptly.':''?></p>
<?php endif ?>
</aside></div>
<?php if ($admin && $r['status']==='picked_up'): ?>
<form class="panel mt-4" method="post" action="<?=$base?>/return" data-confirm="Complete the return for all items?">
<?=csrf_field()?><h2 class="h4">Return inspection</h2>
<?php foreach ($rows as $row): ?>
<fieldset class="filters">
<legend class="h6"><?=esc($row['equipment_name'])?> · Returning all <?=$row['quantity']?> units</legend>
<label>Damaged units<input name="items[<?=$row['equipment_id']?>][damaged_qty]" type="number" class="form-control" min="0" max="<?=$row['quantity']?>" value="0" required></label>
<label>Inspection notes<input class="form-control" maxlength="1000" name="items[<?=$row['equipment_id']?>][notes]"></label>
</fieldset>
<?php endforeach ?>
<button class="btn btn-green">Complete return</button></form>
<?php endif ?>
</main>
