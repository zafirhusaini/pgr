<main class="page-wrap"><h1>Availability calendar</h1>
<?php if (!$item): ?><a href="/management/equipment/new">Add your first equipment</a>
<?php else: ?>
<form class="filters">
<label>Equipment<select name="item" class="form-select">
<?php foreach ($gear as $option): ?><option value="<?=$option['id']?>" <?=$option['id']===$item['id']?'selected':''?>><?=esc($option['name'])?></option><?php endforeach ?>
</select></label>
<?php foreach (compact('from','until') as $key=>$value): ?>
<label><?=ucfirst($key)?><input class="form-control" type="date" name="<?=$key?>" min="<?=date('Y-m-d')?>" value="<?=esc($value)?>" required></label>
<?php endforeach ?>
<button class="btn btn-green">Show dates</button></form>
<p><?=esc($item['name'])?> · <?=$item['is_active']?'Active':'Inactive'?> · Up to 31 days. Negative quantities show shortages.</p>
<div class="row g-2">
<?php foreach ($days as $date=>$day): ?>
<div class="col-sm-6 col-lg-4"><section class="panel h-100">
<h2 class="h5"><?=date('D j M Y',strtotime($date))?></h2>
<b class="<?=$day['remaining']<0?'text-danger':''?>"><?=$day['remaining']?> remaining</b>
<?php foreach ($day['events'] as $event): ?>
<a class="d-block border-top py-2" href="/management/rentals/<?=$event['id']?>"><?=esc($event['label'])?> × <?=$event['quantity']?><br><?=esc($event['rental_code'])?></a>
<?php endforeach ?>
</section></div>
<?php endforeach ?></div><?php endif ?></main>
