<main class="page-wrap">
<span class="eyebrow">Your trip</span><h1>Your rental cart</h1>
<?php if (!$items): ?><p>Your cart is empty.</p><a class="btn btn-green" href="/equipment">Browse equipment</a>
<?php else: ?>
<form class="filters" id="rental-dates">
<?=view('includes/dates',compact('start','end'))?>
<button class="btn btn-outline-green">Update dates</button></form>
<div class="basket"><section>
<?php $ready=$total!=='Over limit'; foreach ($items as $item):
$ok=$item['is_active'] && $item['available'] >= $item['quantity'];
$ready=$ready && $ok; ?>
<article class="panel">
<img class="thumb" src="<?=esc(gearPhoto($item))?>" alt="">
<h2 class="h5 mb-2"><?=esc($item['name'])?></h2>
<p><?=$item['is_active']?$item['available']:0?> available · RM <?=esc($item['daily_rate'])?> / day</p>
<?php if (!$ok): ?><p class="text-danger">Unavailable. Reduce the quantity, change dates or remove this item.</p><?php endif ?>
<form class="filters" data-rate="<?=str_replace('.','',$item['daily_rate'])?>" action="/cart/<?=intval($item['id'])?>" method="post">
<?=csrf_field()?>
<label>Quantity<input class="form-control" name="quantity" type="number" min="0" max="999999999" required value="<?=$item['quantity']?>"></label>
<button class="btn btn-outline-green">Update</button>
<button class="btn btn-outline-danger" name="quantity" value="0" formnovalidate>Remove</button>
</form>
<strong>Subtotal RM <output><?=esc($item['subtotal'])?></output></strong>
</article>
<?php endforeach ?>
<a class="d-inline-block mt-3" href="/equipment?<?=esc(session('catalogue')??'')?>">← Continue browsing</a></section>
<form method="post" action="/checkout" class="panel" data-days="<?=$days?>" data-confirm="Confirm this rental?">
<?=csrf_field()?><input type="hidden" name="token" value="<?=esc($token)?>">
<h2 class="h4">Booking summary</h2>
<p><?=esc($start)?> to <?=esc($end)?><br><?=$days?> billing day(s)</p>
<?php foreach ($items as $item): ?><p><?=$item['quantity']?> × <?=esc($item['name'])?> · RM <?=esc($item['subtotal'])?></p><?php endforeach ?>
<h3>Total RM <output><?=esc($total)?></output></h3>
<p class="muted" role="status">Availability is checked again at confirmation. No online payment is taken.</p>
<button class="btn btn-green w-100" <?=$ready?'':'disabled'?>>Confirm booking</button>
</form></div><?php endif ?></main>
