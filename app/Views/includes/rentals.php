<?php foreach ($entries as $entry): ?>
<a class="rental" href="/bookings/<?=intval($entry['id'])?>">
<strong><?=esc($entry['rental_code'])?></strong>
<span><?=esc(ucfirst(str_replace('_',' ',$entry['status'])))?>
<?php if ($entry['status']==='picked_up' && $entry['return_due_date']<date('Y-m-d')): ?><b class="text-danger">Overdue</b><?php endif ?></span>
<span>Pickup <?=esc($entry['pickup_date'])?> · Due <?=esc($entry['return_due_date'])?></span>
<strong>RM <?=esc($entry['total_amount'])?> →</strong></a>
<?php endforeach; if (!$entries): ?><p class="muted">No matching rentals.</p><?php endif ?>
