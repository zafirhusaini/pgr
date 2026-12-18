<main class="page-wrap">
<a href="/equipment?<?=esc(session('catalogue')??'')?>">← Back to equipment</a>
<div class="split my-5">
<img class="feature" src="<?=esc(gearPhoto($item))?>" alt="<?=esc($item['name'])?>">
<section><span class="eyebrow"><?=esc($item['category'])?></span>
<h1><?=esc($item['name'])?></h1><p><?=esc($item['description']??'')?></p>
<strong>RM <?=esc($item['daily_rate'])?> / day</strong>
<form method="post" action="/equipment/<?=intval($item['id'])?>" class="filters" data-dates data-estimate="<?=str_replace('.','',$item['daily_rate'])?>">
<?=csrf_field()?>
<?=view('includes/dates',compact('start','end'))?>
<label>Quantity<input type="number" min="1" max="999999999" value="<?=max(1,(int)queryValue('quantity'))?>" required name="quantity" class="form-control"></label>
<button class="btn btn-outline-green">Check availability</button>
<p class="w-100" data-stock><?=$available?> available for these dates · <?=(int)$item['total_stock']?> total units</p>
<output class="h4 w-100" aria-live="polite"></output>
<?php if (session('role')==='hiker'): ?>
<button class="btn btn-green" type="submit" name="action" value="add" formaction="/cart/<?=intval($item['id'])?>" data-add>Add to cart</button>
<?php elseif (!session('uid')): ?><button class="btn btn-green" name="action" value="login">Log in to add to cart</button><?php endif ?>
</form>
<p class="muted">One day minimum. Dates apply to your whole cart.</p></section></div>
<?php if ($related): ?><h2>Similar gear</h2><?=view('includes/cards',['items'=>$related])?><?php endif ?>
</main>
