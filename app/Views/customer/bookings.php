<?php $admin=session('role')==='admin'; ?>
<main class="page-wrap"><h1><?=esc($title)?></h1>
<form class="filters">
<label>Search<input class="form-control" name="q" placeholder="Booking reference" value="<?=esc(queryValue('q'))?>"></label>
<label>Status<select class="form-select" name="status"><option value="">All statuses</option>
<?php foreach (['confirmed','picked_up','returned','cancelled'] as $s): ?>
<option value="<?=$s?>" <?=queryValue('status')===$s?'selected':''?>><?=ucfirst(str_replace('_',' ',$s))?></option>
<?php endforeach ?></select></label>
<?php foreach (['from','until'] as $d): ?><label>Pickup <?=$d?><input type="date" class="form-control" name="<?=$d?>" value="<?=esc(queryValue($d))?>"></label><?php endforeach ?>
<?php if ($admin): ?>
<label><input type="checkbox" name="overdue" value="1" <?=queryValue('overdue')==='1'?'checked':''?>> Overdue only</label>
<?php if (ctype_digit(queryValue('customer'))): ?><input name="customer" type="hidden" value="<?=intval(queryValue('customer'))?>"><?php endif; endif ?>
<button class="btn btn-green">Filter</button><a class="btn" href="<?=$admin?'/management/rentals':'/bookings'?>">Reset</a></form>
<section class="panel">
<?=$admin?view('includes/table',['rows'=>$rows,'columns'=>['rental_code','customer_name','pickup_date','return_due_date','status','total_amount','is_overdue'],'link'=>'/management/rentals/']):view('includes/rentals',['entries'=>$rows])?>
</section>
<?=view('includes/pages',compact('pages','page'))?>
</main>
